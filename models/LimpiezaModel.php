<?php
require_once __DIR__ . '/BaseModel.php';

/**
 * Borrado automático de información antigua. Lo ejecuta cron/diario.php una vez al día.
 *
 * Plazos (pedidos por el dueño del proyecto el 05/10/2026):
 *   · Facturas, solicitudes, noticias y encuestas → 2 años después de creadas.
 *   · Reservas → 1 año después del día de la reserva.
 * Los resultados de los sorteos de parqueaderos son noticias, así que entran con ellas.
 *
 * Reglas de seguridad, porque esto NO se puede deshacer:
 *   · No se borran, por viejas que sean, las facturas sin pagar (pendientes o en mora: son una
 *     deuda vigente) ni las solicitudes sin cerrar (son un caso abierto). Se borran cuando se
 *     paguen / cierren. Las encuestas sí se borran a los 2 años aunque sigan activas: así lo
 *     decidió el dueño del proyecto.
 *   · Cada corrida borra como máximo LOTE filas por tipo. Lo que falte sale al día siguiente:
 *     así un reloj mal puesto en el servidor no vacía una tabla entera de una vez.
 *   · Se borran también los archivos en disco (evidencias, documentos, fotos), que si no
 *     quedarían huérfanos en uploads/ con datos personales dentro.
 *   · Cada borrado queda en logs_auditoria como acción del sistema («borrado_automatico»).
 *
 * Con $simular = true ningún método borra nada: solo devuelve cuántas filas borraría.
 */
class LimpiezaModel extends BaseModel
{
    public const MESES_GENERAL  = 24;   // facturas, solicitudes, noticias y encuestas
    public const MESES_RESERVAS = 12;   // contados desde el día de la reserva
    public const LOTE           = 500;  // máximo de filas por tipo en cada corrida

    /** Corre todos los borrados. Devuelve [tipo => filas borradas (o que se borrarían)]. */
    public function ejecutar(bool $simular = false): array
    {
        $resultado = [
            'facturas'    => $this->borrarFacturas($simular),
            'solicitudes' => $this->borrarSolicitudes($simular),
            'noticias'    => $this->borrarNoticias($simular),
            'encuestas'   => $this->borrarEncuestas($simular),
            'reservas'    => $this->borrarReservas($simular),
        ];
        if (!$simular && array_sum($resultado) > 0) {
            $this->auditar($resultado);
        }
        return $resultado;
    }

    /** Facturas PAGADAS creadas hace más de 2 años, con sus pagos. */
    private function borrarFacturas(bool $simular): int
    {
        $ids = $this->ids(
            "SELECT id FROM facturas
             WHERE estado = 'pagado' AND creado_en < DATE_SUB(NOW(), INTERVAL " . self::MESES_GENERAL . " MONTH)
             ORDER BY id LIMIT " . self::LOTE
        );
        if ($simular || !$ids) return count($ids);

        return $this->enTransaccion(function () use ($ids): int {
            $marcas = $this->marcas($ids);
            if ($this->columnaExiste('pagos', 'comprobante_url')) {
                foreach ($this->query("SELECT comprobante_url FROM pagos WHERE factura_id IN ($marcas)", $ids)->fetchAll(PDO::FETCH_COLUMN) as $archivo) {
                    $this->borrarArchivo(UPLOAD_DIR, $archivo);
                }
            }
            // pagos.factura_id es RESTRICT: van primero. reservas.factura_id queda en NULL solo.
            $this->query("DELETE FROM pagos WHERE factura_id IN ($marcas)", $ids);
            // Los intentos de pago en línea quedarían con factura_id en NULL (SET NULL): se van con ella.
            if ($this->tablaExiste('transacciones_wompi')) {
                $this->query("DELETE FROM transacciones_wompi WHERE factura_id IN ($marcas)", $ids);
            }
            return $this->query("DELETE FROM facturas WHERE id IN ($marcas)", $ids)->rowCount();
        });
    }

    /** Solicitudes CERRADAS creadas hace más de 2 años, con evidencia, documentos y permiso de vehículo. */
    private function borrarSolicitudes(bool $simular): int
    {
        $filas = $this->query(
            "SELECT id, evidencia_url FROM tickets
             WHERE cerrado_en IS NOT NULL AND creado_en < DATE_SUB(NOW(), INTERVAL " . self::MESES_GENERAL . " MONTH)
             ORDER BY id LIMIT " . self::LOTE
        )->fetchAll();
        $ids = array_map('intval', array_column($filas, 'id'));
        if ($simular || !$ids) return count($ids);

        return $this->enTransaccion(function () use ($ids, $filas): int {
            $marcas = $this->marcas($ids);
            foreach ($filas as $f) {
                $this->borrarArchivo(UPLOAD_DIR, $f['evidencia_url']);
            }
            foreach ($this->query("SELECT archivo FROM documentos_ticket WHERE ticket_id IN ($marcas)", $ids)->fetchAll(PDO::FETCH_COLUMN) as $archivo) {
                $this->borrarArchivo(UPLOAD_DIR . 'documentos/', $archivo);
            }
            // El permiso de vehículo quedaría con ticket_id en NULL (SET NULL) y sus dos fotos
            // —tarjeta de propiedad y SOAT— seguirían en disco: se va con la solicitud.
            if ($this->tablaExiste('permisos_vehiculo')) {
                foreach ($this->query("SELECT tarjeta_url, soat_url FROM permisos_vehiculo WHERE ticket_id IN ($marcas)", $ids)->fetchAll() as $p) {
                    $this->borrarArchivo(UPLOAD_DIR . 'documentos/', $p['tarjeta_url']);
                    $this->borrarArchivo(UPLOAD_DIR . 'documentos/', $p['soat_url']);
                }
                $this->query("DELETE FROM permisos_vehiculo WHERE ticket_id IN ($marcas)", $ids);
            }
            // comentarios, documentos y medidas se van por ON DELETE CASCADE.
            return $this->query("DELETE FROM tickets WHERE id IN ($marcas)", $ids)->rowCount();
        });
    }

    /** Noticias creadas hace más de 2 años (incluye los resultados de sorteo), con sus adjuntos. */
    private function borrarNoticias(bool $simular): int
    {
        $filas = $this->query(
            "SELECT id, imagen_url FROM noticias
             WHERE creado_en < DATE_SUB(NOW(), INTERVAL " . self::MESES_GENERAL . " MONTH)
             ORDER BY id LIMIT " . self::LOTE
        )->fetchAll();
        $ids = array_map('intval', array_column($filas, 'id'));
        if ($simular || !$ids) return count($ids);

        return $this->enTransaccion(function () use ($ids, $filas): int {
            $marcas = $this->marcas($ids);
            foreach ($filas as $f) {
                // La imagen única de las noticias viejas se guardó relativa a uploads/.
                $this->borrarRelativoAUploads($f['imagen_url']);
            }
            if ($this->tablaExiste('adjuntos_noticia')) {
                foreach ($this->query("SELECT tipo, archivo FROM adjuntos_noticia WHERE noticia_id IN ($marcas)", $ids)->fetchAll() as $a) {
                    $this->borrarArchivo(UPLOAD_DIR . ($a['tipo'] === 'imagen' ? 'noticias/' : 'documentos/'), $a['archivo']);
                }
            }
            return $this->query("DELETE FROM noticias WHERE id IN ($marcas)", $ids)->rowCount();
        });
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

        // Su factura no se toca aquí: sigue la regla de las facturas.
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

    /**
     * Borra un archivo cuya columna guarda una ruta relativa a uploads/ (puede traer subcarpeta).
     * Se resuelve la ruta real y se comprueba que siga DENTRO de uploads/ antes de borrar.
     */
    private function borrarRelativoAUploads(?string $relativa): void
    {
        $relativa = trim((string) $relativa);
        if ($relativa === '') return;
        $base = realpath(UPLOAD_DIR);
        $ruta = realpath(UPLOAD_DIR . $relativa);
        if ($base === false || $ruta === false || !is_file($ruta)) return;
        if (strncmp($ruta, $base . DIRECTORY_SEPARATOR, strlen($base) + 1) === 0) {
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
