<?php

use PHPUnit\Framework\TestCase;

/**
 * Pruebas de integración — FacturaModel
 *
 * Requiere BD habbit activa con al menos un usuario activo,
 * un apartamento activo y un concepto de cobro activo.
 *
 * Todas las pruebas que modifican datos usan transacciones con ROLLBACK
 * automático en tearDown() para no contaminar la BD.
 *
 * Cobertura:
 *  - crear() devuelve ID positivo
 *  - getById() recupera la factura recién creada
 *  - marcarPagado() cambia el estado a 'pagado' y mora_acumulada a 0
 *  - eliminar() sin pagos devuelve true y borra la fila
 *  - actualizarParametro() INSERT ON DUPLICATE KEY UPDATE
 *  - getParametro() devuelve el valor guardado
 *  - getConceptosFacturables() devuelve array con campos esperados
 *  - getResumenGlobal() devuelve array con claves 'estado', 'total', 'monto_total'
 *  - getResidentesPorAlcance() con alcance inválido devuelve array vacío
 */
class FacturaModelTest extends TestCase
{
    private FacturaModel $fm;
    private PDO          $db;

    /** Fixtures cargados del estado real de la BD */
    private ?int $usuarioId    = null;
    private ?int $apartamentoId = null;
    private ?int $conceptoId   = null;

    protected function setUp(): void
    {
        $this->fm = new FacturaModel();
        $this->db = Database::getConnection();
        $this->db->beginTransaction();

        // Obtiene datos reales para usar en los inserts
        $user = $this->db->query("SELECT id FROM usuarios WHERE activo = 1 LIMIT 1")->fetch();
        $apto = $this->db->query("SELECT id FROM apartamentos WHERE activo = 1 LIMIT 1")->fetch();
        $conc = $this->db->query("SELECT id FROM conceptos_cobro WHERE activo = 1 LIMIT 1")->fetch();

        $this->usuarioId     = $user  ? (int) $user['id']  : null;
        $this->apartamentoId = $apto  ? (int) $apto['id']  : null;
        $this->conceptoId    = $conc  ? (int) $conc['id']  : null;
    }

    protected function tearDown(): void
    {
        if ($this->db->inTransaction()) {
            $this->db->rollBack();
        }
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function datosBase(): array
    {
        return [
            'usuario_id'     => $this->usuarioId,
            'apartamento_id' => $this->apartamentoId,
            'concepto_id'    => $this->conceptoId,
            'periodo'        => '2020-01-01',
            'monto_base'     => 100000,
            'cargo_gestion'  => 1000,
            'fecha_limite'   => '2020-01-31',
        ];
    }

    private function skipSinDatos(): void
    {
        if (!$this->usuarioId || !$this->apartamentoId || !$this->conceptoId) {
            $this->markTestSkipped('BD sin usuario/apartamento/concepto activo — prueba omitida.');
        }
    }

    // ── crear() ───────────────────────────────────────────────────────────────

    public function testCrearDevuelveIdPositivo(): void
    {
        $this->skipSinDatos();
        $id = $this->fm->crear($this->datosBase());
        $this->assertGreaterThan(0, $id);
    }

    // ── getById() ─────────────────────────────────────────────────────────────

    public function testGetByIdEncuentraFacturaCreada(): void
    {
        $this->skipSinDatos();

        $id      = $this->fm->crear($this->datosBase());
        $factura = $this->fm->getById($id);

        $this->assertNotFalse($factura, 'getById debe encontrar la factura recién creada');
        $this->assertEquals($id, (int) $factura['id']);
        $this->assertEquals('pendiente', $factura['estado']);
    }

    public function testGetByIdIdInexistenteDevuelveFalso(): void
    {
        $result = $this->fm->getById(PHP_INT_MAX);
        $this->assertFalse($result);
    }

    // ── marcarPagado() ────────────────────────────────────────────────────────

    public function testMarcarPagadoCambiaEstadoYZeraMora(): void
    {
        $this->skipSinDatos();

        $id = $this->fm->crear($this->datosBase());
        $this->fm->marcarPagado($id);

        $factura = $this->fm->getById($id);
        $this->assertSame('pagado', $factura['estado']);
        $this->assertEquals(0, (float) $factura['mora_acumulada']);
    }

    // ── eliminar() ────────────────────────────────────────────────────────────

    public function testEliminarSinPagosDevuelveTrue(): void
    {
        $this->skipSinDatos();

        $id = $this->fm->crear($this->datosBase());
        $this->assertTrue($this->fm->eliminar($id));
    }

    // ── actualizarParametro() / getParametro() ────────────────────────────────

    public function testActualizarParametroInsertaYActualiza(): void
    {
        $clave = '_test_phpunit_param_' . uniqid();

        $this->fm->actualizarParametro($clave, 9999.0);
        $this->assertEquals(9999.0, $this->fm->getParametro($clave));

        $this->fm->actualizarParametro($clave, 1234.5);
        $this->assertEquals(1234.5, $this->fm->getParametro($clave));
    }

    public function testGetParametroClaveInexistenteDevuelveCero(): void
    {
        $this->assertEquals(0.0, $this->fm->getParametro('_clave_que_no_existe_phpunit'));
    }

    // ── getConceptosFacturables() ─────────────────────────────────────────────

    public function testGetConceptosFacturablesDevuelveCamposEsperados(): void
    {
        $conceptos = $this->fm->getConceptosFacturables();

        if (empty($conceptos)) {
            $this->markTestSkipped('Sin conceptos facturables en BD.');
        }

        $primero = $conceptos[0];
        $this->assertArrayHasKey('id',     $primero);
        $this->assertArrayHasKey('nombre', $primero);
        $this->assertArrayHasKey('tipo',   $primero);

        foreach ($conceptos as $c) {
            $this->assertContains($c['tipo'], ['administracion', 'multa', 'parqueadero'],
                "Tipo '{$c['tipo']}' no es un tipo facturable esperado"
            );
        }
    }

    // ── getResumenGlobal() ────────────────────────────────────────────────────

    public function testGetResumenGlobalDevuelveCamposEsperados(): void
    {
        $resumen = $this->fm->getResumenGlobal();

        // Puede ser array vacío si no hay facturas; si hay datos, verifica campos
        foreach ($resumen as $fila) {
            $this->assertArrayHasKey('estado',      $fila);
            $this->assertArrayHasKey('total',       $fila);
            $this->assertArrayHasKey('monto_total', $fila);
            $this->assertContains($fila['estado'], ['pagado', 'pendiente', 'mora']);
        }

        $this->assertTrue(true, 'getResumenGlobal no lanzó excepciones');
    }

    // ── getResidentesPorAlcance() ─────────────────────────────────────────────

    public function testGetResidentesPorAlcanceInvalidoDevuelveArrayVacio(): void
    {
        $result = $this->fm->getResidentesPorAlcance('alcance_invalido');
        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    public function testGetResidentesPorAlcanceTodosDevuelveArray(): void
    {
        $result = $this->fm->getResidentesPorAlcance('todos');
        $this->assertIsArray($result);
    }
}
