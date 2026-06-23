<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pruebas de integración — creación de usuarios
 * Todas las pruebas que modifican la BD usan transacciones con ROLLBACK
 * para no contaminar el entorno de desarrollo.
 */
class UserRegistrationTest extends TestCase
{
    private UsuarioModel $um;
    private PDO          $db;
    private int          $rolTitularId = 1;

    protected function setUp(): void
    {
        $this->um = new UsuarioModel();
        $this->db = Database::getConnection();

        $row = $this->db
            ->query("SELECT id FROM roles WHERE nombre IN ('titular','residente') LIMIT 1")
            ->fetch();

        if ($row) {
            $this->rolTitularId = (int) $row['id'];
        }
    }

    private function emailUnico(): string
    {
        return 'test_' . uniqid() . '@habbit.test';
    }

    private function datosBase(array $override = []): array
    {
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

    // ── Creación básica ───────────────────────────────────────────────────────

    public function testCrearRetornaIdPositivo(): void
    {
        $this->db->beginTransaction();
        try {
            $id = $this->um->crear($this->datosBase());
            $this->assertGreaterThan(0, $id);
        } finally {
            $this->db->rollBack();
        }
    }

    public function testUsuarioCreadoExisteEnBD(): void
    {
        $this->db->beginTransaction();
        try {
            $email = $this->emailUnico();
            $id    = $this->um->crear($this->datosBase(['email' => $email]));
            $found = $this->um->getByEmail($email);
            $this->assertEquals($id, (int) $found['id']);
        } finally {
            $this->db->rollBack();
        }
    }

    // ── Seguridad de contraseña ───────────────────────────────────────────────

    public function testContraseñaAlmacenadaEsBcrypt(): void
    {
        $this->db->beginTransaction();
        try {
            $pass  = 'MiPassTest123';
            $email = $this->emailUnico();
            $this->um->crear($this->datosBase(['email' => $email, 'password' => $pass]));
            $usuario = $this->um->getByEmail($email);
            $hash    = $usuario['password_hash'];

            $this->assertStringStartsWith('$2y$', $hash);
            $this->assertTrue(password_verify($pass, $hash));
            $this->assertFalse(password_verify('OtraPass', $hash));
        } finally {
            $this->db->rollBack();
        }
    }

    public function testContraseñaNoGuardadaEnTextoPlano(): void
    {
        $this->db->beginTransaction();
        try {
            $pass  = 'SecrEtoVisible';
            $email = $this->emailUnico();
            $this->um->crear($this->datosBase(['email' => $email, 'password' => $pass]));
            $usuario = $this->um->getByEmail($email);
            $this->assertNotEquals($pass, $usuario['password_hash']);
        } finally {
            $this->db->rollBack();
        }
    }

    // ── Unicidad de email ─────────────────────────────────────────────────────

    public function testEmailDuplicadoLanzaExcepcion(): void
    {
        $this->db->beginTransaction();
        try {
            $email = $this->emailUnico();
            $this->um->crear($this->datosBase(['email' => $email]));

            try {
                $this->um->crear($this->datosBase(['email' => $email]));
                $this->fail('Se esperaba PDOException por UNIQUE constraint en email.');
            } catch (\PDOException $e) {
                $this->assertInstanceOf(\PDOException::class, $e);
            }
        } finally {
            $this->db->rollBack();
        }
    }

    // ── Validación de tipo vehículo ────────────────────────────────────────────

    public function testTipoVehiculoInvalidoQuedaComoNinguno(): void
    {
        $this->db->beginTransaction();
        try {
            $email = $this->emailUnico();
            $this->um->crear($this->datosBase(['email' => $email, 'tipo_vehiculo' => 'avion']));
            $usuario = $this->um->getByEmail($email);
            $this->assertSame('ninguno', $usuario['tipo_vehiculo'] ?? 'ninguno');
        } finally {
            $this->db->rollBack();
        }
    }

    #[DataProvider('tiposVehiculoValidos')]
    public function testTipoVehiculoValidoGuardadoCorrectamente(string $tipo): void
    {
        $this->db->beginTransaction();
        try {
            $email = $this->emailUnico();
            $this->um->crear($this->datosBase(['email' => $email, 'tipo_vehiculo' => $tipo]));
            $usuario = $this->um->getByEmail($email);
            $this->assertSame($tipo, $usuario['tipo_vehiculo']);
        } finally {
            $this->db->rollBack();
        }
    }

    public static function tiposVehiculoValidos(): array
    {
        return [
            'carro'   => ['carro'],
            'moto'    => ['moto'],
            'ambos'   => ['ambos'],
            'ninguno' => ['ninguno'],
        ];
    }

    // ── Placa en mayúsculas ───────────────────────────────────────────────────

    public function testPlacaAlmacenadaEnMayusculas(): void
    {
        $this->db->beginTransaction();
        try {
            $email = $this->emailUnico();
            $this->um->crear($this->datosBase([
                'email'          => $email,
                'tipo_vehiculo'  => 'carro',
                'placa_vehiculo' => 'abc123',
            ]));
            $usuario = $this->um->getByEmail($email);
            $this->assertSame('ABC123', $usuario['placa_vehiculo']);
        } finally {
            $this->db->rollBack();
        }
    }

    // ── Inyección SQL ─────────────────────────────────────────────────────────

    public function testInyeccionSqlEnNombreEsInocua(): void
    {
        $this->db->beginTransaction();
        try {
            $inyeccion = "'; DROP TABLE usuarios; --";
            $email     = $this->emailUnico();
            $this->um->crear($this->datosBase(['email' => $email, 'nombre' => $inyeccion]));
            $usuario = $this->um->getByEmail($email);

            $this->assertNotFalse($usuario, 'La tabla usuarios debe seguir existiendo.');
            $this->assertSame($inyeccion, $usuario['nombre']);
        } finally {
            $this->db->rollBack();
        }
    }

    // ── XSS ───────────────────────────────────────────────────────────────────

    public function testXssEnNombreAlmacenadoLiteralmenteEnBD(): void
    {
        $this->db->beginTransaction();
        try {
            $xss   = "<script>alert('xss')</script>";
            $email = $this->emailUnico();
            $this->um->crear($this->datosBase(['email' => $email, 'nombre' => $xss]));
            $usuario = $this->um->getByEmail($email);

            $this->assertSame($xss, $usuario['nombre']);

            $escapado = htmlspecialchars($usuario['nombre'], ENT_QUOTES, 'UTF-8');
            $this->assertStringNotContainsString('<script>', $escapado);
        } finally {
            $this->db->rollBack();
        }
    }

    // ── Eliminación lógica ────────────────────────────────────────────────────

    public function testEliminarBloqueaAccesoLogicamente(): void
    {
        $this->db->beginTransaction();
        try {
            $email = $this->emailUnico();
            $id    = $this->um->crear($this->datosBase(['email' => $email]));
            $this->um->eliminar($id);
            $this->assertFalse((bool) $this->um->getByEmail($email));
        } finally {
            $this->db->rollBack();
        }
    }

    // ── Validación de email (FILTER_VALIDATE_EMAIL) ───────────────────────────

    #[DataProvider('emailsInvalidos')]
    public function testEmailInvalidoRechazadoPorFiltro(string $email): void
    {
        $this->assertFalse((bool) filter_var($email, FILTER_VALIDATE_EMAIL));
    }

    public static function emailsInvalidos(): array
    {
        return [
            'sin arroba'  => ['noesuncorreo'],
            'solo arroba' => ['falta@'],
            'sin usuario' => ['@sinusuario.com'],
            'vacio'       => [''],
        ];
    }

    #[DataProvider('emailsValidos')]
    public function testEmailValidoAceptadoPorFiltro(string $email): void
    {
        $this->assertNotFalse(filter_var($email, FILTER_VALIDATE_EMAIL));
    }

    public static function emailsValidos(): array
    {
        return [
            'gmail'   => ['usuario@gmail.com'],
            'co'      => ['admin@conjunto.co'],
            'con tag' => ['nombre.apellido+tag@empresa.org'],
        ];
    }
}
