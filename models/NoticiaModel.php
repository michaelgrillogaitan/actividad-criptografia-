<?php
require_once __DIR__ . '/BaseModel.php';

class NoticiaModel extends BaseModel {
    public function crear(int $autorId, string $titulo, string $contenido, ?string $imagenUrl = null): void {
        $this->query(
            "INSERT INTO noticias (autor_id, titulo, contenido, imagen_url) VALUES (?, ?, ?, ?)",
            [$autorId, $titulo, $contenido, $imagenUrl]
        );
    }

    public function getEmailsTitulares(): array {
        return $this->query(
            "SELECT u.email, u.nombre FROM usuarios u
             JOIN roles r ON r.id = u.rol_id AND r.nombre = 'titular'
             WHERE u.activo = 1 AND u.email IS NOT NULL AND u.email != ''
               AND (u.notif_noticias IS NULL OR u.notif_noticias = 1)"
        )->fetchAll();
    }
}
