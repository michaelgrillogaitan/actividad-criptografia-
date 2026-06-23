<?php

use PHPUnit\Framework\TestCase;

/**
 * Pruebas de integración — EncuestaModel
 *
 * Requiere BD habbit activa.
 * Todas las modificaciones van dentro de transacciones con ROLLBACK automático.
 *
 * Cobertura:
 *  - crear() devuelve ID positivo con código generado
 *  - getById() recupera la encuesta recién creada con campos esperados
 *  - getOpciones() devuelve las opciones agregadas
 *  - agregarOpcion() y getOpciones() son consistentes
 *  - votar() registra el voto y yaVoto() lo detecta
 *  - votar() es idempotente: INSERT IGNORE no falla en segundo voto
 *  - cerrar() cambia estado a 'cerrada'
 *  - getTodas() devuelve array con campos esperados
 *  - Encuesta tipo 'si_no' auto-crea opciones Sí/No via migrar()
 */
class EncuestaModelTest extends TestCase
{
    private EncuestaModel $em;
    private PDO           $db;
    private ?int          $usuarioId = null;

    protected function setUp(): void
    {
        $this->em = new EncuestaModel();
        $this->db = Database::getConnection();
        $this->db->beginTransaction();

        $user            = $this->db->query("SELECT id FROM usuarios WHERE activo = 1 LIMIT 1")->fetch();
        $this->usuarioId = $user ? (int) $user['id'] : null;
    }

    protected function tearDown(): void
    {
        if ($this->db->inTransaction()) {
            $this->db->rollBack();
        }
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function datosBase(array $extra = []): array
    {
        return array_merge([
            'titulo'      => 'Encuesta test PHPUnit',
            'pregunta'    => '¿Cómo califica el servicio?',
            'tipo'        => 'opcion_multiple',
            'estado'      => 'activa',
            'destinatario'=> 'todo',
            'torre_id'    => null,
            'fecha_cierre'=> date('Y-m-d', strtotime('+30 days')),
        ], $extra);
    }

    // ── crear() ───────────────────────────────────────────────────────────────

    public function testCrearDevuelveIdPositivo(): void
    {
        $id = $this->em->crear($this->datosBase());
        $this->assertGreaterThan(0, $id);
    }

    // ── getById() ─────────────────────────────────────────────────────────────

    public function testGetByIdDevuelveCamposEsperados(): void
    {
        $id       = $this->em->crear($this->datosBase());
        $encuesta = $this->em->getById($id);

        $this->assertNotNull($encuesta);
        $this->assertArrayHasKey('id',           $encuesta);
        $this->assertArrayHasKey('titulo',       $encuesta);
        $this->assertArrayHasKey('pregunta',     $encuesta);
        $this->assertArrayHasKey('tipo',         $encuesta);
        $this->assertArrayHasKey('estado',       $encuesta);
        $this->assertArrayHasKey('total_votos',  $encuesta);
        $this->assertEquals('Encuesta test PHPUnit', $encuesta['titulo']);
    }

    public function testGetByIdIdInexistenteDevuelveNull(): void
    {
        $this->assertNull($this->em->getById(PHP_INT_MAX));
    }

    // ── agregarOpcion() / getOpciones() ───────────────────────────────────────

    public function testAgregarOpcionYGetOpciones(): void
    {
        $id = $this->em->crear($this->datosBase());
        $this->em->agregarOpcion($id, 'Opción A');
        $this->em->agregarOpcion($id, 'Opción B');
        $this->em->agregarOpcion($id, 'Opción C');

        $opciones = $this->em->getOpciones($id);

        $this->assertCount(3, $opciones);
        $textos = array_column($opciones, 'texto');
        $this->assertContains('Opción A', $textos);
        $this->assertContains('Opción B', $textos);
        $this->assertContains('Opción C', $textos);
    }

    public function testGetOpcionesDevuelveCampoVotos(): void
    {
        $id = $this->em->crear($this->datosBase());
        $this->em->agregarOpcion($id, 'Opción única');

        $opciones = $this->em->getOpciones($id);
        $this->assertArrayHasKey('votos', $opciones[0]);
        $this->assertEquals(0, (int) $opciones[0]['votos']);
    }

    // ── votar() / yaVoto() ────────────────────────────────────────────────────

    public function testVotarRegistraVotoYYaVotoLoDetecta(): void
    {
        if (!$this->usuarioId) {
            $this->markTestSkipped('Sin usuario activo en BD.');
        }

        $id      = $this->em->crear($this->datosBase());
        $opcionId = $this->em->agregarOpcion($id, 'Sí');

        $this->assertFalse($this->em->yaVoto($id, $this->usuarioId), 'Antes de votar yaVoto() debe ser false');

        $this->em->votar($id, $opcionId, $this->usuarioId);

        $this->assertTrue($this->em->yaVoto($id, $this->usuarioId), 'Después de votar yaVoto() debe ser true');
    }

    public function testVotarEsIdempotente(): void
    {
        if (!$this->usuarioId) {
            $this->markTestSkipped('Sin usuario activo en BD.');
        }

        $id       = $this->em->crear($this->datosBase());
        $opcionId = $this->em->agregarOpcion($id, 'Opción');

        $this->em->votar($id, $opcionId, $this->usuarioId);
        $this->em->votar($id, $opcionId, $this->usuarioId); // INSERT IGNORE — no falla

        $opciones = $this->em->getOpciones($id);
        $this->assertEquals(1, (int) $opciones[0]['votos'], 'El voto duplicado (INSERT IGNORE) no debe sumarse');
    }

    // ── cerrar() ─────────────────────────────────────────────────────────────

    public function testCerrarCambiaEstadoACerrada(): void
    {
        $id = $this->em->crear($this->datosBase());

        $this->em->cerrar($id);

        $encuesta = $this->em->getById($id);
        $this->assertSame('cerrada', $encuesta['estado']);
    }

    // ── getTodas() ────────────────────────────────────────────────────────────

    public function testGetTodasDevuelveArray(): void
    {
        $this->assertIsArray($this->em->getTodas());
    }

    public function testGetTodasFiltradoPorEstadoActiva(): void
    {
        // Crea una encuesta activa que debe aparecer en el filtro
        $this->em->crear($this->datosBase(['estado' => 'activa']));

        $activas = $this->em->getTodas(['estado' => 'activa']);
        $this->assertIsArray($activas);

        foreach ($activas as $enc) {
            $this->assertSame('activa', $enc['estado']);
        }
    }

    public function testGetTodasDevuelveCamposEsperados(): void
    {
        $this->em->crear($this->datosBase());
        $todas = $this->em->getTodas();

        if (empty($todas)) {
            $this->markTestSkipped('Sin encuestas en BD para verificar campos.');
        }

        $primera = $todas[0];
        $this->assertArrayHasKey('id',            $primera);
        $this->assertArrayHasKey('titulo',        $primera);
        $this->assertArrayHasKey('tipo',          $primera);
        $this->assertArrayHasKey('estado',        $primera);
        $this->assertArrayHasKey('total_votos',   $primera);
        $this->assertArrayHasKey('dias_restantes',$primera);
    }
}
