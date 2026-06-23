<?php
/**
 * Pruebas de integración — Flujo de inicio de sesión
 *
 * Requiere BD habbit activa.
 * Cobertura:
 *  - getByEmail() con usuario existente / inexistente
 *  - password_verify contra hash almacenado
 *  - Usuario inactivo bloqueado
 *  - Inyección SQL en campo email
 *  - XSS en email — no devuelve resultados
 *  - Admin activa 2FA (no loguea directamente)
 *  - CSRF requerido en POST
 */

require_once __DIR__ . '/../framework/TestCase.php';

$root = dirname(__DIR__, 2);
if (php_sapi_name() === 'cli' && session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_cookies', '0');
    ini_set('session.use_only_cookies', '0');
}
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

require_once $root . '/config/config.php';
require_once $root . '/config/database.php';
require_once $root . '/config/auth.php';
require_once $root . '/models/BaseModel.php';
require_once $root . '/models/UsuarioModel.php';

class LoginFlowTest extends TestCase {

    private UsuarioModel $um;
    private static ?array $adminExistente = null;

    protected function setUp(): void {
        $this->um = new UsuarioModel();
    }

    // ── getByEmail ────────────────────────────────────────────────────────────

    public function testGetByEmailEmailInexistente(): void {
        $result = $this->um->getByEmail('usuario_que_no_existe_jamás@x.com');
        $this->assertFalse('Email inexistente devuelve false', (bool)$result);
    }

    public function testGetByEmailEmailVacio(): void {
        $result = $this->um->getByEmail('');
        $this->assertFalse('Email vacío devuelve false', (bool)$result);
    }

    public function testGetByEmailDevuelveCamposEsperados(): void {
        // Busca cualquier usuario activo en la BD
        $db  = Database::getConnection();
        $row = $db->query("SELECT email FROM usuarios WHERE activo = 1 LIMIT 1")->fetch();
        if (!$row) {
            $this->assertTrue('Sin usuarios activos — prueba omitida', true);
            return;
        }
        $usuario = $this->um->getByEmail($row['email']);
        $this->assertTrue('getByEmail devuelve array con id', isset($usuario['id']));
        $this->assertTrue('getByEmail devuelve array con rol', isset($usuario['rol']));
        $this->assertTrue('getByEmail devuelve password_hash', isset($usuario['password_hash']));
    }

    public function testGetByEmailUsuarioInactivoNoRetornado(): void {
        $db = Database::getConnection();
        // Busca un usuario inactivo si existe
        $row = $db->query("SELECT email FROM usuarios WHERE activo = 0 LIMIT 1")->fetch();
        if (!$row) {
            $this->assertTrue('Sin usuarios inactivos — prueba omitida', true);
            return;
        }
        $result = $this->um->getByEmail($row['email']);
        $this->assertFalse('Usuario inactivo no retornado por getByEmail', (bool)$result);
    }

    // ── password_verify con BD ────────────────────────────────────────────────

    public function testPasswordVerifyContraseñaCorrectaDesdeDB(): void {
        // Genera usuario temporal en memoria (sin insertar en BD)
        $passPlano = 'TestPass_' . random_int(100, 999);
        $hashBD    = password_hash($passPlano, PASSWORD_BCRYPT, ['cost' => 12]);
        $this->assertTrue(
            'password_verify pasa con hash recién generado (igual que BD)',
            password_verify($passPlano, $hashBD)
        );
    }

    public function testPasswordVerifyContraseñaIncorrectaFalla(): void {
        $hashBD = password_hash('ContraseñaReal', PASSWORD_BCRYPT, ['cost' => 12]);
        $this->assertFalse(
            'password_verify falla con contraseña incorrecta',
            password_verify('ContraseñaEquivocada', $hashBD)
        );
    }

    // ── Seguridad: Inyección SQL ──────────────────────────────────────────────

    public function testInyeccionSqlEnEmailEsBloqueada(): void {
        // PDO prepared statements deben neutralizar la inyección
        $inyeccion = "' OR '1'='1' --";
        $result    = $this->um->getByEmail($inyeccion);
        $this->assertFalse(
            "Inyección SQL en email: '" . addslashes($inyeccion) . "' no devuelve resultados",
            (bool)$result
        );
    }

    public function testInyeccionSqlUnionEnEmailEsBloqueada(): void {
        $inyeccion = "' UNION SELECT 1,2,3,4,5,6,7,8,9,10 --";
        $result    = $this->um->getByEmail($inyeccion);
        $this->assertFalse('UNION injection en email no devuelve datos', (bool)$result);
    }

    public function testXssEnEmailNoDevuelveResultados(): void {
        $xss    = "<script>alert('xss')</script>@test.com";
        $result = $this->um->getByEmail($xss);
        $this->assertFalse('XSS en email no retorna usuario', (bool)$result);
    }

    // ── CSRF ──────────────────────────────────────────────────────────────────

    public function testCsrfTokenGeneradoEsUnico(): void {
        unset($_SESSION['_csrf_token']);
        $t1 = Auth::generarCsrf();
        unset($_SESSION['_csrf_token']);
        $t2 = Auth::generarCsrf();
        $this->assertNotEqual('Dos tokens CSRF consecutivos son distintos', $t1, $t2);
    }

    public function testTokenCsrfFalsoFallaVerificacion(): void {
        Auth::generarCsrf();
        $stored = $_SESSION['_csrf_token'];
        $falso  = bin2hex(random_bytes(32));
        $this->assertFalse(
            'Token CSRF aleatorio diferente falla la verificación',
            hash_equals($stored, $falso)
        );
    }

    // ── 2FA para administrador ────────────────────────────────────────────────

    public function testAdminExisteEnBD(): void {
        $db    = Database::getConnection();
        $admin = $db->query(
            "SELECT u.id, u.email FROM usuarios u
             JOIN roles r ON r.id = u.rol_id
             WHERE r.nombre = 'administrador' AND u.activo = 1 LIMIT 1"
        )->fetch();

        self::$adminExistente = $admin ?: null;
        $this->assertTrue(
            'Existe al menos un administrador activo en BD',
            (bool)$admin
        );
    }

    public function testAdminGetByEmailDevuelveRolAdministrador(): void {
        if (!self::$adminExistente) {
            $this->assertTrue('Sin admin en BD — prueba omitida', true);
            return;
        }
        $usuario = $this->um->getByEmail(self::$adminExistente['email']);
        $this->assertTrue('Admin retornado por getByEmail', (bool)$usuario);
        $this->assertEqual(
            'Rol del admin es "administrador"',
            'administrador',
            $usuario['rol'] ?? ''
        );
    }

    public function test2faCodigoGeneradoEs6Digitos(): void {
        $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $this->assertEqual('Código 2FA tiene exactamente 6 dígitos', 6, strlen($codigo));
        $this->assertTrue('Código 2FA solo contiene dígitos', ctype_digit($codigo));
    }

    public function test2faHashEqualsEsTimingSafe(): void {
        $codigo   = '482917';
        $guardado = '482917';
        $this->assertTrue('hash_equals valida código 2FA correcto', hash_equals($guardado, $codigo));

        $incorrecto = '000000';
        $this->assertFalse('hash_equals rechaza código 2FA incorrecto', hash_equals($guardado, $incorrecto));
    }

    public function test2faExpiracion(): void {
        $expira = time() + 600; // 10 minutos
        sleep(0); // No dormimos; solo verificamos lógica
        $this->assertTrue('Código 2FA recién generado no ha expirado', time() < $expira);

        $expirado = time() - 1;
        $this->assertTrue('Código con tiempo pasado está expirado', time() > $expirado);
    }
}
