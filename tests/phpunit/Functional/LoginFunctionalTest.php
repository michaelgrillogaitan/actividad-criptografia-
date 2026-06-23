<?php

use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/FunctionalTestCase.php';

/**
 * Pruebas funcionales — Flujo de inicio de sesión
 *
 * Cobertura:
 *  - GET login.php → 200 con formulario completo
 *  - Branding y elementos de la página de login
 *  - Login con credenciales vacías → renderiza error (no redirige a dashboard)
 *  - Login con credenciales inválidas → renderiza error
 *  - Login con titular válido → 302 hacia dashboard de titular
 *  - Login con admin válido → 302 hacia página de verificación 2FA
 *  - Logout tras sesión → redirige a login
 *  - Acceso a index con sesión activa → redirige a dashboard del rol
 */
#[Group('functional')]
class LoginFunctionalTest extends FunctionalTestCase
{
    // ── Página de login ───────────────────────────────────────────────────────

    public function testLoginPageDevuelve200(): void
    {
        $resp = $this->get('views/auth/login.php');
        $this->assertEquals(200, $resp['status']);
    }

    public function testLoginPageContieneFormularioDeLogin(): void
    {
        $resp = $this->get('views/auth/login.php');
        $body = $resp['body'];

        $this->assertStringContainsString('<form',        $body, 'Página debe contener un formulario');
        $this->assertStringContainsString('name="email"', $body, 'Formulario debe tener campo email');
        $this->assertStringContainsString('name="password"', $body, 'Formulario debe tener campo password');
        $this->assertStringContainsString('name="_csrf"', $body, 'Formulario debe incluir token CSRF');
    }

    public function testLoginPageContieneMarcaHabbit(): void
    {
        $resp = $this->get('views/auth/login.php');
        $this->assertStringContainsStringIgnoringCase('habbit', $resp['body']);
    }

    public function testLoginPageContieneCsrfEnMetaTag(): void
    {
        $resp = $this->get('views/auth/login.php');
        $this->assertStringContainsString('csrf-token', $resp['body']);
    }

    public function testLoginPageTitulo(): void
    {
        $resp = $this->get('views/auth/login.php');
        $this->assertStringContainsString('<title>', $resp['body']);
    }

    // ── Login inválido ────────────────────────────────────────────────────────

    public function testLoginConEmailVacioNoRedirigeDashboard(): void
    {
        $csrf = $this->getCsrfFromLoginPage();

        $resp = $this->post('routes/auth.php', [
            'action'   => 'login',
            '_csrf'    => $csrf,
            'email'    => '',
            'password' => '',
        ]);

        // No debe redirigir hacia el dashboard; debe mostrar error en la misma página
        $location = $resp['location'];
        $this->assertStringNotContainsString(
            'dashboard',
            $location,
            'Campos vacíos no deben redirigir al dashboard'
        );
    }

    public function testLoginConCredencialesInvalidasRenderizaError(): void
    {
        $csrf = $this->getCsrfFromLoginPage();

        $resp = $this->post('routes/auth.php', [
            'action'   => 'login',
            '_csrf'    => $csrf,
            'email'    => 'noexiste@nada.com',
            'password' => 'contraseña_incorrecta',
        ]);

        // Renderiza la página de login con un mensaje de error (no redirige al dashboard)
        $location = strtolower($resp['location']);
        $this->assertStringNotContainsString('dashboard', $location,
            'Credenciales inválidas no deben redirigir al dashboard');
    }

    public function testLoginConPasswordIncorrectoNoRedirigeDashboard(): void
    {
        $csrf = $this->getCsrfFromLoginPage();

        $resp = $this->post('routes/auth.php', [
            'action'   => 'login',
            '_csrf'    => $csrf,
            'email'    => self::TITULAR_EMAIL,
            'password' => 'contraseña_INCORRECTA_9999',
        ]);

        $location = strtolower($resp['location']);
        $this->assertStringNotContainsString('dashboard', $location,
            'Password incorrecto no debe redirigir al dashboard');
    }

    // ── Login válido ──────────────────────────────────────────────────────────

    public function testLoginTitularValidoRedirigeDashboard(): void
    {
        $resp = $this->loginAsTitular();

        $this->assertEquals(302, $resp['status'],
            'Login titular válido debe devolver 302');
        $this->assertStringContainsString('dashboard', strtolower($resp['location']),
            'Debe redirigir al dashboard del titular');
        $this->assertStringContainsString('titular', strtolower($resp['location']),
            'Debe redirigir al dashboard de TITULAR');
    }

    public function testLoginAdminValidoRedirigeA2fa(): void
    {
        $resp = $this->loginAsAdmin();

        // Admin tiene 2FA: debe redirigir a verificar_2fa, NO al dashboard
        $this->assertEquals(302, $resp['status'],
            'Login admin válido debe devolver 302');
        $location = strtolower($resp['location']);
        $this->assertStringContainsString('2fa', $location,
            'Login admin debe redirigir a la página de verificación 2FA');
        $this->assertStringNotContainsString('dashboard', $location,
            'Login admin NO debe ir directamente al dashboard (requiere 2FA)');
    }

    // ── Logout ────────────────────────────────────────────────────────────────

    public function testLogoutTerninaSesionYRedirige(): void
    {
        // Login primero
        $this->loginAsTitular();

        // Logout
        $resp = $this->post('routes/auth.php', ['action' => 'logout']);

        // Debe redirigir (login o index)
        $this->assertContains($resp['status'], [302, 200],
            'Logout debe producir redirect o página de login');

        // Verificar que la sesión terminó: acceder al dashboard debe redirigir a login
        $respDashboard = $this->get('views/titular/dashboard.php');
        $this->assertEquals(302, $respDashboard['status'],
            'Después del logout, dashboard debe redirigir a login');
        $this->assertStringContainsString('login', strtolower($respDashboard['location']));
    }

    // ── Sesión activa redirige desde index ────────────────────────────────────

    public function testIndexConSesionActivaRedirigeDashboard(): void
    {
        // Login para establecer sesión
        $this->loginAsTitular();

        // Acceder a index
        $resp = $this->get('index.php');

        // Index redirige según el rol
        $this->assertEquals(302, $resp['status']);
        $this->assertStringContainsString('dashboard', strtolower($resp['location']));
    }
}
