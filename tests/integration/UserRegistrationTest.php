<?php
/**
 * Pruebas de integración — Registro / creación de usuarios (por administrador)
 *
 * Requiere BD habbit activa.
 * Las pruebas que insertan datos usan transacciones con ROLLBACK
 * para no contaminar la BD de producción/desarrollo.
 *
 * Cobertura:
 *  - Creación con datos válidos
 *  - Unicidad de email (UNIQUE KEY en BD)
 *  - Contraseña almacenada como bcrypt
 *  - Tipo vehículo por defecto 'ninguno' para valor inválido
 *  - Placa en mayúsculas
 *  - Nombre con caracteres especiales almacenado correctamente
 *  - Inyección SQL en nombre/apellido
 *  - Email inválido no pasa validación de capa PHP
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

class UserRegistrationTest extends TestCase {

    private UsuarioModel $um;
    private PDO          $db;
    private int          $rolTitularId = 1;

    protected function setUp(): void {
        $this->um = new UsuarioModel();
        $this->db = Database::getConnection();

        // Obtiene id del rol 'titular'
        $row = $this->db->query("SELECT id FROM roles WHERE nombre IN ('titular','residente') LIMIT 1")->fetch();
        if ($row) $this->rolTitularId = (int)$row['id'];
    }

    /** Genera email único para cada prueba */
    private function emailUnico(): string {
        return 'test_' . uniqid() . '@habbit.test';
    }

    /** Datos válidos base para creación */
    private function datosBase(array $override = []): array {
        return array_merge([
            'rol_id'              => $this->rolTitularId,
            'nombre'              => 'Carlos',
            'apellido'            => 'Prueba',
            'email'               => $this->emailUnico(),
            'telefono'            => '3001234567',
            'documento_identidad' => '1234567890',
            'password'            => 'Pass_Segura_2024',
            'tipo_vehiculo'       => 'ninguno',
            'placa_vehiculo'      => null,
        ], $override);
    }

    // ── Creación con datos válidos ─────────────────────────────────────────────

    public function testCrearUsuarioRetornaIdPositivo(): void {
        $this->db->beginTransaction();
        try {
            $id = $this->um->crear($this->datosBase());
            $this->assertGreaterThan('crear() devuelve ID > 0', 0, $id);
        } finally {
            $this->db->rollBack();
        }
    }

    public function testUsuarioCreadoExisteEnBD(): void {
        $this->db->beginTransaction();
        try {
            $email = $this->emailUnico();
            $id    = $this->um->crear($this->datosBase(['email' => $email]));
            $encontrado = $this->um->getByEmail($email);
            $this->assertEqual('Usuario creado encontrado por email', $id, (int)($encontrado['id'] ?? 0));
        } finally {
            $this->db->rollBack();
        }
    }

    public function testContraseñaAlmacenadaEsBcrypt(): void {
        $this->db->beginTransaction();
        try {
            $pass  = 'MiPassTest123';
            $email = $this->emailUnico();
            $this->um->crear($this->datosBase(['email' => $email, 'password' => $pass]));

            $usuario = $this->um->getByEmail($email);
            $hash    = $usuario['password_hash'];

            $this->assertContains('Contraseña almacenada es bcrypt $2y$', $hash, '$2y$');
            $this->assertTrue('password_verify pasa con contraseña original', password_verify($pass, $hash));
            $this->assertFalse('password_verify falla con otra contraseña', password_verify('OtraPass', $hash));
        } finally {
            $this->db->rollBack();
        }
    }

    public function testContraseñaNoAlmacenadaEnTextoPlano(): void {
        $this->db->beginTransaction();
        try {
            $pass  = 'SecrEtoVisible';
            $email = $this->emailUnico();
            $this->um->crear($this->datosBase(['email' => $email, 'password' => $pass]));
            $usuario = $this->um->getByEmail($email);
            $this->assertNotEqual('Contraseña no está como texto plano en BD', $pass, $usuario['password_hash']);
        } finally {
            $this->db->rollBack();
        }
    }

    // ── Unicidad de email ─────────────────────────────────────────────────────

    public function testEmailDuplicadoLanzaExcepcion(): void {
        $this->db->beginTransaction();
        try {
            $email = $this->emailUnico();
            $this->um->crear($this->datosBase(['email' => $email]));
            $this->assertThrows(
                'Email duplicado lanza PDOException (UNIQUE constraint)',
                fn() => $this->um->crear($this->datosBase(['email' => $email])),
                PDOException::class
            );
        } finally {
            $this->db->rollBack();
        }
    }

    // ── Validación de tipo vehículo ────────────────────────────────────────────

    public function testTipoVehiculoInvalidoDefaultNinguno(): void {
        $this->db->beginTransaction();
        try {
            $email = $this->emailUnico();
            $this->um->crear($this->datosBase(['email' => $email, 'tipo_vehiculo' => 'avion']));
            $usuario = $this->um->getByEmail($email);
            $tipo    = $usuario['tipo_vehiculo'] ?? 'ninguno';
            $this->assertEqual('Tipo vehículo inválido queda como "ninguno"', 'ninguno', $tipo);
        } finally {
            $this->db->rollBack();
        }
    }

    public function testTipoVehiculoValido(): void {
        $this->db->beginTransaction();
        try {
            foreach (['carro', 'moto', 'ambos', 'ninguno'] as $tipo) {
                $email = $this->emailUnico();
                $this->um->crear($this->datosBase(['email' => $email, 'tipo_vehiculo' => $tipo]));
                $usuario = $this->um->getByEmail($email);
                $this->assertEqual("Tipo vehículo '{$tipo}' guardado correctamente", $tipo, $usuario['tipo_vehiculo'] ?? '');
            }
        } finally {
            $this->db->rollBack();
        }
    }

    // ── Placa en mayúsculas ───────────────────────────────────────────────────

    public function testPlacaAlmacenadaEnMayusculas(): void {
        $this->db->beginTransaction();
        try {
            $email = $this->emailUnico();
            $this->um->crear($this->datosBase(['email' => $email, 'tipo_vehiculo' => 'carro', 'placa_vehiculo' => 'abc123']));
            $usuario = $this->um->getByEmail($email);
            $placa   = $usuario['placa_vehiculo'] ?? '';
            $this->assertEqual('Placa almacenada en mayúsculas', 'ABC123', $placa);
        } finally {
            $this->db->rollBack();
        }
    }

    // ── Inyección SQL en campos de texto ─────────────────────────────────────

    public function testInyeccionSqlEnNombreEsInocua(): void {
        $this->db->beginTransaction();
        try {
            $inyeccion = "'; DROP TABLE usuarios; --";
            $email     = $this->emailUnico();
            $this->um->crear($this->datosBase([
                'email'  => $email,
                'nombre' => $inyeccion,
            ]));
            // La tabla debe seguir existiendo
            $usuario = $this->um->getByEmail($email);
            $this->assertTrue('Inyección SQL en nombre: tabla usuarios intacta', (bool)$usuario);
            $this->assertEqual(
                'Nombre con inyección almacenado literalmente (PDO lo escapa)',
                $inyeccion,
                $usuario['nombre'] ?? ''
            );
        } finally {
            $this->db->rollBack();
        }
    }

    public function testXssEnNombreAlmacenadoLiteralmente(): void {
        $this->db->beginTransaction();
        try {
            $xss   = "<script>alert('xss')</script>";
            $email = $this->emailUnico();
            $this->um->crear($this->datosBase(['email' => $email, 'nombre' => $xss]));
            $usuario = $this->um->getByEmail($email);
            // El modelo almacena literalmente; htmlspecialchars se aplica en la vista
            $this->assertEqual('XSS en nombre almacenado literalmente en BD', $xss, $usuario['nombre'] ?? '');
            // Verificamos que la vista lo escaparía
            $escapado = htmlspecialchars($usuario['nombre'] ?? '', ENT_QUOTES, 'UTF-8');
            $this->assertFalse('htmlspecialchars elimina la etiqueta <script>', str_contains($escapado, '<script>'));
        } finally {
            $this->db->rollBack();
        }
    }

    // ── Eliminación lógica ────────────────────────────────────────────────────

    public function testEliminarUsuarioLoBloqueaLogicamente(): void {
        $this->db->beginTransaction();
        try {
            $email = $this->emailUnico();
            $id    = $this->um->crear($this->datosBase(['email' => $email]));
            $this->um->eliminar($id);
            $resultado = $this->um->getByEmail($email);
            $this->assertFalse('Usuario eliminado lógicamente no retornado por getByEmail', (bool)$resultado);
        } finally {
            $this->db->rollBack();
        }
    }

    // ── Validación de email (capa PHP) ────────────────────────────────────────

    public function testFiltroEmailInvalido(): void {
        $invalidos = ['noesuncorreo', 'falta@', '@sinusuario.com', ''];
        foreach ($invalidos as $email) {
            $filtrado = filter_var($email, FILTER_VALIDATE_EMAIL);
            $this->assertFalse("Email inválido '{$email}' rechazado por FILTER_VALIDATE_EMAIL", (bool)$filtrado);
        }
    }

    public function testFiltroEmailValido(): void {
        $validos = ['usuario@gmail.com', 'admin@conjunto.co', 'nombre.apellido+tag@empresa.org'];
        foreach ($validos as $email) {
            $filtrado = filter_var($email, FILTER_VALIDATE_EMAIL);
            $this->assertTrue("Email válido '{$email}' pasa FILTER_VALIDATE_EMAIL", (bool)$filtrado);
        }
    }
}
