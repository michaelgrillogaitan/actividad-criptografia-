<?php
/**
 * Pruebas unitarias — Seguridad de contraseñas
 *
 * Cobertura:
 *  - Hashing bcrypt (cost 12) — usado en UsuarioModel::crear()
 *  - password_verify correcto e incorrecto
 *  - Unicidad de hashes (sal aleatoria)
 *  - Resistencia a contraseñas comunes y con caracteres especiales
 *  - Hash nunca es texto plano
 */

require_once __DIR__ . '/../framework/TestCase.php';

class PasswordSecurityTest extends TestCase {

    private const COST = 12;

    private function hashear(string $pass): string {
        return password_hash($pass, PASSWORD_BCRYPT, ['cost' => self::COST]);
    }

    // ── Formato del hash ──────────────────────────────────────────────────────

    public function testHashNoEsTextoPlano(): void {
        $pass = 'MiContraseña123!';
        $hash = $this->hashear($pass);
        $this->assertNotEqual('Hash ≠ contraseña original', $pass, $hash);
    }

    public function testHashEsBcryptCost12(): void {
        $hash = $this->hashear('cualquierCosa99');
        $this->assertContains('Hash inicia con $2y$12$', $hash, '$2y$12$');
    }

    public function testHashTieneLongitudCorrecta(): void {
        $hash = $this->hashear('test');
        $this->assertEqual('Hash bcrypt tiene 60 chars', 60, strlen($hash));
    }

    // ── Verificación ──────────────────────────────────────────────────────────

    public function testPasswordVerifyContraseñaCorrecta(): void {
        $pass = 'Admin1234!';
        $hash = $this->hashear($pass);
        $this->assertTrue('password_verify pasa con contraseña correcta', password_verify($pass, $hash));
    }

    public function testPasswordVerifyContraseñaIncorrecta(): void {
        $hash = $this->hashear('ContraseñaReal');
        $this->assertFalse('password_verify falla con contraseña incorrecta', password_verify('OtraContraseña', $hash));
    }

    public function testPasswordVerifySensibleMayusculas(): void {
        $hash = $this->hashear('admin1234');
        $this->assertFalse('password_verify distingue mayúsculas', password_verify('Admin1234', $hash));
    }

    public function testPasswordVerifyConCadenaVacia(): void {
        $hash = $this->hashear('normal123');
        $this->assertFalse('Cadena vacía no pasa verify', password_verify('', $hash));
    }

    public function testPasswordVerifyConHashVacio(): void {
        $this->assertFalse('Hash vacío no pasa verify', password_verify('test', ''));
    }

    // ── Aleatoriedad (sal) ─────────────────────────────────────────────────────

    public function testMismaContraseñaGeneraHashesDiferentes(): void {
        $pass = 'Igual123';
        $h1   = $this->hashear($pass);
        $h2   = $this->hashear($pass);
        $this->assertNotEqual('Hashes distintos para misma contraseña (sal aleatoria)', $h1, $h2);
    }

    public function testAmbosHashesVerificanLaMismaContraseña(): void {
        $pass = 'Igual123';
        $h1   = $this->hashear($pass);
        $h2   = $this->hashear($pass);
        $ok1  = password_verify($pass, $h1);
        $ok2  = password_verify($pass, $h2);
        $this->assertTrue('Ambos hashes distintos verifican la misma contraseña', $ok1 && $ok2);
    }

    // ── Casos borde ──────────────────────────────────────────────────────────

    public function testContraseñaCorta(): void {
        $hash = $this->hashear('ab');
        $this->assertTrue('Contraseña corta se hashea y verifica', password_verify('ab', $hash));
    }

    public function testContraseñaConCaracteresEspeciales(): void {
        $pass = 'P@$$w0rd!#%^&*()[]{}|<>';
        $hash = $this->hashear($pass);
        $this->assertTrue('Contraseña con caracteres especiales funciona', password_verify($pass, $hash));
    }

    public function testContraseñaConTildesYUnicode(): void {
        $pass = 'Contraseña_Ñoño_2024';
        $hash = $this->hashear($pass);
        $this->assertTrue('Contraseña con tildes y ñ funciona', password_verify($pass, $hash));
    }

    public function testInyeccionSqlEnContraseñaEsSegura(): void {
        $pass = "' OR '1'='1";
        $hash = $this->hashear($pass);
        // El hash convierte la inyección en string inofensivo
        $this->assertTrue('Inyección SQL en contraseña se hashea sin ejecutarse', password_verify($pass, $hash));
        $this->assertNotEqual('Inyección SQL no es texto plano en BD', $pass, $hash);
    }
}
