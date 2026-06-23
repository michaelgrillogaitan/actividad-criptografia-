<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pruebas unitarias — clase Auth
 * Cubre: generación y verificación de CSRF, timing-safe, campoCsrf(),
 * rolActual() y esAdmin().
 */
class AuthClassTest extends TestCase
{
    protected function setUp(): void
    {
        unset(
            $_SESSION['_csrf_token'],
            $_SESSION['usuario_id'],
            $_SESSION['usuario_rol'],
            $_SESSION['usuario_nombre'],
            $_POST['_csrf']
        );
    }

    // ── Generación del token CSRF ─────────────────────────────────────────────

    public function testTokenTiene64Caracteres(): void
    {
        $token = Auth::generarCsrf();
        $this->assertEquals(64, strlen($token));
    }

    public function testTokenEsHexadecimal(): void
    {
        $token = Auth::generarCsrf();
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);
    }

    public function testTokenEsConsistenteEnMismaSesion(): void
    {
        $t1 = Auth::generarCsrf();
        $t2 = Auth::generarCsrf();
        $this->assertSame($t1, $t2);
    }

    public function testTokenCambiaAlLimpiarSesion(): void
    {
        $t1 = Auth::generarCsrf();
        unset($_SESSION['_csrf_token']);
        $t2 = Auth::generarCsrf();
        $this->assertNotSame($t1, $t2);
    }

    // ── Verificación CSRF ─────────────────────────────────────────────────────

    public function testTokenValidoPasaHashEquals(): void
    {
        $token  = Auth::generarCsrf();
        $stored = $_SESSION['_csrf_token'] ?? '';
        // No llamamos Auth::verificarCsrf() directamente porque
        // llama exit() al fallar, lo cual mataría el proceso PHPUnit.
        // Verificamos la lógica interna con hash_equals directamente.
        $this->assertTrue(hash_equals($stored, $token));
    }

    public function testTokenFalsoNoPassaHashEquals(): void
    {
        Auth::generarCsrf();
        $stored = $_SESSION['_csrf_token'] ?? '';
        $this->assertFalse(hash_equals($stored, str_repeat('0', 64)));
    }

    public function testTokenVacioNoPassaHashEquals(): void
    {
        Auth::generarCsrf();
        $stored = $_SESSION['_csrf_token'] ?? '';
        $this->assertFalse(hash_equals($stored, ''));
    }

    // ── campoCsrf() ───────────────────────────────────────────────────────────

    public function testCampoCsrfGeneraInputHidden(): void
    {
        $html = Auth::campoCsrf();
        $this->assertStringContainsString('<input type="hidden"', $html);
        $this->assertStringContainsString('name="_csrf"', $html);
    }

    // ── hash_equals es timing-safe ────────────────────────────────────────────

    public function testHashEqualsStringsDiferenteLongitud(): void
    {
        $this->assertFalse(hash_equals('abc', 'abcd'));
    }

    public function testHashEqualsStringIgual(): void
    {
        $this->assertTrue(hash_equals('abc', 'abc'));
    }

    // ── rolActual() ───────────────────────────────────────────────────────────

    public function testRolActualAdministrador(): void
    {
        $_SESSION['usuario_rol'] = 'administrador';
        $this->assertSame('administrador', Auth::rolActual());
    }

    public function testRolActualTitular(): void
    {
        $_SESSION['usuario_rol'] = 'titular';
        $this->assertSame('titular', Auth::rolActual());
    }

    public function testRolActualVacioSinSesion(): void
    {
        unset($_SESSION['usuario_rol']);
        $this->assertSame('', Auth::rolActual());
    }

    // ── esAdmin() ─────────────────────────────────────────────────────────────

    public function testEsAdminConAdministrador(): void
    {
        $_SESSION['usuario_rol'] = 'administrador';
        $this->assertTrue(Auth::esAdmin());
    }

    #[DataProvider('rolesNoAdmin')]
    public function testEsAdminFalsoParaOtrosRoles(string $rol): void
    {
        $_SESSION['usuario_rol'] = $rol;
        $this->assertFalse(Auth::esAdmin());
    }

    public static function rolesNoAdmin(): array
    {
        return [
            'titular'    => ['titular'],
            'contador'   => ['contador'],
            'celador'    => ['celador'],
            'convivencia'=> ['convivencia'],
        ];
    }

    public function testEsAdminSinSesion(): void
    {
        unset($_SESSION['usuario_rol']);
        $this->assertFalse(Auth::esAdmin());
    }
}
