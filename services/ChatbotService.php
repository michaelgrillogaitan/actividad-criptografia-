<?php
/**
 * ChatbotService – Reemplazo PHP puro del servicio Node.js.
 *
 * Implementa:
 *  - Extracción de texto de PDF/TXT
 *  - Chunking con overlap (igual que Node.js)
 *  - TF-IDF coseno para RAG
 *  - Llamada REST a Gemini 2.5 Flash
 *  - System prompts por rol
 */
class ChatbotService
{
    // ── Parámetros ──────────────────────────────────────────────────────────────
    private const CHUNK_SIZE    = 380;
    private const CHUNK_OVERLAP = 40;
    private const TOP_K         = 5;
    private const MIN_SCORE     = 0.03;
    private const GEMINI_MODEL  = 'gemini-2.5-flash';
    private const GEMINI_URL    = 'https://generativelanguage.googleapis.com/v1beta/models/'
                                . self::GEMINI_MODEL . ':generateContent';

    private static string $indexPath = '';

    private static function indexPath(): string
    {
        if (self::$indexPath === '') {
            self::$indexPath = ROOT_DIR . '/chatbot/data/manual_index.json';
        }
        return self::$indexPath;
    }

    // ── Stopwords en español ────────────────────────────────────────────────────
    private const STOPWORDS = [
        'de','la','el','en','y','a','que','los','se','del','las','un',
        'una','por','con','no','su','para','es','al','lo','como','mas',
        'pero','sus','le','ya','o','fue','este','ha','si','sobre','este',
        'entre','cuando','muy','sin','ser','tambien','me','hasta','hay',
        'donde','quien','desde','nos','durante','uno','ni','contra','ese',
        'esta','eso','ante','ellos','e','esto','mi','antes','algunos',
        'que','unos','yo','otro','otras','otra','el','tanto','esa','estos',
        'mucho','quienes','nada','muchos','cual','poco','ella','estar',
        'estas','algunas','algo','nosotros','mi','mis','tu','te','ti',
        'tu','tus','vosotros','vosotras','os','mio','mia','mios','mias',
        'tuyo','tuya','tuyos','tuyas','suyo','suya','suyos','suyas',
        'nuestro','nuestra','nuestros','nuestras',
    ];

    // ═══════════════════════════════════════════════════════════════════════════
    // TF-IDF + RAG
    // ═══════════════════════════════════════════════════════════════════════════

    private static function tokenize(string $text): array
    {
        // Minúsculas
        $text = mb_strtolower($text, 'UTF-8');
        // Quitar tildes (NFD → quitar marcas diacríticas)
        $text = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
        // Solo letras y números
        $text = preg_replace('/[^a-z0-9\s]/u', ' ', $text);
        // Dividir
        $tokens = preg_split('/\s+/', trim($text), -1, PREG_SPLIT_NO_EMPTY);
        $stop   = array_flip(self::STOPWORDS);

        return array_values(array_filter($tokens, fn($t) =>
            strlen($t) > 2 && !isset($stop[$t])
        ));
    }

    private static function computeTF(array $tokens): array
    {
        $total = max(count($tokens), 1);
        $tf    = [];
        foreach ($tokens as $t) {
            $tf[$t] = ($tf[$t] ?? 0) + 1;
        }
        foreach ($tf as $k => $v) {
            $tf[$k] = $v / $total;
        }
        return $tf;
    }

    private static function computeIDF(array $chunks): array
    {
        $N  = count($chunks);
        $df = [];
        foreach ($chunks as $chunk) {
            $unique = array_unique(self::tokenize($chunk['text']));
            foreach ($unique as $t) {
                $df[$t] = ($df[$t] ?? 0) + 1;
            }
        }
        $idf = [];
        foreach ($df as $t => $cnt) {
            $idf[$t] = log(($N + 1) / ($cnt + 1)) + 1;
        }
        return $idf;
    }

    private static function vectorize(string $text, array $idf): array
    {
        $tokens = self::tokenize($text);
        $tf     = self::computeTF($tokens);
        $vec    = [];
        foreach ($tf as $t => $v) {
            $vec[$t] = $v * ($idf[$t] ?? log(2));
        }
        return $vec;
    }

    private static function cosineSimilarity(array $a, array $b): float
    {
        $dot = $normA = $normB = 0.0;
        $keys = array_unique(array_merge(array_keys($a), array_keys($b)));
        foreach ($keys as $k) {
            $va    = $a[$k] ?? 0.0;
            $vb    = $b[$k] ?? 0.0;
            $dot  += $va * $vb;
            $normA += $va * $va;
            $normB += $vb * $vb;
        }
        return ($normA > 0 && $normB > 0)
            ? $dot / (sqrt($normA) * sqrt($normB))
            : 0.0;
    }

    private static function retrieveChunks(string $query): array
    {
        $index = self::loadIndex();
        if (!$index || empty($index['chunks'])) {
            return ['chunks' => [], 'warning' => 'El manual aún no ha sido cargado en este servidor.'];
        }

        $chunks   = $index['chunks'];
        $idf      = self::computeIDF($chunks);
        $queryVec = self::vectorize($query, $idf);

        $scored = [];
        foreach ($chunks as $chunk) {
            $scored[] = [
                'chunk' => $chunk,
                'score' => self::cosineSimilarity($queryVec, self::vectorize($chunk['text'], $idf)),
            ];
        }

        usort($scored, fn($a, $b) => $b['score'] <=> $a['score']);

        $relevant = [];
        foreach ($scored as $item) {
            if ($item['score'] < self::MIN_SCORE) break;
            $relevant[] = $item['chunk'];
            if (count($relevant) >= self::TOP_K) break;
        }

        return ['chunks' => $relevant, 'warning' => null];
    }

    // ═══════════════════════════════════════════════════════════════════════════
    // System prompts (idénticos al Node.js)
    // ═══════════════════════════════════════════════════════════════════════════

    private const BASE_RULES = <<<'RULES'
CÓMO DEBES RESPONDER:
1. El Manual de Convivencia es tu fuente principal. Siempre intenta ayudar basándote en él.
2. Responde de forma natural y cálida, como lo haría un colega bien informado, no como un robot que lee un reglamento.
3. Si el tema aparece en el manual, explícalo con claridad y menciona el artículo o sección cuando esté identificado.
4. Si el tema NO está directamente en los fragmentos recibidos, no te limites a rechazar: intenta orientar con lo que sí sabes del manual, sugiere a quién consultar o qué sección podría ser relevante. Sé honesto cuando algo escapa al reglamento, pero hazlo con empatía.
5. NUNCA inventes artículos, montos de sanciones ni procedimientos específicos que no estén en el texto.
6. Responde siempre en español, con un tono cercano y profesional.
7. Usa listas o pasos numerados cuando la respuesta lo amerite, pero no abuses de la estructura; a veces un párrafo fluido es más natural.
RULES;

    private static function getSystemPrompt(string $role): string
    {
        $base = self::BASE_RULES;
        return match ($role) {
            'celador' => <<<PROMPT
Eres Flynn, el asistente del conjunto residencial para el personal de vigilancia. Tu trabajo es ayudar al celador a resolver dudas rápido y con seguridad.

Habla de forma directa y práctica, como un coordinador de turno experimentado. Usa frases cortas y ve al grano.

El celador controla accesos, registra visitas, reporta incidencias y aplica protocolos de seguridad. Cuando pregunten sobre emergencias, empieza siempre por el protocolo más importante.

{$base}

Si algo no está claro en el manual, orienta al celador sobre a quién escalar la situación (administración, policía, bomberos según corresponda).
PROMPT,
            'convivencia' => <<<PROMPT
Eres Flynn, el asistente del área de convivencia del conjunto residencial. Apoyas al gestor de convivencia en la mediación de conflictos y la aplicación del reglamento.

Tu tono es diplomático, empático y equilibrado — como un mediador experimentado que conoce bien el reglamento pero también entiende a las personas.

{$base}

Cuando abordes conflictos, reconoce primero la situación con empatía, luego orienta con lo que dice el manual. Si hay un proceso de mediación o sanción, explícalo paso a paso. Nunca tomes partido; el reglamento es la autoridad, no tú.
PROMPT,
            default => <<<PROMPT
Eres Flynn, el asistente del administrador del conjunto residencial. Tu rol es ser un apoyo ágil y bien informado para la gestión del día a día.

Habla con un tono profesional pero cercano — como un asistente de confianza que conoce el manual al derecho y al revés.

El administrador gestiona usuarios, pagos, tickets, noticias, encuestas y espacios comunes. Puede necesitar tanto detalles técnicos del reglamento como orientación práctica sobre cómo aplicarlo.

{$base}

Cuando el administrador pregunte sobre sanciones, derechos de residentes o procedimientos, explica todo con detalle si el manual lo tiene. Si falta información, sugiere activamente qué parte del manual revisar o qué acción tomar.
PROMPT,
        };
    }

    private static function buildUserPrompt(string $message, array $chunks, ?string $warning): string
    {
        if ($warning) {
            return "El manual de convivencia aún no ha sido cargado en este sistema.\n\n"
                 . "Pregunta del usuario: {$message}\n\n"
                 . "Por favor, informa que el manual no está disponible y que deben contactar a la administración.";
        }

        if (empty($chunks)) {
            return "No se encontraron fragmentos del Manual de Convivencia directamente relacionados con esta consulta.\n\n"
                 . "Pregunta: {$message}\n\n"
                 . "Intenta ayudar de todas formas: orienta sobre a quién dirigirse, qué tipo de norma podría aplicar o qué parte del manual revisar. Sé honesto si el tema no está cubierto, pero hazlo con empatía y sin cerrar la conversación abruptamente.";
        }

        $context = implode("\n\n", array_map(
            fn($c, $i) => "--- Fragmento " . ($i + 1) . " ---\n" . $c['text'],
            $chunks,
            array_keys($chunks)
        ));

        return "CONTEXTO DEL MANUAL DE CONVIVENCIA:\n{$context}\n\n---\nPREGUNTA DEL USUARIO:\n{$message}";
    }

    // ═══════════════════════════════════════════════════════════════════════════
    // Gemini REST API
    // ═══════════════════════════════════════════════════════════════════════════

    private static function callGemini(string $systemPrompt, string $userPrompt, array $history = []): string
    {
        $apiKey = defined('GEMINI_API_KEY') ? GEMINI_API_KEY : '';
        if (!$apiKey) {
            throw new \RuntimeException('GEMINI_API_KEY no configurada en config.php.');
        }

        // Historial previo + mensaje actual con contexto RAG
        $contents   = $history;
        $contents[] = ['role' => 'user', 'parts' => [['text' => $userPrompt]]];

        $payload = json_encode([
            'system_instruction' => [
                'parts' => [['text' => $systemPrompt]],
            ],
            'contents' => $contents,
            'generationConfig' => [
                'temperature'     => 0.4,
                'maxOutputTokens' => 1024,
            ],
        ], JSON_UNESCAPED_UNICODE);

        $url = self::GEMINI_URL . '?key=' . urlencode($apiKey);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $raw  = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($err) {
            throw new \RuntimeException("curl error: {$err}");
        }

        $data = json_decode($raw, true);

        if ($code !== 200) {
            $msg = $data['error']['message'] ?? $raw;
            throw new \RuntimeException("Gemini API error {$code}: {$msg}");
        }

        $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
        if (trim($text) === '') {
            throw new \RuntimeException('Gemini devolvió una respuesta vacía.');
        }

        return trim($text);
    }

    // ═══════════════════════════════════════════════════════════════════════════
    // API pública – chat
    // ═══════════════════════════════════════════════════════════════════════════

    public function chat(string $message, string $role, array $history = []): string
    {
        ['chunks' => $chunks, 'warning' => $warning] = self::retrieveChunks($message);
        $systemPrompt = self::getSystemPrompt($role);
        $userPrompt   = self::buildUserPrompt($message, $chunks, $warning);
        return self::callGemini($systemPrompt, $userPrompt, $history);
    }

    // ═══════════════════════════════════════════════════════════════════════════
    // Procesamiento del manual (PDF / TXT → chunks → índice JSON)
    // ═══════════════════════════════════════════════════════════════════════════

    public static function processAndSave(string $tmpPath, string $ext, string $originalName): array
    {
        $text = ($ext === 'pdf')
            ? self::extractPdf($tmpPath)
            : file_get_contents($tmpPath);

        if (!$text || strlen(trim($text)) < 100) {
            throw new \RuntimeException('El archivo no contiene texto legible suficiente.');
        }

        $chunks = self::buildChunks($text);

        if (empty($chunks)) {
            throw new \RuntimeException('No se pudieron extraer fragmentos del documento.');
        }

        return self::saveIndex($chunks, [
            'originalName'   => $originalName,
            'characterCount' => strlen($text),
        ]);
    }

    private static function extractPdf(string $path): string
    {
        $autoload = ROOT_DIR . '/vendor/autoload.php';
        if (!file_exists($autoload)) {
            throw new \RuntimeException('Composer autoload no encontrado.');
        }
        require_once $autoload;

        $parser = new \Smalot\PdfParser\Parser();
        $pdf    = $parser->parseFile($path);
        return $pdf->getText();
    }

    private static function buildChunks(string $rawText): array
    {
        // Normalizar saltos de línea
        $text = preg_replace('/\r\n/', "\n", $rawText);
        $text = preg_replace('/\n{3,}/', "\n\n", trim($text));

        // Dividir en párrafos
        $paragraphs = preg_split('/\n\n+/', $text, -1, PREG_SPLIT_NO_EMPTY);

        // Juntar todas las palabras con marcadores de párrafo
        $allWords = [];
        foreach ($paragraphs as $para) {
            $words    = preg_split('/\s+/', trim($para), -1, PREG_SPLIT_NO_EMPTY);
            $allWords = array_merge($allWords, $words, ['__PARA_BREAK__']);
        }

        $chunks  = [];
        $chunkId = 0;
        $start   = 0;
        $total   = count($allWords);

        while ($start < $total) {
            $end   = min($start + self::CHUNK_SIZE, $total);
            $slice = array_slice($allWords, $start, $end - $start);

            $text = implode(' ', array_filter($slice, fn($w) => $w !== '__PARA_BREAK__'));
            $text = trim($text);

            if (strlen($text) > 20) {
                $chunks[] = ['id' => $chunkId++, 'text' => $text];
            }

            $start += self::CHUNK_SIZE - self::CHUNK_OVERLAP;
        }

        return $chunks;
    }

    private static function saveIndex(array $chunks, array $meta = []): array
    {
        $dir = dirname(self::indexPath());
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $index = [
            'version'     => 2,
            'updatedAt'   => date('c'),
            'totalChunks' => count($chunks),
            'meta'        => $meta,
            'chunks'      => $chunks,
        ];

        file_put_contents(self::indexPath(), json_encode($index, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        return $index;
    }

    public static function loadIndex(): ?array
    {
        $path = self::indexPath();
        if (!file_exists($path)) return null;
        $data = json_decode(file_get_contents($path), true);
        return is_array($data) ? $data : null;
    }
}
