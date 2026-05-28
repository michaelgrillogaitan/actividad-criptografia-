<?php
require_once __DIR__ . '/BaseModel.php';

class UsuarioModel extends BaseModel {

    public function getByEmail(string $email): array|false {
        return $this->query(
            "SELECT u.*, r.nombre AS rol FROM usuarios u
             JOIN roles r ON r.id = u.rol_id
             WHERE u.email = ? AND u.activo = 1",
            [$email]
        )->fetch();
    }

    public function getById(int $id): array|false {
        return $this->query(
            "SELECT u.*, r.nombre AS rol FROM usuarios u
             JOIN roles r ON r.id = u.rol_id WHERE u.id = ?",
            [$id]
        )->fetch();
    }

    public function getTodos(): array {
        return $this->query(
            "SELECT u.*, r.nombre AS rol,
                    hp.tipo_relacion,
                    t.nombre  AS torre,
                    a.numero  AS apartamento
             FROM usuarios u
             JOIN roles r ON r.id = u.rol_id
             LEFT JOIN historial_propiedad hp ON hp.usuario_id = u.id AND hp.fecha_fin IS NULL
             LEFT JOIN apartamentos a ON a.id = hp.apartamento_id
             LEFT JOIN torres t ON t.id = a.torre_id
             ORDER BY u.creado_en DESC"
        )->fetchAll();
    }

    public function getTorres(): array {
        return $this->query("SELECT id, nombre FROM torres ORDER BY nombre")->fetchAll();
    }

    public function getApartamentos(): array {
        return $this->query(
            "SELECT a.id, a.torre_id, a.numero, t.nombre AS torre
             FROM apartamentos a
             JOIN torres t ON t.id = a.torre_id
             WHERE a.activo = 1
             ORDER BY t.nombre, CAST(a.numero AS UNSIGNED), a.numero"
        )->fetchAll();
    }

    public function asignarApartamento(int $usuario_id, int $apartamento_id, int $registrado_por): void {
        $this->query(
            "UPDATE historial_propiedad SET fecha_fin = CURDATE() WHERE usuario_id = ? AND fecha_fin IS NULL",
            [$usuario_id]
        );
        $this->query(
            "INSERT INTO historial_propiedad (usuario_id, apartamento_id, tipo_relacion, fecha_inicio, registrado_por)
             VALUES (?, ?, 'propietario', CURDATE(), ?)",
            [$usuario_id, $apartamento_id, $registrado_por]
        );
    }

    public function crear(array $data): int {
        $this->query(
            "INSERT INTO usuarios (rol_id, nombre, apellido, email, telefono, documento_identidad, password_hash)
             VALUES (?, ?, ?, ?, ?, ?, ?)",
            [
                $data['rol_id'],
                $data['nombre'],
                $data['apellido'],
                $data['email'],
                $data['telefono'] ?? null,
                $data['documento_identidad'],
                password_hash($data['password'], PASSWORD_BCRYPT, ['cost' => 12]),
            ]
        );
        return (int) $this->db->lastInsertId();
    }

    public function actualizarPerfil(int $id, array $data): void {
        $campos = ['nombre', 'apellido', 'email', 'telefono', 'documento_identidad'];
        $sets   = [];
        $vals   = [];
        foreach ($campos as $c) {
            if (array_key_exists($c, $data)) {
                $sets[] = "$c = ?";
                $vals[] = $data[$c];
            }
        }
        if (isset($data['password']) && $data['password'] !== '') {
            $sets[] = "password_hash = ?";
            $vals[] = password_hash($data['password'], PASSWORD_BCRYPT, ['cost' => 12]);
        }
        if (empty($sets)) return;
        $vals[] = $id;
        $this->query("UPDATE usuarios SET " . implode(', ', $sets) . " WHERE id = ?", $vals);
    }

    public function actualizar(int $id, array $data): void {
        $campos = ['nombre', 'apellido', 'telefono', 'documento_identidad', 'rol_id', 'activo'];
        $sets   = [];
        $vals   = [];
        foreach ($campos as $c) {
            if (array_key_exists($c, $data)) {
                $sets[] = "$c = ?";
                $vals[] = $data[$c];
            }
        }
        if (isset($data['password']) && $data['password'] !== '') {
            $sets[] = "password_hash = ?";
            $vals[] = password_hash($data['password'], PASSWORD_BCRYPT, ['cost' => 12]);
        }
        $vals[] = $id;
        $this->query("UPDATE usuarios SET " . implode(', ', $sets) . " WHERE id = ?", $vals);
    }

    public function eliminar(int $id): void {
        $this->query("UPDATE usuarios SET activo = 0 WHERE id = ?", [$id]);
    }

    public function getRoles(): array {
        return $this->query("SELECT * FROM roles")->fetchAll();
    }

    public function getResidentes(): array {
        return $this->query(
            "SELECT u.id, u.nombre, u.apellido,
                    hp.apartamento_id,
                    hp.tipo_relacion,
                    a.numero AS numero_apto,
                    t.nombre AS torre_nombre
             FROM usuarios u
             JOIN roles r ON r.id = u.rol_id AND r.nombre = 'residente'
             LEFT JOIN historial_propiedad hp ON hp.usuario_id = u.id AND hp.fecha_fin IS NULL
             LEFT JOIN apartamentos a ON a.id = hp.apartamento_id
             LEFT JOIN torres t ON t.id = a.torre_id
             WHERE u.activo = 1
             ORDER BY hp.tipo_relacion, u.nombre, u.apellido"
        )->fetchAll();
    }
}
