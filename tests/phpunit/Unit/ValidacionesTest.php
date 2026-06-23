<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pruebas unitarias — Validaciones y lógica pura PHP
 *
 * Cobertura:
 *  - Normalización de placa (strtoupper)
 *  - Validación de email con FILTER_VALIDATE_EMAIL
 *  - Semáforo de facturas (lógica match)
 *  - Generación y formato de código 2FA (6 dígitos)
 *  - Expiración de tokens (comparación time())
 *  - Sanitización: htmlspecialchars, trim
 *  - Tipos de vehículo válidos e inválidos
 *  - Generación de clave temporal (recuperación de contraseña)
 *  - Lógica de descuento puntual (PHP puro)
 *  - Estados y prioridades de tickets
 */
class ValidacionesTest extends TestCase
{
    // ── Placa de vehículo ──────────────────────────────────────────────────────

    #[DataProvider('placaProvider')]
    public function testNormalizacionPlaca(string $entrada, string $esperado): void
    {
        $this->assertSame($esperado, strtoupper($entrada));
    }

    public static function placaProvider(): array
    {
        return [
            'minúsculas'  => ['abc123',  'ABC123'],
            'mayúsculas'  => ['XYZ999',  'XYZ999'],
            'mixta'       => ['AbC-12',  'ABC-12'],
            'con espacio' => ['ab 123',  'AB 123'],
        ];
    }

    // ── Validación de email ────────────────────────────────────────────────────

    #[DataProvider('emailValidoProvider')]
    public function testEmailValidoPasaFiltro(string $email): void
    {
        $this->assertNotFalse(filter_var($email, FILTER_VALIDATE_EMAIL), "'{$email}' debe ser válido");
    }

    public static function emailValidoProvider(): array
    {
        return [
            'simple'    => ['admin@habbit.co'],
            'con tag'   => ['usuario+tag@gmail.com'],
            'compuesto' => ['nombre.apellido@empresa.org'],
            'subdom'    => ['user@sub.dominio.com'],
        ];
    }

    #[DataProvider('emailInvalidoProvider')]
    public function testEmailInvalidoRechazado(string $email): void
    {
        $this->assertFalse(filter_var($email, FILTER_VALIDATE_EMAIL), "'{$email}' debe ser rechazado");
    }

    public static function emailInvalidoProvider(): array
    {
        return [
            'sin dominio'   => ['sindominio'],
            'solo arroba'   => ['falta@'],
            'sin usuario'   => ['@sinnombre.com'],
            'vacío'         => [''],
            'doble arroba'  => ['dos@@at.com'],
            'con xss'       => ["<script>alert('xss')</script>@test.com"],
        ];
    }

    // ── Semáforo de facturas ───────────────────────────────────────────────────

    #[DataProvider('semaforoProvider')]
    public function testSemaforoFactura(string $estado, string $colorEsperado): void
    {
        $semaforo = match($estado) {
            'pagado' => 'verde',
            'mora'   => 'rojo',
            default  => 'amarillo',
        };
        $this->assertSame($colorEsperado, $semaforo);
    }

    public static function semaforoProvider(): array
    {
        return [
            'pagado'      => ['pagado',     'verde'],
            'mora'        => ['mora',        'rojo'],
            'pendiente'   => ['pendiente',   'amarillo'],
            'desconocido' => ['otro_estado', 'amarillo'],
        ];
    }

    // ── Código 2FA ────────────────────────────────────────────────────────────

    public function testCodigo2faSiempreTiene6Digitos(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $this->assertEquals(6, strlen($codigo), "Iteración {$i}: código debe tener 6 dígitos");
        }
    }

    public function testCodigo2faSoloContienDigitos(): void
    {
        $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $codigo);
    }

    public function testCodigo2faMinimoPadeadoConCeros(): void
    {
        $this->assertSame('000005', str_pad('5', 6, '0', STR_PAD_LEFT));
    }

    public function testCodigo2faMaximoSinPadding(): void
    {
        $this->assertSame('999999', str_pad('999999', 6, '0', STR_PAD_LEFT));
    }

    // ── Expiración de tokens ──────────────────────────────────────────────────

    public function testTokenRecienGeneradoNoHaExpirado(): void
    {
        $expira = time() + 600;
        $this->assertGreaterThan(time(), $expira, 'Token con 600s de vida no debe estar expirado');
    }

    public function testTokenConTiempoPasadoEstaExpirado(): void
    {
        $expira = time() - 1;
        $this->assertLessThan(time(), $expira, 'Token con expiración en el pasado está vencido');
    }

    public function testTokenAlLimiteExactoNoEsValido(): void
    {
        $expira = time();
        $this->assertFalse(time() < $expira, 'time() < time() debe ser false');
    }

    // ── Sanitización ──────────────────────────────────────────────────────────

    public function testHtmlspecialcharsEliminaEtiquetaScript(): void
    {
        $input    = "<script>alert('xss')</script>";
        $escapado = htmlspecialchars($input, ENT_QUOTES, 'UTF-8');

        $this->assertStringNotContainsString('<script>', $escapado);
        $this->assertStringNotContainsString('</script>', $escapado);
    }

    public function testHtmlspecialcharsConservaTextoNormal(): void
    {
        $texto = 'Texto normal 123';
        $this->assertSame($texto, htmlspecialchars($texto, ENT_QUOTES, 'UTF-8'));
    }

    public function testTrimEliminaEspaciosExteriores(): void
    {
        $this->assertSame('Habbit', trim('  Habbit  '));
    }

    public function testTrimEliminaTabsYSaltosDeLinea(): void
    {
        $this->assertSame('dato', trim("\t\ndato\n"));
    }

    // ── Tipos de vehículo ─────────────────────────────────────────────────────

    private const TIPOS_VALIDOS = ['carro', 'moto', 'ambos', 'ninguno'];

    #[DataProvider('tipoVehiculoValidoProvider')]
    public function testTipoVehiculoValidoReconocido(string $tipo): void
    {
        $this->assertContains($tipo, self::TIPOS_VALIDOS);
    }

    public static function tipoVehiculoValidoProvider(): array
    {
        return [
            'carro'   => ['carro'],
            'moto'    => ['moto'],
            'ambos'   => ['ambos'],
            'ninguno' => ['ninguno'],
        ];
    }

    #[DataProvider('tipoVehiculoInvalidoProvider')]
    public function testTipoVehiculoInvalidoRechazado(string $tipo): void
    {
        $this->assertNotContains($tipo, self::TIPOS_VALIDOS);
    }

    public static function tipoVehiculoInvalidoProvider(): array
    {
        return [
            'avion'   => ['avion'],
            'bici'    => ['bici'],
            'vacío'   => [''],
            'CARRO'   => ['CARRO'],
            'Moto'    => ['Moto'],
        ];
    }

    // ── Clave temporal de recuperación ────────────────────────────────────────

    public function testClaveTemporal10Caracteres(): void
    {
        $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $clave = '';
        for ($i = 0; $i < 10; $i++) {
            $clave .= $chars[random_int(0, strlen($chars) - 1)];
        }
        $this->assertEquals(10, strlen($clave));
    }

    public function testClaveTempovalSoloAlfanumericos(): void
    {
        $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $clave = '';
        for ($i = 0; $i < 10; $i++) {
            $clave .= $chars[random_int(0, strlen($chars) - 1)];
        }
        $this->assertMatchesRegularExpression('/^[a-zA-Z0-9]{10}$/', $clave);
    }

    public function testDosClavesTempiralesSonDistintas(): void
    {
        $gen = function (): string {
            $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
            $clave = '';
            for ($i = 0; $i < 10; $i++) {
                $clave .= $chars[random_int(0, strlen($chars) - 1)];
            }
            return $clave;
        };
        // Probabilidad de colisión: 1/62^10 ≈ negligible
        $this->assertNotSame($gen(), $gen());
    }

    // ── Lógica de descuento puntual (PHP puro, sin BD) ────────────────────────

    /**
     * Replica la lógica de FacturaModel::calcularDescuentoPuntual() sin BD.
     */
    private function calcularDescuento(array $factura, int $dias, float $monto): float
    {
        if ($factura['estado'] !== 'pendiente') return 0.0;
        if ($dias <= 0 || $monto <= 0) return 0.0;
        $limite = strtotime("+{$dias} days", strtotime($factura['creado_en']));
        return time() <= $limite ? min($monto, (float) $factura['total']) : 0.0;
    }

    public function testDescuentoSiEstadoNoEsPendienteDevuelveCero(): void
    {
        $factura = ['estado' => 'mora', 'creado_en' => date('Y-m-d'), 'total' => 100000];
        $this->assertEquals(0.0, $this->calcularDescuento($factura, 5, 10000.0));
    }

    public function testDescuentoSinDiasConfiguradosDevuelveCero(): void
    {
        $factura = ['estado' => 'pendiente', 'creado_en' => date('Y-m-d'), 'total' => 100000];
        $this->assertEquals(0.0, $this->calcularDescuento($factura, 0, 10000.0));
    }

    public function testDescuentoSinMontoConfigDevuelveCero(): void
    {
        $factura = ['estado' => 'pendiente', 'creado_en' => date('Y-m-d'), 'total' => 100000];
        $this->assertEquals(0.0, $this->calcularDescuento($factura, 5, 0.0));
    }

    public function testDescuentoDentroDelPlazoEsPositivo(): void
    {
        $factura = ['estado' => 'pendiente', 'creado_en' => date('Y-m-d'), 'total' => 100000];
        $this->assertGreaterThan(0.0, $this->calcularDescuento($factura, 30, 10000.0));
    }

    public function testDescuentoFueraDelPlazoDevuelveCero(): void
    {
        $pasado  = date('Y-m-d', strtotime('-60 days'));
        $factura = ['estado' => 'pendiente', 'creado_en' => $pasado, 'total' => 100000];
        $this->assertEquals(0.0, $this->calcularDescuento($factura, 5, 10000.0));
    }

    public function testDescuentoNuncaSuperaElTotal(): void
    {
        $factura = ['estado' => 'pendiente', 'creado_en' => date('Y-m-d'), 'total' => 1000];
        $desc    = $this->calcularDescuento($factura, 30, 99999.0);
        $this->assertLessThanOrEqual(1000.0, $desc, 'El descuento nunca puede superar el total de la factura');
    }

    // ── Estados y prioridades de tickets ──────────────────────────────────────

    #[DataProvider('estadoTicketProvider')]
    public function testEstadoTicketValido(string $estado): void
    {
        $this->assertContains($estado, ['abierto', 'en_proceso', 'cerrado']);
    }

    public static function estadoTicketProvider(): array
    {
        return [
            'abierto'    => ['abierto'],
            'en_proceso' => ['en_proceso'],
            'cerrado'    => ['cerrado'],
        ];
    }

    #[DataProvider('prioridadTicketProvider')]
    public function testPrioridadTicketValida(string $prioridad): void
    {
        $this->assertContains($prioridad, ['baja', 'media', 'alta']);
    }

    public static function prioridadTicketProvider(): array
    {
        return [
            'baja'  => ['baja'],
            'media' => ['media'],
            'alta'  => ['alta'],
        ];
    }
}
