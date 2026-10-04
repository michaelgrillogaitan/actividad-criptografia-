<?php
require_once __DIR__ . '/config.php';

class Database {
    private static ?PDO $instance = null;

    private function __construct() {}

    public static function getConnection(): PDO {
        if (self::$instance === null) {
            // Puerto explícito para XAMPP (3306 por defecto)
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                DB_HOST, DB_PORT, DB_NAME
            );
            $opciones = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
            ];
            self::$instance = new PDO($dsn, DB_USER, DB_PASS, $opciones);
            // MySQL en la misma zona horaria que PHP (ver date_default_timezone_set en
            // config.php): si el servidor del hosting está en otra, NOW()/CURDATE() y las
            // fechas que PHP compara con time() quedarían desfasadas varias horas.
            self::$instance->exec("SET time_zone = '" . date('P') . "'");
        }
        return self::$instance;
    }
}
