<?php
require_once __DIR__ . '/../config/database.php';

abstract class BaseModel {
    protected PDO $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    protected function query(string $sql, array $params = []): PDOStatement {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public function tablaExiste(string $tabla): bool {
        static $cacheT = [];
        if (isset($cacheT[$tabla])) return $cacheT[$tabla];
        $apcKey = 'habbit_tbl_' . $tabla;
        if (function_exists('apcu_fetch')) {
            $found = false;
            $val   = apcu_fetch($apcKey, $found);
            if ($found) { $cacheT[$tabla] = $val; return $val; }
        }
        $result = (bool) $this->query(
            "SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?",
            [$tabla]
        )->fetchColumn();
        $cacheT[$tabla] = $result;
        if (function_exists('apcu_store')) apcu_store($apcKey, $result, 3600);
        return $result;
    }

    public function getTorres(): array {
        return $this->query("SELECT id, nombre FROM torres ORDER BY nombre")->fetchAll();
    }

    public function columnaExiste(string $tabla, string $columna): bool {
        static $cache = [];
        $key = "$tabla.$columna";
        if (isset($cache[$key])) return $cache[$key];
        $apcKey = 'habbit_col_' . $key;
        if (function_exists('apcu_fetch')) {
            $found = false;
            $val   = apcu_fetch($apcKey, $found);
            if ($found) { $cache[$key] = $val; return $val; }
        }
        $result = (bool) $this->query(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ? AND COLUMN_NAME = ?",
            [$tabla, $columna]
        )->fetchColumn();
        $cache[$key] = $result;
        if (function_exists('apcu_store')) apcu_store($apcKey, $result, 3600);
        return $result;
    }
}
