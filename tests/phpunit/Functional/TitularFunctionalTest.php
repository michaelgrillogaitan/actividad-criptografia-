<?php

use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/FunctionalTestCase.php';

/**
 * Pruebas funcionales — Flujo completo del rol Titular
 *
 * Cobertura:
 *  - Login exitoso → dashboard 200 con nombre del usuario
 *  - Mis Tickets → carga correctamente (200)
 *  - Noticias → carga correctamente (200)
 *  - Reservas → carga correctamente (200)
 *  - Estado de cuenta → carga correctamente (200)
 *  - Mis Residentes → carga correctamente (200)
 *  - Crear ticket con datos válidos → redirige con mensaje de éxito
 *  - Crear ticket sin título → redirige con mensaje de error / sin crear
 */
#[Group('functional')]
class TitularFunctionalTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Cada test del titular comienza con sesión activa
        $this->loginAsTitular();
    }

    // ── Dashboard ─────────────────────────────────────────────────────────────

    public function testDashboardTitularDevuelve200(): void
    {
        $resp = $this->get('views/titular/dashboard.php', follow: true);

        $this->assertEquals(200, $resp['status'],
            'Dashboard del titular debe cargar con HTTP 200');
    }

    public function testDashboardTitularContieneNombreUsuario(): void
    {
        $resp = $this->get('views/titular/dashboard.php', follow: true);

        // El dashboard debe mostrar el nombre del usuario (Test Funcional)
        $this->assertStringContainsStringIgnoringCase('Test',
            $resp['body'],
            'Dashboard debe mostrar el nombre del usuario autenticado');
    }

    public function testDashboardTitularContieneSidebarConRol(): void
    {
        $resp = $this->get('views/titular/dashboard.php', follow: true);

        // El sidebar / layout debe mostrar el rol o nombre del sistema
        $this->assertStringContainsStringIgnoringCase('habbit', $resp['body'],
            'Dashboard debe contener branding Habbit');
    }

    // ── Mis Tickets ───────────────────────────────────────────────────────────

    public function testMisTicketsDevuelve200(): void
    {
        $resp = $this->get('views/titular/mis_tickets.php', follow: true);

        $this->assertEquals(200, $resp['status'],
            'Mis tickets debe cargar con HTTP 200');
    }

    public function testMisTicketsContieneEstructuraEsperada(): void
    {
        $resp = $this->get('views/titular/mis_tickets.php', follow: true);

        // La página debe tener alguna referencia a "ticket" o "solicitud"
        $this->assertStringContainsStringIgnoringCase('ticket', $resp['body']);
    }

    // ── Noticias ──────────────────────────────────────────────────────────────

    public function testNoticiasDevuelve200(): void
    {
        $resp = $this->get('views/titular/noticias.php', follow: true);

        $this->assertEquals(200, $resp['status'],
            'Noticias debe cargar con HTTP 200');
    }

    // ── Reservas ──────────────────────────────────────────────────────────────

    public function testReservasDevuelve200(): void
    {
        $resp = $this->get('views/titular/reservas.php', follow: true);

        $this->assertEquals(200, $resp['status'],
            'Reservas debe cargar con HTTP 200');
    }

    public function testReservasContieneFormulario(): void
    {
        $resp = $this->get('views/titular/reservas.php', follow: true);

        // Debe tener algún formulario o lista de espacios disponibles
        $this->assertMatchesRegularExpression(
            '/<form|espacio|reserva/i',
            $resp['body'],
            'Página de reservas debe contener formulario o espacios'
        );
    }

    // ── Estado de Cuenta ──────────────────────────────────────────────────────

    public function testEstadoCuentaDevuelve200(): void
    {
        $resp = $this->get('views/titular/estado_cuenta.php', follow: true);

        $this->assertEquals(200, $resp['status'],
            'Estado de cuenta debe cargar con HTTP 200');
    }

    // ── Mis Residentes ────────────────────────────────────────────────────────

    public function testMisResidentesDevuelve200(): void
    {
        $resp = $this->get('views/titular/mis_residentes.php', follow: true);

        $this->assertEquals(200, $resp['status'],
            'Mis residentes debe cargar con HTTP 200');
    }

    // ── Crear ticket (flujo POST) ─────────────────────────────────────────────

    public function testCrearTicketConDatosValidosRedirigeConExito(): void
    {
        // Obtener categorías disponibles para elegir un categoria_id válido
        $db  = Database::getConnection();
        $cat = $db->query("SELECT id FROM categorias_ticket WHERE rol = 'titular' LIMIT 1")->fetch();

        if (!$cat) {
            $this->markTestSkipped('Sin categorías para titular en BD.');
        }

        // Obtener el CSRF de la vista del formulario de crear ticket
        $formResp = $this->get('views/titular/mis_tickets.php', follow: true);
        $csrf     = $this->extractCsrf($formResp['body']);

        $resp = $this->post('routes/tickets.php', [
            'action'       => 'crear',
            '_csrf'        => $csrf,
            'categoria_id' => $cat['id'],
            'titulo'       => 'Ticket funcional PHPUnit ' . time(),
            'descripcion'  => 'Descripción de prueba funcional',
            'prioridad'    => 'media',
        ]);

        // Debe redirigir (302) después de crear
        $this->assertEquals(302, $resp['status'],
            'Crear ticket con datos válidos debe redirigir');

        // La redirección no debe contener "error"
        $this->assertStringNotContainsString('error', strtolower($resp['location']));
    }

    public function testCrearTicketSinTituloNoCreaNiRedirigeDashboard(): void
    {
        $formResp = $this->get('views/titular/mis_tickets.php', follow: true);
        $csrf     = $this->extractCsrf($formResp['body']);

        $resp = $this->post('routes/tickets.php', [
            'action'       => 'crear',
            '_csrf'        => $csrf,
            'categoria_id' => '1',
            'titulo'       => '',  // vacío
            'descripcion'  => '',
            'prioridad'    => 'media',
        ]);

        // No debe redirigir al dashboard principal
        $location = strtolower($resp['location'] ?? '');
        $this->assertStringNotContainsString('administrador', $location,
            'Sin título no debe redirigir al dashboard de administrador');
    }
}
