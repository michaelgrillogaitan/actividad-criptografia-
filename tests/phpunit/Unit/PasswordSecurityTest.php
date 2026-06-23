<?php

use PHPUnit\Framework\TestCase;

/**
 * Pruebas unitarias — seguridad de contraseñas (bcrypt cost-12)
 * Cubre: formato del hash, password_verify, aleatoriedad de sal,
 * casos borde y resistencia a inyección SQL.
 */
class PasswordSecurityTest extends TestCase
{
    private const COST = 12;

    private function hashear(string $pass): string
    {
        return password_hash($pass, PASSWORD_BCRYPT, ['cost' => self::COST]);
    }

    // ── Formato del hash ──────────────────────────────────────────────────────

    public function testHashNoEsTextoPlano(): void
    {
        $pass = 'MiContrasena123!';
        $this->assertNotEquals($pass, $this->hashear($pass));
    }

    public function testHashEsBcryptCost12(): void
    {
        $this->assertStringStartsWith('$2y$12$', $this->hashear('cualquierCosa99'));
    }

    public function testHashTieneLongitudCorrecta(): void
    {
        $this->assertEquals(60, strlen($this->hashear('test')));
    }

    // ── Verificación ──────────────────────────────────────────────────────────

    public function testPasswordVerifyContraseñaCorrecta(): void
    {
        $pass = 'Admin1234!';
        $this->assertTrue(password_verify($pass, $this->hashear($pass)));
    }

    public function testPasswordVerifyContraseñaIncorrecta(): void
    {
        $this->assertFalse(
            password_verify('OtraContrasena', $this->hashear('ContraseñaReal'))
        );
    }

    public function testPasswordVerifySensibleMayusculas(): void
    {
        $this->assertFalse(
            password_verify('Admin1234', $this->hashear('admin1234'))
        );
    }

    public function testPasswordVerifyConCadenaVacia(): void
    {
        $this->assertFalse(password_verify('', $this->hashear('normal123')));
    }

    public function testPasswordVerifyConHashVacio(): void
    {
        $this->assertFalse(password_verify('test', ''));
    }

    // ── Aleatoriedad de la sal ────────────────────────────────────────────────

    public function testMismaContraseñaGeneraHashesDiferentes(): void
    {
        $pass = 'Igual123';
        $this->assertNotEquals($this->hashear($pass), $this->hashear($pass));
    }

    public function testAmbosHashesVerificanLaMismaContraseña(): void
    {
        $pass = 'Igual123';
        $h1   = $this->hashear($pass);
        $h2   = $this->hashear($pass);
        $this->assertTrue(password_verify($pass, $h1) && password_verify($pass, $h2));
    }

    // ── Casos borde ──────────────────────────────────────────────────────────

    public function testContraseñaCorta(): void
    {
        $this->assertTrue(password_verify('ab', $this->hashear('ab')));
    }

    public function testContraseñaConCaracteresEspeciales(): void
    {
        $pass = 'P@$$w0rd!#%^&*()[]{}|<>';
        $this->assertTrue(password_verify($pass, $this->hashear($pass)));
    }

    public function testContraseñaConTildesYUnicode(): void
    {
        $pass = 'Contraseña_Ñoño_2024';
        $this->assertTrue(password_verify($pass, $this->hashear($pass)));
    }

    // ── Inyección SQL ─────────────────────────────────────────────────────────

    public function testInyeccionSqlEnContraseñaSeHasheaSinEjecutarse(): void
    {
        $pass = "' OR '1'='1";
        $hash = $this->hashear($pass);
        $this->assertTrue(password_verify($pass, $hash));
        $this->assertNotEquals($pass, $hash);
    }
}
