<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/FunctionalTestCase.php';

/**
 * Pruebas funcionales — Protección de rutas (autenticación y autorización)
 *
 * Cobertura:
 *  - Todas las vistas protegidas redirigen a login cuando no hay sesión (HTTP 302)
 *  - La Location del redirect apunta a la página de login
 *  - index.php sin sesión redirige a login
 *  - Rutas de acción (routes/) sin sesión redirigen a login
 *  - Un titular autenticado NO puede acceder al dashboard de administrador (403)
 *  - Un titular autenticado NO puede acceder al dashboard de contador (403)
 */
#[Group('functional')]
class ProteccionRutasFunctionalTest extends FunctionalTestCase
{
    private const LOGIN_URL = 'views/auth/login.php';

    // ── Vistas protegidas sin sesión → 302 a login ───────────────────────────

    #[DataProvider('rutasProtegidasSinSesionProvider')]
    public function testRutaProtegidaSinSesionRedirigALogin(string $ruta, string $descripcion): void
    {
        $resp = $this->get($ruta);

        $this->assertEquals(302, $resp['status'],
            "{$descripcion}: debe devolver 302 sin sesión");
        $this->assertStringContainsString('login', strtolower($resp['location']),
            "{$descripcion}: el redirect debe apuntar a la página de login");
    }

    public static function rutasProtegidasSinSesionProvider(): array
    {
        return [
            'dashboard admin'       => ['views/administrador/dashboard.php',  'Dashboard administrador'],
            'dashboard titular'     => ['views/titular/dashboard.php',        'Dashboard titular'],
            'dashboard contador'    => ['views/contador/dashboard.php',       'Dashboard contador'],
            'dashboard celador'     => ['views/celador/dashboard.php',        'Dashboard celador'],
            'convivencia tickets'   => ['views/convivencia/tickets.php',      'Dashboard convivencia'],
            'titular estado cuenta' => ['views/titular/estado_cuenta.php',    'Estado cuenta titular'],
            'titular mis tickets'   => ['views/titular/mis_tickets.php',      'Mis tickets titular'],
            'titular reservas'      => ['views/titular/reservas.php',         'Reservas titular'],
            'titular noticias'      => ['views/titular/noticias.php',         'Noticias titular'],
            'admin facturas'        => ['views/administrador/facturas.php',   'Facturas administrador'],
            'admin tickets'         => ['views/administrador/tickets.php',    'Tickets administrador'],
            'contador reporte'      => ['views/contador/reporte.php',         'Reporte contador'],
        ];
    }

    // ── index.php sin sesión ──────────────────────────────────────────────────

    public function testIndexSinSesionRedirigALogin(): void
    {
        $resp = $this->get('index.php');

        $this->assertEquals(302, $resp['status'], 'index.php sin sesión debe redirigir');
        $this->assertStringContainsString('login', strtolower($resp['location']));
    }

    // ── Rutas de acción sin sesión ────────────────────────────────────────────

    public function testRutaReservasGetSinSesionRedirigALogin(): void
    {
        $resp = $this->get('routes/reservas.php');

        $this->assertEquals(302, $resp['status'], 'routes/reservas.php sin sesión debe redirigir');
        $this->assertStringContainsString('login', strtolower($resp['location']));
    }

    public function testRutaTicketsListaSinSesionRedirigALogin(): void
    {
        $resp = $this->get('routes/tickets.php?action=lista');

        $this->assertEquals(302, $resp['status'], 'routes/tickets.php sin sesión debe redirigir');
        $this->assertStringContainsString('login', strtolower($resp['location']));
    }

    // ── Autorización por rol: titular no puede acceder a vistas de admin ──────

    public function testTitularNoPuedeAccederDashboardAdmin(): void
    {
        // Login como titular
        $this->loginAsTitular();

        // Intentar acceder al dashboard de administrador
        $resp = $this->get('views/administrador/dashboard.php');

        // Debe devolver 403 (rol incorrecto) o redirigir
        $this->assertContains($resp['status'], [302, 403],
            'Titular no debe acceder al dashboard de administrador');
    }

    public function testTitularNoPuedeAccederDashboardContador(): void
    {
        $this->loginAsTitular();

        $resp = $this->get('views/contador/dashboard.php');

        $this->assertContains($resp['status'], [302, 403],
            'Titular no debe acceder al dashboard de contador');
    }

    public function testTitularNoPuedeAccederDashboardCelador(): void
    {
        $this->loginAsTitular();

        $resp = $this->get('views/celador/dashboard.php');

        $this->assertContains($resp['status'], [302, 403],
            'Titular no debe acceder al dashboard de celador');
    }
}
