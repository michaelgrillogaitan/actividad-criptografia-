<?php
require_once __DIR__ . '/BaseModel.php';

/**
 * Vehículos declarados por los usuarios (tabla vehiculos_usuario, migración v20).
 *
 * Esta versión ya no administra parqueaderos: solo guarda y consulta carros y motos.
 * Las columnas antiguas usuarios.tipo_vehiculo y usuarios.placa_vehiculo se mantienen
 * sincronizadas porque varias consultas y la importación siguen leyéndolas.
 */
class VehiculoModel extends BaseModel
{
    // Tope de vehículos por tipo que puede declarar un titular.
    public const MAX_VEHICULOS_POR_TIPO = 5;

    /** Vehículos declarados por un usuario: [['id','tipo','placa'], …]. */
    public function getVehiculos(int $usuarioId): array
    {
        if (!$this->tablaExiste('vehiculos_usuario')) return [];
        return $this->query(
            "SELECT id, tipo, placa FROM vehiculos_usuario
             WHERE usuario_id = ? ORDER BY tipo, id",
            [$usuarioId]
        )->fetchAll();
    }

    /**
     * Vehículos de TODOS los usuarios, como mapa usuario_id => [['tipo' => …, 'placa' => …], …]
     * (carros primero). Lo usan los paneles de detalle de apartamento y de usuario.
     */
    public function getVehiculosPorUsuario(): array
    {
        if (!$this->tablaExiste('vehiculos_usuario')) return [];
        $mapa = [];
        foreach ($this->query("SELECT usuario_id, tipo, placa FROM vehiculos_usuario ORDER BY usuario_id, tipo, id")->fetchAll() as $v) {
            $mapa[(int) $v['usuario_id']][] = ['tipo' => $v['tipo'], 'placa' => $v['placa']];
        }
        return $mapa;
    }

    /**
     * Reemplaza por completo la lista de vehículos del usuario.
     * $placas llega como ['carro' => [...], 'moto' => [...]]; las vacías se descartan
     * y solo se aceptan los tipos coherentes con $tipo ('carro', 'moto' o 'ambos').
     *
     * Mantiene sincronizadas `usuarios.tipo_vehiculo` y `usuarios.placa_vehiculo` (esta
     * última con la PRIMERA placa): varias consultas siguen leyendo esas columnas.
     */
    public function guardarVehiculos(int $usuarioId, string $tipo, array $placas): void
    {
        if (!in_array($tipo, ['ninguno', 'carro', 'moto', 'ambos'], true)) $tipo = 'ninguno';

        $permitidos = match ($tipo) {
            'carro' => ['carro'],
            'moto'  => ['moto'],
            'ambos' => ['carro', 'moto'],
            default => [],
        };

        $limpias = [];
        foreach ($permitidos as $t) {
            $lista = is_array($placas[$t] ?? null) ? $placas[$t] : [];
            foreach (array_slice($lista, 0, self::MAX_VEHICULOS_POR_TIPO) as $pl) {
                $pl = strtoupper(trim((string) $pl));
                if ($pl !== '') $limpias[] = [$t, substr($pl, 0, 20)];
            }
        }

        $propia = !$this->db->inTransaction();
        if ($propia) $this->db->beginTransaction();
        try {
            if ($this->tablaExiste('vehiculos_usuario')) {
                $this->query("DELETE FROM vehiculos_usuario WHERE usuario_id = ?", [$usuarioId]);
                foreach ($limpias as [$t, $pl]) {
                    $this->query(
                        "INSERT INTO vehiculos_usuario (usuario_id, tipo, placa) VALUES (?, ?, ?)",
                        [$usuarioId, $t, $pl]
                    );
                }
            }
            $this->actualizarTipoVehiculo($usuarioId, $tipo);
            $this->actualizarPlacaVehiculo($usuarioId, $limpias[0][1] ?? null);
            if ($propia) $this->db->commit();
        } catch (\Throwable $e) {
            if ($propia) $this->db->rollBack();
            throw $e;
        }
    }

    public function actualizarTipoVehiculo(int $usuarioId, string $tipo): void
    {
        $validos = ['ninguno', 'carro', 'moto', 'ambos'];
        if (!in_array($tipo, $validos, true)) $tipo = 'ninguno';
        if ($this->columnaExiste('usuarios', 'tipo_vehiculo')) {
            $this->query("UPDATE usuarios SET tipo_vehiculo = ? WHERE id = ?", [$tipo, $usuarioId]);
        }
    }

    public function actualizarPlacaVehiculo(int $usuarioId, ?string $placa): void
    {
        if ($this->columnaExiste('usuarios', 'placa_vehiculo')) {
            $valor = $placa ? strtoupper(trim($placa)) : null;
            $this->query("UPDATE usuarios SET placa_vehiculo = ? WHERE id = ?", [$valor, $usuarioId]);
        }
    }
}
