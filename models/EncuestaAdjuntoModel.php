<?php
require_once __DIR__ . '/BaseModel.php';

// Fotos y documentos adjuntos a una encuesta. Sigue el mismo esquema de NoticiaAdjuntoModel.
//
// - Las fotos (tipo 'imagen') van a uploads/encuestas/ y se sirven directo en el navegador.
// - Los documentos van a uploads/encuestas_docs/ (bloqueada por .htaccess) y solo salen por
//   routes/encuestas.php?action=descargar, que valida la sesión y permisos.
class EncuestaAdjuntoModel extends BaseModel {

    public const MAX_FOTOS       = 10;
    public const MAX_DOCUMENTOS  = 5;
    public const MAX_BYTES_FOTO  = 8 * 1024 * 1024;
    public const MAX_BYTES_DOC   = 10 * 1024 * 1024;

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

    public static function dirFotos(): string      { return UPLOAD_DIR . 'encuestas/'; }
    public static function dirDocumentos(): string { return UPLOAD_DIR . 'encuestas_docs/'; }

    public function agregar(array $d): void {
        $this->query(
            "INSERT INTO adjuntos_encuesta (encuesta_id, tipo, nombre_original, archivo, extension, tamano)
             VALUES (?, ?, ?, ?, ?, ?)",
            [$d['encuesta_id'], $d['tipo'], $d['nombre_original'], $d['archivo'], $d['extension'], $d['tamano']]
        );
    }

    public function getById(int $id): ?array {
        $row = $this->query(
            "SELECT a.*, e.estado, e.destinatario, e.torre_id
             FROM adjuntos_encuesta a
             JOIN encuestas e ON e.id = a.encuesta_id
             WHERE a.id = ?",
            [$id]
        )->fetch();
        return $row ?: null;
    }

    // [encuesta_id => ['imagen' => [...], 'documento' => [...]]]
    public function getPorEncuestas(array $ids): array {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids) { return []; }
        $marcas = implode(',', array_fill(0, count($ids), '?'));
        $filas  = $this->query(
            "SELECT id, encuesta_id, tipo, nombre_original, archivo, extension, tamano
             FROM adjuntos_encuesta
             WHERE encuesta_id IN ($marcas)
             ORDER BY id",
            $ids
        )->fetchAll();

        $agrupados = [];
        foreach ($filas as $f) {
            $agrupados[(int) $f['encuesta_id']][$f['tipo']][] = $f;
        }
        return $agrupados;
    }

    public function getPorEncuesta(int $encuestaId): array {
        $agrupados = $this->getPorEncuestas([$encuestaId]);
        return $agrupados[$encuestaId] ?? ['imagen' => [], 'documento' => []];
    }

    public function eliminar(int $id): bool {
        $adj = $this->getById($id);
        if (!$adj) { return false; }
        $dir = $adj['tipo'] === 'imagen' ? self::dirFotos() : self::dirDocumentos();
        @unlink($dir . basename($adj['archivo']));
        $this->query("DELETE FROM adjuntos_encuesta WHERE id = ?", [$id]);
        return true;
    }

    // Borra del disco los archivos de una encuesta (al eliminarla o limpiarla).
    public function borrarArchivos(int $encuestaId): void {
        $filas = $this->query(
            "SELECT tipo, archivo FROM adjuntos_encuesta WHERE encuesta_id = ?", [$encuestaId]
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

    // Mueve los archivos ya validados y los registra en la BD.
    public function guardar(int $encuestaId, array $archivos): int {
        $fallidos = 0;
        foreach ($archivos as $a) {
            $esFoto = $a['tipo'] === 'imagen';
            $dir    = $esFoto ? self::dirFotos() : self::dirDocumentos();
            if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
                $fallidos++;
                continue;
            }
            if (!$esFoto) { habbit_proteger_directorio($dir); }

            $nombreArchivo = uniqid($esFoto ? 'enc_' : 'encdoc_', true) . '.' . $a['ext'];
            if (!move_uploaded_file($a['tmp'], $dir . $nombreArchivo)) {
                $fallidos++;
                continue;
            }
            $this->agregar([
                'encuesta_id'     => $encuestaId,
                'tipo'            => $a['tipo'],
                'nombre_original' => $a['nombre'],
                'archivo'         => $nombreArchivo,
                'extension'       => $a['ext'],
                'tamano'          => $a['tamano'],
            ]);
        }
        return $fallidos;
    }
}

