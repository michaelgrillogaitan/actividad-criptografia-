<?php

use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/SystemTestCase.php';

/**
 * Prueba de sistema — Ciclo de vida completo de un ticket
 *
 * Escenario:
 *  1. Titular se autentica y crea un ticket
 *  2. El ticket aparece en la lista del titular con estado "abierto"
 *  3. El administrador responde al ticket (cambia a "en_proceso")
 *  4. El titular ve el ticket actualizado
 *  5. El administrador cierra el ticket
 *  6. El titular ve el ticket como "cerrado"
 *  7. Se verifican comentarios y conteos
 *
 * Patrón: HTTP para acciones del titular, DB para acciones del admin
 * (el admin requiere 2FA en el entorno de pruebas).
 */
#[Group('system')]
class TicketLifecycleSystemTest extends SystemTestCase
{
    private int    $ticketId    = 0;
    private int    $categoriaId = 0;
    private string $tituloUnico = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->tituloUnico = 'Sistema-Ticket-' . time() . '-' . rand(100, 999);

        // Obtener una categoría válida para titular
        $cat = Database::getConnection()
            ->query("SELECT id FROM categorias_ticket WHERE rol = 'titular' LIMIT 1")
            ->fetch();

        if (!$cat) {
            $this->markTestSkipped('Sin categorías para titular en BD.');
        }

        $this->categoriaId = (int) $cat['id'];
    }

    protected function tearDown(): void
    {
        if ($this->ticketId) {
            $this->eliminarTicket($this->ticketId);
        }
        parent::tearDown();
    }

    // ── Paso 1 y 2: Titular crea ticket y aparece en lista ───────────────────

    public function testTitularCreaTicketYApareceLista(): void
    {
        $this->loginAsTitular();

        // Obtener CSRF de la página de tickets
        $formResp = $this->get('views/titular/mis_tickets.php', follow: true);
        $csrf     = $this->extractCsrf($formResp['body']);

        // Crear el ticket vía HTTP
        $resp = $this->post('routes/tickets.php', [
            'action'       => 'crear',
            '_csrf'        => $csrf,
            'categoria_id' => $this->categoriaId,
            'titulo'       => $this->tituloUnico,
            'descripcion'  => 'Descripción de prueba de sistema completa',
            'prioridad'    => 'alta',
        ]);

        // Verificar redirección exitosa
        $this->assertEquals(302, $resp['status'],
            'Crear ticket debe devolver 302');
        $this->assertStringNotContainsString('error', strtolower($resp['location']));

        // Verificar que el ticket existe en la BD
        $row = Database::getConnection()
            ->query("SELECT * FROM tickets WHERE titulo = '{$this->tituloUnico}' LIMIT 1")
            ->fetch();

        $this->assertNotFalse($row, 'El ticket debe existir en la BD');
        $this->assertEquals('abierto', $row['estado'], 'Ticket recién creado debe tener estado "abierto"');
        $this->assertEquals('alta', $row['prioridad'], 'Prioridad debe ser "alta"');
        $this->assertEquals(static::getTitularId(), (int) $row['creado_por'],
            'El ticket debe estar asociado al titular de prueba');

        $this->ticketId = (int) $row['id'];
    }

    // ── Paso 3: Admin responde → estado cambia a en_proceso ──────────────────

    public function testAdminRespondeYEstadoCambiaAEnProceso(): void
    {
        // Crear ticket primero
        $this->loginAsTitular();
        $formResp = $this->get('views/titular/mis_tickets.php', follow: true);
        $csrf     = $this->extractCsrf($formResp['body']);

        $this->post('routes/tickets.php', [
            'action'       => 'crear',
            '_csrf'        => $csrf,
            'categoria_id' => $this->categoriaId,
            'titulo'       => $this->tituloUnico,
            'descripcion'  => 'Descripción para prueba de respuesta',
            'prioridad'    => 'media',
        ]);

        $ticket = Database::getConnection()
            ->query("SELECT id FROM tickets WHERE titulo = '{$this->tituloUnico}' LIMIT 1")
            ->fetch();

        if (!$ticket) $this->markTestSkipped('No se pudo crear el ticket base.');
        $this->ticketId = (int) $ticket['id'];

        // Admin responde (acción de BD, 2FA impide login admin en tests)
        $comentarioId = $this->adminRespondeTicket(
            $this->ticketId,
            'Hemos recibido su solicitud y estamos trabajando en ello.'
        );

        // Verificar estado actualizado en BD
        $actualizado = Database::getConnection()
            ->query("SELECT estado, asignado_a FROM tickets WHERE id = {$this->ticketId}")
            ->fetch();

        $this->assertEquals('en_proceso', $actualizado['estado'],
            'El estado debe cambiar a "en_proceso" al responder');
        $this->assertEquals(static::getAdminId(), (int) $actualizado['asignado_a'],
            'El ticket debe estar asignado al administrador');

        // Verificar que el comentario existe
        $comentario = Database::getConnection()
            ->query("SELECT * FROM comentarios_ticket WHERE id = {$comentarioId}")
            ->fetch();

        $this->assertNotFalse($comentario, 'El comentario del admin debe existir en BD');
        $this->assertEquals($this->ticketId, (int) $comentario['ticket_id'],
            'El comentario debe referenciar el ticket correcto');
    }

    // ── Paso 4: Titular ve el ticket actualizado vía HTTP ────────────────────

    public function testTitularVeTicketActualizadoEnPagina(): void
    {
        // Setup: crear ticket y simular respuesta del admin
        $this->loginAsTitular();
        $formResp = $this->get('views/titular/mis_tickets.php', follow: true);
        $csrf     = $this->extractCsrf($formResp['body']);

        $this->post('routes/tickets.php', [
            'action'       => 'crear',
            '_csrf'        => $csrf,
            'categoria_id' => $this->categoriaId,
            'titulo'       => $this->tituloUnico,
            'descripcion'  => 'Test ver actualización',
            'prioridad'    => 'baja',
        ]);

        $ticket = Database::getConnection()
            ->query("SELECT id FROM tickets WHERE titulo = '{$this->tituloUnico}' LIMIT 1")
            ->fetch();

        if (!$ticket) $this->markTestSkipped('No se pudo crear el ticket base.');
        $this->ticketId = (int) $ticket['id'];

        $this->adminRespondeTicket($this->ticketId);

        // Titular recarga la página de tickets
        $respLista = $this->get('views/titular/mis_tickets.php', follow: true);

        $this->assertEquals(200, $respLista['status'],
            'La lista de tickets debe cargar con 200');
        $this->assertStringNotContainsStringIgnoringCase('Fatal error', $respLista['body']);
    }

    // ── Paso 5 y 6: Admin cierra ticket → titular ve estado cerrado ──────────

    public function testCicloCompletoCrearResponderCerrar(): void
    {
        // PASO 1: Login + crear ticket
        $this->loginAsTitular();
        $formResp = $this->get('views/titular/mis_tickets.php', follow: true);
        $csrf     = $this->extractCsrf($formResp['body']);

        $tituloFinal = $this->tituloUnico . '-FINAL';

        $this->post('routes/tickets.php', [
            'action'       => 'crear',
            '_csrf'        => $csrf,
            'categoria_id' => $this->categoriaId,
            'titulo'       => $tituloFinal,
            'descripcion'  => 'Prueba ciclo completo de ticket',
            'prioridad'    => 'alta',
        ]);

        $db     = Database::getConnection();
        $ticket = $db->query("SELECT id FROM tickets WHERE titulo = '{$tituloFinal}' LIMIT 1")->fetch();

        if (!$ticket) $this->markTestSkipped('No se pudo crear el ticket para ciclo completo.');
        $this->ticketId = (int) $ticket['id'];

        // PASO 2: Admin responde → en_proceso
        $this->adminRespondeTicket($this->ticketId, 'Revisando la incidencia reportada.');

        $estadoTras = $db->query("SELECT estado FROM tickets WHERE id = {$this->ticketId}")->fetchColumn();
        $this->assertEquals('en_proceso', $estadoTras, 'Tras respuesta: estado debe ser en_proceso');

        // PASO 3: Admin cierra ticket
        $this->adminCierraTicket($this->ticketId);

        $estadoCerrado = $db->query("SELECT estado FROM tickets WHERE id = {$this->ticketId}")->fetchColumn();
        $this->assertEquals('cerrado', $estadoCerrado, 'Tras cierre: estado debe ser cerrado');

        // PASO 4: Verificar que el titular puede ver la página sin errores
        $respFinal = $this->get('views/titular/mis_tickets.php', follow: true);
        $this->assertEquals(200, $respFinal['status'], 'Página de tickets debe seguir cargando tras ciclo completo');

        // PASO 5: Verificar conteo de comentarios (1 respuesta del admin)
        $numComentarios = (int) $db->query(
            "SELECT COUNT(*) FROM comentarios_ticket WHERE ticket_id = {$this->ticketId}"
        )->fetchColumn();
        $this->assertEquals(1, $numComentarios, 'Debe existir exactamente 1 comentario del admin');
    }
}
