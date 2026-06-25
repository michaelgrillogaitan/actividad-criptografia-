<?php

use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/../Functional/FunctionalTestCase.php';

/**
 * Clase base para pruebas de sistema de Habbit.
 *
 * Las pruebas de sistema verifican flujos de negocio completos de extremo
 * a extremo combinando:
 *  - HTTP (curl) para acciones que el usuario realiza desde el navegador.
 *  - DB directa para simular acciones de administrador bloqueadas por 2FA
 *    en el entorno de pruebas, y para verificar estado persistido.
 *
 * Se apoya en FunctionalTestCase para la infraestructura HTTP / usuario de prueba.
 */
abstract class SystemTestCase extends FunctionalTestCase
{
    // ── Fixtures de BD ────────────────────────────────────────────────────────

    /**
     * Crea una factura de prueba para el usuario dado y devuelve su ID.
     * La fecha límite es 30 días en el futuro (estado inicial: pendiente).
     * Requiere que existan apartamentos y conceptos de cobro en la BD.
     */
    protected function crearFacturaTest(int $usuarioId, string $estado = 'pendiente'): int
    {
        $db = Database::getConnection();

        $conceptoId = $db->query("SELECT id FROM conceptos_cobro LIMIT 1")->fetchColumn();
        if (!$conceptoId) {
            $this->markTestSkipped('Sin conceptos de cobro en BD para test de sistema.');
        }

        $apartamentoId = $db->query("SELECT id FROM apartamentos LIMIT 1")->fetchColumn();
        if (!$apartamentoId) {
            $this->markTestSkipped('Sin apartamentos en BD para test de sistema.');
        }

        $fechaLimite = date('Y-m-d', strtotime('+30 days'));

        $db->prepare(
            "INSERT INTO facturas (usuario_id, apartamento_id, concepto_id, periodo, monto_base, mora_acumulada, estado, fecha_limite)
             VALUES (?, ?, ?, ?, 150000.00, 0.00, ?, ?)"
        )->execute([$usuarioId, $apartamentoId, $conceptoId, date('Y-m-01'), $estado, $fechaLimite]);

        return (int) $db->lastInsertId();
    }

    /**
     * Crea un espacio de reserva de prueba y devuelve su ID.
     */
    protected function crearEspacioTest(string $nombre = 'Espacio Sistema Test'): int
    {
        $db = Database::getConnection();

        $db->prepare(
            "INSERT INTO espacios_reserva (nombre, descripcion, activo)
             VALUES (?, 'Espacio creado por prueba de sistema', 1)"
        )->execute([$nombre]);

        return (int) $db->lastInsertId();
    }

    /**
     * Crea una encuesta de tipo si_no con opciones Sí/No y devuelve su ID.
     */
    protected function crearEncuestaTest(string $titulo = 'Encuesta Sistema Test'): int
    {
        $db = Database::getConnection();

        $db->prepare(
            "INSERT INTO encuestas (titulo, pregunta, tipo, estado, fecha_cierre)
             VALUES (?, '¿Está de acuerdo con la propuesta?', 'si_no', 'activa', ?)"
        )->execute([$titulo, date('Y-m-d', strtotime('+30 days'))]);

        $encuestaId = (int) $db->lastInsertId();

        // Opciones automáticas para tipo si_no
        $db->prepare(
            "INSERT INTO opciones_encuesta (encuesta_id, texto) VALUES (?, 'Sí'), (?, 'No')"
        )->execute([$encuestaId, $encuestaId]);

        return $encuestaId;
    }

    /**
     * Simula que el administrador responde a un ticket (acción no accesible
     * vía HTTP en tests porque el admin requiere 2FA).
     * Devuelve el ID del comentario creado.
     */
    protected function adminRespondeTicket(int $ticketId, string $texto = 'Respuesta de administración'): int
    {
        $db      = Database::getConnection();
        $adminId = static::getAdminId();

        if (!$adminId) {
            $this->markTestSkipped('Usuario administrador de prueba no disponible.');
        }

        // Agregar comentario del admin (sin campo es_interno — no existe en el esquema)
        $db->prepare(
            "INSERT INTO comentarios_ticket (ticket_id, usuario_id, comentario) VALUES (?, ?, ?)"
        )->execute([$ticketId, $adminId, $texto]);

        $comentarioId = (int) $db->lastInsertId();

        // Cambiar estado a en_proceso
        $db->prepare(
            "UPDATE tickets SET estado = 'en_proceso', asignado_a = ? WHERE id = ?"
        )->execute([$adminId, $ticketId]);

        return $comentarioId;
    }

    /**
     * Simula que el administrador cierra un ticket.
     */
    protected function adminCierraTicket(int $ticketId): void
    {
        Database::getConnection()
            ->prepare("UPDATE tickets SET estado = 'cerrado' WHERE id = ?")
            ->execute([$ticketId]);
    }

    /**
     * Registra un pago para la factura (simula acción del administrador).
     * Devuelve el ID del pago.
     */
    protected function adminRegistraPago(int $facturaId, float $monto = 150000): int
    {
        $db      = Database::getConnection();
        $adminId = static::getAdminId() ?: 1;

        $db->prepare(
            "INSERT INTO pagos (factura_id, usuario_id, registrado_por, monto_pagado, metodo, referencia)
             VALUES (?, ?, ?, ?, 'transferencia', 'REF-SYSTEM-TEST')"
        )->execute([$facturaId, $adminId, $adminId, $monto]);

        $pagoId = (int) $db->lastInsertId();

        // Marcar factura como pagada y limpiar mora
        $db->prepare(
            "UPDATE facturas SET estado = 'pagado', mora_acumulada = 0 WHERE id = ?"
        )->execute([$facturaId]);

        return $pagoId;
    }

    // ── Helpers de limpieza ───────────────────────────────────────────────────

    protected function eliminarFactura(int $facturaId): void
    {
        try {
            $db = Database::getConnection();
            $db->exec('SET FOREIGN_KEY_CHECKS = 0');
            $db->prepare("DELETE FROM pagos WHERE factura_id = ?")->execute([$facturaId]);
            $db->prepare("DELETE FROM facturas WHERE id = ?")->execute([$facturaId]);
            $db->exec('SET FOREIGN_KEY_CHECKS = 1');
        } catch (\Throwable) {}
    }

    protected function eliminarEspacio(int $espacioId): void
    {
        try {
            $db = Database::getConnection();
            $db->exec('SET FOREIGN_KEY_CHECKS = 0');
            $db->prepare("DELETE FROM reservas WHERE espacio_id = ?")->execute([$espacioId]);
            $db->prepare("DELETE FROM espacios_reserva WHERE id = ?")->execute([$espacioId]);
            $db->exec('SET FOREIGN_KEY_CHECKS = 1');
        } catch (\Throwable) {}
    }

    protected function eliminarEncuesta(int $encuestaId): void
    {
        try {
            $db = Database::getConnection();
            $db->exec('SET FOREIGN_KEY_CHECKS = 0');
            $db->prepare("DELETE FROM votos_encuesta WHERE encuesta_id = ?")->execute([$encuestaId]);
            $db->prepare("DELETE FROM opciones_encuesta WHERE encuesta_id = ?")->execute([$encuestaId]);
            $db->prepare("DELETE FROM encuestas WHERE id = ?")->execute([$encuestaId]);
            $db->exec('SET FOREIGN_KEY_CHECKS = 1');
        } catch (\Throwable) {}
    }

    protected function eliminarTicket(int $ticketId): void
    {
        try {
            $db = Database::getConnection();
            $db->exec('SET FOREIGN_KEY_CHECKS = 0');
            $db->prepare("DELETE FROM comentarios_ticket WHERE ticket_id = ?")->execute([$ticketId]);
            $db->prepare("DELETE FROM tickets WHERE id = ?")->execute([$ticketId]);
            $db->exec('SET FOREIGN_KEY_CHECKS = 1');
        } catch (\Throwable) {}
    }
}
