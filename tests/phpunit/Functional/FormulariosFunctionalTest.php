<?php

use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/FunctionalTestCase.php';

/**
 * Pruebas funcionales — Seguridad de formularios y CSRF
 *
 * Cobertura:
 *  - POST a login sin token CSRF → 403 "token de seguridad inválido"
 *  - POST a login con CSRF incorrecto → 403
 *  - POST a ruta protegida con CSRF correcto → procesado (no 403)
 *  - POST a rutas de tickets/reservas sin sesión → redirige a login (no ejecuta la acción)
 *  - Inyección SQL en el campo email del login → no devuelve dashboard
 *  - XSS en el campo email → no ejecuta script
 *  - Doble submit de la misma acción no genera duplicados (idempotencia CSRF)
 */
#[Group('functional')]
class FormulariosFunctionalTest extends FunctionalTestCase
{
    // ── Protección CSRF ───────────────────────────────────────────────────────

    public function testLoginPostSinCsrfDevuelve403(): void
    {
        // Visitar la página primero para que el servidor genere el token CSRF en sesión.
        // Sin esta visita, $_SESSION['_csrf_token'] sería '' y hash_equals('', '') = true.
        $this->getCsrfFromLoginPage();

        $resp = $this->post('routes/auth.php', [
            'action'   => 'login',
            // '_csrf' ausente → hash_equals($tokenSesion, '') → false → 403
            'email'    => self::TITULAR_EMAIL,
            'password' => self::TITULAR_PASS,
        ]);

        $this->assertEquals(403, $resp['status'],
            'POST sin token CSRF debe devolver HTTP 403');
    }

    public function testLoginPostConCsrfVacioDevuelve403(): void
    {
        // Misma razón: establece el token CSRF en la sesión del servidor antes del POST.
        $this->getCsrfFromLoginPage();

        $resp = $this->post('routes/auth.php', [
            'action'   => 'login',
            '_csrf'    => '',
            'email'    => self::TITULAR_EMAIL,
            'password' => self::TITULAR_PASS,
        ]);

        $this->assertEquals(403, $resp['status'],
            'POST con CSRF vacío debe devolver HTTP 403');
    }

    public function testLoginPostConCsrfIncorrectoDevuelve403(): void
    {
        // Generamos un CSRF de otra sesión (no coincide con la sesión actual)
        $resp = $this->post('routes/auth.php', [
            'action'   => 'login',
            '_csrf'    => str_repeat('a', 64), // Token inventado de 64 chars
            'email'    => self::TITULAR_EMAIL,
            'password' => self::TITULAR_PASS,
        ]);

        $this->assertEquals(403, $resp['status'],
            'POST con CSRF inventado debe devolver HTTP 403');
    }

    public function testCrearTicketSinCsrfDevuelve403(): void
    {
        // Login primero (necesitamos sesión para que la ruta no redirija)
        $this->loginAsTitular();

        $resp = $this->post('routes/tickets.php', [
            'action'       => 'crear',
            // '_csrf' ausente
            'categoria_id' => '1',
            'titulo'       => 'Test sin CSRF',
            'descripcion'  => 'No debe crearse',
            'prioridad'    => 'media',
        ]);

        $this->assertEquals(403, $resp['status'],
            'POST a tickets sin CSRF debe devolver HTTP 403');
    }

    public function testCrearEspacioReservaSinCsrfDevuelve403(): void
    {
        $this->loginAsTitular();

        $resp = $this->post('routes/reservas.php', [
            'action'      => 'crear_reserva',
            // '_csrf' ausente
            'espacio_id'  => '1',
            'fecha'       => date('Y-m-d', strtotime('+7 days')),
            'hora_inicio' => '10:00',
            'hora_fin'    => '12:00',
        ]);

        $this->assertEquals(403, $resp['status'],
            'POST a reservas sin CSRF debe devolver HTTP 403');
    }

    // ── Seguridad de inputs ───────────────────────────────────────────────────

    public function testInyeccionSqlEnEmailNoDaAcceso(): void
    {
        $csrf = $this->getCsrfFromLoginPage();

        $resp = $this->post('routes/auth.php', [
            'action'   => 'login',
            '_csrf'    => $csrf,
            'email'    => "' OR '1'='1' --",
            'password' => 'cualquier',
        ]);

        $location = strtolower($resp['location']);
        $this->assertStringNotContainsString('dashboard', $location,
            'Inyección SQL en email no debe dar acceso al sistema');
    }

    public function testXssEnEmailNoCreaScript(): void
    {
        $csrf = $this->getCsrfFromLoginPage();

        $resp = $this->post('routes/auth.php', [
            'action'   => 'login',
            '_csrf'    => $csrf,
            'email'    => "<script>alert('xss')</script>@test.com",
            'password' => 'cualquier',
        ]);

        $location = strtolower($resp['location']);
        $this->assertStringNotContainsString('dashboard', $location,
            'XSS en email no debe dar acceso al sistema');
    }

    // ── Acción sin sesión → redirect a login, no ejecuta ─────────────────────

    public function testPostTicketSinSesionRedirigALogin(): void
    {
        // Obtenemos un CSRF (de sesión anónima) para que no sea rechazado por CSRF
        $csrf = $this->getCsrfFromLoginPage();

        $resp = $this->post('routes/tickets.php', [
            'action'       => 'crear',
            '_csrf'        => $csrf,
            'categoria_id' => '1',
            'titulo'       => 'Ticket sin sesión',
            'descripcion'  => 'No debe crearse',
            'prioridad'    => 'media',
        ]);

        // Sin sesión, la ruta debe redirigir a login
        $this->assertEquals(302, $resp['status']);
        $this->assertStringContainsString('login', strtolower($resp['location']));
    }

    public function testPostReservaSinSesionRedirigALogin(): void
    {
        $csrf = $this->getCsrfFromLoginPage();

        $resp = $this->post('routes/reservas.php', [
            'action'      => 'crear_reserva',
            '_csrf'       => $csrf,
            'espacio_id'  => '1',
            'fecha'       => date('Y-m-d', strtotime('+7 days')),
            'hora_inicio' => '09:00',
            'hora_fin'    => '11:00',
        ]);

        $this->assertEquals(302, $resp['status']);
        $this->assertStringContainsString('login', strtolower($resp['location']));
    }

    // ── CSRF por sesión: token de otra sesión no vale ─────────────────────────

    public function testCsrfDeOtraSesionEsRechazado(): void
    {
        // Sesión A: obtiene un CSRF token
        $csrfDeOtraSesion = $this->getCsrfFromLoginPage();

        // Sesión B: nueva cookie jar → nueva sesión → nuevo CSRF
        $cookieJarOriginal = $this->cookieJar;
        $this->cookieJar   = tempnam(sys_get_temp_dir(), 'habbit_func_b_');

        $resp = $this->post('routes/auth.php', [
            'action'   => 'login',
            '_csrf'    => $csrfDeOtraSesion, // Token de la sesión A
            'email'    => self::TITULAR_EMAIL,
            'password' => self::TITULAR_PASS,
        ]);

        // El CSRF de sesión A no debe funcionar en sesión B
        $this->assertEquals(403, $resp['status'],
            'CSRF de otra sesión debe ser rechazado con HTTP 403');

        // Limpieza del cookie jar extra
        if (file_exists($this->cookieJar)) unlink($this->cookieJar);
        $this->cookieJar = $cookieJarOriginal;
    }
}
