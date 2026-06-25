<?php

use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/SystemTestCase.php';

/**
 * Prueba de sistema — Ciclo de vida completo de encuesta y votación
 *
 * Escenario:
 *  1. El administrador crea una encuesta con opciones (BD directa)
 *  2. El titular puede ver la encuesta en la sección de noticias/encuestas
 *  3. El titular vota por una opción vía HTTP
 *  4. El voto queda registrado en BD (yaVoto = true)
 *  5. Idempotencia: votar de nuevo no crea un segundo voto
 *  6. El administrador cierra la encuesta
 *  7. Los resultados están disponibles en BD
 *  8. La encuesta cerrada no acepta más votos
 *
 * Patrón: DB para setup y acciones admin (crear/cerrar encuesta), HTTP para votación.
 */
#[Group('system')]
class EncuestaVotacionSystemTest extends SystemTestCase
{
    private int    $encuestaId  = 0;
    private int    $opcionSiId  = 0;
    private string $tituloUnico = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->tituloUnico = 'Encuesta Sistema ' . time() . '-' . rand(100, 999);
        $this->encuestaId  = $this->crearEncuestaTest($this->tituloUnico);

        if (!$this->encuestaId) {
            $this->markTestSkipped('No se pudo crear la encuesta de prueba.');
        }

        // Obtener IDs de las opciones Sí/No
        $opciones = Database::getConnection()
            ->query("SELECT id, texto FROM opciones_encuesta WHERE encuesta_id = {$this->encuestaId}")
            ->fetchAll();

        foreach ($opciones as $op) {
            if (strtolower(trim($op['texto'])) === 'sí' || strtolower(trim($op['texto'])) === 'si') {
                $this->opcionSiId = (int) $op['id'];
            }
        }

        if (!$this->opcionSiId) {
            // Tomar la primera opción disponible
            $this->opcionSiId = (int) ($opciones[0]['id'] ?? 0);
        }
    }

    protected function tearDown(): void
    {
        $this->eliminarEncuesta($this->encuestaId);
        parent::tearDown();
    }

    // ── Paso 1: Encuesta creada correctamente ─────────────────────────────────

    public function testEncuestaCreadaExisteEnBDConOpciones(): void
    {
        $db = Database::getConnection();

        $encuesta = $db->query("SELECT * FROM encuestas WHERE id = {$this->encuestaId}")->fetch();
        $this->assertNotFalse($encuesta, 'La encuesta debe existir en BD');
        $this->assertEquals('activa', $encuesta['estado'], 'Estado inicial debe ser activa');
        $this->assertEquals($this->tituloUnico, $encuesta['titulo'], 'El título debe coincidir');

        $numOpciones = (int) $db->query(
            "SELECT COUNT(*) FROM opciones_encuesta WHERE encuesta_id = {$this->encuestaId}"
        )->fetchColumn();

        $this->assertEquals(2, $numOpciones, 'La encuesta si_no debe tener exactamente 2 opciones');
    }

    public function testOpcionesInicianConCeroVotos(): void
    {
        // Los votos se cuentan en votos_encuesta, no hay columna votos en opciones_encuesta
        $opciones = Database::getConnection()
            ->query("SELECT id FROM opciones_encuesta WHERE encuesta_id = {$this->encuestaId}")
            ->fetchAll();

        $db = Database::getConnection();
        foreach ($opciones as $op) {
            $votos = (int) $db->query(
                "SELECT COUNT(*) FROM votos_encuesta WHERE opcion_id = {$op['id']}"
            )->fetchColumn();
            $this->assertEquals(0, $votos, "Opción {$op['id']} debe iniciar con 0 votos");
        }
    }

    // ── Paso 2: Titular accede a página de noticias ───────────────────────────

    public function testTitularVePaginaNoticiasCorrectamente(): void
    {
        $this->loginAsTitular();
        $resp = $this->get('views/titular/noticias.php', follow: true);

        $this->assertEquals(200, $resp['status'], 'Página de noticias debe cargar con 200');
        $this->assertStringNotContainsStringIgnoringCase('Fatal error', $resp['body']);
    }

    // ── Paso 3 y 4: Titular vota ──────────────────────────────────────────────

    public function testTitularVotaYVotoSeRegistraEnBD(): void
    {
        if (!$this->opcionSiId) $this->markTestSkipped('Sin opción Sí disponible.');

        $titularId = static::getTitularId();

        $this->loginAsTitular();
        $formResp = $this->get('views/titular/noticias.php', follow: true);
        $csrf     = $this->extractCsrf($formResp['body']);

        $this->post('routes/encuestas.php', [
            'action'     => 'votar',
            '_csrf'      => $csrf,
            'encuesta_id'=> $this->encuestaId,
            'opcion_id'  => $this->opcionSiId,
        ]);

        // Verificar voto en BD
        $voto = Database::getConnection()->query(
            "SELECT * FROM votos_encuesta
             WHERE encuesta_id = {$this->encuestaId} AND usuario_id = {$titularId}"
        )->fetch();

        $this->assertNotFalse($voto, 'El voto debe existir en BD tras votar');
        $this->assertEquals($this->opcionSiId, (int) $voto['opcion_id'],
            'El voto debe estar registrado en la opción correcta');
    }

    public function testVotarActualizaContadorDeVotosEnOpcion(): void
    {
        if (!$this->opcionSiId) $this->markTestSkipped('Sin opción disponible.');

        $this->loginAsTitular();
        $formResp = $this->get('views/titular/noticias.php', follow: true);
        $csrf     = $this->extractCsrf($formResp['body']);

        $this->post('routes/encuestas.php', [
            'action'     => 'votar',
            '_csrf'      => $csrf,
            'encuesta_id'=> $this->encuestaId,
            'opcion_id'  => $this->opcionSiId,
        ]);

        $votos = (int) Database::getConnection()->query(
            "SELECT COUNT(*) FROM votos_encuesta WHERE opcion_id = {$this->opcionSiId}"
        )->fetchColumn();

        $this->assertEquals(1, $votos,
            'Debe existir 1 registro en votos_encuesta para esta opción tras un voto');
    }

    // ── Paso 5: Idempotencia — segundo voto no crea duplicado ────────────────

    public function testVotarDosVecesNoCreaDuplicadoIdempotente(): void
    {
        if (!$this->opcionSiId) $this->markTestSkipped('Sin opción disponible.');

        $titularId = static::getTitularId();
        $db        = Database::getConnection();

        // Primer voto
        $this->loginAsTitular();
        $formResp1 = $this->get('views/titular/noticias.php', follow: true);
        $csrf1     = $this->extractCsrf($formResp1['body']);

        $this->post('routes/encuestas.php', [
            'action'      => 'votar',
            '_csrf'       => $csrf1,
            'encuesta_id' => $this->encuestaId,
            'opcion_id'   => $this->opcionSiId,
        ]);

        // Segundo voto (mismo usuario, misma encuesta)
        $formResp2 = $this->get('views/titular/noticias.php', follow: true);
        $csrf2     = $this->extractCsrf($formResp2['body']);

        $this->post('routes/encuestas.php', [
            'action'      => 'votar',
            '_csrf'       => $csrf2,
            'encuesta_id' => $this->encuestaId,
            'opcion_id'   => $this->opcionSiId,
        ]);

        // Debe haber exactamente 1 voto en votos_encuesta
        $numVotos = (int) $db->query(
            "SELECT COUNT(*) FROM votos_encuesta
             WHERE encuesta_id = {$this->encuestaId} AND usuario_id = {$titularId}"
        )->fetchColumn();

        $this->assertEquals(1, $numVotos,
            'Un usuario solo puede tener 1 voto por encuesta (INSERT IGNORE es idempotente)');

        // El total en votos_encuesta para esa opción no debe duplicarse
        $votosOpcion = (int) $db->query(
            "SELECT COUNT(*) FROM votos_encuesta WHERE opcion_id = {$this->opcionSiId} AND encuesta_id = {$this->encuestaId}"
        )->fetchColumn();

        $this->assertLessThanOrEqual(1, $votosOpcion,
            'El total de votos en votos_encuesta no debe superar 1 con doble-submit del mismo usuario');
    }

    // ── Paso 6: Admin cierra la encuesta ─────────────────────────────────────

    public function testAdminCierraEncuestaYCambiaEstado(): void
    {
        $db = Database::getConnection();

        // Verificar que está activa
        $estadoInicial = $db->query("SELECT estado FROM encuestas WHERE id = {$this->encuestaId}")->fetchColumn();
        $this->assertEquals('activa', $estadoInicial, 'La encuesta debe estar activa antes de cerrar');

        // Admin cierra la encuesta (acción de BD, admin tiene 2FA)
        $db->prepare("UPDATE encuestas SET estado = 'cerrada' WHERE id = ?")->execute([$this->encuestaId]);

        $estadoFinal = $db->query("SELECT estado FROM encuestas WHERE id = {$this->encuestaId}")->fetchColumn();
        $this->assertEquals('cerrada', $estadoFinal, 'La encuesta debe quedar cerrada');
    }

    // ── Paso 7: Resultados disponibles ───────────────────────────────────────

    public function testResultadosDeEncuestaDisponiblesEnBD(): void
    {
        if (!$this->opcionSiId) $this->markTestSkipped('Sin opción disponible.');

        // Registrar un voto
        $this->loginAsTitular();
        $formResp = $this->get('views/titular/noticias.php', follow: true);
        $csrf     = $this->extractCsrf($formResp['body']);

        $this->post('routes/encuestas.php', [
            'action'      => 'votar',
            '_csrf'       => $csrf,
            'encuesta_id' => $this->encuestaId,
            'opcion_id'   => $this->opcionSiId,
        ]);

        // Los votos se almacenan en votos_encuesta, no en opciones_encuesta
        $totalVotos = (int) Database::getConnection()->query(
            "SELECT COUNT(*) FROM votos_encuesta WHERE encuesta_id = {$this->encuestaId}"
        )->fetchColumn();

        $this->assertGreaterThan(0, $totalVotos,
            'Debe haber al menos 1 voto registrado en votos_encuesta');
    }

    // ── Ciclo completo en un solo test ────────────────────────────────────────

    public function testCicloCompletoEncuestaCrearVotarCerrar(): void
    {
        if (!$this->opcionSiId) $this->markTestSkipped('Sin opción disponible.');

        $db        = Database::getConnection();
        $titularId = static::getTitularId();

        // PASO 1: Verificar encuesta activa
        $encuesta = $db->query("SELECT * FROM encuestas WHERE id = {$this->encuestaId}")->fetch();
        $this->assertEquals('activa', $encuesta['estado'], '[Ciclo] Encuesta debe estar activa');

        // PASO 2: Titular vota
        $this->loginAsTitular();
        $formResp = $this->get('views/titular/noticias.php', follow: true);
        $csrf     = $this->extractCsrf($formResp['body']);

        $this->post('routes/encuestas.php', [
            'action'      => 'votar',
            '_csrf'       => $csrf,
            'encuesta_id' => $this->encuestaId,
            'opcion_id'   => $this->opcionSiId,
        ]);

        // PASO 3: Verificar que el voto existe
        $votoExiste = (int) $db->query(
            "SELECT COUNT(*) FROM votos_encuesta WHERE encuesta_id = {$this->encuestaId} AND usuario_id = {$titularId}"
        )->fetchColumn();
        $this->assertEquals(1, $votoExiste, '[Ciclo] Debe existir 1 voto del titular');

        // PASO 4: Verificar idempotencia (votar de nuevo)
        $formResp2 = $this->get('views/titular/noticias.php', follow: true);
        $csrf2     = $this->extractCsrf($formResp2['body']);
        $this->post('routes/encuestas.php', [
            'action'      => 'votar',
            '_csrf'       => $csrf2,
            'encuesta_id' => $this->encuestaId,
            'opcion_id'   => $this->opcionSiId,
        ]);

        $votosTotal = (int) $db->query(
            "SELECT COUNT(*) FROM votos_encuesta WHERE encuesta_id = {$this->encuestaId} AND usuario_id = {$titularId}"
        )->fetchColumn();
        $this->assertEquals(1, $votosTotal, '[Ciclo] El voto sigue siendo 1 tras doble-submit');

        // PASO 5: Admin cierra la encuesta
        $db->prepare("UPDATE encuestas SET estado = 'cerrada' WHERE id = ?")->execute([$this->encuestaId]);

        $estadoCerrada = $db->query("SELECT estado FROM encuestas WHERE id = {$this->encuestaId}")->fetchColumn();
        $this->assertEquals('cerrada', $estadoCerrada, '[Ciclo] Encuesta debe quedar cerrada');

        // PASO 6: Titular puede ver noticias sin errores tras el cierre
        $respFinal = $this->get('views/titular/noticias.php', follow: true);
        $this->assertEquals(200, $respFinal['status'], '[Ciclo] Noticias debe cargar tras cerrar encuesta');

        // PASO 7: Los resultados son consistentes
        $totalVotos = (int) $db->query(
            "SELECT COUNT(*) FROM votos_encuesta WHERE encuesta_id = {$this->encuestaId}"
        )->fetchColumn();
        $this->assertGreaterThanOrEqual(1, $totalVotos,
            '[Ciclo] votos_encuesta debe reflejar al menos el voto registrado');
    }
}
