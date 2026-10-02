<?php
require_once __DIR__ . '/BaseModel.php';

// Fotos y documentos adjuntos a una noticia. Va en un modelo propio porque las dos
// vistas de noticias declaran cada una su clase local (NoticiaAdminModel / NoticiaModel).
//
// - Las fotos (tipo 'imagen') van a uploads/noticias/ y se sirven directo: se muestran
//   en línea dentro de la noticia, igual que la imagen única que había antes.
// - Los documentos van a uploads/documentos/ (bloqueada por .htaccess) y solo salen por
//   routes/noticias.php?action=descargar, que exige sesión.
class NoticiaAdjuntoModel extends BaseModel {

    public const MAX_FOTOS       = 10;
    public const MAX_DOCUMENTOS  = 5;
    public const MAX_BYTES_FOTO  = 8 * 1024 * 1024;
    public const MAX_BYTES_DOC   = 10 * 1024 * 1024;

    // Extensión => MIME que libmagic puede devolver. Los genéricos (zip, OLE, octet-stream)
    // aparecen porque .docx/.xlsx son zip y .doc/.xls contenedores OLE.
    public const MIMES_FOTO = [
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png'],
        'gif'  => ['image/gif'],
        'webp' => ['image/webp'],
    ];
    public const MIMES_DOC = [
        'pdf'  => ['application/pdf'],
        'doc'  => ['application/msword', 'application/vnd.ms-office',
                   'application/x-ole-storage', 'application/octet-stream'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                   'application/zip', 'application/octet-stream'],
        'xls'  => ['application/vnd.ms-excel', 'application/vnd.ms-office',
                   'application/x-ole-storage', 'application/octet-stream'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                   'application/zip', 'application/octet-stream'],
    ];
    public const TIPOS_DESCARGA = [
        'pdf'  => 'application/pdf',
        'doc'  => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls'  => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];

    public static function dirFotos(): string      { return UPLOAD_DIR . 'noticias/'; }
    public static function dirDocumentos(): string { return UPLOAD_DIR . 'documentos/'; }

    public function agregar(array $d): void {
        $this->query(
            "INSERT INTO adjuntos_noticia (noticia_id, tipo, nombre_original, archivo, extension, tamano)
             VALUES (?, ?, ?, ?, ?, ?)",
            [$d['noticia_id'], $d['tipo'], $d['nombre_original'], $d['archivo'], $d['extension'], $d['tamano']]
        );
    }

    public function getById(int $id): ?array {
        $row = $this->query(
            "SELECT a.*, n.publicado
             FROM adjuntos_noticia a
             JOIN noticias n ON n.id = a.noticia_id
             WHERE a.id = ?",
            [$id]
        )->fetch();
        return $row ?: null;
    }

    // [noticia_id => ['imagen' => [...], 'documento' => [...]]]
    public function getPorNoticias(array $ids): array {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids) { return []; }
        $marcas = implode(',', array_fill(0, count($ids), '?'));
        $filas  = $this->query(
            "SELECT id, noticia_id, tipo, nombre_original, archivo, extension, tamano
             FROM adjuntos_noticia
             WHERE noticia_id IN ($marcas)
             ORDER BY id",
            $ids
        )->fetchAll();

        $agrupados = [];
        foreach ($filas as $f) {
            $agrupados[(int) $f['noticia_id']][$f['tipo']][] = $f;
        }
        return $agrupados;
    }

    // Borra del disco los archivos de una noticia. Las filas caen solas por el
    // ON DELETE CASCADE al eliminar la noticia.
    public function borrarArchivos(int $noticiaId): void {
        $filas = $this->query(
            "SELECT tipo, archivo FROM adjuntos_noticia WHERE noticia_id = ?", [$noticiaId]
        )->fetchAll();
        foreach ($filas as $f) {
            $dir = $f['tipo'] === 'imagen' ? self::dirFotos() : self::dirDocumentos();
            @unlink($dir . basename($f['archivo']));
        }
    }

    /**
     * Valida los archivos de un campo múltiple ($_FILES['fotos'] o $_FILES['documentos']).
     * Devuelve la lista de válidos o un string con el error. Sin archivos elegidos, el
     * navegador manda una sola entrada con UPLOAD_ERR_NO_FILE, que se descarta.
     */
    public static function validar(string $campo, string $tipo): array|string {
        $f = $_FILES[$campo] ?? null;
        if (!$f || !is_array($f['name'])) { return []; }

        $esFoto  = $tipo === 'imagen';
        $mimes   = $esFoto ? self::MIMES_FOTO : self::MIMES_DOC;
        $maxB    = $esFoto ? self::MAX_BYTES_FOTO : self::MAX_BYTES_DOC;
        $maxN    = $esFoto ? self::MAX_FOTOS : self::MAX_DOCUMENTOS;
        $formato = $esFoto ? 'JPG, PNG, GIF o WEBP' : 'PDF, Word o Excel';
        $limite  = (int) ($maxB / 1024 / 1024);

        $validos = [];
        foreach ($f['name'] as $i => $nombre) {
            $error = $f['error'][$i];
            if ($error === UPLOAD_ERR_NO_FILE) { continue; }
            if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $f['size'][$i] > $maxB) {
                return "«{$nombre}» pesa más de {$limite} MB.";
            }
            if ($error !== UPLOAD_ERR_OK) {
                return "«{$nombre}» no se recibió completo. Intenta de nuevo.";
            }

            $ext = strtolower(pathinfo($nombre, PATHINFO_EXTENSION));
            if (!isset($mimes[$ext])) {
                return "«{$nombre}» no es un formato permitido ({$formato}).";
            }
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name'][$i]);
            if (!in_array($mime, $mimes[$ext], true)) {
                return "El contenido de «{$nombre}» no corresponde a un archivo {$ext} válido.";
            }

            $validos[] = [
                'tipo'   => $tipo,
                'nombre' => mb_substr(basename($nombre), 0, 255),
                'tmp'    => $f['tmp_name'][$i],
                'ext'    => $ext,
                'tamano' => (int) $f['size'][$i],
            ];
        }

        if (count($validos) > $maxN) {
            return 'Puedes adjuntar como máximo ' . $maxN . ($esFoto ? ' fotos.' : ' documentos.');
        }
        return $validos;
    }

    // Mueve los archivos ya validados y los registra. Devuelve cuántos fallaron.
    public function guardar(int $noticiaId, array $archivos): int {
        $fallidos = 0;
        foreach ($archivos as $a) {
            $esFoto = $a['tipo'] === 'imagen';
            $dir    = $esFoto ? self::dirFotos() : self::dirDocumentos();
            if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
                $fallidos++;
                continue;
            }
            if (!$esFoto) { self::protegerDirectorio($dir); }

            $nombreArchivo = uniqid($esFoto ? 'not_' : 'notdoc_', true) . '.' . $a['ext'];
            if (!move_uploaded_file($a['tmp'], $dir . $nombreArchivo)) {
                $fallidos++;
                continue;
            }
            $this->agregar([
                'noticia_id'      => $noticiaId,
                'tipo'            => $a['tipo'],
                'nombre_original' => $a['nombre'],
                'archivo'         => $nombreArchivo,
                'extension'       => $a['ext'],
                'tamano'          => $a['tamano'],
            ]);
        }
        return $fallidos;
    }

    // Misma regla que TicketController::protegerDirectorio()
    private static function protegerDirectorio(string $dir): void {
        $htaccess = $dir . '.htaccess';
        if (is_file($htaccess)) { return; }
        $reglas = "<IfModule mod_authz_core.c>" . PHP_EOL
                . "    Require all denied" . PHP_EOL
                . "</IfModule>" . PHP_EOL
                . "<IfModule !mod_authz_core.c>" . PHP_EOL
                . "    Order allow,deny" . PHP_EOL
                . "    Deny from all" . PHP_EOL
                . "</IfModule>" . PHP_EOL;
        @file_put_contents($htaccess, $reglas);
    }
}
