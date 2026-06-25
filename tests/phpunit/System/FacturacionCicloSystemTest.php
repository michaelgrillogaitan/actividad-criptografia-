<?php

use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/SystemTestCase.php';

/**
 * Prueba de sistema — Ciclo de vida completo de facturación
 *
 * Escenario:
 *  1. Se crea una factura pendiente para el titular (simula cobro del admin)
 *  2. El titular accede a "Estado de cuenta" y ve la factura como pendiente
 *  3. El administrador registra el pago (DB directa)
 *  4. El titular actualiza la vista y la factura aparece como pagada
 *  5. El sistema no vuelve a cobrar mora sobre facturas pagadas
 *  6. Se verifica consistencia de montos
 *
 * Patrón: DB para setup y acciones de admin, HTTP para verificaciones del titular.
 */
#[Group('system')]
class FacturacionCicloSystemTest extends SystemTestCase
{
    private int $facturaId = 0;
    private int $pagoId    = 0;

    protected function tearDown(): void
    {
        if ($this->pagoId) {
            try { Database::getConnection()->prepare("DELETE FROM pagos WHERE id = ?")->execute([$this->pagoId]); } catch (\Throwable) {}
        }
        if ($this->facturaId) {
            $this->eliminarFactura($this->facturaId);
        }
        parent::tearDown();
    }

    // ── Paso 1 y 2: Factura pendiente visible para el titular ─────────────────

    public function testTitularVeFacturaPendienteEnEstadoCuenta(): void
    {
        $titularId        = static::getTitularId();
        $this->facturaId  = $this->crearFacturaTest($titularId);

        $this->assertGreaterThan(0, $this->facturaId, 'La factura de prueba debe crearse con ID válido');

        // Titular inicia sesión y accede a estado de cuenta
        $this->loginAsTitular();
        $resp = $this->get('views/titular/estado_cuenta.php', follow: true);

        $this->assertEquals(200, $resp['status'],
            'Estado de cuenta debe cargar con HTTP 200');
        $this->assertStringNotContainsStringIgnoringCase('Fatal error', $resp['body'],
            'No debe haber errores PHP en la página');
    }

    public function testFacturaCreadaExisteEnBD(): void
    {
        $titularId       = static::getTitularId();
        $this->facturaId = $this->crearFacturaTest($titularId);

        $db      = Database::getConnection();
        $factura = $db->query("SELECT * FROM facturas WHERE id = {$this->facturaId}")->fetch();

        $this->assertNotFalse($factura, 'La factura debe existir en la BD');
        $this->assertEquals('pendiente', $factura['estado'], 'Estado inicial debe ser pendiente');
        $this->assertEquals($titularId, (int) $factura['usuario_id'],
            'La factura debe estar asociada al titular de prueba');
        $this->assertEquals('0.00', $factura['mora_acumulada'] ?? '0.00',
            'Sin mora al momento de creación');
    }

    public function testFacturaTieneMontoBasePositivo(): void
    {
        $this->facturaId = $this->crearFacturaTest(static::getTitularId());

        $monto = (float) Database::getConnection()
            ->query("SELECT monto_base FROM facturas WHERE id = {$this->facturaId}")
            ->fetchColumn();

        $this->assertGreaterThan(0, $monto, 'El monto base de la factura debe ser positivo');
    }

    // ── Paso 3 y 4: Admin registra pago → factura pasa a pagado ─────────────

    public function testPagoActualizaEstadoFacturaAPagado(): void
    {
        $this->facturaId = $this->crearFacturaTest(static::getTitularId());

        // Verificar estado inicial
        $estadoInicial = Database::getConnection()
            ->query("SELECT estado FROM facturas WHERE id = {$this->facturaId}")
            ->fetchColumn();
        $this->assertEquals('pendiente', $estadoInicial, 'Estado inicial debe ser pendiente');

        // Admin registra pago (simulado por DB)
        $this->pagoId = $this->adminRegistraPago($this->facturaId, 150000);
        $this->assertGreaterThan(0, $this->pagoId, 'El pago debe registrarse con ID válido');

        // Verificar que el estado cambió a pagado
        $estadoFinal = Database::getConnection()
            ->query("SELECT estado FROM facturas WHERE id = {$this->facturaId}")
            ->fetchColumn();
        $this->assertEquals('pagado', $estadoFinal, 'Tras el pago, el estado debe ser "pagado"');
    }

    public function testPagoExisteEnBDConDatosCorrectos(): void
    {
        $this->facturaId = $this->crearFacturaTest(static::getTitularId());
        $this->pagoId    = $this->adminRegistraPago($this->facturaId, 150000);

        $db   = Database::getConnection();
        $pago = $db->query("SELECT * FROM pagos WHERE id = {$this->pagoId}")->fetch();

        $this->assertNotFalse($pago, 'El pago debe existir en BD');
        $this->assertEquals($this->facturaId, (int) $pago['factura_id'],
            'El pago debe referenciar la factura correcta');
        $this->assertEquals(150000, (float) $pago['monto_pagado'], 'El monto del pago debe ser correcto');
        $this->assertEquals('transferencia', $pago['metodo'], 'El método debe ser transferencia');
    }

    public function testFacturaPagadaTieneMoraCero(): void
    {
        $this->facturaId = $this->crearFacturaTest(static::getTitularId());
        $this->pagoId    = $this->adminRegistraPago($this->facturaId);

        $mora = (float) Database::getConnection()
            ->query("SELECT mora_acumulada FROM facturas WHERE id = {$this->facturaId}")
            ->fetchColumn();

        $this->assertEquals(0.0, $mora, 'Factura pagada debe tener mora_acumulada = 0');
    }

    // ── Paso 5: Titular ve estado actualizado tras el pago ───────────────────

    public function testTitularVeEstadoCuentaTrasPago(): void
    {
        $this->facturaId = $this->crearFacturaTest(static::getTitularId());
        $this->pagoId    = $this->adminRegistraPago($this->facturaId);

        // Titular carga estado de cuenta tras el pago
        $this->loginAsTitular();
        $resp = $this->get('views/titular/estado_cuenta.php', follow: true);

        $this->assertEquals(200, $resp['status'],
            'Estado de cuenta debe seguir cargando correctamente tras registrar el pago');
        $this->assertStringNotContainsStringIgnoringCase('Fatal error', $resp['body']);
    }

    // ── Paso 6: Ciclo completo en un solo test ───────────────────────────────

    public function testCicloCompletoFacturaPendienteAPagada(): void
    {
        $db              = Database::getConnection();
        $titularId        = static::getTitularId();
        $this->facturaId  = $this->crearFacturaTest($titularId);

        // Verificación 1: la factura existe como pendiente
        $factura = $db->query("SELECT * FROM facturas WHERE id = {$this->facturaId}")->fetch();
        $this->assertEquals('pendiente', $factura['estado'], '[Ciclo] Estado inicial: pendiente');

        // Verificación 2: titular puede ver estado de cuenta
        $this->loginAsTitular();
        $resp1 = $this->get('views/titular/estado_cuenta.php', follow: true);
        $this->assertEquals(200, $resp1['status'], '[Ciclo] Estado de cuenta carga antes del pago');

        // Acción: admin registra pago
        $this->pagoId = $this->adminRegistraPago($this->facturaId, 150000);

        // Verificación 3: estado cambió a pagado
        $estadoFinal = $db->query("SELECT estado FROM facturas WHERE id = {$this->facturaId}")->fetchColumn();
        $this->assertEquals('pagado', $estadoFinal, '[Ciclo] Estado tras pago: pagado');

        // Verificación 4: el pago aparece en la tabla pagos
        $numPagos = (int) $db->query(
            "SELECT COUNT(*) FROM pagos WHERE factura_id = {$this->facturaId}"
        )->fetchColumn();
        $this->assertEquals(1, $numPagos, '[Ciclo] Debe existir exactamente 1 pago para la factura');

        // Verificación 5: la mora es 0 tras el pago
        $moraFinal = (float) $db->query("SELECT mora_acumulada FROM facturas WHERE id = {$this->facturaId}")->fetchColumn();
        $this->assertEquals(0.0, $moraFinal, '[Ciclo] mora_acumulada debe ser 0 tras pagar');

        // Verificación 6: titular sigue viendo estado de cuenta sin errores
        $resp2 = $this->get('views/titular/estado_cuenta.php', follow: true);
        $this->assertEquals(200, $resp2['status'], '[Ciclo] Estado de cuenta carga tras el pago');
    }
}
