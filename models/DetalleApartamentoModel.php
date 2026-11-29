<?php
require_once __DIR__ . '/BaseModel.php';

/**
 * Todo lo que muestra la ventana de detalle de UN apartamento (mapa de torres del inicio del
 * administrador y pantalla Apartamentos). Lo sirve routes/apartamentos.php?action=detalle
 * cuando se abre la ventana.
 *
 * Antes las dos pantallas llevaban este detalle de TODOS los apartamentos dentro de la página
 * (titular, vehículos, residentes, facturas…): con 1000 apartamentos eran 1,3–1,4 MB de datos
 * que casi nunca se miraban. Ahora se pide solo el del apartamento que se abre.
 *
 * Esta versión ya no consulta facturas ni parqueaderos: la cartera y los puestos de parqueo
 * salieron del sistema. Solo quedan el titular, sus vehículos y los residentes del hogar.
 */
class DetalleApartamentoModel extends BaseModel
{
    /**
     * Todas las unidades con su titular vigente, para el mapa de torres del inicio.
     * Devuelve filas planas: torre_id, torre, apartamento_id, numero, titular_id, nombre,
     * apellido. El estado que pinta el mapa es solo ocupado / vacío.
     */
    public function getMapaTorres(): array
    {
        return $this->query(
            "SELECT t.id AS torre_id, t.nombre AS torre,
                    a.id AS apartamento_id, a.numero,
                    u.id AS titular_id, u.nombre, u.apellido
             FROM apartamentos a
             JOIN torres t ON t.id = a.torre_id
             LEFT JOIN historial_propiedad hp ON hp.apartamento_id = a.id AND hp.fecha_fin IS NULL
             LEFT JOIN usuarios u ON u.id = hp.usuario_id AND u.activo = 1
             WHERE a.activo = 1
             ORDER BY t.nombre, CAST(a.numero AS UNSIGNED), a.numero"
        )->fetchAll();
    }

    public function get(int $id): ?array
    {
        $apto = $this->query(
            "SELECT a.id, a.numero, a.area_m2, t.nombre AS torre,
                    u.id AS titular_id, u.nombre, u.apellido, u.email, u.telefono,
                    u.documento_identidad, u.tipo_vehiculo, u.placa_vehiculo
             FROM apartamentos a
             JOIN torres t ON t.id = a.torre_id
             LEFT JOIN historial_propiedad hp ON hp.apartamento_id = a.id AND hp.fecha_fin IS NULL
             LEFT JOIN usuarios u ON u.id = hp.usuario_id AND u.activo = 1
             WHERE a.id = ?
             LIMIT 1",
            [$id]
        )->fetch();
        if (!$apto) return null;

        $titularId = $apto['titular_id'] ? (int) $apto['titular_id'] : null;

        $titular = null;
        if ($titularId) {
            $vehiculos = [];
            if ($this->tablaExiste('vehiculos_usuario')) {
                $vehiculos = $this->query(
                    "SELECT tipo, placa FROM vehiculos_usuario WHERE usuario_id = ? ORDER BY tipo, id", [$titularId]
                )->fetchAll();
            }
            $titular = [
                'nombre'        => $apto['nombre'] . ' ' . $apto['apellido'],
                'email'         => $apto['email'] ?? '',
                'telefono'      => $apto['telefono'] ?? '',
                'documento'     => $apto['documento_identidad'] ?? '',
                'tipo_vehiculo' => $apto['tipo_vehiculo'] ?? 'ninguno',
                'placa'         => $apto['placa_vehiculo'],
                'vehiculos'     => $vehiculos,
            ];
        }

        $residentes = $this->query(
            "SELECT nombre, apellido, documento_identidad, telefono
             FROM residentes_hogar WHERE apartamento_id = ? AND activo = 1 ORDER BY nombre, apellido",
            [$id]
        )->fetchAll();

        return [
            'id'         => (int) $apto['id'],
            'numero'     => $apto['numero'],
            'torre'      => $apto['torre'],
            'area'       => $apto['area_m2'],
            'estado'     => $titularId ? 'ocupado' : 'vacio',
            'titular'    => $titular,
            'residentes' => $residentes,
        ];
    }
}
