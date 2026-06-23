<?php

use PHPUnit\Framework\TestCase;

/**
 * Pruebas unitarias — XlsxWriter
 *
 * Cobertura:
 *  - build() produce bytes con magic bytes ZIP válidos (PK\x03\x04)
 *  - addRow sin hoja previa auto-crea hoja
 *  - setColumnTypes sin hoja previa no falla
 *  - Múltiples hojas generan archivo más grande que una sola
 *  - Filas bold y normales generan ZIP válido
 *  - Strings duplicados no corrompen el ZIP (deduplicación sharedStrings)
 *  - Caracteres UTF-8 en celdas no corrompen el ZIP
 *  - Dos builds con la misma data producen el mismo tamaño
 */
class XlsxWriterTest extends TestCase
{
    /** Invoca el método privado build() vía Reflection */
    private function build(XlsxWriter $xlsx): string
    {
        $method = (new ReflectionClass($xlsx))->getMethod('build');
        $method->setAccessible(true);
        return $method->invoke($xlsx);
    }

    // ── Estructura ZIP ────────────────────────────────────────────────────────

    public function testBuildProduceZipConMagicBytes(): void
    {
        $xlsx = new XlsxWriter();
        $xlsx->addSheet('Hoja1');
        $xlsx->addRow(['A', 'B', 'C']);

        $bytes = $this->build($xlsx);

        $this->assertStringStartsWith("PK\x03\x04", $bytes, 'El resultado debe comenzar con los magic bytes ZIP');
    }

    public function testBuildProduceMasDe1000Bytes(): void
    {
        $xlsx = new XlsxWriter();
        $xlsx->addSheet('Test');
        $xlsx->addRow([1, 2, 3]);

        $this->assertGreaterThan(1000, strlen($this->build($xlsx)));
    }

    public function testHojaVaciaNoCrash(): void
    {
        $xlsx = new XlsxWriter();
        $xlsx->addSheet('Vacía');

        $bytes = $this->build($xlsx);

        $this->assertNotEmpty($bytes);
        $this->assertStringStartsWith("PK\x03\x04", $bytes);
    }

    // ── addRow / addSheet ──────────────────────────────────────────────────────

    public function testAddRowSinHojaPreviaAutoCreaSinFalla(): void
    {
        $xlsx = new XlsxWriter();
        $xlsx->addRow(['dato']); // sin addSheet previo

        $bytes = $this->build($xlsx);

        $this->assertStringStartsWith("PK\x03\x04", $bytes, 'addRow sin hoja auto-crea hoja y genera ZIP válido');
    }

    public function testSetColumnTypesSinHojaNoCrash(): void
    {
        $xlsx = new XlsxWriter();
        $xlsx->setColumnTypes(['string', 'currency']);
        $xlsx->addRow(['Concepto', 150000.0]);

        $this->assertStringStartsWith("PK\x03\x04", $this->build($xlsx));
    }

    public function testFilasBoldYNormalGeneranZip(): void
    {
        $xlsx = new XlsxWriter();
        $xlsx->addSheet('Test');
        $xlsx->addRow(['Encabezado A', 'Encabezado B'], bold: true);
        $xlsx->addRow(['Dato 1', 'Dato 2'], bold: false);

        $this->assertStringStartsWith("PK\x03\x04", $this->build($xlsx));
    }

    // ── Múltiples hojas ───────────────────────────────────────────────────────

    public function testTresHojasMayorTamanoQueUna(): void
    {
        $tres = new XlsxWriter();
        $tres->addSheet('A'); $tres->addRow(['x', 'y']);
        $tres->addSheet('B'); $tres->addRow(['a', 'b']);
        $tres->addSheet('C'); $tres->addRow(['1', '2']);

        $una = new XlsxWriter();
        $una->addSheet('A'); $una->addRow(['x', 'y']);

        $this->assertGreaterThan(
            strlen($this->build($una)),
            strlen($this->build($tres)),
            '3 hojas debe producir un archivo más grande que 1 hoja'
        );
    }

    // ── Tipos de columna ──────────────────────────────────────────────────────

    public function testTodosLosTiposDeColumna(): void
    {
        $xlsx = new XlsxWriter();
        $xlsx->addSheet('Reporte');
        $xlsx->setColumnTypes(['string', 'string', 'number', 'currency', 'currency']);
        $xlsx->addRow(['Concepto', 'Tipo', 5, 150000.0, 155000.0], bold: true);
        $xlsx->addRow(['Administración', 'admin', 3, 50000.0, 51000.0]);

        $this->assertStringStartsWith("PK\x03\x04", $this->build($xlsx));
    }

    // ── Deduplicación de strings (sharedStrings) ──────────────────────────────

    public function testStringsDuplicadosNoCorrompenZip(): void
    {
        $xlsx = new XlsxWriter();
        $xlsx->addSheet('Test');
        $xlsx->addRow(['Mismo', 'Mismo', 'Mismo']);
        $xlsx->addRow(['Mismo', 'Otro', 'Mismo']);

        $this->assertStringStartsWith(
            "PK\x03\x04",
            $this->build($xlsx),
            'Strings duplicados no deben corromper el ZIP'
        );
    }

    // ── UTF-8 ─────────────────────────────────────────────────────────────────

    public function testCaracteresUtf8NoCorrumpenZip(): void
    {
        $xlsx = new XlsxWriter();
        $xlsx->addSheet('Español');
        $xlsx->addRow(['Ñoño', 'Administración', 'Año 2024', 'Tildes: áéíóú']);

        $this->assertStringStartsWith("PK\x03\x04", $this->build($xlsx));
    }

    // ── Consistencia ──────────────────────────────────────────────────────────

    public function testDosBuildsMismaDataMismoTamano(): void
    {
        $crear = function (): XlsxWriter {
            $xlsx = new XlsxWriter();
            $xlsx->addSheet('Hoja');
            $xlsx->addRow(['Col A', 'Col B', 'Col C'], bold: true);
            $xlsx->addRow(['Val 1', 'Val 2', 'Val 3']);
            return $xlsx;
        };

        $this->assertEquals(
            strlen($this->build($crear())),
            strlen($this->build($crear())),
            'Dos builds con misma data deben producir el mismo tamaño'
        );
    }
}
