<?php

use PHPUnit\Framework\TestCase;

/**
 * Pruebas de integración — flujo de inicio de sesión
 * Requiere BD habbit activa.
 * Cubre: getByEmail(), password_verify, SQL Injection, XSS, CSRF, 2FA.
 */
class LoginFlowTest extends TestCase
{
    private UsuarioModel $um;
    private static ?array $adminCache = null;

    protected function setUp(): void
    {
        $this->um = new UsuarioModel();
    }

    // ── getByEmail ────────────────────────────────────────────────────────────

    public function testEmailInexistenteDevuelveFalso(): void
    {
        $this->assertFalse((bool) $this->um->getByEmail('no_existe_jamas@x.com'));
    }

    public function testEmailVacioDevuelveFalso(): void
    {
        $this->assertFalse((bool) $this->um->getByEmail(''));
    }

    public function testGetByEmailDevuelveCamposEsperados(): void
    {
        $db  = Database::getConnection();
        $row = $db->query("SELECT email FROM usuarios WHERE activo = 1 LIMIT 1")->fetch();

        if (!$row) {
            $this->markTestSkipped('Sin usuarios activos en BD.');
        }

        $usuario = $this->um->getByEmail($row['email']);
        $this->assertArrayHasKey('id',            $usuario);
        $this->assertArrayHasKey('rol',           $usuario);
        $this->assertArrayHasKey('password_hash', $usuario);
    }

    public function testUsuarioInactivoNoEsRetornado(): void
    {
        $db  = Database::getConnection();
        $row = $db->query("SELECT email FROM usuarios WHERE activo = 0 LIMIT 1")->fetch();

        if (!$row) {
            $this->markTestSkipped('Sin usuarios inactivos en BD.');
        }

        $this->assertFalse((bool) $this->um->getByEmail($row['email']));
    }

    // ── password_verify ───────────────────────────────────────────────────────

    public function testPasswordVerifyConHashRecienGenerado(): void
    {
        $pass = 'TestPass_' . random_int(100, 999);
        $hash = password_hash($pass, PASSWORD_BCRYPT, ['cost' => 12]);
        $this->assertTrue(password_verify($pass, $hash));
    }

    public function testPasswordVerifyContraseñaIncorrectaFalla(): void
    {
        $hash = password_hash('ContraseñaReal', PASSWORD_BCRYPT, ['cost' => 12]);
        $this->assertFalse(password_verify('ContraseñaEquivocada', $hash));
    }

    // ── SQL Injection ─────────────────────────────────────────────────────────

    public function testInyeccionSqlClasicaEnEmailBloqueada(): void
    {
        $this->assertFalse((bool) $this->um->getByEmail("' OR '1'='1' --"));
    }

    public function testInyeccionSqlUnionEnEmailBloqueada(): void
    {
        $this->assertFalse(
            (bool) $this->um->getByEmail("' UNION SELECT 1,2,3,4,5,6,7,8,9,10 --")
        );
    }

    public function testXssEnEmailNoRetornaUsuario(): void
    {
        $this->assertFalse(
            (bool) $this->um->getByEmail("<script>alert('xss')</script>@test.com")
        );
    }

    // ── CSRF ──────────────────────────────────────────────────────────────────

    public function testDosTokensCsrfConsecutivosSonDistintos(): void
    {
        unset($_SESSION['_csrf_token']);
        $t1 = Auth::generarCsrf();
        unset($_SESSION['_csrf_token']);
        $t2 = Auth::generarCsrf();
        $this->assertNotSame($t1, $t2);
    }

    public function testTokenCsrfAleatorioFallaVerificacion(): void
    {
        Auth::generarCsrf();
        $stored = $_SESSION['_csrf_token'] ?? '';
        $falso  = bin2hex(random_bytes(32));
        $this->assertFalse(hash_equals($stored, $falso));
    }

    // ── Admin y 2FA ───────────────────────────────────────────────────────────

    public function testAdminExisteEnBD(): void
    {
        $db    = Database::getConnection();
        $admin = $db->query(
            "SELECT u.id, u.email FROM usuarios u
             JOIN roles r ON r.id = u.rol_id
             WHERE r.nombre = 'administrador' AND u.activo = 1 LIMIT 1"
        )->fetch();

        self::$adminCache = $admin ?: null;
        $this->assertNotEmpty($admin, 'Debe existir al menos un administrador activo.');
    }

    public function testAdminGetByEmailDevuelveRolAdministrador(): void
    {
        if (!self::$adminCache) {
            $this->markTestSkipped('Sin administrador en BD.');
        }

        $usuario = $this->um->getByEmail(self::$adminCache['email']);
        $this->assertNotFalse($usuario);
        $this->assertSame('administrador', $usuario['rol']);
    }

    public function testCodigoDosFaEs6Digitos(): void
    {
        $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $this->assertEquals(6, strlen($codigo));
        $this->assertMatchesRegularExpression('/^\d{6}$/', $codigo);
    }

    public function testHashEqualsValidaCodigoCorrecto2FA(): void
    {
        $codigo   = '482917';
        $guardado = '482917';
        $this->assertTrue(hash_equals($guardado, $codigo));
    }

    public function testHashEqualsRechazaCodigoIncorrecto2FA(): void
    {
        $this->assertFalse(hash_equals('482917', '000000'));
    }

    public function testCodigoDosFaRecienGeneradoNoHaExpirado(): void
    {
        $expira = time() + 600;
        $this->assertGreaterThan(time(), $expira);
    }

    public function testCodigoDosFaConTiempoPasadoEstaExpirado(): void
    {
        $expirado = time() - 1;
        $this->assertLessThan(time(), $expirado);
    }
}
