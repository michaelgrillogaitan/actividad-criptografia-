<?php

use PHPUnit\Framework\TestCase;

/**
 * Pruebas de integración — TicketModel
 *
 * Requiere BD habbit activa con al menos un usuario activo
 * y al menos una categoría de ticket.
 *
 * Cobertura:
 *  - crear() devuelve ID positivo
 *  - getCategorias() devuelve lista con campos esperados
 *  - getCategorias($rol) filtra por rol
 *  - perteneceAUsuario() true cuando el usuario es el creador
 *  - perteneceAUsuario() false cuando el usuario no es el creador
 *  - getConPropietario() devuelve los campos principales del ticket y del creador
 *  - agregarComentario() no lanza excepción
 *  - getComentariosPorTickets([]) devuelve array vacío inmediatamente
 *  - getTodos() devuelve array (sin filtros)
 */
class TicketModelTest extends TestCase
{
    private TicketModel $tm;
    private PDO         $db;
    private ?int        $usuarioId   = null;
    private ?int        $categoriaId = null;

    protected function setUp(): void
    {
        $this->tm = new TicketModel();
        $this->db = Database::getConnection();
        $this->db->beginTransaction();

        $user = $this->db->query("SELECT id FROM usuarios WHERE activo = 1 LIMIT 1")->fetch();
        $cat  = $this->db->query("SELECT id FROM categorias_ticket LIMIT 1")->fetch();

        $this->usuarioId   = $user ? (int) $user['id'] : null;
        $this->categoriaId = $cat  ? (int) $cat['id']  : null;
    }

    protected function tearDown(): void
    {
        if ($this->db->inTransaction()) {
            $this->db->rollBack();
        }
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function skipSinDatos(): void
    {
        if (!$this->usuarioId || !$this->categoriaId) {
            $this->markTestSkipped('BD sin usuario activo o sin categorías — prueba omitida.');
        }
    }

    private function crearTicket(array $extra = []): int
    {
        return $this->tm->crear(array_merge([
            'creado_por'   => $this->usuarioId,
            'categoria_id' => $this->categoriaId,
            'titulo'       => 'Ticket test PHPUnit',
            'descripcion'  => 'Descripción de prueba',
            'prioridad'    => 'media',
        ], $extra));
    }

    // ── crear() ───────────────────────────────────────────────────────────────

    public function testCrearDevuelveIdPositivo(): void
    {
        $this->skipSinDatos();
        $this->assertGreaterThan(0, $this->crearTicket());
    }

    public function testTicketCreadoConPrioridadAlta(): void
    {
        $this->skipSinDatos();
        $id     = $this->crearTicket(['prioridad' => 'alta']);
        $ticket = $this->tm->getConPropietario($id);
        $this->assertNotFalse($ticket);
        $this->assertSame('alta', $ticket['prioridad']);
    }

    // ── getCategorias() ───────────────────────────────────────────────────────

    public function testGetCategoriasDevuelveArrayConCampos(): void
    {
        $categorias = $this->tm->getCategorias();

        if (empty($categorias)) {
            $this->markTestSkipped('Sin categorías en BD.');
        }

        $primera = $categorias[0];
        $this->assertArrayHasKey('id',     $primera);
        $this->assertArrayHasKey('nombre', $primera);
        $this->assertArrayHasKey('rol',    $primera);
    }

    public function testGetCategoriasFiltraPorRolTitular(): void
    {
        $todas   = $this->tm->getCategorias();
        $titular = $this->tm->getCategorias('titular');

        if (empty($todas)) {
            $this->markTestSkipped('Sin categorías en BD.');
        }

        // Todas las devueltas deben ser del rol 'titular'
        foreach ($titular as $cat) {
            $this->assertSame('titular', $cat['rol']);
        }
    }

    // ── perteneceAUsuario() ───────────────────────────────────────────────────

    public function testPerteneceAUsuarioTrue(): void
    {
        $this->skipSinDatos();
        $id = $this->crearTicket();
        $this->assertTrue($this->tm->perteneceAUsuario($id, $this->usuarioId));
    }

    public function testPerteneceAUsuarioFalse(): void
    {
        $this->skipSinDatos();
        $id = $this->crearTicket();
        $this->assertFalse($this->tm->perteneceAUsuario($id, PHP_INT_MAX));
    }

    // ── getConPropietario() ───────────────────────────────────────────────────

    public function testGetConPropietarioCamposPresentes(): void
    {
        $this->skipSinDatos();
        $id     = $this->crearTicket();
        $ticket = $this->tm->getConPropietario($id);

        $this->assertNotFalse($ticket);
        $this->assertArrayHasKey('id',             $ticket);
        $this->assertArrayHasKey('titulo',         $ticket);
        $this->assertArrayHasKey('owner_nombre',   $ticket);
        $this->assertArrayHasKey('owner_apellido', $ticket);
        $this->assertArrayHasKey('owner_email',    $ticket);
    }

    public function testGetConPropietarioIdInexistenteDevuelveFalso(): void
    {
        $this->assertFalse($this->tm->getConPropietario(PHP_INT_MAX));
    }

    // ── agregarComentario() ───────────────────────────────────────────────────

    public function testAgregarComentarioNoLanzaExcepcion(): void
    {
        $this->skipSinDatos();
        $id = $this->crearTicket();

        $this->tm->agregarComentario($id, $this->usuarioId, 'Comentario de prueba PHPUnit');

        // Si llegamos aquí sin excepción, el test pasa
        $this->assertTrue(true);
    }

    // ── getComentariosPorTickets() ────────────────────────────────────────────

    public function testGetComentariosPorTicketsArrayVacioRetornaArrayVacio(): void
    {
        $result = $this->tm->getComentariosPorTickets([]);
        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    // ── getTodos() ────────────────────────────────────────────────────────────

    public function testGetTodosDevuelveArray(): void
    {
        $result = $this->tm->getTodos();
        $this->assertIsArray($result);
    }

    public function testGetTodosFiltradoPorPrioridadDevuelveArray(): void
    {
        $result = $this->tm->getTodos(['prioridad' => 'alta']);
        $this->assertIsArray($result);
        foreach ($result as $ticket) {
            $this->assertSame('alta', $ticket['prioridad']);
        }
    }
}
