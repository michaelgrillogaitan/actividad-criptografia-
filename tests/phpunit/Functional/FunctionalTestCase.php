<?php

use PHPUnit\Framework\TestCase;

/**
 * Clase base para pruebas funcionales HTTP de Habbit.
 *
 * Estrategia:
 *  - Verifica en setUp() que Apache esté disponible; si no, omite el test.
 *  - Crea un usuario titular y un usuario admin de prueba en setUpBeforeClass()
 *    (commit real en BD, no transacción) y los elimina en tearDownAfterClass().
 *  - Cada test usa su propio cookie jar para sesiones aisladas.
 *  - Los helpers get()/post() envuelven curl con manejo de cookies y headers.
 */
abstract class FunctionalTestCase extends TestCase
{
    protected const BASE_URL     = 'http://localhost/Kabash%20Retail_1/';
    protected const TITULAR_EMAIL = 'test_func_titular@habbit.test';
    protected const TITULAR_PASS  = 'Test_Func_2024!';
    protected const ADMIN_EMAIL   = 'test_func_admin@habbit.test';
    protected const ADMIN_PASS    = 'Test_Admin_2024!';

    private static bool $serverAvailable = false;
    private static int  $titularId = 0;
    private static int  $adminId   = 0;

    protected string $cookieJar = '';

    // ── Ciclo de vida de la clase ─────────────────────────────────────────────

    public static function setUpBeforeClass(): void
    {
        self::$serverAvailable = self::checkServer();
        if (!self::$serverAvailable) return;

        self::createTestUsers();
    }

    public static function tearDownAfterClass(): void
    {
        self::deleteTestUsers();
    }

    // ── Ciclo de vida por test ────────────────────────────────────────────────

    protected function setUp(): void
    {
        if (!self::$serverAvailable) {
            $this->markTestSkipped(
                'Servidor Apache no disponible. Inicia XAMPP para ejecutar tests funcionales.'
            );
        }
        $this->cookieJar = tempnam(sys_get_temp_dir(), 'habbit_func_');
    }

    protected function tearDown(): void
    {
        if ($this->cookieJar && file_exists($this->cookieJar)) {
            unlink($this->cookieJar);
        }
    }

    // ── HTTP helpers ──────────────────────────────────────────────────────────

    /**
     * Realiza una petición HTTP y devuelve ['status', 'headers', 'body', 'location'].
     */
    protected function request(
        string $url,
        string $method  = 'GET',
        array  $data    = [],
        bool   $follow  = false
    ): array {
        $ch = curl_init($url);

        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_FOLLOWLOCATION => $follow,
            CURLOPT_COOKIEFILE     => $this->cookieJar,
            CURLOPT_COOKIEJAR      => $this->cookieJar,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_SSL_VERIFYPEER => false,
        ];

        if ($method === 'POST') {
            $opts[CURLOPT_POST]       = true;
            $opts[CURLOPT_POSTFIELDS] = http_build_query($data);
        }

        curl_setopt_array($ch, $opts);

        $raw        = (string) curl_exec($ch);
        $httpCode   = (int)    curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $headerSize = (int)    curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);

        $rawHeaders = substr($raw, 0, $headerSize);
        $body       = substr($raw, $headerSize);

        return [
            'status'   => $httpCode,
            'headers'  => $rawHeaders,
            'body'     => $body,
            'location' => $this->extractHeader($rawHeaders, 'Location'),
        ];
    }

    protected function get(string $path, bool $follow = false): array
    {
        return $this->request(self::BASE_URL . ltrim($path, '/'), 'GET', [], $follow);
    }

    protected function post(string $path, array $data, bool $follow = false): array
    {
        return $this->request(self::BASE_URL . ltrim($path, '/'), 'POST', $data, $follow);
    }

    // ── Login helpers ─────────────────────────────────────────────────────────

    /**
     * Inicia sesión como titular de prueba.
     * Devuelve la respuesta del POST (debería ser 302 a dashboard).
     */
    protected function loginAsTitular(): array
    {
        $csrf = $this->getCsrfFromLoginPage();
        return $this->post('routes/auth.php', [
            'action'   => 'login',
            '_csrf'    => $csrf,
            'email'    => self::TITULAR_EMAIL,
            'password' => self::TITULAR_PASS,
        ]);
    }

    /**
     * Inicia sesión como admin de prueba.
     * Devuelve la respuesta (debería ser 302 a la página de 2FA).
     */
    protected function loginAsAdmin(): array
    {
        $csrf = $this->getCsrfFromLoginPage();
        return $this->post('routes/auth.php', [
            'action'   => 'login',
            '_csrf'    => $csrf,
            'email'    => self::ADMIN_EMAIL,
            'password' => self::ADMIN_PASS,
        ]);
    }

    /**
     * Obtiene el token CSRF de la página de login.
     */
    protected function getCsrfFromLoginPage(): string
    {
        $resp = $this->get('views/auth/login.php');
        return $this->extractCsrf($resp['body']);
    }

    /**
     * Extrae el token CSRF del HTML (input oculto o meta tag).
     */
    protected function extractCsrf(string $html): string
    {
        // Busca: <input type="hidden" name="_csrf" value="...">
        if (preg_match('/name=["\']_csrf["\'][^>]+value=["\']([a-f0-9]{64})["\']/i', $html, $m)) {
            return $m[1];
        }
        if (preg_match('/value=["\']([a-f0-9]{64})["\'][^>]+name=["\']_csrf["\']/i', $html, $m)) {
            return $m[1];
        }
        // Busca: <meta name="csrf-token" content="...">
        if (preg_match('/name=["\']csrf-token["\'][^>]+content=["\']([a-f0-9]{64})["\']/i', $html, $m)) {
            return $m[1];
        }
        return '';
    }

    // ── Getters de IDs de test ────────────────────────────────────────────────

    protected static function getTitularId(): int { return self::$titularId; }
    protected static function getAdminId(): int   { return self::$adminId;   }

    // ── Privados ──────────────────────────────────────────────────────────────

    private static function checkServer(): bool
    {
        if (!function_exists('curl_init')) return false;

        $ch = curl_init(self::BASE_URL . 'views/auth/login.php');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_NOBODY         => true,
            CURLOPT_TIMEOUT        => 3,
            CURLOPT_SSL_VERIFYPEER => false,
        ]);
        curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return $code > 0;
    }

    private static function createTestUsers(): void
    {
        $db = Database::getConnection();

        // Limpia usuarios de test de runs anteriores fallidos (pueden tener FKs)
        $db->exec('SET FOREIGN_KEY_CHECKS = 0');
        $db->prepare("DELETE FROM usuarios WHERE email IN (?, ?)")
           ->execute([self::TITULAR_EMAIL, self::ADMIN_EMAIL]);
        $db->exec('SET FOREIGN_KEY_CHECKS = 1');

        $titularRolId = (int) $db->query(
            "SELECT id FROM roles WHERE nombre IN ('titular','residente') LIMIT 1"
        )->fetchColumn();

        $adminRolId = (int) $db->query(
            "SELECT id FROM roles WHERE nombre = 'administrador' LIMIT 1"
        )->fetchColumn();

        if (!$titularRolId || !$adminRolId) return;

        $hashTitular = password_hash(self::TITULAR_PASS, PASSWORD_BCRYPT, ['cost' => 12]);
        $hashAdmin   = password_hash(self::ADMIN_PASS,   PASSWORD_BCRYPT, ['cost' => 12]);

        $db->prepare(
            "INSERT INTO usuarios (rol_id, nombre, apellido, email, password_hash, activo, documento_identidad)
             VALUES (?, 'Test', 'Funcional', ?, ?, 1, '9999999999')"
        )->execute([$titularRolId, self::TITULAR_EMAIL, $hashTitular]);
        self::$titularId = (int) $db->lastInsertId();

        $db->prepare(
            "INSERT INTO usuarios (rol_id, nombre, apellido, email, password_hash, activo, documento_identidad)
             VALUES (?, 'Admin', 'Test', ?, ?, 1, '8888888888')"
        )->execute([$adminRolId, self::ADMIN_EMAIL, $hashAdmin]);
        self::$adminId = (int) $db->lastInsertId();
    }

    private static function deleteTestUsers(): void
    {
        try {
            $db = Database::getConnection();
            // Deshabilitar FK checks temporalmente — los tests pueden haber creado
            // tickets u otros registros vinculados al usuario de prueba vía HTTP.
            $db->exec('SET FOREIGN_KEY_CHECKS = 0');
            $db->prepare("DELETE FROM usuarios WHERE email IN (?, ?)")
               ->execute([self::TITULAR_EMAIL, self::ADMIN_EMAIL]);
            $db->exec('SET FOREIGN_KEY_CHECKS = 1');
        } catch (\Throwable) {}
    }

    private function extractHeader(string $rawHeaders, string $name): string
    {
        if (preg_match('/^' . preg_quote($name, '/') . ':\s*(.+)$/im', $rawHeaders, $m)) {
            return trim($m[1]);
        }
        return '';
    }
}
