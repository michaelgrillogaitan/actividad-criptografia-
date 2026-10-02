<?php
ob_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../models/NoticiaAdjuntoModel.php';

// Descarga de documentos adjuntos a una noticia. La carpeta está bloqueada por .htaccess,
// así que esta es la única vía. Mismos roles que ven la pestaña Noticias; una noticia
// oculta (borrador) solo la alcanza el administrador.
$action = filter_input(INPUT_GET, 'action', FILTER_SANITIZE_SPECIAL_CHARS);
if ($action !== 'descargar') {
    header('Location: ' . BASE_URL . 'views/titular/noticias.php');
    exit;
}

Auth::requerir(['titular', 'administrador', 'contador', 'celador']);

$id  = (int) filter_input(INPUT_GET, 'id', FILTER_SANITIZE_NUMBER_INT);
$adj = $id ? (new NoticiaAdjuntoModel())->getById($id) : null;

if (!$adj || $adj['tipo'] !== 'documento' || (!(int) $adj['publicado'] && !Auth::esAdmin())) {
    header('HTTP/1.1 403 Forbidden');
    exit('No tienes acceso a este documento.');
}

$ruta = NoticiaAdjuntoModel::dirDocumentos() . basename($adj['archivo']);
if (!is_file($ruta)) {
    header('HTTP/1.1 404 Not Found');
    exit('El documento ya no está disponible.');
}

while (ob_get_level() > 0) { ob_end_clean(); }
header('Content-Type: ' . (NoticiaAdjuntoModel::TIPOS_DESCARGA[$adj['extension']] ?? 'application/octet-stream'));
header('Content-Length: ' . filesize($ruta));
header('Content-Disposition: inline; filename="' . str_replace('"', '', $adj['nombre_original']) . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($ruta);
exit;
