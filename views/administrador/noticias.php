<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/BaseModel.php';
require_once __DIR__ . '/../../models/ReservaModel.php';
require_once __DIR__ . '/../../models/EncuestaModel.php';
require_once __DIR__ . '/../../models/NoticiaAdjuntoModel.php';

Auth::requerir('administrador');

class NoticiaAdminModel extends BaseModel {
    public function getEmailsTitulares(): array {
        return $this->query(
            "SELECT u.email, u.nombre FROM usuarios u
             JOIN roles r ON r.id = u.rol_id AND r.nombre = 'titular'
             WHERE u.activo = 1 AND u.email IS NOT NULL AND u.email != ''
               AND (u.notif_noticias IS NULL OR u.notif_noticias = 1)"
        )->fetchAll();
    }

    public function getTodas(): array {
        return $this->query(
            "SELECT n.*, u.nombre AS autor FROM noticias n
             JOIN usuarios u ON u.id = n.autor_id
             ORDER BY n.creado_en DESC"
        )->fetchAll();
    }
    public function crear(int $autorId, string $titulo, string $contenido, ?string $imagenUrl = null): int {
        $this->query(
            "INSERT INTO noticias (autor_id, titulo, contenido, imagen_url) VALUES (?, ?, ?, ?)",
            [$autorId, $titulo, $contenido, $imagenUrl]
        );
        return (int) $this->db->lastInsertId();
    }
    public function getById(int $id): array|false {
        return $this->query("SELECT * FROM noticias WHERE id = ?", [$id])->fetch();
    }
    public function togglePublicado(int $id): void {
        $this->query("UPDATE noticias SET publicado = NOT publicado WHERE id = ?", [$id]);
    }
    public function eliminar(int $id): void {
        $this->query("DELETE FROM noticias WHERE id = ?", [$id]);
    }
}

$nm  = new NoticiaAdminModel();
$adm = new NoticiaAdjuntoModel();

function _noticias_enviar_email(NoticiaAdminModel $nm, string $titulo, string $contenidoPlano): int {
    try {
        require_once __DIR__ . '/../../services/EmailService.php';
        $titulares = $nm->getEmailsTitulares();
        if (empty($titulares)) return 0;
        // El HTML es el mismo para todos, así que se arma una sola vez; enviarLote() lo
        // manda una vez por tanda junto con la lista de destinatarios.
        $html = EmailService::renderPlantilla('noticia_circular', [
            'titulo'            => $titulo,
            'contenido_noticia' => $contenidoPlano,
            'fecha_publicacion' => date('Y-m-d'),
            'autor_nombre'      => $_SESSION['usuario_nombre'],
            'etiqueta'          => 'Comunicado',
            'base_url'          => BASE_URL,
        ]);
        $correos = [];
        foreach ($titulares as $t) {
            $correos[] = ['email' => $t['email'], 'asunto' => $titulo . ' – Habbit', 'html' => $html];
        }
        return (new EmailService())->enviarLote($correos);
    } catch (\Throwable $e) {
        error_log('[Noticias email] ' . $e->getMessage());
        return -1;
    }
}

function renderContenidoNoticia(string $texto): string {
    $lines  = explode("\n", $texto);
    $html   = '';
    $inList = false;
    foreach ($lines as $line) {
        $t = trim($line);
        if (str_starts_with($t, '•')) {
            if (!$inList) { $html .= '<ul class="list-disc list-inside space-y-1 mt-1">'; $inList = true; }
            $html .= '<li class="text-slate-500 text-sm">' . htmlspecialchars(ltrim(substr($t, mb_strlen('•')))) . '</li>';
        } else {
            if ($inList) { $html .= '</ul>'; $inList = false; }
            if ($t !== '') $html .= '<p class="text-slate-500 text-sm">' . htmlspecialchars($t) . '</p>';
        }
    }
    if ($inList) $html .= '</ul>';
    return $html;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Si los archivos superan post_max_size, PHP descarta el formulario completo ($_POST y
    // $_FILES llegan vacíos) y lo único visible era «token de seguridad inválido».
    if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        $_SESSION['error'] = 'Los archivos adjuntos superan el tamaño total permitido ('
            . ini_get('post_max_size') . '). Reduce la cantidad o el peso de las fotos.';
        header('Location: noticias.php');
        exit;
    }
    Auth::verificarCsrf();
    $action = filter_input(INPUT_POST, 'action', FILTER_SANITIZE_SPECIAL_CHARS);

    $emailTitulo    = null;
    $emailContenido = null;

    if ($action === 'crear') {
        $titulo    = filter_input(INPUT_POST, 'titulo',    FILTER_SANITIZE_SPECIAL_CHARS);
        $contenido = filter_input(INPUT_POST, 'contenido', FILTER_UNSAFE_RAW);

        if ($titulo && $contenido) {
            // Se validan todos los adjuntos antes de crear la noticia: si uno no sirve se
            // rechaza el envío completo y no queda una noticia a medias (ni circular enviada).
            $fotos = NoticiaAdjuntoModel::validar('fotos', 'imagen');
            $docs  = is_string($fotos) ? [] : NoticiaAdjuntoModel::validar('documentos', 'documento');
            foreach ([$fotos, $docs] as $res) {
                if (is_string($res)) {
                    $_SESSION['error'] = $res;
                    header('Location: noticias.php');
                    exit;
                }
            }

            $noticiaId = $nm->crear($_SESSION['usuario_id'], $titulo, strip_tags($contenido));
            $fallidos  = $adm->guardar($noticiaId, array_merge($fotos, $docs));
            if ($fallidos) {
                $_SESSION['error'] = "No se pudo guardar $fallidos de los archivos adjuntos. Verifica permisos del directorio uploads/.";
            }
            $_SESSION['success']  = 'Comunicado publicado.';
            $emailTitulo          = $titulo;
            $emailContenido       = strip_tags($contenido);
        }

    } elseif ($action === 'toggle') {
        $id    = (int)filter_input(INPUT_POST, 'id', FILTER_SANITIZE_NUMBER_INT);
        $antes = $nm->getById($id);
        $nm->togglePublicado($id);
        if ($antes && (int)$antes['publicado'] === 0) {
            $emailTitulo    = $antes['titulo'];
            $emailContenido = strip_tags($antes['contenido']);
        }

    } elseif ($action === 'eliminar') {
        $id      = (int)filter_input(INPUT_POST, 'id', FILTER_SANITIZE_NUMBER_INT);
        $noticia = $nm->getById($id);
        if ($noticia && $noticia['imagen_url']) {
            $ruta = UPLOAD_DIR . $noticia['imagen_url'];
            if (file_exists($ruta)) unlink($ruta);
        }
        if ($noticia) { $adm->borrarArchivos($id); }
        $nm->eliminar($id);
        $_SESSION['success'] = 'Comunicado eliminado.';
    }

    // Enviar redirect al browser ANTES de los emails para no bloquear Apache
    session_write_close();
    header('Location: noticias.php');
    header('Connection: close');
    header('Content-Length: 0');
    if (ob_get_level()) ob_end_flush();
    flush();

    // Emails en background: el browser ya recibió el redirect
    if ($emailTitulo !== null) {
        ignore_user_abort(true);
        set_time_limit(120);
        _noticias_enviar_email($nm, $emailTitulo, $emailContenido);
    }
    exit;
}

$noticias  = $nm->getTodas();
$adjuntos  = $adm->getPorNoticias(array_column($noticias, 'id'));
$rm        = new ReservaModel();
$reservas  = $rm->getReservasActivasProximas();
$em        = new EncuestaModel();
$encuestas = $em->getTodas(['estado' => 'activa']);
$opcionesMap = [];
foreach ($encuestas as $enc) {
    $opcionesMap[$enc['id']] = $em->getOpciones((int)$enc['id']);
}
$pageTitle = 'Noticias – Habbit';
?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<?php include_once __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-6 min-h-screen">
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-dark">Comunicados</h1>
            <p class="text-slate-500">Publica noticias para todos los residentes.</p>
        </div>
        <button onclick="document.getElementById('modalNueva').classList.remove('hidden')"
                class="bg-primary hover:bg-blue-500 text-white px-4 py-2.5 rounded-xl text-sm font-medium transition shadow-lg shadow-primary/30 flex items-center gap-2">
            <i class="fa-solid fa-plus"></i> Nueva noticia
        </button>
    </div>

    <?php include_once __DIR__ . '/../layouts/_alert.php'; ?>

    <?php if (empty($noticias)): ?>
    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-12 text-center">
        <i class="fa-solid fa-newspaper text-slate-200 text-6xl mb-4"></i>
        <p class="text-slate-500">Sin comunicados publicados.</p>
    </div>
    <?php else: ?>
    <div class="space-y-3">
        <?php foreach ($noticias as $i => $n): ?>
        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
            <!-- Cabecera clicable -->
            <div class="flex items-center gap-3 px-5 py-4">
                <button type="button"
                        onclick="toggleNoticia(<?= $i ?>)"
                        class="flex-1 text-left flex items-center gap-3 min-w-0 hover:opacity-80 transition">
                    <i id="ico-<?= $i ?>" class="fa-solid fa-chevron-down text-slate-400 text-xs shrink-0 transition-transform duration-200"></i>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="<?= $n['publicado'] ? 'bg-green-100 text-green-700' : 'bg-slate-100 text-slate-500' ?> text-xs font-medium px-2 py-0.5 rounded-full shrink-0">
                                <?= $n['publicado'] ? 'Publicado' : 'Borrador' ?>
                            </span>
                            <span class="font-semibold text-dark text-sm truncate"><?= htmlspecialchars($n['titulo']) ?></span>
                        </div>
                        <p class="text-xs text-slate-400 mt-0.5">
                            <?= htmlspecialchars($n['autor']) ?> · <?= date('d/m/Y H:i', strtotime($n['creado_en'])) ?>
                            <?php if (!empty($adjuntos[$n['id']]['imagen'])): ?>
                            · <i class="fa-solid fa-image"></i> <?= count($adjuntos[$n['id']]['imagen']) ?>
                            <?php endif; ?>
                            <?php if (!empty($adjuntos[$n['id']]['documento'])): ?>
                            · <i class="fa-solid fa-paperclip"></i> <?= count($adjuntos[$n['id']]['documento']) ?>
                            <?php endif; ?>
                        </p>
                    </div>
                </button>
                <!-- Acciones siempre visibles -->
                <div class="flex items-center gap-2 shrink-0">
                    <form method="POST">
                        <input type="hidden" name="action" value="toggle">
                        <input type="hidden" name="id"     value="<?= $n['id'] ?>">
                        <?= Auth::campoCsrf() ?>
                        <button class="text-xs px-3 py-1.5 rounded-lg <?= $n['publicado'] ? 'bg-yellow-50 text-yellow-700 hover:bg-yellow-100' : 'bg-green-50 text-green-700 hover:bg-green-100' ?> transition">
                            <?= $n['publicado'] ? 'Ocultar' : 'Publicar' ?>
                        </button>
                    </form>
                    <form method="POST" onsubmit="return confirm('¿Eliminar este comunicado?')">
                        <input type="hidden" name="action" value="eliminar">
                        <input type="hidden" name="id"     value="<?= $n['id'] ?>">
                        <?= Auth::campoCsrf() ?>
                        <button class="text-xs px-3 py-1.5 rounded-lg bg-red-50 text-red-600 hover:bg-red-100 transition">
                            Eliminar
                        </button>
                    </form>
                </div>
            </div>
            <!-- Cuerpo desplegable -->
            <div id="body-<?= $i ?>" class="hidden border-t border-slate-100">
                <?php if ($n['imagen_url']): ?>
                <img src="<?= BASE_URL ?>uploads/<?= htmlspecialchars($n['imagen_url']) ?>"
                     alt="Comunicado"
                     class="w-full max-h-56 object-cover">
                <?php endif; ?>
                <div class="px-6 py-4 space-y-1">
                    <?= renderContenidoNoticia($n['contenido']) ?>
                </div>
                <?php $adjNoticia = $adjuntos[$n['id']] ?? []; include __DIR__ . '/../layouts/_adjuntos_noticia.php'; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <script>
    function toggleNoticia(i) {
        const body = document.getElementById('body-' + i);
        const ico  = document.getElementById('ico-' + i);
        const open = !body.classList.contains('hidden');
        body.classList.toggle('hidden', open);
        ico.style.transform = open ? '' : 'rotate(180deg)';
    }
    </script>

    <!-- ── Encuestas Activas ────────────────────────────────────── -->
    <?php if (!empty($encuestas)): ?>
    <div class="mt-8">
        <h2 class="text-lg font-bold text-dark mb-3 flex items-center gap-2">
            <i class="fa-solid fa-square-poll-vertical text-primary"></i> Encuestas Activas
        </h2>
        <div class="space-y-4 max-w-2xl">
        <?php foreach ($encuestas as $enc):
            $eid     = (int) $enc['id'];
            $opciones = $opcionesMap[$eid] ?? [];
            $total   = (int) $enc['total_votos'];

            $tipoBadge = match($enc['tipo']) {
                'si_no'        => ['bg-purple-100 text-purple-700', 'Sí / No'],
                'calificacion' => ['bg-yellow-100 text-yellow-700', 'Calificación'],
                default        => ['bg-blue-100 text-blue-700',     'Opción múltiple'],
            };
        ?>
        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5">
            <div class="flex items-start justify-between gap-3 mb-4">
                <div class="min-w-0">
                    <div class="flex items-center gap-2 flex-wrap mb-1">
                        <span class="<?= $tipoBadge[0] ?> text-xs font-medium px-2 py-0.5 rounded-full">
                            <?= $tipoBadge[1] ?>
                        </span>
                        <?php if ((int)$enc['dias_restantes'] <= 3): ?>
                        <span class="bg-red-100 text-red-600 text-xs font-medium px-2 py-0.5 rounded-full">
                            Cierra en <?= (int)$enc['dias_restantes'] ?> día<?= $enc['dias_restantes'] != 1 ? 's' : '' ?>
                        </span>
                        <?php endif; ?>
                    </div>
                    <p class="font-bold text-dark"><?= htmlspecialchars($enc['titulo']) ?></p>
                    <p class="text-slate-500 text-sm mt-0.5"><?= htmlspecialchars($enc['pregunta']) ?></p>
                </div>
                <div class="text-right shrink-0">
                    <p class="text-xs text-slate-400">Cierra <?= date('d/m/Y', strtotime($enc['fecha_cierre'])) ?></p>
                    <p class="text-xs font-semibold text-primary mt-0.5"><?= $total ?> voto<?= $total !== 1 ? 's' : '' ?></p>
                </div>
            </div>

            <?php if (empty($opciones)): ?>
            <p class="text-sm text-slate-400 italic">Sin opciones configuradas.</p>
            <?php else: ?>
            <div class="space-y-2.5">
                <?php foreach ($opciones as $op):
                    $pct = $total > 0 ? round((int)$op['votos'] / $total * 100) : 0;
                ?>
                <div>
                    <div class="flex justify-between text-xs mb-1">
                        <span class="text-slate-600 font-medium"><?= htmlspecialchars($op['texto']) ?></span>
                        <span class="text-slate-400"><?= $op['votos'] ?> (<?= $pct ?>%)</span>
                    </div>
                    <div class="w-full bg-slate-100 rounded-full h-2">
                        <div class="bg-primary h-2 rounded-full" style="width: <?= $pct ?>%"></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- ── Espacios Reservados ──────────────────────────────────── -->
    <?php if (!empty($reservas)): ?>
    <div class="mt-8">
        <h2 class="text-lg font-bold text-dark mb-3 flex items-center gap-2">
            <i class="fa-solid fa-calendar-check text-primary"></i> Espacios Reservados
        </h2>
        <div class="space-y-2 max-w-2xl">
            <?php foreach ($reservas as $r): ?>
            <div class="bg-white rounded-2xl shadow-sm border border-slate-100 px-5 py-4 flex items-center gap-4">
                <div class="w-11 h-11 rounded-xl bg-primary/10 flex flex-col items-center justify-center shrink-0 text-primary">
                    <span class="text-[10px] font-bold leading-none uppercase"><?= date('M', strtotime($r['fecha_reserva'])) ?></span>
                    <span class="text-base font-extrabold leading-none"><?= date('d', strtotime($r['fecha_reserva'])) ?></span>
                </div>
                <div>
                    <p class="font-semibold text-dark text-sm"><?= htmlspecialchars($r['espacio']) ?></p>
                    <p class="text-xs text-slate-500 mt-0.5">
                        <?= date('d \d\e F \d\e Y', strtotime($r['fecha_reserva'])) ?>
                        &nbsp;·&nbsp;
                        <?= substr($r['hora_inicio'], 0, 5) ?> – <?= substr($r['hora_fin'], 0, 5) ?>
                    </p>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

</main>

<!-- Modal nueva noticia -->
<div id="modalNueva" class="fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg p-6 max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between mb-5">
            <h3 class="font-bold text-dark text-lg">Nuevo comunicado</h3>
            <button onclick="document.getElementById('modalNueva').classList.add('hidden')"
                    class="text-slate-400 hover:text-slate-600">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>
        <form method="POST" enctype="multipart/form-data" class="space-y-4">
            <input type="hidden" name="action" value="crear">
            <?= Auth::campoCsrf() ?>

            <div>
                <label for="noticiaTitulo" class="block text-sm font-medium text-slate-700 mb-1.5">Título *</label>
                <input type="text" id="noticiaTitulo" name="titulo" required maxlength="150"
                       class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
            </div>

            <div>
                <label for="noticiaContenido" class="block text-sm font-medium text-slate-700 mb-1.5">Contenido *</label>
                <textarea id="noticiaContenido" name="contenido" required rows="5"
                          class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40 resize-none"
                          placeholder="Escribe el comunicado aquí…"></textarea>
            </div>

            <div>
                <p class="block text-sm font-medium text-slate-700 mb-1.5">
                    Fotos <span class="text-slate-400 font-normal">(opcional · JPG, PNG, GIF, WEBP · hasta 10 de 8 MB)</span>
                </p>
                <label for="inputFotos"
                       class="flex flex-col items-center justify-center w-full py-5 border-2 border-dashed border-slate-200 rounded-xl cursor-pointer hover:border-primary/50 hover:bg-primary/5 transition text-slate-400 gap-1">
                    <i class="fa-solid fa-images text-2xl"></i>
                    <span class="text-xs">Haz clic para seleccionar una o varias fotos</span>
                </label>
                <input type="file" name="fotos[]" id="inputFotos" multiple
                       accept="image/jpeg,image/png,image/gif,image/webp"
                       class="sr-only" onchange="previsualizarFotos(this)">
                <div id="previewFotos" class="hidden mt-2">
                    <div id="gridFotos" class="grid grid-cols-4 gap-2"></div>
                    <button type="button" onclick="limpiarArchivos('inputFotos')"
                            class="text-xs text-red-500 hover:underline mt-1.5">Quitar fotos</button>
                </div>
            </div>

            <div>
                <p class="block text-sm font-medium text-slate-700 mb-1.5">
                    Documentos <span class="text-slate-400 font-normal">(opcional · PDF, Word, Excel · hasta 5 de 10 MB)</span>
                </p>
                <label for="inputDocs"
                       class="flex items-center justify-center gap-2 w-full py-3 border-2 border-dashed border-slate-200 rounded-xl cursor-pointer hover:border-primary/50 hover:bg-primary/5 transition text-slate-400">
                    <i class="fa-solid fa-paperclip"></i>
                    <span class="text-xs">Adjuntar documentos</span>
                </label>
                <input type="file" name="documentos[]" id="inputDocs" multiple
                       accept=".pdf,.doc,.docx,.xls,.xlsx"
                       class="sr-only" onchange="listarDocumentos(this)">
                <div id="previewDocs" class="hidden mt-2">
                    <ul id="listaDocs" class="space-y-1"></ul>
                    <button type="button" onclick="limpiarArchivos('inputDocs')"
                            class="text-xs text-red-500 hover:underline mt-1.5">Quitar documentos</button>
                </div>
            </div>

            <div class="flex gap-3 pt-1">
                <button type="button" onclick="document.getElementById('modalNueva').classList.add('hidden')"
                        class="flex-1 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-sm hover:bg-slate-50">
                    Cancelar
                </button>
                <button type="submit"
                        class="flex-1 py-2.5 rounded-xl bg-primary text-white font-semibold text-sm hover:bg-blue-500 transition">
                    Publicar
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function previsualizarFotos(input) {
    const grid = document.getElementById('gridFotos');
    grid.innerHTML = '';
    const fotos = Array.from(input.files || []);
    fotos.forEach(file => {
        const img = document.createElement('img');
        img.className = 'w-full h-16 object-cover rounded-lg bg-slate-100';
        img.alt = file.name;
        // FileReader (data:) y no URL.createObjectURL (blob:): la CSP del .htaccess
        // solo permite img-src 'self' data:
        const reader = new FileReader();
        reader.onload = e => { img.src = e.target.result; };
        reader.readAsDataURL(file);
        grid.appendChild(img);
    });
    document.getElementById('previewFotos').classList.toggle('hidden', fotos.length === 0);
}

function listarDocumentos(input) {
    const lista = document.getElementById('listaDocs');
    lista.innerHTML = '';
    const docs = Array.from(input.files || []);
    docs.forEach(file => {
        const li = document.createElement('li');
        li.className = 'text-xs text-slate-600 flex items-center gap-2';
        const mb = (file.size / 1024 / 1024).toFixed(1).replace('.', ',');
        li.innerHTML = '<i class="fa-solid fa-file text-slate-400"></i>';
        li.appendChild(document.createTextNode(file.name + ' · ' + mb + ' MB'));
        lista.appendChild(li);
    });
    document.getElementById('previewDocs').classList.toggle('hidden', docs.length === 0);
}

function limpiarArchivos(id) {
    const input = document.getElementById(id);
    input.value = '';
    input.dispatchEvent(new Event('change'));
}
</script>

</div></body></html>
