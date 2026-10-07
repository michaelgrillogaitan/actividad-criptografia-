<?php
require_once __DIR__ . '/BaseModel.php';

/**
 * Intentos de pago en línea por Wompi (tabla transacciones_wompi, migración v32).
 *
 * Cada vez que el titular pulsa «Pagar en línea» nace una fila con una referencia propia,
 * que es la que viaja a Wompi. Estados:
 *   iniciada  → se le mandó a Wompi y aún no se sabe nada (puede que nunca pague)
 *   pendiente → Wompi ya tiene la transacción y está en proceso (PSE, pago en efectivo…)
 *   aprobada  → pagada. `aplicada` dice si fue la que dejó pagada la factura
 *   rechazada · anulada · error → no se cobró
 *   vencida   → se dejó de consultar: el titular abandonó el pago
 *
 * La lógica (consultar a Wompi, aplicar el pago) está en services/WompiService.php.
 */
class TransaccionWompiModel extends BaseModel
{
    // Estados en los que todavía puede llegar un resultado: son los que se vuelven a consultar.
    public const ABIERTOS = ['iniciada', 'pendiente'];

    private const CAMPOS_EDITABLES = ['estado', 'wompi_id', 'metodo', 'aplicada', 'detalle'];

    /**
     * $centavos es todo lo que va a pagar el titular; $costoCentavos, la parte de ese total
     * que es el costo de transacción de Wompi (ver WompiService::costoTransaccion()).
     */
    public function crear(int $facturaId, int $usuarioId, string $referencia, int $centavos, int $costoCentavos = 0): int
    {
        $this->query(
            "INSERT INTO transacciones_wompi (factura_id, usuario_id, referencia, monto_centavos, costo_centavos)
             VALUES (?, ?, ?, ?, ?)",
            [$facturaId, $usuarioId, $referencia, $centavos, $costoCentavos]
        );
        return (int) $this->db->lastInsertId();
    }

    /**
     * Costo de transacción que se pagó en cada factura pagada en línea, en pesos:
     * [factura_id => costo]. Lo usa la factura «Pagado» del titular para pintar ese renglón.
     */
    public function getCostosPagados(array $facturaIds): array
    {
        $ids = array_values(array_filter(array_map('intval', $facturaIds)));
        if (!$ids) return [];
        $marcas = implode(',', array_fill(0, count($ids), '?'));
        return $this->query(
            "SELECT factura_id, MAX(costo_centavos) / 100 FROM transacciones_wompi
             WHERE aplicada = 1 AND factura_id IN ($marcas) GROUP BY factura_id",
            $ids
        )->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public function getPorReferencia(string $referencia): ?array
    {
        if ($referencia === '') return null;
        return $this->query(
            "SELECT * FROM transacciones_wompi WHERE referencia = ?", [$referencia]
        )->fetch() ?: null;
    }

    public function getPorWompiId(string $wompiId): ?array
    {
        if ($wompiId === '') return null;
        return $this->query(
            "SELECT * FROM transacciones_wompi WHERE wompi_id = ? ORDER BY id DESC LIMIT 1", [$wompiId]
        )->fetch() ?: null;
    }

    /**
     * Lee el intento bloqueando su fila hasta que termine la transacción en curso. El aviso
     * de Wompi y el regreso del titular suelen llegar a la vez: con el bloqueo, el segundo
     * espera al primero y encuentra el pago ya aplicado, en vez de aplicarlo otra vez.
     */
    public function bloquear(int $id): ?array
    {
        return $this->query(
            "SELECT * FROM transacciones_wompi WHERE id = ? FOR UPDATE", [$id]
        )->fetch() ?: null;
    }

    public function actualizar(int $id, array $campos): void
    {
        $sets = [];
        $vals = [];
        foreach (self::CAMPOS_EDITABLES as $campo) {
            if (!array_key_exists($campo, $campos)) continue;
            $sets[] = "$campo = ?";
            $vals[] = $campos[$campo];
        }
        if (!$sets) return;
        $vals[] = $id;
        $this->query("UPDATE transacciones_wompi SET " . implode(', ', $sets) . " WHERE id = ?", $vals);
    }

    // Deja anotado que se acaba de consultar a Wompi por este intento (ver getParaRevisar()).
    public function marcarRevisada(int $id): void
    {
        $this->query("UPDATE transacciones_wompi SET revisado_en = NOW() WHERE id = ?", [$id]);
    }

    /** Intentos de una factura que siguen abiertos (se revisan antes de abrir otro). */
    public function getAbiertasDeFactura(int $facturaId): array
    {
        return $this->query(
            "SELECT * FROM transacciones_wompi
             WHERE factura_id = ? AND estado IN ('iniciada','pendiente')
             ORDER BY id DESC",
            [$facturaId]
        )->fetchAll();
    }

    /**
     * Intentos abiertos que toca volver a consultar: los de un usuario (al abrir su estado
     * de cuenta) o los de todos (cron). Se salta los consultados hace menos de $segundos,
     * para que recargar la página no dispare una consulta a Wompi cada vez.
     */
    public function getParaRevisar(?int $usuarioId, int $limite, int $segundos = 30): array
    {
        $sql    = "SELECT * FROM transacciones_wompi
                   WHERE estado IN ('iniciada','pendiente')
                     AND (revisado_en IS NULL OR revisado_en < DATE_SUB(NOW(), INTERVAL ? SECOND))";
        $params = [$segundos];
        if ($usuarioId !== null) {
            $sql     .= " AND usuario_id = ?";
            $params[] = $usuarioId;
        }
        $sql .= " ORDER BY id DESC LIMIT " . max(1, $limite);
        return $this->query($sql, $params)->fetchAll();
    }

    /** Pagos del usuario que Wompi tiene en proceso, para avisarle en su estado de cuenta. */
    public function getEnProcesoDeUsuario(int $usuarioId): array
    {
        return $this->query(
            "SELECT tw.*, cc.nombre AS concepto
             FROM transacciones_wompi tw
             JOIN facturas f         ON f.id  = tw.factura_id
             JOIN conceptos_cobro cc ON cc.id = f.concepto_id
             WHERE tw.usuario_id = ? AND tw.estado = 'pendiente' AND f.estado <> 'pagado'
             ORDER BY tw.id DESC",
            [$usuarioId]
        )->fetchAll();
    }

    /**
     * El intento con lo que muestra la página de resultado: concepto de la factura y si
     * la factura era de una reserva. La factura puede haberse borrado (LEFT JOIN).
     */
    public function getDetalle(int $id): ?array
    {
        return $this->query(
            "SELECT tw.*, cc.nombre AS concepto,
                    EXISTS (SELECT 1 FROM reservas r WHERE r.factura_id = tw.factura_id) AS es_reserva
             FROM transacciones_wompi tw
             LEFT JOIN facturas f         ON f.id  = tw.factura_id
             LEFT JOIN conceptos_cobro cc ON cc.id = f.concepto_id
             WHERE tw.id = ?",
            [$id]
        )->fetch() ?: null;
    }
}
