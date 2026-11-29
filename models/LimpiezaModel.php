<?php
require_once __DIR__ . '/BaseModel.php';

/**
 * Borrado automático de información antigua. Lo ejecuta cron/diario.php una vez al día.
 *
 * Plazos:
 *   · Encuestas → 2 años después de creadas.
 *   · Reservas  → 1 año después del día de la reserva.
 *
 * Reglas de seguridad, porque esto NO se puede deshacer:
 *   · Cada corrida borra como máximo LOTE filas por tipo. Lo que falte sale al día siguiente:
 *     así un reloj mal puesto en el servidor no vacía una tabla entera de una vez.
 *   · Se borran también los archivos en disco (fotos y documentos de encuestas), que si no
 *     quedarían huérfanos en uploads/ con datos personales dentro.
 *   · Cada borrado queda en logs_auditoria como acción del sistema («borrado_automatico»).
 *
 * Con $simular = true ningún método borra nada: solo devuelve cuántas filas borraría.
 */
class LimpiezaModel extends BaseModel
{
    public const MESES_GENERAL  = 24;   // encuestas
    public const MESES_RESERVAS = 12;   // contados desde el día de la reserva
    public const LOTE           = 500;  // máximo de filas por tipo en cada corrida

    /** Corre todos los borrados. Devuelve [tipo => filas borradas (o que se borrarían)]. */
    public function ejecutar(bool $simular = false): array
    {
        $resultado = [
            'encuestas' => $this->borrarEncuestas($simular),
            'reservas'  => $this->borrarReservas($simular),
        ];
        if (!$simular && array_sum($resultado) > 0) {
            $this->auditar($resultado);
        }
        return $resultado;
    }

    /** Encuestas creadas hace más de 2 años, en cualquier estado (también las que siguen activas). */
    private function borrarEncuestas(bool $simular): int
    {
        if (!$this->tablaExiste('encuestas')) return 0;
        $ids = $this->ids(
            "SELECT id FROM encuestas
             WHERE creado_en < DATE_SUB(NOW(), INTERVAL " . self::MESES_GENERAL . " MONTH)
             ORDER BY id LIMIT " . self::LOTE
        );
        if ($simular || !$ids) return count($ids);

        // opciones, votos y adjuntos_encuesta se van por ON DELETE CASCADE en BD;
        // aquí limpiamos los archivos del disco antes de borrarlas.
        return $this->enTransaccion(function () use ($ids): int {
            $marcas = $this->marcas($ids);
            if ($this->tablaExiste('adjuntos_encuesta')) {
                foreach ($this->query("SELECT tipo, archivo FROM adjuntos_encuesta WHERE encuesta_id IN ($marcas)", $ids)->fetchAll() as $a) {
                    $this->borrarArchivo(UPLOAD_DIR . ($a['tipo'] === 'imagen' ? 'encuestas/' : 'encuestas_docs/'), $a['archivo']);
                }
            }
            return $this->query("DELETE FROM encuestas WHERE id IN ($marcas)", $ids)->rowCount();
        });
    }

    /** Reservas cuyo día fue hace más de 1 año, en cualquier estado. */
    private function borrarReservas(bool $simular): int
    {
        $ids = $this->ids(
            "SELECT id FROM reservas
             WHERE fecha_reserva < DATE_SUB(CURDATE(), INTERVAL " . self::MESES_RESERVAS . " MONTH)
             ORDER BY id LIMIT " . self::LOTE
        );
        if ($simular || !$ids) return count($ids);

        return $this->enTransaccion(fn (): int =>
            $this->query("DELETE FROM reservas WHERE id IN (" . $this->marcas($ids) . ")", $ids)->rowCount());
    }

    // ── Utilidades ───────────────────────────────────────────────────────────

    private function ids(string $sql): array
    {
        return array_map('intval', $this->query($sql)->fetchAll(PDO::FETCH_COLUMN));
    }

    private function marcas(array $ids): string
    {
        return implode(',', array_fill(0, count($ids), '?'));
    }

    /**
     * Ejecuta un borrado dentro de una transacción. Si algo falla no se borra ninguna fila de
     * ese tipo y se registra el error, para que un tipo con problemas no detenga a los demás.
     */
    private function enTransaccion(callable $borrar): int
    {
        $this->db->beginTransaction();
        try {
            $n = $borrar();
            $this->db->commit();
            return $n;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            error_log('[Borrado automático] ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Borra un archivo subido. Solo se usa el nombre (basename): aunque la columna traiga una
     * ruta, nunca se sale de la carpeta indicada.
     */
    private function borrarArchivo(string $carpeta, ?string $archivo): void
    {
        $nombre = basename(trim((string) $archivo));
        if ($nombre === '' || $nombre === '.' || $nombre === '..') return;
        $ruta = rtrim($carpeta, '/\\') . '/' . $nombre;
        if (is_file($ruta)) {
            @unlink($ruta);
        }
    }

    private function auditar(array $resultado): void
    {
        try {
            require_once __DIR__ . '/AuditoriaModel.php';
            // Sin id de administrador: la auditoría lo muestra como acción del sistema.
            (new AuditoriaModel())->registrar(null, 'borrado_automatico', 'varias', null, null, (float) array_sum($resultado), $resultado);
        } catch (\Throwable $e) {
            error_log('[Borrado automático] No se pudo registrar en auditoría: ' . $e->getMessage());
        }
    }
}
