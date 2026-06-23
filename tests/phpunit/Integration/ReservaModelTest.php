<?php

use PHPUnit\Framework\TestCase;

/**
 * Pruebas de integración — ReservaModel
 *
 * Requiere BD habbit activa con al menos un usuario activo.
 * Todas las modificaciones van dentro de transacciones con ROLLBACK automático.
 *
 * Cobertura:
 *  - crearEspacio() y aparece en getEspaciosActivos()
 *  - hayConflicto() → false cuando no hay reservas en ese horario
 *  - hayConflicto() → true con solapamiento exacto
 *  - hayConflicto() → false cuando la reserva nueva está antes (no solapa)
 *  - hayConflicto() → false cuando la reserva nueva está después (no solapa)
 *  - hayConflicto() con excluirId excluye la propia reserva
 *  - crearReserva() y cancelarReserva() cambian el estado a 'cancelada'
 *  - eliminarEspacio() sin reservas activas retorna true
 *  - eliminarEspacio() con reservas activas retorna false
 */
class ReservaModelTest extends TestCase
{
    private ReservaModel $rm;
    private PDO          $db;
    private ?int         $usuarioId = null;

    protected function setUp(): void
    {
        $this->rm = new ReservaModel();
        $this->db = Database::getConnection();
        $this->db->beginTransaction();

        $user            = $this->db->query("SELECT id FROM usuarios WHERE activo = 1 LIMIT 1")->fetch();
        $this->usuarioId = $user ? (int) $user['id'] : null;
    }

    protected function tearDown(): void
    {
        if ($this->db->inTransaction()) {
            $this->db->rollBack();
        }
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function skipSinUsuario(): void
    {
        if (!$this->usuarioId) {
            $this->markTestSkipped('BD sin usuarios activos — prueba omitida.');
        }
    }

    private function crearEspacio(string $nombre = 'Espacio Test PHPUnit'): int
    {
        $this->rm->crearEspacio($nombre, 'Descripción de prueba');
        return (int) $this->db->lastInsertId();
    }

    // ── crearEspacio() / getEspaciosActivos() ─────────────────────────────────

    public function testCrearEspacioApareceEnGetEspaciosActivos(): void
    {
        $nombre = 'Espacio Test ' . uniqid();
        $this->rm->crearEspacio($nombre, 'Para pruebas');

        $espacios = $this->rm->getEspaciosActivos();
        $nombres  = array_column($espacios, 'nombre');

        $this->assertContains($nombre, $nombres, 'El espacio recién creado debe aparecer en getEspaciosActivos()');
    }

    public function testNombreEspacioSeTrimea(): void
    {
        $this->rm->crearEspacio('  Salón BBQ  ', 'Con espacios');
        $espacios = $this->rm->getEspaciosActivos();
        $nombres  = array_column($espacios, 'nombre');
        $this->assertContains('Salón BBQ', $nombres, 'El nombre del espacio debe estar trimeado');
    }

    // ── hayConflicto() ────────────────────────────────────────────────────────

    public function testHayConflictoSinReservasEsFalso(): void
    {
        $this->skipSinUsuario();
        $espacioId = $this->crearEspacio();

        $this->assertFalse(
            $this->rm->hayConflicto($espacioId, '2099-06-15', '09:00', '11:00'),
            'Sin reservas no debe haber conflicto'
        );
    }

    public function testHayConflictoConSolapamientoCentral(): void
    {
        $this->skipSinUsuario();
        $espacioId = $this->crearEspacio();

        // Reserva existente: 09:00 - 11:00
        $this->rm->crearReserva($espacioId, $this->usuarioId, '2099-06-15', '09:00', '11:00');

        // Nueva reserva: 10:00 - 12:00 → solapa
        $this->assertTrue(
            $this->rm->hayConflicto($espacioId, '2099-06-15', '10:00', '12:00'),
            'Solapamiento central debe detectarse como conflicto'
        );
    }

    public function testHayConflictoReservaNuevaAnteriorNoSolapa(): void
    {
        $this->skipSinUsuario();
        $espacioId = $this->crearEspacio();

        $this->rm->crearReserva($espacioId, $this->usuarioId, '2099-06-15', '14:00', '16:00');

        // Nueva reserva termina antes de que empiece la existente
        $this->assertFalse(
            $this->rm->hayConflicto($espacioId, '2099-06-15', '10:00', '14:00'),
            'Reserva que termina exactamente cuando empieza la existente no debe ser conflicto'
        );
    }

    public function testHayConflictoReservaNuevaPosteriorNoSolapa(): void
    {
        $this->skipSinUsuario();
        $espacioId = $this->crearEspacio();

        $this->rm->crearReserva($espacioId, $this->usuarioId, '2099-06-15', '10:00', '12:00');

        // Nueva reserva empieza cuando termina la existente
        $this->assertFalse(
            $this->rm->hayConflicto($espacioId, '2099-06-15', '12:00', '14:00'),
            'Reserva que empieza cuando termina la existente no debe ser conflicto'
        );
    }

    public function testHayConflictoExcluirIdExcluyePropiaReserva(): void
    {
        $this->skipSinUsuario();
        $espacioId = $this->crearEspacio();

        $this->rm->crearReserva($espacioId, $this->usuarioId, '2099-06-15', '09:00', '11:00');
        $reservaId = (int) $this->db->lastInsertId();

        // La misma reserva excluida no genera conflicto consigo misma
        $this->assertFalse(
            $this->rm->hayConflicto($espacioId, '2099-06-15', '09:00', '11:00', $reservaId),
            'Excluir la propia reserva no debe reportar conflicto'
        );
    }

    public function testConflictoDiferenteFechaNoBloqueaOtroDia(): void
    {
        $this->skipSinUsuario();
        $espacioId = $this->crearEspacio();

        $this->rm->crearReserva($espacioId, $this->usuarioId, '2099-06-15', '09:00', '11:00');

        // Mismo horario pero diferente día
        $this->assertFalse(
            $this->rm->hayConflicto($espacioId, '2099-06-16', '09:00', '11:00'),
            'Mismo horario en otro día no debe ser conflicto'
        );
    }

    // ── crearReserva() / cancelarReserva() ────────────────────────────────────

    public function testCancelarReservaCambiaEstadoACancelada(): void
    {
        $this->skipSinUsuario();
        $espacioId = $this->crearEspacio();

        $this->rm->crearReserva($espacioId, $this->usuarioId, '2099-07-01', '10:00', '12:00');
        $reservaId = (int) $this->db->lastInsertId();

        $this->rm->cancelarReserva($reservaId);

        $reserva = $this->rm->getById($reservaId);
        $this->assertNotNull($reserva);
        $this->assertSame('cancelada', $reserva['estado']);
    }

    // ── eliminarEspacio() ─────────────────────────────────────────────────────

    public function testEliminarEspacioSinReservasActivasRetornaTrue(): void
    {
        $espacioId = $this->crearEspacio('Espacio Eliminar ' . uniqid());
        $this->assertTrue($this->rm->eliminarEspacio($espacioId));
    }

    public function testEliminarEspacioConReservaActivaRetornaFalse(): void
    {
        $this->skipSinUsuario();
        $espacioId = $this->crearEspacio('Espacio No Eliminar ' . uniqid());

        $this->rm->crearReserva($espacioId, $this->usuarioId, '2099-08-01', '10:00', '12:00');

        $this->assertFalse(
            $this->rm->eliminarEspacio($espacioId),
            'No se puede eliminar un espacio con reservas activas'
        );
    }
}
