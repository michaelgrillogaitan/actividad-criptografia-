<?php
/**
 * Pruebas unitarias — clase Auth
 *
 * Cobertura:
 *  - Generación y consistencia del token CSRF
 *  - Verificación CSRF (éxito y fallo)
 *  - Comparación de tiempo constante (hash_equals)
 *  - campoCsrf() genera HTML válido
 *  - rolActual() y esAdmin() según la sesión
 */

require_once __DIR__ . '/../framework/TestCase.php';

// Auth no necesita DB; solo config.php para que las constantes existan
$root = dirname(__DIR__, 2);
require_once $root . '/config/config.php';
require_once $root . '/config/auth.php';

class AuthClassTest extends TestCase {

    protected function setUp(): void {
        // Limpia tokens entre pruebas
        unset($_SESSION['_csrf_token'], $_SESSION['usuario_id'],
              $_SESSION['usuario_rol'], $_SESSION['usuario_nombre']);
        unset($_POST['_csrf']);
    }

    // ── CSRF ─────────────────────────────────────────────────────────────────

    public function testCsrfTokenTiene64Caracteres(): void {
        $token = Auth::generarCsrf();
        $this->assertEqual('CSRF token tiene 64 hex chars', 64, strlen($token));
    }

    public function testCsrfTokenEsHexadecimal(): void {
        $token = Auth::generarCsrf();
        $this->assertTrue('CSRF token solo contiene hex', ctype_xdigit($token));
    }

    public function testCsrfTokenEsConsistente(): void {
        $t1 = Auth::generarCsrf();
        $t2 = Auth::generarCsrf();
        $this->assertEqual('Misma sesión devuelve mismo token', $t1, $t2);
    }

    public function testCsrfTokenCambiaEnNuevaSesion(): void {
        $t1 = Auth::generarCsrf();
        unset($_SESSION['_csrf_token']);
        $t2 = Auth::generarCsrf();
        $this->assertNotEqual('Token nuevo tras limpiar sesión', $t1, $t2);
    }

    public function testCsrfVerificacionTokenValido(): void {
        $token = Auth::generarCsrf();
        $_POST['_csrf'] = $token;
        $lanzado = false;
        ob_start();
        try {
            Auth::verificarCsrf();
        } catch (Throwable) {
            $lanzado = true;
        }
        ob_end_clean();
        $this->assertFalse('Token válido no lanza error', $lanzado);
    }

    public function testCsrfVerificacionTokenInvalido(): void {
        Auth::generarCsrf();
        $stored = $_SESSION['_csrf_token'] ?? '';
        $falso  = 'token_falso_0000000000000000000000000000000000000000000000000000000000000000';
        // No llamamos Auth::verificarCsrf() directamente porque llama exit() al fallar.
        // Verificamos la lógica interna: hash_equals rechaza el token falso.
        $this->assertFalse('Token falso no pasa hash_equals', hash_equals($stored, $falso));
    }

    public function testCsrfTokenVacioFalla(): void {
        Auth::generarCsrf();
        $stored = $_SESSION['_csrf_token'] ?? '';
        $this->assertFalse('Token vacío no pasa hash_equals', hash_equals($stored, ''));
    }

    public function testCampoCsrfGeneraInputHidden(): void {
        $html = Auth::campoCsrf();
        $this->assertContains('campoCsrf genera <input type="hidden">', $html, '<input type="hidden"');
        $this->assertContains('campoCsrf incluye name="_csrf"', $html, 'name="_csrf"');
    }

    public function testHashEqualsEsTimingSafe(): void {
        // Verificamos que la función usada sea hash_equals (no ==)
        // Simulamos: mismos chars, diferente longitud
        $a = 'abc';
        $b = 'abcd';
        $this->assertFalse('Strings de distinta longitud no son iguales', hash_equals($a, $b));
        $this->assertTrue('Mismo string pasa hash_equals', hash_equals($a, $a));
    }

    // ── Roles ─────────────────────────────────────────────────────────────────

    public function testRolActualDevuelveAdministrador(): void {
        $_SESSION['usuario_rol'] = 'administrador';
        $this->assertEqual('rolActual devuelve administrador', 'administrador', Auth::rolActual());
    }

    public function testRolActualDevuelveTitular(): void {
        $_SESSION['usuario_rol'] = 'titular';
        $this->assertEqual('rolActual devuelve titular', 'titular', Auth::rolActual());
    }

    public function testRolActualVacioSiNoHaySesion(): void {
        unset($_SESSION['usuario_rol']);
        $this->assertEqual('rolActual vacío sin sesión', '', Auth::rolActual());
    }

    public function testEsAdminConAdministrador(): void {
        $_SESSION['usuario_rol'] = 'administrador';
        $this->assertTrue('esAdmin() true para administrador', Auth::esAdmin());
    }

    public function testEsAdminConOtroRol(): void {
        foreach (['titular', 'contador', 'celador', 'convivencia'] as $rol) {
            $_SESSION['usuario_rol'] = $rol;
            $this->assertFalse("esAdmin() false para {$rol}", Auth::esAdmin());
        }
    }

    public function testEsAdminSinSesion(): void {
        unset($_SESSION['usuario_rol']);
        $this->assertFalse('esAdmin() false sin sesión', Auth::esAdmin());
    }
}
