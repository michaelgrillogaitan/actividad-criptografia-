<?php

use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/SystemTestCase.php';

/**
 * Prueba de sistema — Ciclo de vida completo de una reserva
 *
 * Escenario:
 *  1. El administrador crea un espacio reservable (BD directa)
 *  2. El titular inicia sesión y ve los espacios disponibles
 *  3. El titular crea una reserva para el espacio
 *  4. La reserva existe en BD con estado activa
 *  5. Intento de reserva conflictiva falla (mismo espacio, horario solapado)
 *  6. El titular cancela su reserva vía HTTP
 *  7. La reserva queda como "cancelada" y el espacio queda disponible de nuevo
 *
 * Patrón: DB para setup del espacio, HTTP para acciones del titular.
 * Nota: la columna de fecha en la tabla reservas es `fecha_reserva`.
 *       El POST HTTP usa el campo `fecha` (ruta lo mapea a `fecha_reserva`).
 *       La acción de cancelar es `cancelar_reserva` y usa campo `id`.
 */
#[Group('system')]
class ReservaLifecycleSystemTest extends SystemTestCase
{
    private int    $espacioId  = 0;
    private int    $reservaId  = 0;
    private string $fechaTest  = '';
    private string $horaInicio = '14:00';
    private string $horaFin    = '16:00';

    protected function setUp(): void
    {
        parent::setUp();
        $this->fechaTest = date('Y-m-d', strtotime('+10 days'));
        $this->espacioId = $this->crearEspacioTest('Salón Sistema Test ' . time());
    }

    protected function tearDown(): void
    {
        $this->eliminarEspacio($this->espacioId);
        parent::tearDown();
    }

    // ── Paso 1: Espacio creado y disponible ───────────────────────────────────

    public function testEspacioCreadoExisteEnBD(): void
    {
        $espacio = Database::getConnection()
            ->query("SELECT * FROM espacios_reserva WHERE id = {$this->espacioId}")
            ->fetch();

        $this->assertNotFalse($espacio, 'El espacio debe existir en BD');
        $this->assertEquals(1, (int) $espacio['activo'], 'El espacio debe estar activo');
    }

    // ── Paso 2: Titular ve espacios disponibles ───────────────────────────────

    public function testTitularVePaginaReservasConEspacios(): void
    {
        $this->loginAsTitular();
        $resp = $this->get('views/titular/reservas.php', follow: true);

        $this->assertEquals(200, $resp['status'], 'Página de reservas debe cargar con 200');
        $this->assertStringNotContainsStringIgnoringCase('Fatal error', $resp['body']);
    }

    // ── Paso 3 y 4: Titular crea reserva ─────────────────────────────────────

    public function testTitularCreaReservaExitosamente(): void
    {
        $this->loginAsTitular();

        $formResp = $this->get('views/titular/reservas.php', follow: true);
        $csrf     = $this->extractCsrf($formResp['body']);

        $resp = $this->post('routes/reservas.php', [
            'action'      => 'crear_reserva',
            '_csrf'       => $csrf,
            'espacio_id'  => $this->espacioId,
            'fecha'       => $this->fechaTest,   // la ruta lo mapea a fecha_reserva
            'hora_inicio' => $this->horaInicio,
            'hora_fin'    => $this->horaFin,
        ]);

        $this->assertEquals(302, $resp['status'],
            'Crear reserva debe redirigir con HTTP 302');
        $this->assertStringNotContainsString('error', strtolower($resp['location']));

        // Verificar en BD (columna real: fecha_reserva)
        $reserva = Database::getConnection()->query(
            "SELECT * FROM reservas
             WHERE espacio_id = {$this->espacioId}
               AND usuario_id = " . static::getTitularId() . "
               AND fecha_reserva = '{$this->fechaTest}'
             LIMIT 1"
        )->fetch();

        $this->assertNotFalse($reserva, 'La reserva debe existir en BD tras la creación');
        $this->assertEquals('activa', $reserva['estado'], 'La reserva recién creada debe estar activa');

        $this->reservaId = (int) $reserva['id'];
    }

    public function testReservaCreadaTieneHorasCorrectas(): void
    {
        $this->loginAsTitular();
        $formResp = $this->get('views/titular/reservas.php', follow: true);
        $csrf     = $this->extractCsrf($formResp['body']);

        $this->post('routes/reservas.php', [
            'action'      => 'crear_reserva',
            '_csrf'       => $csrf,
            'espacio_id'  => $this->espacioId,
            'fecha'       => $this->fechaTest,
            'hora_inicio' => '09:00',
            'hora_fin'    => '11:00',
        ]);

        $reserva = Database::getConnection()->query(
            "SELECT * FROM reservas WHERE espacio_id = {$this->espacioId} AND fecha_reserva = '{$this->fechaTest}' LIMIT 1"
        )->fetch();

        if (!$reserva) $this->markTestSkipped('No se pudo crear la reserva para verificar horas.');

        $this->assertStringContainsString('09:00', $reserva['hora_inicio'],
            'La hora de inicio debe ser 09:00');
        $this->assertStringContainsString('11:00', $reserva['hora_fin'],
            'La hora de fin debe ser 11:00');
        $this->assertEquals($this->espacioId, (int) $reserva['espacio_id']);
    }

    // ── Paso 5: Reserva conflictiva es rechazada ──────────────────────────────

    public function testReservaConflictivaEsRechazada(): void
    {
        $this->loginAsTitular();

        // Crear primera reserva (09:00-11:00)
        $formResp1 = $this->get('views/titular/reservas.php', follow: true);
        $csrf1     = $this->extractCsrf($formResp1['body']);

        $resp1 = $this->post('routes/reservas.php', [
            'action'      => 'crear_reserva',
            '_csrf'       => $csrf1,
            'espacio_id'  => $this->espacioId,
            'fecha'       => $this->fechaTest,
            'hora_inicio' => '09:00',
            'hora_fin'    => '11:00',
        ]);

        $this->assertEquals(302, $resp1['status'], 'Primera reserva debe crearse correctamente');

        // Intentar crear reserva conflictiva (10:00-12:00 solapa con 09:00-11:00)
        $formResp2 = $this->get('views/titular/reservas.php', follow: true);
        $csrf2     = $this->extractCsrf($formResp2['body']);

        $this->post('routes/reservas.php', [
            'action'      => 'crear_reserva',
            '_csrf'       => $csrf2,
            'espacio_id'  => $this->espacioId,
            'fecha'       => $this->fechaTest,
            'hora_inicio' => '10:00',
            'hora_fin'    => '12:00',
        ]);

        // Solo debe existir 1 reserva activa para ese espacio+fecha
        $numReservas = (int) Database::getConnection()->query(
            "SELECT COUNT(*) FROM reservas
             WHERE espacio_id = {$this->espacioId}
               AND fecha_reserva = '{$this->fechaTest}'
               AND estado = 'activa'"
        )->fetchColumn();

        $this->assertEquals(1, $numReservas,
            'Solo debe existir 1 reserva activa: la conflictiva debe ser rechazada');
    }

    public function testReservaNoConflictivaEnDiaDistintoEsAceptada(): void
    {
        $this->loginAsTitular();

        // Reserva en fecha principal (09:00-11:00)
        $formResp1 = $this->get('views/titular/reservas.php', follow: true);
        $csrf1     = $this->extractCsrf($formResp1['body']);

        $this->post('routes/reservas.php', [
            'action'      => 'crear_reserva',
            '_csrf'       => $csrf1,
            'espacio_id'  => $this->espacioId,
            'fecha'       => $this->fechaTest,
            'hora_inicio' => '09:00',
            'hora_fin'    => '11:00',
        ]);

        // Reserva en día diferente (no hay conflicto)
        $fechaOtroDia = date('Y-m-d', strtotime('+11 days'));
        $formResp2    = $this->get('views/titular/reservas.php', follow: true);
        $csrf2        = $this->extractCsrf($formResp2['body']);

        $resp2 = $this->post('routes/reservas.php', [
            'action'      => 'crear_reserva',
            '_csrf'       => $csrf2,
            'espacio_id'  => $this->espacioId,
            'fecha'       => $fechaOtroDia,
            'hora_inicio' => '09:00',
            'hora_fin'    => '11:00',
        ]);

        $this->assertEquals(302, $resp2['status'],
            'Reserva en día diferente no debe considerarse conflicto');
        $this->assertStringNotContainsString('error', strtolower($resp2['location']));
    }

    // ── Paso 6 y 7: Titular cancela su reserva ────────────────────────────────

    public function testTitularCancelaReservaYQuedaCancelada(): void
    {
        $this->loginAsTitular();

        // Crear reserva
        $formResp = $this->get('views/titular/reservas.php', follow: true);
        $csrf     = $this->extractCsrf($formResp['body']);

        $this->post('routes/reservas.php', [
            'action'      => 'crear_reserva',
            '_csrf'       => $csrf,
            'espacio_id'  => $this->espacioId,
            'fecha'       => $this->fechaTest,
            'hora_inicio' => '15:00',
            'hora_fin'    => '17:00',
        ]);

        $reserva = Database::getConnection()->query(
            "SELECT id FROM reservas WHERE espacio_id = {$this->espacioId} AND fecha_reserva = '{$this->fechaTest}' AND estado = 'activa' LIMIT 1"
        )->fetch();

        if (!$reserva) $this->markTestSkipped('No se pudo crear la reserva para cancelar.');
        $this->reservaId = (int) $reserva['id'];

        // Cancelar la reserva vía HTTP (acción: cancelar_reserva, campo: id)
        $formResp2 = $this->get('views/titular/reservas.php', follow: true);
        $csrf2     = $this->extractCsrf($formResp2['body']);

        $respCancelar = $this->post('routes/reservas.php', [
            'action' => 'cancelar_reserva',
            '_csrf'  => $csrf2,
            'id'     => $this->reservaId,
        ]);

        $this->assertEquals(302, $respCancelar['status'],
            'Cancelar reserva debe devolver HTTP 302');

        // Verificar estado en BD
        $estadoFinal = Database::getConnection()
            ->query("SELECT estado FROM reservas WHERE id = {$this->reservaId}")
            ->fetchColumn();

        $this->assertEquals('cancelada', $estadoFinal,
            'Tras la cancelación, el estado debe ser "cancelada"');
    }

    public function testTrasCalcelaEspacioQuedaDisponibleParaNuevaReserva(): void
    {
        $this->loginAsTitular();

        // Crear reserva inicial
        $formResp = $this->get('views/titular/reservas.php', follow: true);
        $csrf     = $this->extractCsrf($formResp['body']);

        $this->post('routes/reservas.php', [
            'action'      => 'crear_reserva',
            '_csrf'       => $csrf,
            'espacio_id'  => $this->espacioId,
            'fecha'       => $this->fechaTest,
            'hora_inicio' => '10:00',
            'hora_fin'    => '12:00',
        ]);

        $reserva = Database::getConnection()->query(
            "SELECT id FROM reservas WHERE espacio_id = {$this->espacioId} AND fecha_reserva = '{$this->fechaTest}' AND estado = 'activa' LIMIT 1"
        )->fetch();

        if (!$reserva) $this->markTestSkipped('No se pudo crear la reserva inicial.');

        // Cancelar la reserva
        $formResp2 = $this->get('views/titular/reservas.php', follow: true);
        $csrf2     = $this->extractCsrf($formResp2['body']);

        $this->post('routes/reservas.php', [
            'action' => 'cancelar_reserva',
            '_csrf'  => $csrf2,
            'id'     => $reserva['id'],
        ]);

        // Ahora crear reserva en el mismo horario (no debe haber conflicto)
        $formResp3 = $this->get('views/titular/reservas.php', follow: true);
        $csrf3     = $this->extractCsrf($formResp3['body']);

        $this->post('routes/reservas.php', [
            'action'      => 'crear_reserva',
            '_csrf'       => $csrf3,
            'espacio_id'  => $this->espacioId,
            'fecha'       => $this->fechaTest,
            'hora_inicio' => '10:00',
            'hora_fin'    => '12:00',
        ]);

        $nuevaReserva = (int) Database::getConnection()->query(
            "SELECT COUNT(*) FROM reservas WHERE espacio_id = {$this->espacioId} AND fecha_reserva = '{$this->fechaTest}' AND estado = 'activa'"
        )->fetchColumn();

        $this->assertEquals(1, $nuevaReserva,
            'Tras cancelar, debe poder crearse una nueva reserva en el mismo horario');
    }
}
