<?php
/**
 * Bootstrap de PHPUnit — Habbit
 * Se ejecuta una sola vez antes de todas las suites.
 */

// Sesión sin cookies (entorno CLI)
ini_set('session.use_cookies', '0');
ini_set('session.use_only_cookies', '0');
session_start();

$root = dirname(__DIR__);

require_once $root . '/config/config.php';   // constantes + migraciones
require_once $root . '/config/database.php';
require_once $root . '/config/auth.php';
require_once $root . '/models/BaseModel.php';
require_once $root . '/models/UsuarioModel.php';
