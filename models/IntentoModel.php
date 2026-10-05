<?php
require_once __DIR__ . '/BaseModel.php';

/**
 * Freno de intentos para el inicio de sesión y la recuperación de contraseña (tabla
 * intentos_acceso, migración v31). Va en la base de datos y no en la sesión: quien prueba
 * contraseñas por fuerza bruta simplemente no manda la cookie, y un contador en sesión
 * no lo frenaría.
 *
 * Cada fila es un intento: de qué tipo, a quién apunta (clave) y cuándo. La clave nunca
 * guarda el correo ni la IP en claro, sino su SHA-256: sirve para contar, no para leer.
 */
class IntentoModel extends BaseModel
{
    // Inicio de sesión: fallos permitidos dentro de la ventana antes de bloquear.
    public const LOGIN_MAX_POR_CORREO = 5;
    public const LOGIN_MAX_POR_IP     = 30;
    public const LOGIN_VENTANA_MIN    = 15;

    // Recuperación de contraseña: códigos que se pueden pedir por hora.
    public const RECUPERAR_MAX_POR_CORREO = 3;
    public const RECUPERAR_MAX_POR_IP     = 10;
    public const RECUPERAR_VENTANA_MIN    = 60;

    public static function claveCorreo(string $correo): string
    {
        return hash('sha256', 'correo:' . mb_strtolower(trim($correo)));
    }

    public static function claveIp(): string
    {
        return hash('sha256', 'ip:' . ($_SERVER['REMOTE_ADDR'] ?? 'desconocida'));
    }

    public function registrar(string $tipo, string $clave): void
    {
        $this->query("INSERT INTO intentos_acceso (tipo, clave) VALUES (?, ?)", [$tipo, $clave]);
    }

    /** Cuántos intentos de ese tipo hay para la clave en los últimos $minutos. */
    public function contar(string $tipo, string $clave, int $minutos): int
    {
        return (int) $this->query(
            "SELECT COUNT(*) FROM intentos_acceso
             WHERE tipo = ? AND clave = ? AND creado_en > DATE_SUB(NOW(), INTERVAL ? MINUTE)",
            [$tipo, $clave, $minutos]
        )->fetchColumn();
    }

    /** Minutos que faltan para que el intento más viejo de la ventana deje de contar. */
    public function minutosRestantes(string $tipo, string $clave, int $minutos): int
    {
        $segundos = (int) $this->query(
            "SELECT TIMESTAMPDIFF(SECOND, NOW(), DATE_ADD(MIN(creado_en), INTERVAL ? MINUTE))
             FROM intentos_acceso
             WHERE tipo = ? AND clave = ? AND creado_en > DATE_SUB(NOW(), INTERVAL ? MINUTE)",
            [$minutos, $tipo, $clave, $minutos]
        )->fetchColumn();
        return max(1, (int) ceil($segundos / 60));
    }

    /** Borra los intentos de una clave (al iniciar sesión bien, sus fallos dejan de contar). */
    public function limpiar(string $tipo, string $clave): void
    {
        $this->query("DELETE FROM intentos_acceso WHERE tipo = ? AND clave = ?", [$tipo, $clave]);
    }

    /** Borra lo que ya no puede contar para ningún límite. La llama cron/diario.php. */
    public function purgar(): int
    {
        return $this->query("DELETE FROM intentos_acceso WHERE creado_en < DATE_SUB(NOW(), INTERVAL 2 DAY)")->rowCount();
    }

    /** ¿Está bloqueado el inicio de sesión para ese correo o para esta IP? Devuelve los minutos, o 0. */
    public function loginBloqueado(string $correo): int
    {
        $porCorreo = self::claveCorreo($correo);
        if ($this->contar('login', $porCorreo, self::LOGIN_VENTANA_MIN) >= self::LOGIN_MAX_POR_CORREO) {
            return $this->minutosRestantes('login', $porCorreo, self::LOGIN_VENTANA_MIN);
        }
        $porIp = self::claveIp();
        if ($this->contar('login', $porIp, self::LOGIN_VENTANA_MIN) >= self::LOGIN_MAX_POR_IP) {
            return $this->minutosRestantes('login', $porIp, self::LOGIN_VENTANA_MIN);
        }
        return 0;
    }

    /** Anota un inicio de sesión fallido, contra el correo y contra la IP. */
    public function loginFallido(string $correo): void
    {
        $this->registrar('login', self::claveCorreo($correo));
        $this->registrar('login', self::claveIp());
    }
}
