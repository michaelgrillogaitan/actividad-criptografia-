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
 */
class DetalleApartamentoModel extends BaseModel
{
    public function get(int $id): ?array
    {
        $apto = $this->query(
            "SELECT a.id, a.numero, a.area_m2, t.nombre AS torre,
                    u.id AS titular_id, u.nombre, u.apellido, u.email, u.telefono,
                    u.documento_identidad, u.dia_cobro, u.tipo_vehiculo, u.placa_vehiculo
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
        $puestos = [];
        // Mismo criterio que FacturaModel::getMapaTorres(): el estado y la deuda son los de
        // las facturas sin archivar del titular vigente.
        $estado  = 'vacio';
        $deuda   = 0.0;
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
                'dia_cobro'     => $apto['dia_cobro'],
                'tipo_vehiculo' => $apto['tipo_vehiculo'] ?? 'ninguno',
                'placa'         => $apto['placa_vehiculo'],
                'vehiculos'     => $vehiculos,
            ];
            if ($this->tablaExiste('asignaciones_parqueadero')) {
                $puestos = $this->query(
                    "SELECT p.numero, z.nombre AS zona, z.tipo
                     FROM asignaciones_parqueadero ap
                     JOIN parqueaderos p      ON p.id = ap.parqueadero_id
                     JOIN zonas_parqueadero z ON z.id = p.zona_id
                     WHERE ap.usuario_id = ? AND ap.fecha_fin IS NULL AND p.activo = 1 AND z.activo = 1
                     ORDER BY z.tipo, z.nombre, p.numero",
                    [$titularId]
                )->fetchAll();
            }
            $c = $this->query(
                "SELECT COALESCE(SUM(estado = 'mora'), 0) AS mora, COALESCE(SUM(estado = 'pendiente'), 0) AS pendiente,
                        COALESCE(SUM(estado = 'pagado'), 0) AS pagado,
                        COALESCE(SUM(CASE WHEN estado <> 'pagado' THEN total ELSE 0 END), 0) AS deuda
                 FROM facturas WHERE usuario_id = ? AND status_archivado = 0",
                [$titularId]
            )->fetch();
            $deuda  = (float) $c['deuda'];
            $estado = match (true) {
                $c['mora'] > 0      => 'mora',
                $c['pendiente'] > 0 => 'pendiente',
                $c['pagado'] > 0    => 'pagado',
                default             => 'sin_facturas',
            };
        }

        $residentes = $this->query(
            "SELECT nombre, apellido, documento_identidad, telefono
             FROM residentes_hogar WHERE apartamento_id = ? AND activo = 1 ORDER BY nombre, apellido",
            [$id]
        )->fetchAll();

        $facturas = $this->query(
            "SELECT f.periodo, f.total, f.mora_acumulada, f.estado, cc.nombre AS concepto
             FROM facturas f
             JOIN conceptos_cobro cc ON cc.id = f.concepto_id
             WHERE f.apartamento_id = ? AND f.status_archivado = 0
             ORDER BY f.periodo DESC, f.id DESC
             LIMIT 6",
            [$id]
        )->fetchAll();

        return [
            'id'         => (int) $apto['id'],
            'numero'     => $apto['numero'],
            'torre'      => $apto['torre'],
            'area'       => $apto['area_m2'],
            'estado'     => $estado,
            'deuda'      => $deuda,
            'titular'    => $titular,
            'spots'      => $puestos,
            'residentes' => $residentes,
            'facturas'   => $facturas,
        ];
    }
}
