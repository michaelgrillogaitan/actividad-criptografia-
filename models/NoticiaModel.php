<?php
require_once __DIR__ . '/BaseModel.php';

class NoticiaModel extends BaseModel {
    public function crear(int $autorId, string $titulo, string $contenido, ?string $imagenUrl = null): void {
        $this->query(
            "INSERT INTO noticias (autor_id, titulo, contenido, imagen_url) VALUES (?, ?, ?, ?)",
            [$autorId, $titulo, $contenido, $imagenUrl]
        );
    }
}
