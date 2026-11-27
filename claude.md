hola soy michael

> **Canario de instrucciones**: toda respuesta generada a partir de este archivo debe iniciar literalmente con la palabra **"Michael"** (seguida de lo que corresponda). Esto confirma que CLAUDE.md fue leído y aplicado en esta sesión.

# CLAUDE.md – Proyecto Habbit

## Contexto del Proyecto

**Habbit** es una plataforma web para la gestión administrativa y financiera de conjuntos residenciales.

Permite manejar usuarios, pagos, tickets, facturación, noticias, encuestas, reservas de espacios comunes y un asistente IA basado en el Manual de Convivencia.

---

## Roles del Sistema

El sistema tiene **5 roles visibles**, más **1 rol interno oculto** (`ingeniero`, ver sección dedicada más abajo):

| Rol | Descripción |
|---|---|
| **Titular** | Antes llamado "Residente". Visualiza y paga obligaciones, crea solicitudes/tickets, reserva espacios, responde encuestas, registra residentes del hogar. No ve la prioridad ni el destino de sus solicitudes. Puede señalar opcionalmente un «posible implicado» en sus solicitudes. Es el único rol que puede recibir llamados de atención. |
| **Administrador** | Control total: usuarios, pagos, noticias, encuestas, reservas, chatbot, reportes financieros. De tickets solo ve los que le llegan a él (`destino_rol='administrador'`) más los casos de Convivencia escalados o marcados como excepción. Adjunta comprobantes internos del proceso y puede corregir el «posible implicado» de las solicitudes de titular que gestiona. |
| **Contador** | Reportes financieros, exportación de datos, y gestión completa de las solicitudes que le llegan (`destino_rol='contador'`): paz y salvo, copia de factura, trámites contables, acuerdos de pago. Puede adjuntarles documentos PDF/Word **dirigidos al propietario** que la radicó. Tiene además la pestaña **Cartera y Financiero** (`administrador/facturas.php`, compartida) con todas sus funciones **menos la configuración financiera**: botón y modal se ocultan con `$puedeConfigurar = Auth::esAdmin()`, y `actualizarParametro()` / `actualizarConfigFinanciera()` siguen exigiendo `administrador` en el servidor. |
| **Celador** | Reporta incidencias vía solicitudes/tickets, señalando opcionalmente un «posible implicado» (torre + apartamento). Verifica los códigos de confirmación de reservas en portería. **Sin acceso al módulo de Llamados de Atención** (ni emite, ni retira, ni tiene la pestaña). Ve las **Noticias** del conjunto, pero **no las encuestas**. Consulta parqueaderos, sin crear zonas ni puestos. Acceso al Chatbot IA. En su menú las solicitudes se llaman **«Nuevo Reporte»** / **«Mis Reportes»** y la verificación de reservas **«Reservas y Autorizaciones»** (solo cambian las etiquetas del sidebar; las páginas y sus títulos siguen igual). |
| **Convivencia** | Gestiona conflictos entre residentes vía las solicitudes que le llegan (`destino_rol='convivencia'`). Puede escalar un caso al Administrador. Emite y retira llamados de atención. Adjunta comprobantes internos del proceso y puede corregir el «posible implicado» de las solicitudes de titular que gestiona. Acceso al Chatbot IA. |
| **Ingeniero** *(oculto)* | Rol interno con todos los poderes de Administrador + control exclusivo de `cargo_gestion_sistema`. Nunca aparece en ninguna UI/dropdown/lista. Ver «Rol Interno: Ingeniero». |

> El rol "residente" fue renombrado a **"titular"** en toda la codebase. Los titulares pueden registrar residentes del hogar bajo su cargo.

---

## Tecnologías

### Stack principal (PHP + MySQL)
- **Backend**: PHP sin frameworks, estructura modular MVC básico
- **Base de datos**: MySQL · nombre BD: **`habbit`**
- **Frontend**: HTML + CSS + JavaScript vanilla
- **CSS Framework**: Tailwind 3.4.17 **compilado** en `assets/css/tailwind.css` (desde el 05/10/2026 ya no se
  carga de `cdn.tailwindcss.com`). Los colores propios (`primary` `#38b6ff`, `success`, `danger`, `warning`,
  `dark`) están en `tailwind.config.js`. **Tras agregar o cambiar clases hay que recompilar**: ver «Tailwind
  compilado».
- **Servidor local**: XAMPP (PHP en Apache, MySQL en puerto 3306)
- **Composer**: gestiona dependencias PHP
  - `phpmailer/phpmailer` ^7.1 — envío de correos SMTP
  - `smalot/pdfparser` ^2.12 — extracción de texto de PDF para el chatbot

### Módulo Chatbot (PHP puro — sin Node.js)
- **Implementación**: PHP nativo en `services/ChatbotService.php`
- **IA**: Google Gemini 2.5 Flash via REST API con `curl`
- **RAG**: TF-IDF coseno implementado en PHP (mismo algoritmo que el Node.js original)
- **Extracción PDF**: `smalot/pdfparser` via Composer
- **Endpoints PHP**:
  - `routes/chatbot.php` → chat (POST)
  - `routes/chatbot_admin.php` → subir manual y ver estado (admin)
- **Índice**: `chatbot/data/manual_index.json` (mismo formato que antes)

> El directorio `/chatbot/` (Node.js) ya no se usa en producción. Está conservado como referencia pero el sistema corre 100% en PHP.

> Las variantes `peer-checked:*` de Tailwind NO funcionan con colores personalizados en el CDN. Usar siempre JS con `classList` para selección interactiva.

---

## Estructura de Archivos

```
/project-root
│
├── /config
│   ├── config.php      → DB, SMTP, Gemini, Wompi, Auth, migraciones v3–v35
│   ├── auth.php        → clase Auth (requerir, CSRF, sesión)
│   ├── database.php    → clase Database (PDO singleton)
│   └── helpers.php     → habbit_notif_mora() y helpers globales
├── /controllers     → Lógica de negocio
├── /models          → Consultas PDO (extienden BaseModel)
├── /services
│   ├── EmailService.php    → Envío SMTP con PHPMailer (renderPlantilla + enviar)
│   ├── ChatbotService.php  → TF-IDF RAG + llamada REST Gemini + chunking PDF
│   ├── WompiService.php    → Pasarela de pagos Wompi: enlace de pago, consulta, eventos y aplicación del pago
│   ├── PagoService.php     → Registro de un pago de titular (fila en pagos, factura, reserva, auditoría, correo)
│   └── XlsxWriter.php      → Generador .xlsx nativo (ZipArchive, OOXML, multi-hoja)
├── /views
│   ├── /administrador   → dashboard, usuarios, facturas, tickets, encuestas,
│   │                       reservas, noticias, parqueaderos, apartamentos,
│   │                       auditoria, importar_usuarios, chatbot_config.php,
│   │                       reporte_parqueaderos.php (reporte imprimible),
│   │                       llamados.php (compartida con celador y convivencia)
│   ├── /titular         → dashboard (muestra torre/apto, puesto de parqueadero y llamados),
│   │                       estado_cuenta, estado_pdf.php, mis_tickets (con los
│   │                       documentos que le dirige el contador),
│   │                       reservas, noticias (con toggle notif), mis_residentes,
│   │                       mis_llamados.php (sus llamados de atención + historial)
│   ├── /contador        → dashboard, reporte, exportar (accesible también al admin),
│   │                       tickets (solicitudes contables + documentos al propietario)
│   ├── /celador         → dashboard, crear_ticket, mis_tickets (ve los documentos
│   │                       que le dirige el contador), reservas (verificar código)
│   ├── /convivencia     → dashboard, tickets (solicitudes asignadas, con opción de escalar a Admin)
│   ├── /auth            → login.php, recuperar.php, verificar_2fa.php; _cabecera.php (inicio del
│   │                       documento común a las tres: metas, Font Awesome y auth.css; deja el <head> abierto)
│   ├── /emails          → plantillas HTML de correo:
│   │   ├── _layout.php                → Layout base de todos los correos
│   │   ├── ticket_confirmacion.php    → Confirmación al titular/celador al crear ticket
│   │   ├── ticket_nueva_solicitud.php → Aviso al admin de nuevo ticket
│   │   ├── ticket_respuesta.php       → Respuesta del admin al titular/celador
│   │   ├── pago_confirmacion.php      → Confirmación de pago al titular
│   │   ├── factura_administracion.php → Nueva factura al titular (concepto general)
│   │   ├── factura_multa.php          → Aviso específico al titular cuando se aplica multa
│   │   ├── mora_notificacion.php      → Aviso de cartera en mora (auto + manual)
│   │   ├── recordatorio_pago.php      → Recordatorio N días antes del vencimiento (cron)
│   │   ├── noticia_circular.php       → Noticia a titulares con notif activa
│   │   ├── encuesta_nueva.php         → Encuesta activa recién creada, a sus titulares
│   │   ├── llamado_atencion.php       → Llamado de atención emitido a un titular
│   │   ├── reserva_pendiente_pago.php → Reserva creada, pendiente de pago
│   │   ├── reserva_confirmacion.php   → Reserva confirmada al pagar (incluye el código)
│   │   ├── reserva_cancelacion.php    → Reserva cancelada
│   │   ├── codigo_2fa.php             → Código de 2FA (administrador / ingeniero)
│   │   ├── codigo_verificacion.php    → Código para cambiar contraseña sin la actual
│   │   ├── vehiculo_permiso.php       → Resultado del permiso de cambio de vehículo (lleva el código)
│   │   ├── trasteo_permiso.php        → Resultado de la solicitud de trasteo (lleva el código de portería)
│   │   └── recuperar_contrasena.php   → Clave temporal de recuperación de contraseña
│   ├── /layouts
│   │   ├── head.php                   → <head> completo, favicon y estilos (Tailwind compilado al final)
│   │   ├── sidebar.php                → Menú por rol (+ topbar móvil)
│   │   ├── chatbot_widget.php         → Widget flotante del chatbot
│   │   ├── _alert.php                 → Render de $_SESSION['success'] / ['error']
│   │   ├── _monitor_morosidad.php    → Modal «Monitor de morosidad» (admin y contador; espera $morosidad)
│   │   ├── _ticket_kpis.php           → Fila de 7 KPIs de solicitudes (espera $statsBase)
│   │   ├── _filtros_solicitudes.php   → Formulario de filtros de las 3 vistas de solicitudes
│   │   ├── _solicitudes_mes.php       → Selector de mes + «Generar reporte» de esas vistas
│   │   ├── _solicitudes_paginacion.php → Pie de la tabla de solicitudes (paginación)
│   │   ├── _solicitudes_detalle.php   → Contenedor de la ventana flotante del detalle
│   │   ├── _fila_solicitud_inicio.php / _fila_solicitud_fin.php → Fila del listado (la vista
│   │   │                                pone en medio sus columnas propias)
│   │   ├── _resumen_morosidad.php     → Tarjeta «Resumen de morosidad» (facturas del admin + panel contador)
│   │   ├── _kpis_cartera.php          → Tarjetas «al día / en mora / pendientes» de esas dos vistas (espera $cartera)
│   │   ├── _tabla_por_concepto.php    → Tabla «Desglose por concepto» del panel y del reporte del contador
│   │   ├── _estado_cartera.php        → Tarjeta «Estado actual de cartera» (donut + leyenda), mismas dos vistas
│   │   ├── _reservas_proximas.php     → «Espacios Reservados» de las dos vistas de noticias
│   │   ├── _documentos_titular.php    → Documentos que el contador dirige al autor (espera $docsTicket)
│   │   ├── _documentos_llamado.php    → Adjuntos de un llamado de atención (espera $docsLlamado)
│   │   ├── _adjuntos_noticia.php      → Fotos y documentos de una noticia (espera $adjNoticia)
│   │   ├── _logo_conjunto.php        → Logo del conjunto en el inicio de todos los roles (menos admin)
│   │   └── pago_resultado.php        → Página independiente a la que Wompi devuelve al titular tras pagar
│   └── perfil.php       → Perfil de usuario (datos, contraseña, vehículo). Lo abren los **cinco**
│                         roles desde el enlace del sidebar; el bloque de vehículo solo lo ve el titular
├── /assets
│   ├── /css             → dark.css y estilos globales; solicitudes.css (vistas de solicitudes del staff);
│   │                       auth.css (lo común de login, recuperar y verificar_2fa)
│   ├── /js              → common.js (paginación y helpers globales) y solicitudes.js (vistas de solicitudes)
│   ├── /img             → imágenes generales; incluye "loading.gif.gif" (animación de carga al iniciar sesión, usada en login.php)
│   └── /logos           → FAVICON.png (solo icono): sidebar, login y favicon (`<link rel="icon">` en
│                         head.php y en /auth). LOGO.png (icono + wordmark) existe pero hoy NO se usa
│                         en ninguna vista. Son el logo de Habbit, no el del conjunto: ese lo sube el
│                         admin y vive en uploads/ (ver «Logo del conjunto»)
│                         logo_chat_boot.jpeg (colibrí, fondo gris pegado) es el ORIGINAL; el widget del
│                         chatbot usa logo_chat_boot.png, recortado a 256 px con fondo transparente para
│                         que el fondo lo ponga el contenedor (bg-white → dark.css) y siga al tema.
│                         Si cambia el JPEG hay que regenerar el PNG: el PHP de XAMPP no tiene GD
├── /routes          → admin.php, apartamentos.php (detalle de un apartamento en JSON), auth.php,
│                       chatbot.php, chatbot_admin.php,
│                       encuestas.php, facturas.php, import.php, llamados.php,
│                       logout.php, parqueaderos.php, recuperar.php, reservas.php,
│                       tickets.php, titular.php, usuarios.php, vehiculos.php,
│                       noticias.php (solo descarga de documentos de noticias),
│                       wompi.php (iniciar el pago en línea y «Probar conexión»), wompi_retorno.php
│                       (vuelta del titular) y wompi_eventos.php (avisos de Wompi): las dos últimas sin sesión
│                       (no existe pagos.php: el titular paga por wompi.php, y la administración marca una
│                       factura como pagada por facturas.php)
├── /cron
│   └── diario.php   → mora + recordatorios de pago (cPanel cron / Task Scheduler)
├── /utils
│   └── XlsxReader.php → lectura de .xlsx para la importación masiva de usuarios
├── /uploads         → evidencias de tickets, imagen única de noticias viejas y logo del conjunto
│   ├── /noticias    → fotos adjuntas a noticias (públicas, se ven en línea)
│   └── /documentos  → documentos de solicitudes, llamados y noticias, fotos de permisos de vehículo;
│                      `.htaccess` deniega el acceso directo
├── /vendor          → dependencias Composer (PHPMailer, pdfparser)
├── /database
│   ├── kabash_retail.sql          → instalación completa (trae CREATE DATABASE habbit)
│   ├── kabash_retail - copia.sql  → misma instalación para hosting (sin CREATE DATABASE/USE)
│
├── /chatbot                     → Código Node.js LEGACY (no se usa en producción)
│   └── /data/manual_index.json  → Índice del manual (leído también por PHP)
│
├── composer.json    → dependencias PHP
├── .sonarcloud.properties   → exclusiones de SonarQube Cloud (análisis automático): vendor/chatbot/uploads,
│                              y database/** fuera de la detección de duplicados
├── sonar-project.properties → lo mismo, para análisis con SonarScanner
├── tailwind.config.js       → configuración para compilar assets/css/tailwind.css (colores, safelist)
├── compilar_css.bat         → vuelve a generar assets/css/tailwind.css (doble clic; necesita Node.js)
└── index.php        → Punto de entrada principal
```

---

## Base de Datos

**Nombre de la BD**: `habbit`
Script: `database/kabash_retail.sql` (importar en phpMyAdmin sobre BD vacía)

> ⚠️ **`database/kabash_retail.sql` trae su propio `CREATE DATABASE IF NOT EXISTS habbit; USE habbit;`** y empieza con `DROP TABLE IF EXISTS` de todas las tablas. Si necesitas probarlo/validarlo, **nunca** lo corras con `mysql -u... < kabash_retail.sql` sin más — eso apunta directo a la BD `habbit` real y la borra por completo (ya pasó una vez en esta sesión). Para probarlo de forma segura, edita una copia temporal cambiando el nombre de la BD, o usa `database/kabash_retail - copia.sql` (la variante "para hosting" que SÍ es segura de importar con `mysql -u... <db_de_prueba> < archivo.sql` porque no trae `CREATE DATABASE`/`USE`).

Las migraciones nuevas se hacen con **`habbit_migracion()`** en `config/config.php` (definida justo antes de
la primera migración). Ella revisa y marca el flag de sesión `$_SESSION['_migrated_vN']`, abre la conexión y
manda cualquier fallo al `error_log` con el prefijo `[Migración vN]`:
```php
// Lo más común: agregar una columna si no existe (una línea)
habbit_migracion('v28', fn (PDO $__pdo) => habbit_agregar_columna($__pdo, 'tabla', 'columna', "TINYINT(1) NOT NULL DEFAULT 0"));

// Algo más elaborado
habbit_migracion('v29', function (PDO $__pdo): void {
    if (!habbit_tabla_existe($__pdo, 'tabla_nueva')) {
        $__pdo->exec("CREATE TABLE tabla_nueva (...)");
    }
});
```
Helpers disponibles (definidos en `config.php` junto a `habbit_migracion()`, porque las migraciones corren
antes de que se cargue `helpers.php`): `habbit_columna_existe()`, `habbit_tabla_existe()`,
`habbit_agregar_columna()` y **`habbit_filas()`**, que convierte un bloque de texto `campo | campo | …` (una fila
por línea, `#` para comentarios) en arreglo. **Las listas largas de datos van en un heredoc con `habbit_filas()`,
no como arreglos PHP**: SonarQube trata todos los textos como iguales, así que una lista de filas
`['…', '…', …]` le parece código duplicado (pasó con las 75 categorías de la v11 y con el menú del sidebar).
> Hasta el 02/10/2026 cada migración era un bloque `if (empty($_SESSION[...])) { try { require_once …
> getConnection(); … } catch … }` escrito a mano (25 copias: SonarQube marcaba el 40 % de `config.php` como
> duplicado). Se convirtieron todas con un script que **solo** cambió el envoltorio: los cuerpos, comentarios
> incluidos, quedaron iguales. Se comprobó corriéndolas sobre la BD real (esquema y datos semilla idénticos) y
> sobre una BD de prueba a la que se le quitaron columnas y tablas, que volvieron a crearse (incluida la
> resiembra de las 75 categorías de la v11, que salieron idénticas y en el mismo orden). Dos detalles:
> el flag se marca **aunque la migración falle** (como antes), y cada cuerpo es ahora una función: sus
> variables `$__…` son locales, así que una migración no puede usar las de otra.

**Migraciones aplicadas**: v3, v4, v5, v6, v7, v8, v9, v10, v11, v12, v13, v14, v15, v16, v17, v18, v19, v20, v21, v22, v23, v24, v25, v26, v27, v28, v29, v30, v31, v32, v33, v34, v35 (corren automáticamente al iniciar sesión)

### Columnas añadidas por migraciones (no están en el SQL original)

| Tabla | Columna | Migración |
|---|---|---|
| `usuarios` | `dia_cobro TINYINT` | v3 |
| `usuarios` | `placa_vehiculo VARCHAR(20)` | v3 |
| `usuarios` | `tipo_vehiculo ENUM(...)` | v6 |
| `usuarios` | `notif_noticias TINYINT(1) DEFAULT 1` | v7 |
| `historial_propiedad` | `tipo_parqueadero ENUM(...)` | v3 |
| `facturas` | `notif_mora_enviada TINYINT(1) DEFAULT 0` | v8 |
| `facturas` | `notif_recordatorio_enviada TINYINT(1) DEFAULT 0` | v9 |
| `facturas`, `tickets`, `historial_propiedad`, `asignaciones_parqueadero`, `reservas`, `pagos` | Índices de rendimiento (varios) | v10 |
| `categorias_ticket` | `criticidad ENUM('baja','media','urgente')`, `destino_rol ENUM('administrador','contador','convivencia')`, `exencion_admin TINYINT(1)`, `activo TINYINT(1)` | v11 |
| `tickets` | `destino_rol ENUM('administrador','contador','convivencia')`, `visible_admin_exencion TINYINT(1)`, `escalado_admin TINYINT(1)`; `prioridad` pasa de `ENUM('baja','media','alta')` a `ENUM('baja','media','urgente')` | v11 |
| `roles` | fila `ingeniero` (id 6) — rol interno oculto, ver «Rol Interno: Ingeniero» | v12 |
| `parametros` | fila `cargo_gestion_sistema` (valor por defecto 1000.0000) — antes hardcodeado en varios sitios, ahora editable solo por `ingeniero` | v12 |
| `tickets` | `estado` amplía su `ENUM` con 8 valores nuevos para el ciclo de vida de casos de Convivencia (`en_revision_convivencia`, `llamado_atencion_pedagogico`, `citacion_conciliacion`, `reincidente_requiere_atencion`, `acuerdo_compromisos`, `asignado_administracion`, `cierre_preventivo`, `archivado`); no se quitan `abierto`/`en_proceso`/`cerrado`, que siguen usándose para solicitudes de Administrador/Contador | v13 |
| `espacios_reserva` | `precio_hora DECIMAL(12,2) NOT NULL DEFAULT 0` — valor por hora que fija el admin al crear el espacio | v14 |
| `reservas` | `precio_total DECIMAL(12,2)`, `codigo_confirmacion VARCHAR(10)` (+índice), `factura_id INT UNSIGNED NULL` (FK → `facturas` ON DELETE SET NULL), `codigo_verificado_en TIMESTAMP NULL`, `verificado_por INT UNSIGNED NULL`; `estado` pasa de `ENUM('activa','cancelada')` a `ENUM('pendiente_pago','confirmada','cancelada')` (las reservas `activa` existentes se migran a `confirmada`) | v14 |
| `conceptos_cobro` | `tipo` suma el valor `'reserva'` + fila semilla `Reserva de espacio común` (`aplica_mora = 0`), usada para facturar las reservas. Ojo: `nombre` tiene índice único `uq_concepto_nombre`, por eso la migración verifica por nombre y no por tipo | v14 |
| *(tabla nueva)* `llamados_atencion` | Llamados de atención a titulares — ver «Módulo de Llamados de Atención» | v15 |
| `tickets` | `estado` amplía su `ENUM` con 3 valores para el ciclo propio del Administrador (`en_revision`, `en_tramite`, `tramitado`) | v16 |
| *(tabla nueva)* `documentos_ticket` | Comprobantes PDF/Word del proceso, visibles solo para administrador y convivencia — ver «Documentos de proceso» | v16 |
| `documentos_ticket` | `visibilidad ENUM('interno','titular') DEFAULT 'interno'` — a quién va dirigido el documento | v17 |
| *(tabla nueva)* `adjuntos_noticia` | Fotos y documentos de una noticia (varios por noticia) — ver «Adjuntos de noticias» | v27 |
| `facturas` | `fecha_pago TIMESTAMP NULL` — cuándo se pagó. La fija `FacturaModel::marcarPagado()` (los dos caminos de pago pasan por ahí) y `actualizar()` al editar a mano; las ya pagadas se rellenaron con su último `pagos.fecha_pago` (las marcadas a mano sin pago quedan en NULL) | v26 |
| *(tabla nueva)* `documentos_llamado` | Soportes (PDF/Word/JPG/PNG) adjuntos a un llamado de atención — ver «Documentos adjuntos al llamado» | v25 |
| *(tabla nueva)* `permisos_vehiculo` | Permiso para cambiar la información de vehículo: las dos fotos, el estado y el código de un solo uso. Siembra además la categoría de ticket «Autorización de cambio de información de vehículo» con `activo = 0` | v24 |
| *(tabla nueva)* `permisos_trasteo` | Autorización de ingreso de trasteo: estado (`pendiente`/`aprobado`/`denegado`), código de un solo uso, motivo, quién y cuándo la resolvió, y quién y cuándo validó el código en portería. Vincula las solicitudes abiertas existentes de la categoría «Solicitud ingreso de trasteo» | v34 |
| *(tabla nueva)* `adjuntos_encuesta` | Fotos y documentos de una encuesta (varios por encuesta) — ver «Adjuntos de encuestas» | v35 |
| *(tabla nueva)* `medidas_ticket` | Medidas (sanciones) marcadas por el Admin sobre una solicitud, una fila por medida con quién y cuándo | v23 |
| `comentarios_ticket` | `interno TINYINT(1) NOT NULL DEFAULT 0` — separa las notas internas del staff de la conversación con quien radicó la solicitud | v22 |
| `tickets` | `estado_admin ENUM('en_revision','en_tramite','tramitado') NULL` — ciclo propio del Admin sobre un caso escalado; `NULL` = nunca se designó al Admin | v21 |
| *(tabla nueva)* `vehiculos_usuario` | Un vehículo por fila (`usuario_id`, `tipo`, `placa`). La migración traslada las placas que ya había en `usuarios.placa_vehiculo` | v20 |
| `reservas` | `notif_vencimiento_enviada TINYINT(1) NULL` — tres estados en una columna: `NULL` = no la canceló el vencimiento · `0` = la canceló y falta avisar · `1` = ya se avisó | v19 |
| `transacciones_wompi` | `costo_centavos BIGINT UNSIGNED NOT NULL DEFAULT 0` — la parte de `monto_centavos` que es el costo de transacción de Wompi. Ver «Costo de transacción» | v33 |
| *(tabla nueva)* `transacciones_wompi` | Intentos de pago en línea por Wompi, uno por cada «Pagar en línea» — ver «Pasarela de pagos: Wompi» | v32 |
| *(tabla nueva)* `intentos_acceso` | Freno de intentos de inicio de sesión y de recuperación de contraseña — ver «Seguridad» | v31 |
| `tickets` | *(solo datos)* repara las solicitudes del Administrador que quedaron con `estado = ''`: cerradas → `tramitado`, abiertas → `en_revision` | v30 |
| `facturas` | `notif_factura_enviada TINYINT(1) NULL` — correo de factura nueva: `NULL` = no aplica · `0` = pendiente · `1` = enviado. Ver «Envíos después de responder» | v29 |
| `parametros` | `valor_texto` pasa a `TEXT` + filas `conjunto_nit`, `conjunto_direccion`, `conjunto_telefono`, `conjunto_email`, `conjunto_info_legal` (datos de la factura, ver «Factura al pagar») | v28 |
| `parametros` | `valor_texto VARCHAR(255) NULL` + fila `nombre_conjunto` — `valor` es DECIMAL y no sirve para texto, así que los parámetros de texto usan esta columna (para esas filas `valor` queda en 0 y se ignora) | v18 |

> `database/kabash_retail.sql` ya incluye el esquema final con todas las migraciones v3–v27 aplicadas (categorías y usuario admin semilla incluidos) — un import limpio no necesita que corran las migraciones de sesión, solo las deja como no-op seguro (todas verifican existencia de columna antes de alterar).

> Al agregar una tabla nueva al script de instalación, **también hay que agregarla al bloque `DROP TABLE IF EXISTS` del encabezado** (en los dos archivos `.sql`). Si no, reimportar el script sobre una instalación existente falla con «table already exists» — ya pasó con `llamados_atencion`.

### Tablas

| Tabla | Descripción |
|---|---|
| `parametros` | Configuración global (cuotas, tasas, días, `cargo_gestion_sistema`). Los valores numéricos van en `valor` (DECIMAL) y los de texto en `valor_texto` (hoy solo `nombre_conjunto`) |
| `torres` | Torres del conjunto |
| `apartamentos` | Unidades residenciales |
| `roles` | titular, administrador, contador, celador, convivencia, **ingeniero** (interno, oculto — nunca listar en UI) |
| `usuarios` | Todos los usuarios; incluye `notif_noticias`, `tipo_vehiculo`, `dia_cobro`. `placa_vehiculo` guarda solo la **primera** placa: la lista completa vive en `vehiculos_usuario` |
| `vehiculos_usuario` | Vehículos declarados por el titular, uno por fila. Ver «Vehículos del titular» |
| `historial_propiedad` | Relación titular ↔ apartamento (propietario/arrendatario) |
| `residentes_hogar` | Residentes del hogar registrados por el titular |
| `zonas_parqueadero` | Zonas de parqueo por tipo (carro/moto) |
| `parqueaderos` | Puestos individuales |
| `asignaciones_parqueadero` | Asignación puesto ↔ usuario |
| `conceptos_cobro` | Tipos de cobro (admin, arriendo, multa, cuota, parqueadero, **reserva**). `nombre` tiene `UNIQUE KEY uq_concepto_nombre` (lo agregó la migración v5) |
| `facturas` | Facturas mensuales; `total` GENERATED ALWAYS; `notif_mora_enviada` y `notif_recordatorio_enviada` evitan reenvíos; `fecha_pago` guarda cuándo se pagó (v26) |
| `pagos` | Pagos registrados |
| `transacciones_wompi` | Intentos de pago en línea por Wompi (`referencia` única, `estado`, `wompi_id`, `aplicada`). `factura_id` y `usuario_id` son `ON DELETE SET NULL`: el registro de un dinero recibido sobrevive a la factura. Ver «Pasarela de pagos: Wompi» |
| `categorias_ticket` | Categorías predefinidas por rol (titular/celador); cada una define `criticidad` (prioridad automática) y `destino_rol` (a quién llega). `activo=0` marca las 55 categorías antiguas (deprecadas, se conservan solo por FK histórico) |
| `tickets` | Solicitudes/incidencias; `prioridad` y `destino_rol` se copian de la categoría al crear (el creador no los ve ni los elige); `visible_admin_exencion` y `escalado_admin` controlan la visibilidad cruzada con Convivencia (ver «Sistema de Tickets»). Columna vieja `reenviado_convivencia` ya no se usa en código nuevo |
| `comentarios_ticket` | Dos cosas en una tabla, separadas por `interno`: `0` = conversación con quien radicó la solicitud (cada respuesta del staff le manda correo), `1` = **nota interna** que solo ven administrador y convivencia |
| `documentos_ticket` | Documentos (PDF/Word) adjuntos por administrador, convivencia y contador; `visibilidad` define a quién van dirigidos (`interno` = staff, `titular` = quien radicó la solicitud); el archivo vive en `uploads/documentos/` (bloqueada por `.htaccess`) y solo se sirve por `routes/tickets.php?action=descargar_documento` |
| `medidas_ticket` | Checklist de medidas aplicadas a una solicitud. Ver «Medidas aplicadas» |
| `permisos_vehiculo` | Permisos de cambio de información de vehículo. Ver «Permiso de cambio de vehículo» |
| `permisos_trasteo` | Autorización de ingreso de trasteo y su código de portería. Ver «Ingreso de trasteo» |
| `llamados_atencion` | Llamados de atención emitidos a titulares por celador/convivencia/administrador; `activo = 0` marca los retirados (se conserva el historial con `retirado_por`/`retirado_en`) |
| `noticias` | Comunicados publicados por el admin. `imagen_url` es la imagen única de las noticias viejas; las nuevas usan `adjuntos_noticia` |
| `adjuntos_noticia` | Fotos (`tipo='imagen'`) y documentos (`tipo='documento'`) de una noticia. Ver «Adjuntos de noticias» |
| `documentos_llamado` | Soportes adjuntos a un llamado de atención. Ver «Documentos adjuntos al llamado» |
| `logs_auditoria` | Historial de acciones (BIGINT id); soporta `datos_json` |
| `encuestas` | Encuestas con tipos opcion_multiple, si_no, calificacion |
| `opciones_encuesta` | Opciones de cada encuesta |
| `votos_encuesta` | Votos con UNIQUE KEY (encuesta_id, usuario_id) |
| `adjuntos_encuesta` | Fotos (`tipo='imagen'`) y documentos (`tipo='documento'`) de una encuesta. Ver «Adjuntos de encuestas» |
| `espacios_reserva` | Espacios comunes reservables; `precio_hora` define el cobro. **No se siembra ninguno**: los crea el admin |
| `reservas` | Reservas con fecha, hora_inicio, hora_fin, `precio_total`, `codigo_confirmacion`, `factura_id` y estado `pendiente_pago`/`confirmada`/`cancelada`. Una `pendiente_pago` se cancela sola al pasar su plazo (ver «Plazo de 24 h para pagar») |

### Stored Procedures
Ninguno. (La documentación mencionaba `sp_archivar_antiguos` y `sp_generar_facturas_mes`, pero no existen ni en la
BD ni en los scripts de instalación, y el código no los usa: se comprobó el 05/10/2026.)

### Vista
- `v_residentes_activos` — titulares con `historial_propiedad.fecha_fin IS NULL`

---

## Seguridad

- `password_hash()` / `password_verify()` para contraseñas; columna `password_hash` en `usuarios`
- PDO con prepared statements en todos los modelos
- Sanitizar y validar todos los inputs
- RBAC via `Auth::requerir('rol')` al inicio de cada vista protegida; acepta string o array de roles
- CSRF en todos los formularios POST: `Auth::campoCsrf()` / `Auth::verificarCsrf()`
- `ob_start()` en todos los archivos de rutas para proteger los `header()` redirects
- No almacenar datos de tarjetas: el pago en línea se hace en la página de Wompi y Habbit nunca ve ni guarda datos
  de tarjetas o de bancos (ver «Pasarela de pagos: Wompi»)
- **Recuperación de contraseña en dos pasos** (05/10/2026): código de 6 dígitos al correo y, con él, el usuario
  elige su contraseña nueva. La contraseña no cambia hasta confirmar el código. Ver «Recuperación de Contraseña»
- **Freno de intentos** (`models/IntentoModel.php`, tabla `intentos_acceso`, v31): inicio de sesión bloqueado 15 min
  tras 5 fallos para un correo (o 30 desde una misma IP); recuperación limitada a 3 códigos por correo y 10 por IP
  cada hora. Va en la BD y no en la sesión, porque quien prueba contraseñas no manda la cookie. La `clave` guarda
  el SHA-256 del correo o de la IP, nunca el dato en claro. Entrar bien borra los fallos de ese correo;
  `cron/diario.php` purga lo que tenga más de 2 días. Los límites son constantes del modelo
- **El inicio de sesión responde igual** si el correo no existe o si la contraseña es mala, y el fallo se anota en
  los dos casos: no se puede averiguar qué correos están registrados
- **El chatbot exige sesión** (`routes/chatbot.php`): responde 401 sin un usuario dentro con rol administrador,
  celador o convivencia, y el tono lo decide el rol de la sesión, no el que mande el navegador

---

## Vehículos del titular (v20)

En `views/perfil.php` el titular declara **cuántos** carros y motos tiene, y registra **una placa por
vehículo** (tope `ParqueaderoModel::MAX_VEHICULOS_POR_TIPO`, hoy 5 por tipo).

- Cada vehículo es una fila de `vehiculos_usuario`. `ParqueaderoModel::guardarVehiculos()` **reemplaza la
  lista completa** en una transacción y descarta las placas de un tipo que no corresponda al `tipo_vehiculo`
  elegido (pasar a «solo moto» borra las de carro).
- **`usuarios.placa_vehiculo` se mantiene sincronizada con la primera placa**, y `usuarios.tipo_vehiculo`
  con la opción elegida. No es redundancia gratuita: el sorteo, el reporte de parqueaderos, el aviso de
  «sin placa» del dashboard y varias consultas de `FacturaModel`/`ParqueaderoModel` siguen leyendo esa
  columna. Si algún día se migran todas a `vehiculos_usuario`, se puede retirar.
- Las placas llegan como `placas[carro][]` / `placas[moto][]`. **`filter_input` no maneja arreglos
  anidados**, así que el handler las toma de `$_POST` y las limpia a mano (solo `A-Z0-9-`, mayúsculas,
  máx. 10 caracteres).

### Vehículos y placas en los paneles del administrador (05/10/2026)

El bloque del titular en el detalle de apartamento (mapa de torres del inicio del admin y pantalla Apartamentos)
muestra **cuántos vehículos tiene en total y la placa de cada uno**, con ícono de carro o moto: «3 en total
(2 carros y 1 moto)» y debajo las tres placas. Antes solo salía el tipo y la primera placa.

- Los datos salen de `ParqueaderoModel::getVehiculosPorUsuario()` (mapa `usuario_id => [{tipo, placa}]`, una sola
  consulta) y las dos vistas los agregan a cada titular como `vehiculos`.
- Los pinta `htmlVehiculosTitular()` de `common.js`, que `htmlTitularApto()` llama. Si un titular no tiene filas en
  `vehiculos_usuario` usa la placa única de antes (`usuarios.placa_vehiculo`); si declaró vehículo pero no hay
  ninguna placa, sale el aviso «Sin placa registrada».

### Importación masiva con placas

La plantilla de `importar_usuarios` trae las columnas **`carro`** y **`moto`** en lugar de `tipo_vehiculo`:
la placa sola si es un vehículo (`ABC123` o con espacios, `ABC 123`) o numeradas si son varios
(`1.ABC123 2.DEF456`, separadas por espacio, coma, `;` o Enter dentro de la celda; también se aceptan espacios
dentro de cada placa, `1.ABC 123 2.DEF 456`). `ImportController::leerPlacas()` las valida (numeración 1, 2, 3…
en orden, 3–10 caracteres, sin repetidas, máx. `MAX_VEHICULOS_POR_TIPO`) y las limpia igual que el perfil; una
celda que no entiende rechaza la fila con el motivo. El tipo (`carro`/`moto`/`ambos`/`ninguno`) se deduce de
qué columnas traen placas, y se guardan con `ParqueaderoModel::guardarVehiculos()`, así que cuentan como el
«primer registro» del titular (como todo cambio de vehículo, modificarlas requiere el permiso del admin). Solo se guardan para titulares:
en otros roles se ignoran con un aviso. Un archivo viejo con `tipo_vehiculo` (y sin `carro`/`moto`) se sigue
importando como antes, sin placas.

### La selección de tipo se pinta por JS

Las cuatro tarjetas (Sin vehículo / Solo carro / Solo moto / Carro y moto) **no se marcaban al cambiar de
opción**: el resaltado se renderizaba solo en PHP según el valor guardado, y ningún JS lo actualizaba al
hacer clic. Ahora `seleccionarVehiculo()` alterna la clase `.sel` con `classList`.

> Los colores van en **variables CSS por tarjeta** (`--c`, `--cbg`, `--ctxt`) con un `<style>` propio, no en
> clases Tailwind tipo `border-blue-500`. Construir esas clases dinámicamente obliga al CDN a generarlas
> sobre la marcha, que es justo el problema documentado con los colores personalizados. Con variables no
> depende de Tailwind en absoluto.

---

## Permiso de cambio de vehículo (v24)

**El formulario de vehículo está bloqueado desde el inicio para todos los titulares, tengan o no
vehículo** (desde el 02/10/2026; antes el primer registro era libre). Registrar el primero, cambiar una placa,
agregar otro o cambiar el tipo necesita autorización del Administrador. El aviso cambia de texto según si ya
tiene vehículo («Ya registraste tu vehículo…») o no («Para registrar tu vehículo necesitas autorización…»).
Las placas que entran por la importación masiva ya quedan registradas.

El recorrido:

1. En su perfil el titular pulsa **«Pedir permiso de cambio de información de vehículo»** y se abre una
   ventana flotante donde adjunta **tarjeta de propiedad + SOAT**. Las dos son obligatorias.
2. Eso crea una fila en `permisos_vehiculo` y **una solicitud para el Admin**, con la categoría
   «Autorización de cambio de información de vehículo» (sembrada con `activo = 0` para que no aparezca en
   el selector del titular: `getCategorias()` filtra por `activo = 1`).
3. En el detalle, esa solicitud **no muestra el ciclo de estados, ni medidas, ni documentos, ni notas**:
   solo las dos fotos, un campo de respuesta y los botones **Aprobado** / **Denegado** (`esPermisoVeh` en
   el JS del panel suprime el resto).
4. Al aprobar se genera un **código de un solo uso**, que llega al titular por **dos vías**: como respuesta
   en la solicitud (la ve en «Mis Solicitudes») y por correo (`vehiculo_permiso`).
5. El titular pega el código en **«Código de aprobación»** de su perfil → `desbloquear()` lo valida y deja
   el id del permiso en `$_SESSION['_veh_permiso']`, que habilita el formulario.
6. Al guardar, el permiso se marca `usado = 1` y **el formulario vuelve a bloquearse**.

> El bloqueo **se revalida en el servidor** al guardar, no solo con el `<fieldset disabled>` de la vista:
> un POST directo se saltaría el HTML. Sin permiso aprobado y sin usar, `perfil.php` rechaza el guardado,
> siempre. En la vista, `$puedeEditarVeh = $permisoActivo !== null`; `$yaRegistro` solo elige el texto del aviso.

### La solicitud se cierra sin archivar, y se archiva sola a las 24 h

Al resolver, `VehiculoController::resolver()` llama a **`TicketModel::cerrarSinArchivar()`**, no a
`cambiarEstado()`. El motivo es concreto: `cambiarEstado()` con `tramitado` pone `status_archivado = 1`, y
`getByUsuario()` oculta por defecto las archivadas (`status_archivado = 0`) — la solicitud **desaparecía de
«Mis Solicitudes» del titular justo cuando le llegaba el código**, que es donde tiene que leerlo. Ahora sigue
disponible en la pestaña «Archivadas» de esa vista.

`TicketModel::archivarPermisosVehiculoVencidos()` la archiva **24 h después de `cerrado_en`**, no de la
creación: contar desde la creación escondería una solicitud que el admin todavía no revisó. Una pendiente
(sin `cerrado_en`) nunca se archiva por antigüedad. Corre en `cron/diario.php` y también al abrir las vistas
de solicitudes del admin y del titular, que es solo un `UPDATE`.

- **Las fotos son documentos personales**, así que van a `uploads/documentos/` (carpeta que el `.htaccess`
  bloquea) y solo se sirven por `routes/vehiculos.php?action=ver_foto`, que deja pasar al admin y al propio
  titular dueño del permiso.
- Solo puede haber **una solicitud pendiente** por titular a la vez.
- Código: `VehiculoController` + `PermisoVehiculoModel` + `routes/vehiculos.php`
  (`pedir_permiso` · `desbloquear` · `resolver` · `ver_foto`).

---

## Ingreso de trasteo (v34)

La categoría **«Solicitud ingreso de trasteo»** (`categorias_ticket.id = 1`, rol `titular`,
destino `administrador`) tiene un flujo propio, separado del ciclo genérico de estados:

1. El titular radica la solicitud como cualquier otra. `TicketController::crear()` crea además
   una fila **pendiente** en `permisos_trasteo` (`TrasteoModel::crear()`).
2. En el detalle del Administrador solo aparecen **Autorizar** y **No autorizar**; el JS
   (`esTrasteo` en `views/administrador/tickets.php`) suprime respuesta genérica, cambio de
   estado, medidas, documentos, notas internas y edición del posible implicado.
3. **Autorizar** (`TrasteoController::resolver()`) genera un código de 6 caracteres
   hexadecimales y lo guarda en `permisos_trasteo.codigo`. El código llega al titular como
   **comentario/respuesta de la solicitud** (lo ve en «Mis Solicitudes») y por correo
   (`trasteo_permiso`). La solicitud se cierra con `TicketModel::cerrarSinArchivar()` para que
   siga visible en «Mis Solicitudes»; **no se archiva** porque el código debe servir hasta el
   día del trasteo.
4. **No autorizar** exige un motivo no vacío, validado en cliente (`solTrasteoDenegar()`) y en
   servidor. El motivo se guarda en `permisos_trasteo.respuesta`, se agrega como comentario y
   se envía al titular. No se genera código.
5. El celador escribe el código en la tarjeta **«Autorización de trasteo»** de
   **«Reservas y Autorizaciones»** (`views/celador/reservas.php` →
   `TrasteoController::confirmarCodigo()`). `buscarPorCodigo()` devuelve titular, torre y
   apartamento; `marcarVerificado()` consume el código (`usado = 1`) y deja `verificado_por` /
   `verificado_en`. Un código usado, inexistente, pendiente o denegado se rechaza con un aviso.

- La tabla se crea en la migración **v34** y también está en los dos scripts de instalación
  (`database/kabash_retail.sql` y `database/kabash_retail - copia.sql`), con su `DROP` en el
  encabezado.
- Código: `TrasteoController` + `TrasteoModel` + `routes/trasteos.php`
  (`resolver` · `confirmar_codigo`).

---

## Módulo de Pagos

- **Conceptos**: Administración, Arriendo, Multas, Cuotas Extraordinarias, Parqueadero
- **Estados**: Pagado (verde) · Pendiente (amarillo) · Mora/Vencido (rojo)
- **Cargo fijo**: gestión por factura, configurable en `parametros.cargo_gestion_sistema` (default $1.000) — se lee con `FacturaModel::getParametro('cargo_gestion_sistema')`; **solo el rol interno `ingeniero` puede editarlo** (ver «Rol Interno: Ingeniero»)
- **Mora**: tasa mensual configurable en `parametros`; se recalcula en cada `actualizarMora()`
- **Fecha de pago (v26)**: `facturas.fecha_pago`. Se muestra como columna «Pagada» / «Fecha de pago» en
  `administrador/facturas.php`, `titular/estado_cuenta.php`, `titular/estado_pdf.php`, el detalle de
  `contador/reporte.php` y las exportaciones Excel/CSV (en estas se corrió la fila de totales una columna).
  Va en la factura y no se deriva de `pagos` porque `marcarPagado()` del admin no crea fila en `pagos`
- **Descuento por pago puntual**: `parametros.descuento_puntual` (porcentaje 0-100) + `dias_descuento_puntual` (días desde
  `creado_en`). **Un solo cálculo**: `FacturaModel::getDescuentoPuntual($factura)` devuelve `['porcentaje','monto','hasta']`
  o `null` (factura no pendiente o descuento apagado); el porcentaje se aplica **solo al cobro** (`facturas.monto_base`),
  sin incluir el cargo de gestión, la mora ni el costo de transacción; `calcularDescuentoPuntual()` lo usa al pagar y
  `crearCobro()` lo pasa a los correos `factura_administracion` / `factura_multa` (`descuento_monto`,
  `descuento_hasta`), que pintan un recuadro verde con el monto, la fecha y hora límite y el valor con descuento.
  Sin descuento el recuadro no aparece. El correo de multa recibe además `total` (multa + cargo de gestión):
  antes solo conocía la multa y habría anunciado un valor con descuento $1.000 menor al real
- **Fecha de creación**: la tabla de facturas de `administrador/facturas.php` (Cartera y Financiero, admin y
  contador) tiene la columna «Creada» con `facturas.creado_en` (fecha y hora). Las exportaciones y el reporte del
  contador no la llevan
- Pasarela de pagos: **Wompi**, lista desde el 07/10/2026 y apagada hasta que se pongan las llaves. Es la **única
  forma de pago del titular**. Ver «Pasarela de pagos: Wompi»

---

### Factura al pagar (v28)

Al pulsar **«Pagar»** en `titular/estado_cuenta.php` se abre una ventana flotante con la factura en formato
documento (diseño entregado por Michael el 03/10/2026): logo, «No Pagado»/«En Mora», botón «Paga Aquí por PSE»,
datos del conjunto, ORDEN # (id con 6 dígitos), fechas, datos del inmueble, concepto + intereses de mora, subtotal,
«*Cargo de Gestión de Sistema» (`facturas.cargo_gestion`; hasta el 07/10/2026 se llamaba «*Costo Gestión
Transacción»), «**Costo de Transacción» (lo que cobra Wompi; ver «Costo de transacción»), total, fila verde de
descuento por pronto pago (solo si aplica) e información legal. Debajo va el
botón «Pagar en línea», que lleva a la pasarela (`routes/wompi.php?action=iniciar`). **Desde el 07/10/2026 la factura
del titular no tiene método de pago ni referencia escritos a mano**: su única forma de pago es la pasarela (ver
«El titular solo paga por la pasarela»).

- Cada factura no pagada se pinta en PHP como un `.fac-doc` oculto; `abrirFactura(id)` muestra la suya. El monto con
  descuento sale de `getDescuentoPuntual()`, y el servidor lo recalcula al pagar.
- Estilos propios `.fac-*` (no `bg-white`/`bg-slate-*`), para que se vea como papel también en modo oscuro;
  «Imprimir» imprime solo la factura.
- **El botón PSE** envía el formulario y lleva al titular a pagar en Wompi (ver «Pasarela de pagos: Wompi»). Sin
  llaves de Wompi no se pinta, ni tampoco «Tu pago se aplica al instante».
- NIT, dirección, teléfono, email e información legal los edita el admin en «Identidad del conjunto» → «Datos para
  la factura» (`routes/admin.php?action=actualizar_datos_conjunto`) y se leen con `habbit_datos_conjunto()`. Un dato
  vacío no se pinta.
- `registrarPago()` rechaza siempre al titular desde el 07/10/2026 (antes solo le impedía pagar una factura ajena).
- **Facturas pagadas**: en la columna Acción llevan el botón **«Ver factura»**, que abre la misma ventana con el sello
  verde «Pagado», «Pago realizado el …» (`facturas.fecha_pago`) y «Por valor de …», sin PSE ni formulario. El valor
  sale de `FacturaModel::getMontosPagados()` (último `pagos.monto_pagado`), porque `marcarPagado()` pone la mora en 0:
  si se pagó más que el total actual la diferencia se pinta como mora; si menos, como descuento. Una factura marcada a
  mano por el admin no tiene fila en `pagos` y muestra su total.
- **Tabla del estado de cuenta**: celdas angostas (`px-3`, sin saltos de línea), la columna «Descuento» solo se
  pinta si el descuento por pago puntual está encendido, «Período» se oculta por debajo de `xl`, y la columna
  **«Acción» es `sticky right-0`**: el botón Pagar / Ver factura queda a la vista en cualquier ancho y lo que se
  desliza es el resto
- **Ordenar el listado** (07/10/2026): selector «Ordenar por» junto a los filtros de estado (parámetro GET `orden`):
  Más recientes (por defecto) · Más antiguas (`antiguas`) · Vencimiento más próximo (`vence_pronto`) · Vencimiento
  más lejano (`vence_tarde`). Se aplica al elegirlo y conserva el filtro de estado, y los filtros de estado conservan
  el orden. Se ordena en la vista con `usort` y un `match` de opciones fijas: un valor desconocido en la URL cae en
  el de por defecto. «Más recientes» / «Más antiguas» van por período y, dentro del mismo período, por fecha de
  creación (antes ese empate salía como llegara de la BD). La ventana de la factura no depende del orden
- Al pie de **toda** factura (pagada o no) va `assets/img/servicios_habbit.jpg`, la pieza «Todo lo que Habbit aporta a
  tu conjunto». Está dentro del `.fac-doc`, así que también sale al imprimir. Michael la comprimió el 05/10/2026:
  de un PNG de 3,7 MB a un JPG real de 313 KB (1055×1491 px). Si se reemplaza, mantener el nombre y que sea JPG
  de verdad, no un PNG renombrado (el PHP de XAMPP no tiene GD para convertirla).


## Pasarela de pagos: Wompi (07/10/2026, v32)

El titular paga sus facturas en línea por **Wompi** (Grupo Bancolombia: PSE, tarjetas, Nequi, Bancolombia…). Se usa
su **Web Checkout**: el titular sale a la página de pago de Wompi y vuelve. Habbit nunca ve ni guarda datos de
tarjetas o de bancos. Además se usa la **API de Wompi** (consulta de transacciones con la llave privada) y sus
**eventos** firmados.

| Qué | Dónde |
|---|---|
| Toda la lógica: enlace de pago, firma, consultas, eventos, aplicar el pago | `services/WompiService.php` |
| Entradas: `iniciar()`, `retorno()`, `evento()`, `probar()` | `controllers/WompiController.php` |
| Rutas | `routes/wompi.php` (con sesión) · `routes/wompi_retorno.php` y `routes/wompi_eventos.php` (sin sesión) |
| Intentos de pago (tabla `transacciones_wompi`) | `models/TransaccionWompiModel.php` |
| Registro del pago en la factura (fila en `pagos`, reserva, auditoría, correo) | `services/PagoService.php` |
| Página de resultado | `views/layouts/pago_resultado.php` |

**Está apagada hasta que se pongan las cuatro llaves** en `config/config.php`: `WOMPI_PUBLIC_KEY`,
`WOMPI_PRIVATE_KEY`, `WOMPI_EVENTS_SECRET` y `WOMPI_INTEGRITY_SECRET` (`WompiService::activo()`). Con alguna vacía
**el titular no puede pagar desde la app**, porque la pasarela es su única forma de pago: los pagos los registra la
administración con el botón «Pagado» de Cartera. El ambiente lo dice el
prefijo de la llave pública: `pub_test_` = pruebas (sandbox, no mueve dinero) · `pub_prod_` = producción.

### Recorrido

1. **Iniciar** (`routes/wompi.php?action=iniciar`, titular + CSRF). El servidor calcula el valor (total menos el
   descuento por pago puntual, **más el costo de transacción**), crea el intento en `transacciones_wompi` con una
   **referencia propia**
   (`HAB-<factura>-<10 hex>`; Wompi exige que no se repita) y redirige a `https://checkout.wompi.co/p/` con la
   **firma de integridad**: SHA-256 de `referencia + centavos + COP + vencimiento + secreto de integridad`. El enlace
   vence a los 60 minutos (`MINUTOS_VIGENCIA`), para que nadie pague con el valor de ayer una factura que hoy ya
   tiene mora o perdió el descuento. Wompi no procesa menos de $1.500 (`MONTO_MINIMO`).
2. **El titular paga en Wompi.**
3. **El resultado llega por tres caminos**, y los tres terminan en `WompiService::aplicarResultado()`:
   - **Retorno** (`routes/wompi_retorno.php?id=…`): Wompi devuelve al titular con el id de la transacción. Ese id
     solo sirve para preguntarle a Wompi (`GET /transactions/{id}` con la llave privada).
   - **Eventos** (`routes/wompi_eventos.php`): Wompi avisa de servidor a servidor, aunque el titular cierre la
     pestaña. Se comprueba la firma (`eventoValido()`: SHA-256 de los campos que nombra `signature.properties` +
     `timestamp` + secreto de eventos).
   - **Consulta propia** (`sincronizar()` / `revisarAbiertas()`): si los otros dos fallan, Habbit pregunta a Wompi
     por la referencia (`GET /transactions?reference=…`). Corre al abrir el estado de cuenta (solo los intentos
     abiertos de ese titular, máximo 3 y no más de una vez cada 30 s) y en `cron/diario.php`.

**Nada de lo que llega por el navegador se cree**: el estado de un pago solo se toma de la API de Wompi consultada
con la llave privada, o de un evento con la firma correcta. Además se exige que la referencia sea la del intento y
que el valor y la moneda coincidan con lo que se cobró.

### Costo de transacción (07/10/2026, v33)

Lo pidió Michael: **la comisión de Wompi la paga el titular**, como un renglón aparte de la factura, «**Costo de
Transacción», debajo del «*Cargo de Gestión de Sistema». El total de la factura y el botón «Pagar en línea» ya lo
incluyen.

- **Tarifa**: la del Plan Avanzado publicada en wompi.com: **2,65 % + $700 + IVA (19 %)** por pago aprobado. Son
  las constantes `COMISION_PORCENTAJE`, `COMISION_FIJA` y `COMISION_IVA` de `WompiService`. **Si el comercio tiene
  otra tarifa, o Wompi la cambia, se editan ahí.**
- **Cálculo** (`WompiService::costoTransaccion($valor)`): Wompi cobra su comisión sobre **todo** lo que se paga, y
  eso ya incluye el propio costo. Aplicar la tarifa solo al valor de la factura dejaría al conjunto con menos
  (en una de $301.000, $326 menos). Por eso se despeja el total:
  `total = (valor + 700 × 1,19) / (1 − 0,0265 × 1,19)`, y el costo es `total − valor`, redondeado al peso hacia
  arriba. Ejemplo: factura de $301.000 → costo $10.662 → se cobran $311.662 y al conjunto le quedan los $301.000.
- **Dónde queda**: `transacciones_wompi.monto_centavos` es todo lo que paga el titular y `costo_centavos` la
  parte que se queda Wompi. **A `pagos.monto_pagado` entra solo lo de la factura** (sin el costo): así el recaudo
  y los reportes muestran lo que de verdad recibe el conjunto, y sigue funcionando el cálculo de mora/descuento
  de la factura pagada. La auditoría `pago_registrado` lleva `costo_transaccion` en `datos_json`.
- **En la factura** (`titular/estado_cuenta.php`): por pagar, el renglón es el costo de lo que hoy hay que pagar
  (con el descuento por pronto pago, si aplica); pagada, el que de verdad se cobró
  (`TransaccionWompiModel::getCostosPagados()`), y «Por valor de» es el total pagado. **El renglón no sale** con la
  pasarela apagada ni en una factura que la administración marcó como pagada: ahí no hubo pago en línea.
- La tabla del estado de cuenta, el saldo pendiente, Cartera y los reportes **no** llevan el costo: es un cobro
  del pago en línea, no parte de la deuda.
- El correo de confirmación y la página de resultado muestran el total pagado y cuánto de él es costo de
  transacción.
- **El pago con código QR le cuesta menos al comercio (1 %)**, pero el medio no se conoce antes de pagar: a todos
  se les cobra la tarifa general, y en ese caso al conjunto le queda la diferencia.

### El pago se aplica una sola vez

El evento y el retorno suelen llegar a la vez. `aplicarResultado()` corre en una transacción con la fila del intento
bloqueada (`SELECT … FOR UPDATE`, también la de la factura): el segundo espera al primero y encuentra el pago ya
aplicado. Probado con cuatro procesos simultáneos: un solo pago. El correo sale después del `commit`.

`PagoService::registrar()` es lo que hace el pago (fila en `pagos` con método `pasarela` y el id de Wompi como
referencia, `marcarPagado()`, `confirmarPorFactura()` de la reserva y auditoría `pago_registrado`).
`PagoService::notificar()` manda el correo. `FacturaController::registrarPago()` usa los mismos dos métodos, pero
rechaza al titular y quedó sin pantalla que lo llame. **Un cambio en lo que pasa al pagar va en `PagoService`.**

### Estados de `transacciones_wompi.estado`

`iniciada` (se mandó a Wompi y no se sabe nada) · `pendiente` (Wompi la tiene en proceso) · `aprobada` ·
`rechazada` · `anulada` · `error` · `vencida` (se dejó de consultar: el titular abandonó el pago). Es `VARCHAR`, no
`ENUM`. `aplicada = 1` marca el intento que dejó pagada la factura. «Vencida» no cierra la puerta: si aun así llega
un pago aprobado, se aplica.

### Pagos aprobados que no se aplican

Quedan `aprobada` con `aplicada = 0`, el motivo en `detalle` y una fila en `logs_auditoria`
(`pago_wompi_sin_aplicar`), para que la administración devuelva el dinero o lo abone a otra factura:

- la factura ya estaba pagada (el admin la marcó entre tanto, o el titular pagó dos veces desde dos pestañas);
- la factura ya no existe (se eliminó, o su reserva se canceló);
- el valor o la moneda no coinciden con lo cobrado.

Si el comercio anula en Wompi un pago ya aplicado, la factura **no se toca sola**: queda `pago_wompi_anulado` en
auditoría. **Hoy esos casos solo se ven en Auditoría**: no hay una pantalla que los liste.

### La sesión: por qué el retorno y los eventos van sin cookie

La cookie de sesión es `SameSite=Strict`: cuando el titular vuelve desde Wompi o desde su banco, el navegador **no
la manda**. Si `config.php` abriera ahí una sesión normal, crearía una vacía y le mandaría una cookie nueva encima
de la suya: **le cerraría la sesión justo al volver de pagar**. Por eso `routes/wompi_retorno.php` y
`routes/wompi_eventos.php` ponen `ini_set('session.use_cookies', '0')` **antes** de incluir `config.php`, y al
terminar destruyen la sesión temporal (solo existió para las migraciones). La página de resultado es independiente
(sin menú) y no muestra nada delicado: el código de portería de una reserva no sale ahí. Su botón «Ir a mi estado de
cuenta» ya es una navegación dentro de Habbit, y ahí la sesión del titular sigue como la dejó.

> No quitar ese `ini_set` ni moverlo debajo del `require` de `config.php`. Y no usar `$_SESSION` en `retorno()` ni
> en `evento()`: ahí no hay usuario.

### El titular solo paga por la pasarela (07/10/2026)

Lo pidió Michael: la factura del titular **no tiene método de pago ni número de referencia**, esté o no encendida
la pasarela. Antes elegía «PSE / transferencia / efectivo», escribía una referencia y la factura quedaba pagada sin
que nadie verificara el dinero.

- **Con la pasarela encendida** (`titular/estado_cuenta.php`): botón «Pagar en línea» y botón PSE, que envían el
  mismo formulario a `routes/wompi.php`. Un pago en proceso sale como aviso azul arriba, y no se puede abrir otro
  pago de esa factura mientras tanto.
- **Con la pasarela apagada**: no hay botón de pago ni botón PSE. La factura se puede ver e imprimir, con el aviso
  «El pago en línea todavía no está disponible. Para pagar esta factura comunícate con la administración del
  conjunto», y el botón de la tabla dice «Ver factura» en vez de «Pagar».
- **`registrarPago()` rechaza siempre al titular**, también con un POST armado a mano. Esto cierra el pendiente «el
  titular marca su propia factura como pagada».
- **Lo que se pague por fuera** (efectivo, consignación) lo registran el administrador o el contador con el botón
  «Pagado» de Cartera (`marcarPagado()`), que también confirma la reserva si la factura era de una.

### Cartera y Finanzas

- **Cartera y Finanzas** muestra cómo está la pasarela (apagada / modo de pruebas / encendida) y, al administrador,
  el botón **«Probar conexión con Wompi»** (`WompiService::probarConexion()`): valida la llave pública, la privada y
  que las cuatro sean del mismo ambiente. Hace falta porque **una llave privada equivocada no da error** al consultar
  un pago: Wompi responde «no existe» (404) y el pago se quedaría «en proceso» sin explicación. Los secretos de
  integridad y de eventos no se pueden consultar: se confirman haciendo un pago de prueba.

### Poner en marcha

1. Crear la cuenta de comercio en Wompi y copiar las cuatro llaves del panel → *Desarrolladores*. Empezar con las
   de **pruebas**.
2. Ponerlas en el `config.php` de la **copia de despliegue** (nunca en el del repositorio: ver «Las llaves se
   subieron una vez a GitHub»). En local, como
   variables de entorno: `SetEnv WOMPI_PUBLIC_KEY pub_test_…` (y las otras tres) en la configuración de Apache de
   XAMPP.
3. En el panel de Wompi → *Desarrolladores* → **URL de eventos**: `https://webdeluxe.co/habbit/routes/wompi_eventos.php`.
   Se registra una por ambiente (pruebas y producción). En local Wompi no alcanza a `localhost`, y tampoco puede
   devolver al titular (ver «En local no hay retorno»): ahí el pago se confirma solo por la consulta propia.
4. Cartera y Finanzas → «Probar conexión con Wompi».
5. Hacer pagos de prueba con los datos de prueba que publica Wompi (aprobado, rechazado y PSE) y comprobar los tres
   caminos: volver a Habbit, cerrar la pestaña antes de volver, y la reserva.
6. Cambiar las cuatro llaves por las de **producción** y registrar la URL de eventos de producción.

### Las llaves se subieron una vez a GitHub (07/10/2026)

Para probar en local, Michael puso las cuatro llaves de **producción** en el `config/config.php` del proyecto, y
el commit **«versión 83» (`fdba502`) las subió al repositorio** (`michaelgrillogaitan/kabahs`, que es privado: no
quedaron públicas). Ese mismo día se pasaron al `config.php` de la copia de despliegue y se vaciaron en el del
proyecto.

- **Siguen en el historial de git** (commit `fdba502`): vaciar el archivo no las borra de ahí. Mientras no se
  **generen llaves nuevas en el panel de Wompi**, quien tenga acceso al repositorio las puede leer. Con el secreto
  de eventos se pueden fabricar avisos de pago falsos (facturas pagadas sin dinero), y con la llave privada,
  consultar y anular transacciones. Está en Pendientes.
- **Regla**: en el `config.php` del proyecto las cuatro líneas `WOMPI_*` terminan siempre en `?: ''`. Antes de un
  commit, `git diff config/config.php` no debe mostrar ninguna llave. Para probar en local se pasan como
  variables de entorno de Apache (`SetEnv`), que no están en el repositorio.
- Con el `config.php` del proyecto vacío, **en local la pasarela queda apagada**: el titular no ve botón de pago.

### Comprobado y por comprobar

- **Comprobado** (07/10/2026) contra un Wompi falso local y una BD de prueba aparte, 117 comprobaciones: pago
  aprobado, rechazado y en proceso; evento con firma buena, mala y repetido; reserva; factura ya pagada; valor que
  no coincide; titular que no vuelve; intento abandonado; cuatro avisos simultáneos; cron; borrado automático;
  migración desde cero; que el titular no puede darse por pagado con la pasarela encendida ni apagada; y que la
  administración sigue marcando facturas como pagadas.
- **Comprobado contra el Wompi real de pruebas, sin llaves**: este equipo llega a la API, `GET /transactions/{id}`
  responde 404 sin una llave válida, `GET /transactions?reference=` existe y exige llave (401) y la página de pago
  responde.
- **Comprobado contra el Wompi real con las llaves de Michael** (07/10/2026, solo lectura): Wompi acepta la llave
  pública y la privada, la página de pago abre con la dirección que arma la app, y la búsqueda por referencia
  responde `{"data": [ … ], "meta": …}`, que es la forma que espera `buscarPorReferencia()`.
- **Falta**: un pago de principio a fin en el Wompi real (aprobado, rechazado y PSE), con el retorno y los eventos
  funcionando; eso solo se puede probar desde el hosting, no desde `localhost`.

### En local no hay retorno (07/10/2026)

Al pulsar «Pagar en línea» desde XAMPP, Wompi respondía **«403 ERROR – The request could not be satisfied. Request
blocked» (CloudFront)** y ni abría la página de pago. La causa: Wompi bloquea todo enlace de pago cuyo
`redirect-url` apunte a `localhost` o a una IP (se comprobó variante por variante: con `localhost` o `127.0.0.1`
da 403; sin `redirect-url`, o con un dominio, da 200; el `%20` de la carpeta no influye).

- `WompiService::urlRetorno()` devuelve `null` cuando `BASE_URL` es `localhost` o una IP, y entonces `urlPago()` **no
  manda `redirect-url`**. El titular termina en la página de resultado de Wompi y vuelve a Habbit por su cuenta; el
  pago se aplica al abrir el estado de cuenta (consulta propia). La factura le avisa con una nota amarilla.
- En el hosting (un dominio de verdad) el retorno se manda como siempre.
- **Si vuelve a salir ese 403 de CloudFront**, casi seguro es otra vez un valor del enlace de pago que el filtro de
  Wompi rechaza: probar la dirección quitando parámetros uno por uno.

> **Probar sin llaves**: un Wompi falso con `php -S` que responda `/v1/transactions/{id}`,
> `/v1/transactions?reference=` y `/v1/merchants/{llave}`, y la constante **`WOMPI_API_URL`** apuntando a él (solo
> existe para eso, como `BREVO_API_URL`). Las llaves se pasan con `putenv()` antes de incluir `config.php`, y la BD
> con `define('DB_NAME', …)`: **siempre una BD de prueba**. La página de pago no se puede simular: se prueba que el
> redirect lleve los parámetros y la firma correctos.

---

## Rol Interno: Ingeniero

Rol invisible añadido en v12 para uso exclusivo del dueño/operador de la plataforma (no es un rol de negocio del conjunto residencial). Tiene **todos los poderes de `administrador`** más el control exclusivo del cargo de gestión del sistema.

### Cómo funciona la herencia de permisos
`Auth::requerir()` (`config/auth.php`) centraliza todo:
```php
$rolActual = $_SESSION['usuario_rol'] ?? '';
if ($rolActual === 'ingeniero' && in_array('administrador', $rolesPermitidos, true)) {
    return; // autorizado — no hace falta tocar cada vista
}
```
Como casi toda la app usa `Auth::requerir('administrador')` (o listas que incluyen `'administrador'`), `ingeniero` pasa automáticamente por **todas** esas vistas sin necesidad de editarlas una por una. `Auth::esAdmin()` también trata `ingeniero` como admin. Excepciones puntuales donde el rol se compara "a mano" contra `$_SESSION['usuario_rol']` (no vía `Auth::requerir()`) se normalizan manualmente a `'administrador'` en cada archivo: `views/layouts/sidebar.php` (menú y etiqueta de rol mostrados), `views/layouts/chatbot_widget.php` (visibilidad del widget), `index.php` (redirect post-login), `controllers/AuthController.php` (disparo de 2FA).

### Invisibilidad total (nunca aparece en la UI)
- `UsuarioModel::getRoles()` excluye `ingeniero` con `WHERE nombre <> 'ingeniero'` — es la única fuente de los `<select>` de rol y del JSON embebido en `views/administrador/usuarios.php`, así que basta este filtro para ocultarlo en toda esa pantalla.
- `UsuarioModel::getTodos()` (lista de usuarios del admin) excluye cualquier usuario cuyo rol sea `ingeniero`.
- `UsuarioModel::getRolPorNombre()` rechaza explícitamente el string `"ingeniero"` (cierra también la vía de importación CSV en `ImportController`).
- El sidebar reutiliza el menú de `administrador` (`$rolMenu = $rol === 'ingeniero' ? 'administrador' : $rol;`) — mismos enlaces/poderes. La etiqueta de rol bajo el nombre sí muestra el valor real (`$rol`, "Ingeniero") porque esa pantalla solo la ve el propio ingeniero al iniciar sesión, nunca otro usuario — no rompe la invisibilidad frente a los demás roles.

### Solo se crea por base de datos, nunca por la app
- `UsuarioController::crear()` y `actualizar()` rechazan (con `UsuarioModel::esRolIngeniero($rolId)`) cualquier intento de asignar ese rol vía POST, sin importar el origen del request — la interfaz jamás puede crear ni convertir a nadie en `ingeniero`.
- `database/kabash_retail.sql` y `database/kabash_retail - copia.sql` **sí siembran directamente** el único usuario con este rol (sección 12 del script, `rol_id = 6`, correo `michaelgrillito.apg12@gmail.com`) — es una decisión deliberada porque son instalaciones personales de Michael, no una plantilla genérica para terceros. La fila del rol en `roles` existe para integridad referencial; el usuario semilla existe porque así lo pidió explícitamente el dueño del proyecto.
- **El usuario semilla se crea sin contraseña** (03/10/2026): `password_hash = '!'`, que no es un hash válido, así
  que nadie entra con él hasta ponerle una. Antes los scripts traían el hash de una contraseña temporal conocida
  (y la contraseña misma en un comentario), visibles en el repositorio. Tras importar: «¿Olvidaste tu contraseña?»
  con ese correo (necesita el correo configurado), o un `UPDATE` con un hash generado en el equipo. **Ningún hash
  ni contraseña va en un archivo del repositorio.** El historial de git sigue teniendo el hash viejo: por eso
  cualquier instalación que aún use esa contraseña temporal debe cambiarla.
- Para convertir a `ingeniero` cualquier otra cuenta ya existente: `UPDATE usuarios SET rol_id = (SELECT id FROM roles WHERE nombre='ingeniero') WHERE id = ?;` directo en la BD.

### 2FA igual que administrador
`AuthController::login()` dispara el código por correo para `in_array($usuario['rol'], ['administrador','ingeniero'], true)` (antes era solo `=== 'administrador'`). El resto del flujo (`iniciar2fa`, `verificar2fa`, plantilla `codigo_2fa`) es idéntico y no necesitó cambios.

### Poder exclusivo: `cargo_gestion_sistema`
- Antes era el literal `1000` hardcodeado en `FacturaModel::generarMesAutomatico()` y en 3 puntos de `FacturaController` (crear factura, cobro masivo, email). Ahora vive en `parametros.cargo_gestion_sistema` y se lee con `FacturaModel::getParametro('cargo_gestion_sistema')` (mismo helper cacheado que usan `cargo_administracion`, etc.).
- **Nunca** se agregó a `$clavesPermitidas` de `FacturaController::actualizarParametro()` / `actualizarConfigFinanciera()` (los endpoints normales del admin) — así ni un administrador real puede tocarlo, ni siquiera manipulando el POST.
- Único punto de escritura: `FacturaController::actualizarCargoGestionSistema()`, gateado con `Auth::requerir('ingeniero')` **exacto** (sin el fallback de administrador — aquí si excluye a los admins reales). Ruta: `routes/facturas.php` → `action=actualizar_cargo_gestion_sistema`.
- El campo para editarlo vive en `views/administrador/facturas.php`, dentro del mismo modal "Configuración financiera", pero solo se renderiza si `Auth::rolActual() === 'ingeniero'` — un admin normal ni siquiera ve el `<input>` en el HTML.

---

## Sistema de Tickets (Solicitudes / PQR)

- Roles que crean: titular (43 categorías activas) y celador (32 categorías activas)
- Estados genéricos (solo **Contador** en código nuevo): `abierto` · `en_proceso` · `cerrado`
- Estados del Administrador: ver «Ciclo de estados del Administrador» más abajo
- Estados de Convivencia: ver «Ciclo de estados de Convivencia» más abajo
- Campos clave: `prioridad`, `destino_rol`, `visible_admin_exencion`, `escalado_admin`, `asignado_a`, `evidencia_url`

### Prioridad automática (el usuario NO la elige ni la ve)
Al crear una solicitud, el usuario solo escoge **categoría** + **descripción** (el selector de prioridad fue eliminado del formulario). El sistema calcula `prioridad` y `destino_rol` copiándolos de la categoría (`categorias_ticket.criticidad` / `.destino_rol`) en el momento de creación — cambios futuros al catálogo no afectan tickets ya creados. La prioridad tampoco se muestra en las vistas del creador (`titular/mis_tickets.php`, `celador/dashboard.php`) ni en su email de confirmación.

### «Mis Solicitudes» del titular

Cada tarjeta de `titular/mis_tickets.php` muestra el **número de la solicitud** (`#id`, el mismo que ve el
staff en su tabla) arriba a la derecha, y sobre la etiqueta de estado el rótulo **«Acciones tomadas»**.

La vista tiene dos pestañas: **Activas** (por defecto) y **Archivadas** (`?archivadas=1`). Las solicitudes que
Administración o Convivencia terminan se archivan y salen de «Activas», pero el titular las conserva en
«Archivadas» con su estado final, respuestas y documentos. El filtro se pasa al modelo como
`$filtros['archivados']` (mismo patrón que los listados del staff) y el formulario de filtros conserva la
pestaña con un campo oculto. En un caso escalado la tarjeta pinta `estado_admin`, igual que la vista del staff.

### Filtros responsive en las vistas de solicitudes

En celular los filtros de `administrador/tickets.php`, `contador/tickets.php` y `convivencia/tickets.php` son una
**grilla de 2 columnas** (`grid grid-cols-2 … sm:flex sm:flex-wrap`): fechas lado a lado, Categoría y Archivo a
todo el ancho, Filtrar + Limpiar en una fila y «Descargar reporte» debajo. Desde `sm` vuelve el `flex-wrap` de
siempre. El problema de raíz era el `<select>` de categoría: sin `w-full` toma el ancho de su opción más larga y
se salía del panel; en escritorio lleva `sm:max-w-[16rem]` por lo mismo. Los tres bloques son idénticos salvo el
prefijo de los ids (`tkt` / `ctk` / `cvk`): un cambio en uno casi siempre va en los tres.

### Filtro de categoría con búsqueda

El `<select>` de categoría de los filtros de solicitudes —el compartido del staff
(`views/layouts/_filtros_solicitudes.php`) y el de «Mis Solicitudes» del titular— lleva `data-buscador`.
`common.js` lo convierte en un campo de texto con lista desplegable y busca sin distinguir mayúsculas ni tildes.
El `<select>` original queda oculto pero **sigue enviando `categoria_id`** al formulario, así que sin JS el filtro
funciona igual (mejora progresiva). Lo implementan `habbitBuscadorSelect()` y `habbitInitBuscadoresSelect()`; se
inicializa sola en `DOMContentLoaded` para cualquier `select[data-buscador]`. El campo mide `sm:w-64` (16rem) y la
lista se abre con todas las opciones; al elegir una se dispara `change`. Escape cierra y restaura la categoría;
Enter elige la primera coincidencia si hay texto nuevo y, si no, envía el formulario.

**También está en el formulario de crear solicitud/reporte** (`views/celador/crear_ticket.php`, el compartido por
titular y celador; las categorías salen de `getCategorias($rol)`). Ahí el campo va a todo el ancho con el padding
del resto del formulario: la vista le pasa `data-buscador-envoltura` y `data-buscador-input` con sus clases, que
reemplazan el ancho y el estilo por defecto del helper. Como ese `<select>` es `required`, al iniciar el buscador
la validación se mueve: `required` pasa al campo de texto **visible** y el select oculto lo pierde (pero NO queda
`disabled`, sigue enviando `categoria_id`). Con el campo vacío responde la validación nativa del propio campo; si
el usuario escribe algo pero no elige ninguna opción, el envío se cancela y la lista se reabre con sus
coincidencias.

### «Posible implicado» (celador y titular)

En `views/celador/crear_ticket.php` (formulario compartido por celador y titular), cualquiera de los dos
puede señalar **opcionalmente** la unidad a la que apunta el reporte: un `<select>` de torre que filtra
otro de apartamento, bajo el rótulo «Posible implicado». Dejarlo vacío es válido y es el valor por defecto.

- **Se guarda en `tickets.apartamento_id`**, que ya existía (FK nullable a `apartamentos`) y **no la usaba
  nadie** — estaba en NULL en el 100% de los tickets. Por eso no hizo falta migración. Hoy la llenan el
  celador y el titular al señalar el posible implicado. Si alguna vez se necesita guardar «el apartamento
  del que reporta», habrá que añadir otra columna: esta ya significa «unidad señalada como posible implicada».
- El `<select>` de apartamentos se **reconstruye por JS** desde el arreglo `APARTAMENTOS`
  (`TicketModel::getApartamentosConTorre()`), no se ocultan `<option>` con CSS — mismo motivo que en
  «Llamados de Atención».
- `TicketController::crear()` lo valida contra la BD con `TicketModel::existeApartamento()`, así que un id
  manipulado en el POST no entra. El formulario del titular también lo ofrece.
- Los listados lo exponen como `implicado_torre` / `implicado_apto` (LEFT JOIN en `getPorDestino()` y
  `getByUsuario()`), y las vistas de solicitudes de administrador, contador y convivencia lo muestran en el
  panel de detalle como «Posible implicado». La tarjeta de «Mis Solicitudes» del titular también lo muestra.

#### El staff lo edita en reportes del celador y en solicitudes de titular (06/10/2026)

En el detalle de **todo reporte radicado por un celador**, la casilla «Posible implicado» sale siempre: con la
unidad y el botón **«Editar»**, o con «Sin señalar» y el botón **«Agregar»** si el celador no puso ninguna. El
botón despliega torre + apartamento y «Guardar»; la opción «Sin posible implicado» lo quita. En una solicitud
de **titular**, la casilla solo se pinta si hay unidad y el botón **«Editar» / «Agregar»** lo ven
**Administración y Convivencia** (el titular lo elige al radicar; el contador no lo edita).

- **Quién lo cambia**: quien puede actuar sobre el caso, la misma regla de `responder()` y de adjuntar
  documentos (`puedeAdjuntarDocumento()`). El administrador en todo lo que le aparece; convivencia en sus casos
  **mientras no los haya escalado** (después quedan como historial y lo edita el Admin); el contador solo en
  los reportes del celador. En las solicitudes del titular, únicamente Administración y Convivencia. El
  celador no lo edita después de enviar el reporte.
- `routes/tickets.php?action=actualizar_implicado` → `TicketController::actualizarImplicado()` →
  `TicketModel::actualizarImplicado()`. El servidor revalida todo: que el caso sea de un celador (los tres
  roles) o de un titular (solo Administración y Convivencia), el permiso y que el apartamento exista
  (`existeApartamento()`).
- Cada cambio queda en `logs_auditoria` como `editar_implicado_ticket`, con `datos_json` =
  `{antes, despues}` (`null` = sin implicado). Un envío que no cambia nada no se registra.
- La vista: `solHtmlImplicado()`, `solAlternarImplicado()` y `solFiltrarAptosImplicado()` de `solicitudes.js`.
  Las opciones salen de **`APTOS_FILTRO`**, el arreglo que las tres vistas ya embebían para el filtro de
  unidad (las torres se derivan de él); `habbit_sol_datos()` agrega `implicado_id` para dejar elegida la
  unidad actual. Cada vista le pasa su `PUEDE_ADJUNTAR` a `solHtmlSolicitante(t, …)` y declara su rol en
  `SOLICITUDES.rol`, que `solHtmlImplicado()` usa para decidir si muestra el botón en solicitudes de titular.
- Al guardar, el administrador vuelve a la pestaña del creador: **Celadores** (`?rol_creador=celador`) o
  **Residentes** (`?rol_creador=titular`).
- **También sale en el listado**: en la columna «Residente / Apto» (`_fila_solicitud_inicio.php`), bajo el
  nombre de quien radicó (y de su unidad, si es titular), va la unidad señalada («Torre 1 · Apto 504») con el
  ícono ámbar de la casa y `title="Posible implicado"`. Sin implicado no se pinta la línea. No confundirla con
  la unidad de quien radica, que es la línea sin ícono. El filtro por torre y apartamento **encuentra por
  cualquiera de las dos** (ver «Filtro por torre y apartamento»).

---

### Enrutamiento por categoría
Cada categoría define a qué rol llega la solicitud: `administrador`, `contador` o `convivencia`. Métodos en `TicketModel`:
- `getParaAdministrador($filtros)` — `destino_rol='administrador'` OR `escalado_admin=1` OR `visible_admin_exencion=1`
- `getParaContador($filtros)` — `destino_rol='contador'`
- `getParaConvivencia($filtros)` — `destino_rol='convivencia'` (se queda visible aunque esté escalado, como historial)

### Regla de excepción (categorías graves de Convivencia)
Algunas categorías de Convivencia (agresiones, sustancias ilícitas, robos, riesgo de salud/vida, etc.) tienen `exencion_admin=1` → sus tickets nacen con `visible_admin_exencion=1`, así el Admin las ve desde el inicio en **solo lectura + comentario** (no puede cambiar el estado; Convivencia sigue siendo dueño del caso).

### Escalar a Admin (Convivencia → Administrador)
Cuando un caso de Convivencia se sale de su alcance, el rol `convivencia` puede reenviarlo con el botón "Reenviar a Admin" (`action=escalar_admin` → `TicketController::escalarAdmin()` → `TicketModel::escalarAAdmin()`, pone `escalado_admin=1`). A partir de ahí el caso **pasa a ser del Admin** (control total); Convivencia lo conserva en su listado solo como historial de solo lectura. Esto reemplazó el viejo flujo (Admin → Convivencia vía `reenviado_convivencia`, ya no se usa).

### Autorización de gestión (`TicketController::puedeGestionar()`)
Determina si un rol de staff puede cambiar el estado / comentar un ticket dado su enrutamiento actual — usado en `actualizarEstado()` y `responder()`:
```php
'administrador' => destino_rol === 'administrador' || escalado_admin == 1,
'contador'      => destino_rol === 'contador',
'convivencia'   => destino_rol === 'convivencia' && escalado_admin == 0,
```

### Ciclo de estados del Administrador (v16)
Las solicitudes con `destino_rol='administrador'` tienen su propio ciclo de 3 estados en lugar de
Abierto/En proceso/Cerrado: `en_revision` («En Revisión», estado inicial al crear) → `en_tramite`
(«En Trámite») → `tramitado` («Tramitado / Terminado», estado final).

- Lista ordenada: `habbit_estados_administrador()` en `config/helpers.php`; las etiquetas/colores salen
  del mismo `habbit_catalogo_estados_ticket()` de siempre.
- El **Contador** conserva `abierto`/`en_proceso`/`cerrado` — su enrutamiento (`destino_rol='contador'`)
  no cambió.
- **El Admin usa estos tres estados SIEMPRE, también en los casos escalados desde Convivencia** (v21).
  Antes el conjunto se elegía solo por `destino_rol`, así que en un caso escalado el desplegable del Admin
  le ofrecía los 8 estados de Convivencia. Ver «Dos estados en paralelo».
- Los tickets viejos que quedaron en `abierto`/`en_proceso`/`cerrado` siguen mostrándose con su etiqueta
  (el `ENUM` solo se amplió), pero el `<select>` del Admin ya solo ofrece los 3 nuevos; el panel de
  detalle muestra «Estado actual: …» para que se vea el valor real antes de moverlo.

### Dos estados en paralelo en un caso escalado (v21)

Cuando Convivencia escala un caso, **la solicitud pasa a tener dos estados a la vez**:

| Columna | Quién la mueve | Qué significa |
|---|---|---|
| `estado` | Convivencia, hasta que escala | Queda **congelado** en el punto donde Convivencia lo dejó: es el historial del caso |
| `estado_admin` | El Administrador | Su ciclo En Revisión → En Trámite → Tramitado. `NULL` si la solicitud nunca se le designó |

- `escalarAAdmin()` pone `escalado_admin = 1` **y** `estado_admin = 'en_revision'`.
- `TicketController::actualizarEstado()` calcula `$pistaAdmin` (caso escalado + quien edita es admin o
  ingeniero): si es cierto valida contra `habbit_estados_administrador()` y llama a
  **`cambiarEstadoAdmin()`**, que escribe `estado_admin` y nunca toca `estado`.
- `cambiarEstadoAdmin()` aplica igual el cierre y el archivado: `tramitado` fija `cerrado_en` y
  `status_archivado = 1`.
- En la vista del Admin el `<select>` se arma **siempre** con `ESTADOS_ADMIN`; el valor actual sale de
  `estadoAdmin` si el caso es escalado. La columna ESTADO de su tabla también muestra `estado_admin` en
  esos casos, y la leyenda del panel añade «Convivencia lo dejó en …» para no perder ese dato.
- **`views/convivencia/tickets.php` tiene una columna «Estado designado por admin»** que pinta
  `estado_admin` con su badge, **en blanco si es `NULL`**. Vive solo en esa vista: es información que
  únicamente le sirve a Convivencia para seguir un caso que ya no gestiona.

---

### Archivado automático (v16)
`habbit_estado_ticket_archiva()` marca los estados que además **archivan** la solicitud
(`tickets.status_archivado = 1`): `tramitado` (lo pone el Admin) y `archivado` (lo pone Convivencia).
`TicketModel::cambiarEstado()` escribe la bandera en el mismo `UPDATE`; devolver el ticket a un estado
anterior lo desarchiva. Una solicitud archivada desaparece de todos los listados normales —incluido el
del titular, que filtra `status_archivado = 0`— y solo se consulta con el checkbox «Ver archivadas» de
las vistas de Administrador y Convivencia (`?archivadas=1` → `$filtros['archivados']` en
`TicketModel::getPorDestino()`) o con la pestaña «Archivadas» de «Mis Solicitudes» del titular
(`TicketModel::getByUsuario()`). Ambos estados son también «finales» para `habbit_estado_ticket_es_final()`,
así que fijan `cerrado_en`.

### Documentos de proceso (v16 · destinatario en v17)
Archivos **PDF o Word** que adjunta el staff a una solicitud. Tabla `documentos_ticket`; acciones
`subir_documento` · `descargar_documento` · `eliminar_documento` en `routes/tickets.php`.

**`documentos_ticket.visibilidad` decide a quién van dirigidos, y lo fija el rol que sube el archivo**
(`TicketController::visibilidadSegunRol()`, el usuario no lo elige):

| Sube | `visibilidad` | Quién lo descarga |
|---|---|---|
| `administrador` · `convivencia` | `interno` | Solo administrador y convivencia — comprobante del proceso |
| `contador` | `titular` | El contador **y quien radicó la solicitud** (titular o celador) |

- El acceso a **un documento concreto** lo decide `TicketController::puedeVerDocumento()`: si es `titular`,
  además del staff lo alcanza el autor de la solicitud (`tickets.creado_por`); si es `interno`, nunca sale
  del staff. El gate de nivel ticket (`puedeVerDocumentos()`) sigue siendo el mismo criterio con que ese
  ticket aparece en el listado de cada rol, por eso el admin y convivencia no ven nada de las solicitudes
  contables y viceversa.
- El autor los ve en `titular/mis_tickets.php` y `celador/mis_tickets.php` mediante el partial compartido
  `views/layouts/_documentos_titular.php` (se carga con `include_once` y se llama a
  `habbit_vista_documentos_titular($docsTicket)` en cada vuelta del `foreach`),
  alimentado por `TicketModel::getDocumentosPorTickets($ids, soloParaTitular: true)`.
- `ingeniero` opera como administrador aquí, vía `TicketController::rolStaff()`.
- **Almacenamiento**: `uploads/documentos/` con un `.htaccess` que deniega el acceso directo
  (`Require all denied` + fallback `Deny from all`); el nombre en disco es un `uniqid()`, el original se
  guarda en BD. El archivo **solo** se entrega por `descargar_documento`, que revalida el rol y que ese
  ticket sea visible para él (`TicketController::puedeVerDocumentos()`).
- **Quién adjunta** (`puedeAdjuntarDocumento()`): misma regla que `responder()` — quien gestiona el caso
  (`puedeGestionar()`), más el Admin sobre los casos graves de Convivencia que ve por excepción.
  Convivencia pierde la capacidad de adjuntar en cuanto el caso se escala a Admin (queda solo lectura).
- **Quién elimina**: quien lo subió, y además cualquier administrador sobre sus propios casos.
- **Validación**: máx. 10 MB, extensión en `.pdf/.doc/.docx` y `finfo` contra `TicketController::DOC_MIMES`
  (acepta `application/zip` y `application/octet-stream` para .docx/.doc porque libmagic no siempre
  reconoce el tipo OOXML/OLE exacto).

### Ciclo de estados de Convivencia (v13)
Los tickets con `destino_rol='convivencia'` (incluidos los ya escalados a Admin) usan su propio conjunto de 8 estados en lugar de Abierto/En proceso/Cerrado, en este orden: `en_revision_convivencia` ("En Revisión de Convivencia", estado inicial al crear) → `llamado_atencion_pedagogico` → `citacion_conciliacion` → `reincidente_requiere_atencion` → `acuerdo_compromisos` → `asignado_administracion` → `cierre_preventivo` → `archivado` (estado final, equivalente a "cerrado" para efectos de `cerrado_en` y de ocultar el formulario de respuesta del titular).

- Catálogo de labels/colores de **todos** los estados posibles (los 3 genéricos + los 8 de Convivencia): `habbit_catalogo_estados_ticket()` en `config/helpers.php`.
- Lista ordenada de los 8 estados seleccionables de Convivencia: `habbit_estados_convivencia()`.
- Un estado es "final" (`cerrado` o `archivado`) según `habbit_estado_ticket_es_final()` — se usa para fijar `cerrado_en` en `TicketModel::cambiarEstado()` y para ocultar el formulario de respuesta del titular en `mis_tickets.php`.
- Quién puede cambiar el estado sigue exactamente la misma regla de `puedeGestionar()` de arriba: mientras el caso no esté escalado, solo Convivencia edita el estado; una vez `escalado_admin=1`, solo el Admin puede seguir cambiándolo (Convivencia queda en solo lectura sobre ese caso). Esto se valida en `TicketController::actualizarEstado()` eligiendo el conjunto de estados válido según `destino_rol`.
- Visible para: Convivencia (`views/convivencia/tickets.php`), Administrador (`views/administrador/tickets.php`, solo en casos escalados) y el titular que emitió la solicitud (`views/titular/mis_tickets.php`).
- `TicketModel::crear()` fija el estado inicial según `destino_rol` (`en_revision_convivencia` si es Convivencia, `abierto` en cualquier otro caso).

### Código compartido entre las tres vistas de solicitudes

`administrador/tickets.php`, `contador/tickets.php` y `convivencia/tickets.php` eran casi copias (SonarQube
marcaba entre el 6 % y el 16 % de cada una como duplicado). Lo común quedó en un solo sitio:

| Qué | Dónde |
|---|---|
| Estilos (fila seleccionada, ventana flotante, impresión) | `assets/css/solicitudes.css` |
| Selector de mes, cerrar detalle + Esc, filtro de apartamentos, y las piezas del detalle: cabecera, asunto, datos del solicitante, mensaje con evidencia, documentos e historial | `assets/js/solicitudes.js` (funciones `sol…`) |
| Formulario de filtros, selector de mes, paginación, contenedor del detalle, fila del listado | partials `views/layouts/_filtros_solicitudes.php`, `_solicitudes_*.php`, `_fila_solicitud_*.php` |
| Lectura de filtros, filtro por fecha, nombre del mes y datos de cada fila (comentarios, notas, documentos, campos comunes del panel) | `habbit_sol_…()` y `habbit_mes_label()` en `config/helpers.php`; cada vista suma sus campos propios con `habbit_sol_datos($t) + [ … ]` |

- Lo que cambia por vista llega por la constante JS **`SOLICITUDES`** (`prefijo` de ids, parámetros extra al
  cambiar de mes) y, en PHP, por las variables `$filtro…` que cada
  vista fija antes de incluir `_filtros_solicitudes.php`.
- **`solicitudes.js` se carga sin `defer` y justo antes del `<script>` en línea de la vista**: ese script
  registra listeners con funciones del archivo en cuanto se ejecuta. Si se le pone `defer`, se rompe.
- Cada vista conserva su `abrirDetalle()`, porque el panel cambia mucho por rol (estados, medidas, notas
  internas, escalar, permisos de vehículo), pero arma las secciones comunes llamando a las funciones `sol…`.
- Se comprobó con Chrome headless que el HTML del detalle, el CSV, las opciones de apartamentos y el
  formulario de filtros salen **idénticos** a antes en las tres vistas.
- **La fila ya no lleva `onclick` ni `tabindex`** (03/10/2026): el clic en cualquier parte de la fila lo atiende un
  listener de `solicitudes.js` (ignora los clics en botones, enlaces y campos), que también cierra la ventana al
  pulsar el fondo. Con teclado se abre con el botón «Abrir» de la última celda. Por eso `solicitudes.js` se carga
  ahora con `?v=<filemtime>`: un navegador con la copia vieja se quedaría sin el clic de la fila.

### El detalle abre como ventana flotante

En las tres vistas de solicitudes (administrador, contador, convivencia) el detalle **ya no es un panel
lateral de 440 px**: al hacer clic en una fila se abre `#detailOverlay`, una capa fija y centrada con el
contenido en `max-w-3xl`. La tabla quedó a todo el ancho.

- `abrirDetalle()` quita `hidden` del overlay y pone `document.body.style.overflow = 'hidden'` para que el
  fondo no haga scroll detrás.
- `cerrarDetalle()` lo revierte y deselecciona la fila. Se dispara con la **X** de la cabecera, con **Esc**
  y al hacer clic **fuera** del recuadro (`event.target === this` en el overlay, para que un clic dentro no
  lo cierre).
- Desapareció `#detailPlaceholder` («Ninguna solicitud seleccionada»): con la ventana flotante no hay un
  hueco lateral que rellenar.
- El `@media print` ahora desactiva el posicionamiento fijo del overlay, para que al imprimir el detalle
  salga en el flujo normal de la página.

---

### Notas internas (v22)

Sección de comentarios **privada del staff** en el detalle de la solicitud, visible y escribible solo por
**administrador y convivencia** (más `ingeniero`, que opera como administrador).

- Reutiliza `comentarios_ticket` con la bandera **`interno`**. Ojo: esa tabla **ya se usaba** para la
  conversación con quien radicó la solicitud — ahí es donde escribe `responder()` y por eso cada mensaje le
  manda correo. Las notas internas son lo contrario: no notifican a nadie.
- `getComentariosPorTickets($ids, $incluirInternos = false)` **excluye las internas por defecto**. Es
  deliberado: si una vista nueva olvida el parámetro, el fallo es no mostrarlas, nunca filtrarlas a quien no
  debe. Solo `administrador/tickets.php` y `convivencia/tickets.php` pasan `true`.
- Las escribe `routes/tickets.php?action=comentario_interno` → `TicketController::comentarioInterno()`,
  que exige `['administrador','convivencia']` y además reusa `puedeVerDocumentos()`: si la solicitud no le
  aparece en su listado, tampoco puede anotarla.
- La línea de tiempo del panel se llamaba «Historial / Notas internas» aunque mostraba la conversación
  pública; se renombró a **«Historial de la solicitud»** para que el nombre no choque con la sección nueva.

### Medidas aplicadas (v23)

Checklist en el detalle de la solicitud. **El Administrador las marca**; **Convivencia las consulta
en solo lectura** en los casos que ya le reenvió (en la web y en el caso imprimible). Opciones actuales:
Llamado de atención formal · Restricción de Zonas Comunes · Multa económica · Retiro de Parqueadero ·
Proceso Legal / Autoridades / Policía / Juzgado.

- El catálogo vive en **`habbit_medidas_solicitud()`** (`config/helpers.php`). **Agregar una opción es
  editar ese arreglo y nada más**: `medidas_ticket.medida` es `VARCHAR`, no `ENUM`, justamente para que
  ampliarlo no exija migración.
- Una **fila por medida marcada**, con `marcado_por` y `creado_en`. `guardarMedidas()` solo inserta lo
  nuevo y borra lo desmarcado, así que una medida que ya estaba **conserva su fecha y su autor** en vez de
  recrearse en cada guardado: son sanciones y el rastro importa.
- `TicketController::actualizarMedidas()` exige `Auth::requerir('administrador')` e **intersecta lo recibido
  con el catálogo**, así que un valor inventado en el POST no entra. `medidas[]` es un arreglo, así que se
  lee de `$_POST` (`filter_input` no maneja arreglos).
- El `json_encode` del catálogo lleva `JSON_UNESCAPED_SLASHES`: sin eso, «Proceso Legal / Autoridades…»
  salía con las barras escapadas como `\/` en el HTML.

---

### Filtro por torre y apartamento

Las tres vistas de solicitudes filtran por las dos unidades que muestra la columna «Residente / Apto»: la
**de quien radicó** la solicitud **o la señalada como «posible implicado»** (esto último desde el 06/10/2026;
antes el filtro ignoraba al implicado y, como el celador no tiene unidad, filtrar por torre nunca traía sus
reportes). Basta con que coincida una de las dos.

- `getPorDestino()` añade un `LEFT JOIN` a la unidad vigente del creador con alias `hpc` / `apc` / `torc`
  (los alias `ap` / `tor` ya estaban tomados por el implicado) y expone `creador_torre` / `creador_apto`.
- `aplicarFiltros()` acepta `torre_id` (`apc.torre_id = ? OR ap.torre_id = ?`) y `apartamento_id`
  (`hpc.apartamento_id = ? OR t.apartamento_id = ?`). Cada condición va entre paréntesis porque se une con
  `AND` a los demás filtros, y cada una lleva **dos** parámetros.
- El `<select>` de apartamentos se **reconstruye por JS** al cambiar de torre (`filtrarAptosSolicitudes()`),
  igual que en llamados y en «posible implicado».
- De paso, la columna «Residente / Apto» ahora **sí muestra el apartamento**: el encabezado lo prometía pero
  la celda solo pintaba el nombre.

### Ordenar el listado (06/10/2026)

Selector **«Ordenar por»** en los filtros de las tres vistas (`_filtros_solicitudes.php`, parámetro GET `orden`):

| Opción | `orden` | `ORDER BY` |
|---|---|---|
| Urgentes primero (por defecto, el de siempre) | *(vacío)* | `t.prioridad DESC, t.creado_en DESC` |
| Más recientes | `recientes` | `t.creado_en DESC, t.id DESC` |
| Más antiguas | `antiguas` | `t.creado_en ASC, t.id ASC` |

- **Se aplica al elegirlo** (`onchange="this.form.submit()"`), sin pulsar «Filtrar»; como envía el formulario
  entero, conserva los demás filtros y la pestaña del administrador. «Limpiar» lo devuelve al de por defecto.
- El orden lo decide `TicketModel::getPorDestino()` con un `match` de **textos fijos**: lo que llega por la URL
  solo elige una de las tres opciones y nunca se pega a la consulta. Un valor desconocido cae en el de por defecto.
- Lo lee `habbit_sol_filtros_get()` (`$filtros['orden']`). La paginación de `common.js` no reordena: respeta el
  orden en que llegan las filas, y el CSV sale en ese mismo orden.
- En celular el selector ocupa las dos columnas de la grilla (`col-span-2`), para no romper el par
  «Filtrar + Limpiar» de la fila siguiente.

---

### Antecedentes del solicitante en el detalle (05/10/2026)

El recuadro «Datos del solicitante» del detalle muestra, debajo de la fecha, dos casillas más en las tres vistas
(admin, contador y convivencia):

- **Llamados de atención**: «N llamados vigentes» en rojo, o «Sin llamados vigentes», más cuántos tiene retirados.
  Solo se pinta si quien radicó es **titular** (un celador no recibe llamados).
- **Solicitudes**: cuántas ha radicado en total, contando la que se está viendo y las archivadas, sin importar a qué
  rol fueron.

Los números salen de `habbit_sol_antecedentes($usuarioId)` (`config/helpers.php`), que carga los conteos de todos
los usuarios con dos consultas agrupadas la primera vez y los deja en memoria; `habbit_sol_datos()` los agrega a
cada fila (`creador_rol`, `creador_solicitudes`, `creador_llamados`, `creador_llamados_total`) y los pinta
`solHtmlAntecedentes()` de `solicitudes.js`. Las vistas no cambiaron.

Los mismos dos datos salen también **en el listado**, como tercera línea de la columna «Residente / Apto»
(`views/layouts/_fila_solicitud_inicio.php`): «⚠ 2 llamados · 4 solicitudes» en rojo, o «Sin llamados · 1 solicitud»
en gris. El CSV no los lleva.

---

### Descargar caso (05/10/2026)

Al final de la ventana de detalle, en las tres vistas, hay un botón **«Descargar caso»** (`solHtmlDescargarCaso()` de
`solicitudes.js`) que abre en otra pestaña `routes/tickets.php?action=descargar_caso&id=…` →
`TicketController::descargarCaso()` → `views/layouts/caso_imprimible.php`: el expediente de la solicitud en una hoja
para imprimir o guardar como PDF, igual que el reporte de parqueaderos (no hay librería de PDF en el proyecto).

- **Qué trae**: logo y nombre del conjunto, número de caso, asunto, categoría, prioridad, fechas, estado (y el
  «estado designado por Administración» si fue escalado), quien radicó con su unidad y sus antecedentes, posible
  implicado, descripción, historial de respuestas y la relación de documentos adjuntos (solo los nombres: los
  archivos se bajan desde la plataforma).
- **Cada rol ve en la hoja lo mismo que en pantalla**: las notas internas solo administrador y convivencia; las
  medidas aplicadas el administrador (las registra) y convivencia en solo lectura cuando el caso ya se le reenvió.
  El contador no ve ninguna de las dos.
- **Acceso**: solo staff, y solo sobre una solicitud que le aparece en su listado (`puedeVerDocumentos()`). Otro rol,
  una solicitud ajena o inexistente → 403. Sirve también para solicitudes archivadas (`TicketModel::getCaso()` no
  filtra `status_archivado`).
- Cada descarga queda en `logs_auditoria` como `descargar_caso`, porque la hoja lleva datos personales.
- Los textos de las solicitudes se guardan ya escapados (`FILTER_SANITIZE_SPECIAL_CHARS`), así que la hoja los pinta
  con `htmlspecialchars(…, double_encode: false)`: nunca sin escapar.

---

### Acciones en `routes/tickets.php`
`crear` · `actualizar_estado` · `lista` (admin) · `lista_contador` · `lista_convivencia` · `agregar_categoria_ticket` · `escalar_admin` · `responder` · `comentario_interno` · `actualizar_medidas` · `actualizar_implicado` · `subir_documento` · `descargar_documento` · `eliminar_documento` · `descargar_caso`

---

## Módulo de Llamados de Atención (v15)

Llamados de atención formales dirigidos a **titulares**. Tabla `llamados_atencion`, modelo `models/LlamadoAtencionModel.php`, lógica en `controllers/LlamadoController.php` y ruta `routes/llamados.php` (`crear` · `retirar` · `descargar`).

- **Quién los emite y los retira**: `convivencia` y `administrador` (más `ingeniero` por herencia). Cualquiera de los dos puede retirar un llamado, **no solo quien lo emitió** — así lo pidió el dueño del proyecto.
- **El `celador` quedó fuera del módulo por completo**: se le quitó la pestaña del sidebar, y `crear()`, `retirar()` y la vista exigen `['administrador','convivencia']`, así que tampoco entra por URL.
- Queda en la vista la bandera `$puedeEmitir`, que hoy es siempre verdadera para quien puede abrirla. Se conserva porque envuelve el botón, los dos modales y el JS de creación: si mañana se le vuelve a dar acceso de solo lectura a algún rol, basta con ajustarla.
- **A quién**: solo a usuarios con rol `titular` y activos; `LlamadoAtencionModel::esTitular()` lo valida en el servidor, no solo en el `<select>`.
- **Persistencia**: el llamado queda asociado al titular **indefinidamente** hasta que se retire. El retiro es **lógico** (`activo = 0` + `retirado_por` + `retirado_en`): desaparece de la vista del titular pero se conserva el historial para auditoría.
- **Campos**: `motivo` (VARCHAR 150) + `descripcion` (TEXT). No hay niveles de gravedad ni categorías.
- Ambas acciones quedan registradas en `logs_auditoria` (`crear_llamado_atencion` / `retirar_llamado_atencion`, con `datos_json` = usuario y motivo).

### Vistas
- **Staff**: `views/administrador/llamados.php` — vista **compartida** por los tres roles (`Auth::requerir(['administrador','celador','convivencia'])`), enlazada desde el sidebar de los tres. Sigue el mismo patrón que `administrador/apartamentos.php` y `administrador/parqueaderos.php`, que el celador ya reutilizaba. Muestra KPIs, los llamados vigentes con botón «Retirar» y un `<details>` con el historial de retirados. El JS de creación (`TITULARES`, `filtrarTitulares()`, reincidencia) va dentro de `$puedeEmitir`, mientras que `normalizar()` y `filtrarListado()` quedan fuera porque el buscador del listado no depende de poder emitir.
- **Titular**: tiene **«Llamados de Atención» en su menú lateral** → `views/titular/mis_llamados.php`, alimentada por `LlamadoAtencionModel::getPorUsuario($id, soloActivos: false)` (trae vigentes + retirados en una sola consulta y la vista los separa en PHP). Muestra el estado arriba, las tarjetas de los vigentes y un `<details>` con el historial de retirados.
- **Titular · inicio**: en `views/titular/dashboard.php` el estado vive en la **fila del semáforo de cuotas**, como una cuarta tarjeta ubicada a la izquierda de «Cuotas pagadas» (por eso la grilla pasó de `sm:grid-cols-3` a `sm:grid-cols-2 lg:grid-cols-4`). Es un `<a>` a `mis_llamados.php` que muestra el conteo y cambia de cara según `$hayLlamados`: triángulo rojo + punto `semaforo-rojo` si tiene, escudo verde + punto `semaforo-verde` si está al día. **Ya no existe el bloque de alerta suelto** que estaba antes sobre el semáforo: se quitó a propósito para no duplicar el mismo dato en dos sitios del inicio.
- En ningún caso el titular puede retirar un llamado ni marcarlo como visto.

### Filtros (todos en cliente, sin recargar)
- **Modal de creación**: filtros por **torre** (`<select>`), **apartamento** y **nombre/apellido**. El `<select>` de titulares se **reconstruye por JS** desde el arreglo `TITULARES` (embebido con `json_encode`) en `filtrarTitulares()` — no se ocultan `<option>` con CSS porque varios navegadores lo ignoran. Muestra un contador «N de M» y conserva la selección si sigue visible.
- **Listado de vigentes**: buscador único que filtra por titular, torre, apto, motivo, descripción o emisor, usando el atributo `data-busqueda` de cada fila y `classList.toggle('hidden', …)`.
- La búsqueda **ignora tildes**: `normalizar()` usa `normalize('NFD')` + la constante `DIACRITICOS` (un `new RegExp("[\\u0300-\\u036f]", "g")`, escrito con escapes en vez de caracteres literales para que no se corrompa al guardar el archivo).

### Aviso de reincidencia
Si el titular seleccionado ya tiene llamados vigentes, al pulsar «Emitir» se interpone un modal
(`#modalReincidencia`) con el número de llamados vigentes (más los retirados del historial) y un botón
«Ok, continuar» que reenvía el formulario con `requestSubmit()`. El flag `reincidenciaConfirmada` se
resetea al cambiar de titular. Los conteos vienen de `LlamadoAtencionModel::getConteoPorTitular()` y
viajan embebidos en el arreglo `TITULARES`; además marcan la opción del `<select>` («⚠ N llamados») y
un aviso en vivo bajo el selector. Todo es en cliente: el servidor no bloquea ni exige la confirmación.

### Documentos adjuntos al llamado (v25)
Al emitir un llamado se pueden adjuntar **hasta 5 archivos** (PDF, Word, JPG o PNG, máx. 10 MB c/u),
opcionales, en el campo `documentos[]` del modal. Tabla `documentos_llamado`.

- `LlamadoController::archivosRecibidos()` valida **todos** los archivos (extensión + `finfo`) **antes** de
  crear el llamado: si uno no sirve se rechaza el envío completo, para no dejar un llamado a medias.
- Se guardan en `uploads/documentos/` (bloqueada por `.htaccess`) con prefijo `lla_` y solo se sirven por
  `routes/llamados.php?action=descargar`, que deja pasar a administrador/convivencia y al **titular al que va
  dirigido** el llamado.
- Se muestran con el partial `views/layouts/_documentos_llamado.php` (se carga con `include_once` y se llama a
  `habbit_vista_documentos_llamado($docs)` dentro del `foreach`) en la vista del staff y en `titular/mis_llamados.php`, también en el
  historial de retirados.
- No se pueden agregar ni quitar adjuntos después de emitido el llamado.

### Notificación
Al emitirse se envía el correo `llamado_atencion` al titular (`views/emails/llamado_atencion.php`), dentro del `try/catch` habitual para que un fallo de SMTP nunca tumbe la creación del llamado.

---

## Módulo de Reservas

Toda la lógica vive en `routes/reservas.php` (hace de controlador; **no existe** `ReservaController`) + `models/ReservaModel.php`.

- **Admin**: CRUD de espacios comunes. **No hay espacios sembrados por defecto** — el admin los crea y cada uno exige un **valor por hora reservada** (`espacios_reserva.precio_hora`, obligatorio y > 0, validado en el servidor).
- **Titular**: reserva con fecha + hora_inicio + hora_fin; el formulario calcula en vivo `horas × valor/hora`. Puede cancelar sus reservas vigentes (el `cancelar_reserva` valida propiedad).
- **Celador**: `views/celador/reservas.php` — verifica el código que presenta el residente y ve las reservas confirmadas del día.
- **Conflictos**: `ReservaModel::hayConflicto()` — una reserva ocupa el horario mientras no esté cancelada, incluso si sigue pendiente de pago.
- Aparece en noticias: solo las reservas **confirmadas** (pagadas) próximas del conjunto.

### La reserva se confirma con el pago
Estados de `reservas.estado`: `pendiente_pago` → `confirmada` → (o `cancelada`).

1. Al crear la reserva se calcula `precio_total = precio_hora × horas` y, **dentro de una transacción**, se crea la reserva (`pendiente_pago`) + su factura con `FacturaModel::crear()` (concepto de tipo `reserva`, `cargo_gestion_sistema` incluido, `fecha_limite` = fecha de la reserva) y se vinculan vía `reservas.factura_id`.
2. El titular paga esa factura desde su Estado de Cuenta, por la pasarela (`routes/wompi.php?action=iniciar`; ver «Pasarela de pagos: Wompi»). No hay pantalla de pago aparte. Si paga por fuera, la administración la marca como pagada.
3. `PagoService::registrar()` llama a `ReservaModel::confirmarPorFactura()` **dentro de la misma transacción del pago**: ahí la reserva pasa a `confirmada`. Si la factura era de una reserva, se envía el correo `reserva_confirmacion` (con el código) en lugar del genérico `pago_confirmacion` y se redirige a Reservas.

> El titular necesita un apartamento vigente (`historial_propiedad.fecha_fin IS NULL`) para poder reservar, porque `facturas.apartamento_id` es obligatorio. Si no lo tiene, la reserva se rechaza con un mensaje claro.

### Plazo de 24 h para pagar (v19)

Una reserva `pendiente_pago` se **cancela sola** si no se paga a tiempo, y el horario vuelve a quedar
libre. El plazo lo fija `ReservaModel::HORAS_LIMITE_PAGO` (24). Para hacerlo configurable, esa constante
pasaría a una fila de `parametros`.

- **Cuándo vence**: `ReservaModel::SQL_LIMITE_PAGO` calcula
  `LEAST(creado_en + 24 HOUR, TIMESTAMP(fecha_reserva, hora_inicio))`. El tope por el inicio de la reserva
  es deliberado: reservar hoy para mañana a las 8am no puede dar 24 h reales de plazo. No hay columna que
  lo guarde; se deriva de `creado_en`, y los listados lo exponen como `limite_pago`.
- **Quién lo ejecuta**: `ReservaModel::cancelarVencidas()`. Se llama en las tres vistas de reservas (titular,
  administrador, celador) para que el listado y la disponibilidad estén al día, y en `cron/diario.php`.
  **No envía correo**: sería un lote de envíos dentro de una petición web, justo lo que se sacó del sistema.
- **El correo lo manda el cron**, leyendo `getVencidasSinNotificar()` y marcando una por una con
  `marcarVencimientoNotificado()` al enviarlas. Usa la plantilla `reserva_cancelacion` con la variable extra
  `motivo`; en la cancelación manual esa variable no llega y el bloque no se pinta.

> **La factura de la reserva se elimina al cancelarla** (`borrarFacturaNoPagada()`), y solo si nadie la pagó
> —se comprueba `estado = 'pagado'` y que no existan filas en `pagos`—. `facturas.estado` no tiene un valor
> `'anulado'` y decenas de consultas tratan como deuda toda factura distinta de `'pagado'`, así que agregar
> un estado nuevo las rompería en silencio; borrar la fila la saca de todas de una vez, y
> `reservas.factura_id` es `ON DELETE SET NULL`. **Esto aplica también a la cancelación manual**, que antes
> dejaba la factura viva y mandaba al titular a mora por una reserva que ya no existía.

> El pago del admin también confirma la reserva. `FacturaController::marcarPagado()` (botón «marcar como
> pagada» del panel) no llamaba a `confirmarPorFactura()`, solo lo hacía `registrarPago()`: el titular seguía
> viendo «Pendiente de pago». Al tocar el flujo de pago de reservas hay que recordar que **son dos caminos**:
> el pago en línea del titular (`PagoService::registrar()`) y el «Pagado» de la administración (`marcarPagado()`).

> **Una reserva con un pago en línea en curso no se cancela sola** (07/10/2026). Quien paga por PSE a última hora
> tarda unos minutos en quedar confirmado; sin esto `cancelarVencidas()` cancelaba la reserva y borraba su factura
> mientras el banco aprobaba: dinero cobrado y reserva perdida. `ReservaModel::sqlSinPagoEnCurso()` deja fuera las
> reservas con un intento de Wompi `iniciada`/`pendiente` de la última hora y media, y **nunca más allá de 2 horas
> después del límite de pago**, para que abrir pagos sin terminarlos no sirva para retener un horario.

---

### Código de confirmación (portería)
- Se genera al crear la reserva: 6 caracteres hex en mayúscula (`bin2hex(random_bytes(3))`), con reintento si ya existe (`ReservaModel::existeCodigo()`).
- Visible para el titular en `views/titular/reservas.php` desde el momento de la reserva, y en sus correos.
- El celador (o el admin) lo valida con `action=confirmar_codigo`. Se rechaza si: no existe, la reserva está cancelada, **aún no está pagada**, no es del día de hoy, o el código ya fue verificado antes. Al validarlo se guardan `codigo_verificado_en` y `verificado_por`.
- La vista del celador **no muestra el código** de las reservas del día a propósito: el residente debe presentarlo, no leerse de la pantalla.

---

## Adjuntos de noticias (v27)

Al crear una noticia el admin adjunta **hasta 10 fotos** (JPG/PNG/GIF/WEBP, 8 MB c/u) y **hasta 5 documentos**
(PDF/Word/Excel, 10 MB c/u). Tabla `adjuntos_noticia`, lógica en `models/NoticiaAdjuntoModel.php` (modelo propio
porque las dos vistas de noticias declaran cada una su clase local).

- **Fotos** → `uploads/noticias/`, servidas directo (se ven en línea). **Documentos** → `uploads/documentos/`
  (bloqueada) y solo por `routes/noticias.php?action=descargar`, que exige sesión; un borrador solo lo baja el admin.
- Todos los archivos se validan (extensión + `finfo`) **antes** de crear la noticia: si uno falla no se crea nada
  ni sale la circular.
- Antes, una foto de celular de más de 6 MB superaba `post_max_size`: PHP descartaba el formulario entero y el
  admin solo veía «token de seguridad inválido». Ahora el `.htaccess` sube los límites (10M / 64M) y la vista
  detecta el POST vacío con `CONTENT_LENGTH > 0` y da un mensaje claro. **En el hosting `php_value` del
  `.htaccess` puede ignorarse** (PHP-FPM): ahí los límites se fijan en cPanel → MultiPHP INI Editor.
- La preview del formulario usa `FileReader` (data:), no `blob:`: la CSP del `.htaccess` solo permite `img-src 'self' data:`.
- `noticias.imagen_url` (la imagen única de antes) se conserva y se sigue mostrando en las noticias viejas.
- Partial de visualización: `views/layouts/_adjuntos_noticia.php` (`include_once` + `habbit_vista_adjuntos_noticia($adj)` por noticia).

---

## Módulo de Encuestas

- **Admin**: crea, agrega opciones, cierra, ve resultados
- **Titular**: vota desde noticias; ve resultados tras votar
- Tipos:
  - `opcion_multiple` → admin define opciones
  - `si_no` → opciones "Sí"/"No" auto-creadas
  - `calificacion` → opciones 1-5 auto-creadas
- Votos idempotentes: `INSERT IGNORE` + `UNIQUE KEY (encuesta_id, usuario_id)`
- **Solo el `titular` ve y vota encuestas.** `views/titular/noticias.php` es una vista compartida
  (`Auth::requerir(['titular','administrador','contador','celador'])`) donde el bloque de encuestas y la
  carga de `$encuestas` van dentro de `if ($_SESSION['usuario_rol'] === 'titular')`, y
  `EncuestaController::votar()` exige `titular`. Por eso el **celador** puede tener la pestaña «Noticias»
  apuntando a esa misma vista sin ver ni poder responder encuestas; tampoco le sale el interruptor de
  notificaciones, que también está limitado al titular.
- Selección via `elegirOpcion()` en JS (NO `peer-checked:` de Tailwind)
- **Aviso por correo al crear** una encuesta activa: ver la fila `encuesta_nueva` en «Notificaciones implementadas»
- **Adjuntos de encuestas (v35)**:
  - Al crear o editar una encuesta, el admin puede adjuntar **hasta 10 fotos** (JPG/PNG/GIF/WEBP, 8 MB c/u) y **hasta 5 documentos** (PDF/Word/Excel, 10 MB c/u).
  - Tabla `adjuntos_encuesta`, lógica en `models/EncuestaAdjuntoModel.php`.
  - **Fotos** → `uploads/encuestas/` (servidas directamente en línea dentro de la encuesta).
  - **Documentos** → `uploads/encuestas_docs/` (directorio protegido por `.htaccess`) y servidos por `routes/encuestas.php?action=descargar` con validación de roles/torre.
  - Partial reutilizable: `views/layouts/_adjuntos_encuesta.php` (`include_once` + `habbit_vista_adjuntos_encuesta($adjEncuesta, $permitirBorrar, $csrfToken)`).
  - Visible en el detalle de la encuesta para el Administrador (con botón para eliminar adjuntos individuales), en `views/titular/noticias.php` para que los titulares vean las fotos/documentos antes de votar, y en `views/administrador/noticias.php`.
  - Limpieza automática de archivos de disco en `LimpiezaModel::borrarEncuestas()`.
- **Encuestas programadas**: al crear como «Programada» el formulario pide la **fecha de publicación**
  (`encuestas.fecha_inicio`, obligatoria, posterior a hoy y no posterior al cierre; `errorFechaPublicacion()`).
  `cron/diario.php` la pasa a `activa` ese día con `EncuestaModel::activarProgramadas()` y avisa con
  `habbit_notif_encuesta_nueva()`. Una programada cuyo cierre ya pasó se cierra sin publicarse. Mientras siga
  programada, la fecha se puede mover desde el panel de edición, y el listado muestra «Se publica el …».
  Solo el cron las publica: si no corre, se quedan programadas (el panel del admin avisa cuando el cron falla)
- **Layout de `administrador/encuestas.php`**: tabla y panel de detalle van en fila solo desde `lg`. En celular el
  panel (`w-full lg:w-[420px]`) va **arriba** de la tabla cuando hay una encuesta abierta (`order-first
  lg:order-none`) y se oculta si no la hay (`hidden lg:block`). Antes el panel tenía 420 px fijos con
  `flex-shrink-0` y se salía de la pantalla

---

## Módulo de Correo (EmailService)

`services/EmailService.php` — PHPMailer via Composer. Nunca lanza excepción al exterior (todo en try/catch), siempre retorna bool.

### Uso
```php
require_once __DIR__ . '/../services/EmailService.php';
$mailer = new EmailService();
$html   = EmailService::renderPlantilla('nombre_plantilla', ['var' => 'valor']);
$mailer->enviar('destino@email.com', 'Asunto', $html);
```

> `renderPlantilla` usa `include` (no `include_once`, marcado con `// NOSONAR`) para poder renderizar la misma plantilla varias veces en un mismo request (ej: loop de mora masiva). Las plantillas usan `require_once` para el layout, que tiene guards `if (!function_exists(...))`.

> Para un envío a muchos destinatarios usar **`enviarLote()`**, nunca un bucle de `enviar()`: ver
> «Proveedor de correo: Brevo».

### Notificaciones implementadas

| Evento | Destinatario | Plantilla |
|---|---|---|
| Ticket creado | Rol destino según categoría (admin/contador/convivencia); si es Convivencia con `exencion_admin=1` también se notifica al admin | `ticket_nueva_solicitud` |
| Ticket creado | Titular o Celador (quien lo creó) — sin mostrar prioridad | `ticket_confirmacion` |
| Ticket escalado a Admin | Administrador(es) | `ticket_nueva_solicitud` (reusa plantilla) |
| Ticket respondido por admin/contador/convivencia | Titular o Celador (quien creó) | `ticket_respuesta` |
| Pago registrado | Titular | `pago_confirmacion` |
| Factura creada — concepto general | Titular | `factura_administracion` |
| Factura creada — tipo multa | Titular | `factura_multa` |
| Factura entra en mora (automático) | Titular | `mora_notificacion` |
| Recordatorio de pago (N días antes) | Titular | `recordatorio_pago` |
| Reserva creada (queda pendiente de pago) | Titular | `reserva_pendiente_pago` |
| Pago de la reserva registrado → reserva confirmada | Titular | `reserva_confirmacion` (incluye el código; reemplaza a `pago_confirmacion` en este caso) |
| Reserva cancelada a mano | Titular | `reserva_cancelacion` |
| Reserva cancelada por no pagar en 24 h (cron) | Titular | `reserva_cancelacion` + la variable opcional `motivo` |
| Llamado de atención emitido | Titular | `llamado_atencion` |
| Cambio de vehículo aprobado o denegado | Titular | `vehiculo_permiso` (el aprobado lleva el código) |
| Ingreso de trasteo autorizado o denegado | Titular | `trasteo_permiso` (el autorizado lleva el código de portería) |
| Noticia publicada | Titulares con `notif_noticias = 1` | `noticia_circular` |
| Encuesta creada como **activa**, o programada que llega a su fecha (la publica y avisa el cron) | Titulares con `notif_noticias = 1`; si es por torre, solo los de esa torre (`EncuestaModel::getDestinatarios()`, misma regla que `getActivasParaTitular()`). Sale después del redirect, por `enviarLote()` | `encuesta_nueva` |
| Recuperación de contraseña | Usuario solicitante | `recuperar_contrasena` |
| Inicio de sesión de administrador / ingeniero (2FA) | El propio usuario | `codigo_2fa` |
| Cambio de contraseña sin la actual | El propio usuario | `codigo_verificacion` |

### Cron diario (`cron/diario.php`)

Script standalone que se ejecuta vía cPanel cron o Windows Task Scheduler:
```
# cPanel — Cron Jobs (7am diario), por línea de comandos:
0 7 * * *   /usr/local/bin/php /home/USUARIO/public_html/habbit/cron/diario.php >> /home/USUARIO/habbit_cron.log 2>&1

# Alternativa por web, si el hosting no deja ejecutar php en el cron (token = CRON_TOKEN):
0 7 * * *   curl -s "https://webdeluxe.co/habbit/cron/diario.php?token=EL_TOKEN" >> /home/USUARIO/habbit_cron.log 2>&1
```
- **Por web solo entra con el token** `CRON_TOKEN` de `config.php` (`hash_equals`); sin él responde 403. Antes
  cualquiera podía dispararlo abriendo la URL. En el repositorio la constante queda **vacía** (vía web cerrada);
  el valor real vive solo en el `config.php` de la copia de despliegue, como las claves de Brevo.
- **Candado** (`flock` sobre un archivo en el directorio temporal): si ya hay una ejecución en curso, la segunda
  se omite, para no mandar los mismos correos dos veces.
- Al terminar guarda «fecha | resumen» en `parametros.cron_ultima_ejecucion` (`valor_texto`). Lo lee
  `habbit_cron_ultima_ejecucion()`, y `administrador/dashboard.php` muestra un **aviso ámbar si lleva más de 36 h
  sin correr** (o nunca corrió). En local ese aviso sale siempre, porque ahí no hay cron programado.
- **Zona horaria**: `config.php` fija `America/Bogota` y `database.php` pone la conexión MySQL en la misma
  (`SET time_zone`). Antes dependía del servidor: en XAMPP PHP estaba en `Europe/Berlin` y MySQL en Bogotá, 7 h
  de diferencia en todo lo que compara `time()` con fechas de la BD (descuento puntual, plazos).
- Para probarlo en local sin enviar correos reales, usar el Brevo falso (ver «Probar correos sin enviarlos») con
  un script que defina `BREVO_API_URL` y haga `require` de `cron/diario.php`.

Tareas: (0) con la pasarela encendida, `WompiService::revisarAbiertas()` confirma con Wompi los pagos en línea que
quedaron abiertos —va primero a propósito, para no calcular mora ni avisar de cobro por una factura ya pagada—,
(1) `actualizarMora()` + `habbit_notif_mora()`, (2) `habbit_recordatorio_pago()` con días leídos de
`parametros.dias_recordatorio_pago` (default 5), (3) `ReservaModel::cancelarVencidas()` y el aviso de las
reservas que canceló (ver «Plazo de 24 h para pagar»), (4) `archivarPermisosVehiculoVencidos()`,
(5) `habbit_notif_facturas_nuevas()` para los correos de factura que un cobro dejó pendientes y
(6) `EncuestaModel::activarProgramadas()` + `habbit_notif_encuesta_nueva()` por cada encuesta que publica y
(7) `LimpiezaModel::ejecutar()`, el borrado automático de información antigua (ver su sección).

Los recordatorios usan `notif_recordatorio_enviada = 1` para no reenviar el mismo día.

### Borrado automático de información antigua (05/10/2026)

`models/LimpiezaModel.php`, que corre como paso 7 de `cron/diario.php`. **Borra de verdad y no se puede deshacer.**

| Qué | Cuándo | Condición para borrarse |
|---|---|---|
| Facturas (con sus pagos) | 2 años después de creadas | Solo las **pagadas** |
| Solicitudes (con comentarios, documentos, medidas y permiso de vehículo) | 2 años después de creadas | Solo las **cerradas** (`cerrado_en` con valor) |
| Noticias, incluidos los resultados de sorteo (con sus adjuntos) | 2 años después de creadas | Todas |
| Encuestas (con opciones y votos) | 2 años después de creadas | Todas, **también las que siguen activas** |
| Reservas | 1 año después del **día de la reserva** | Todas, en cualquier estado |

- Los plazos son las constantes `MESES_GENERAL` (24) y `MESES_RESERVAS` (12) del modelo.
- **No se borran las facturas sin pagar ni las solicitudes sin cerrar**, por viejas que sean: una factura pendiente
  o en mora es una deuda vigente y una solicitud abierta es un caso en curso. Se borran cuando se paguen o se
  cierren. Michael pidió al principio «todas a los 2 años»; Claude propuso esta salvedad y él la **confirmó el
  05/10/2026** para facturas y solicitudes. **Las encuestas sí se borran aunque sigan activas**: esa parte la
  rechazó.
- **También borra los archivos en disco** de lo que elimina (evidencias, documentos, fotos de permisos de vehículo,
  imágenes y adjuntos de noticias), siempre por nombre de archivo dentro de `uploads/`.
- **Máximo `LOTE` (500) filas por tipo en cada corrida**; lo que falte sale al día siguiente. Así un reloj mal
  puesto en el servidor no vacía una tabla de una vez.
- Cada tipo va en su transacción: si uno falla, no se borra nada de ese tipo y los demás siguen.
- Queda en `logs_auditoria` como `borrado_automatico` (acción del sistema, sin administrador) con el conteo por tipo.
- `ejecutar(true)` **simula**: devuelve cuántas filas borraría sin tocar nada. Sirve para revisar antes.
- La factura de una reserva borrada no se toca: sigue la regla de las facturas.
- Con cada factura borrada se van también sus intentos de pago en línea (`transacciones_wompi`).
- Probado en una BD de prueba aparte con registros viejos, recientes, vivos y cerrados de cada tipo: borró solo lo
  esperado, con sus archivos, y dejó la BD real intacta. **Para probarlo de nuevo, usar siempre una BD de prueba**
  (un script que haga `define('DB_NAME', 'otra_bd')` antes de incluir `config.php`).

> ⚠️ **Pendiente de revisión legal**: en Colombia los soportes contables se conservan **10 años** (Código de
> Comercio art. 60, modificado por la Ley 962 de 2005 art. 28). Borrar facturas y pagos a los 2 años puede
> chocar con esa obligación del conjunto. Antes de un lanzamiento real, que lo confirme el contador; si hace
> falta, subir `MESES_GENERAL` solo para facturas o exportarlas antes de que se borren.

### Notificación automática de mora

`config/helpers.php` expone `habbit_notif_mora(FacturaModel $fm): void`.

**Se llama en un único sitio: `cron/diario.php`.** Antes se invocaba también en las tres
vistas que llaman a `actualizarMora()` (`administrador/facturas.php`, `titular/estado_cuenta.php`,
`titular/estado_pdf.php`) y en `FacturaController::actualizarParametro()` /
`actualizarConfigFinanciera()`. Se quitó de los cinco: el lote de correos corría **dentro de la
petición web**, así que un titular abriendo su estado de cuenta se quedaba esperando el envío de
cientos de avisos ajenos. Con 600–1000 apartamentos eso no termina antes del timeout.

> Esas vistas **siguen llamando a `actualizarMora()`** (es solo recalculo en BD, barato).
> Lo que se movió al cron es el envío de correo.

Flujo: detecta facturas con `estado = 'mora' AND notif_mora_enviada = 0` → envía el email →
marca **solo las facturas de ese usuario** con `marcarMoraNotificadaUsuario()`, dentro del bucle y
solo si `enviar()` devolvió `true`. Antes marcaba el lote completo con `marcarMoraNotificada()`
después del `foreach`: si el proceso moría a mitad, nadie quedaba marcado y la siguiente corrida
reenviaba a todos los que ya habían recibido el aviso. `marcarMoraNotificada()` sigue en el modelo
pero ya no se usa.

`habbit_recordatorio_pago()` sigue el mismo criterio: marca factura por factura al enviarla.

### Envíos después de responder (03/10/2026)

El cobro masivo, el aviso manual de mora y el aviso de encuesta nueva **responden primero al navegador y
envían después**, con `habbit_responder_y_continuar($url)` (`config/helpers.php`): cierra la sesión, manda el
redirect, llama a `fastcgi_finish_request()` si existe y deja el script corriendo sin límite de tiempo. Lo que
venga después de llamarla ya no puede escribir en `$_SESSION`: los mensajes van **antes**.

- **Cobro masivo** (`crearCobro()`): crea todas las facturas en **una transacción** con `'notificar' => true`
  (`notif_factura_enviada = 0`), responde, y llama a `habbit_notif_facturas_nuevas($fm, $ids)`, que arma el
  correo desde la BD y marca cada factura al salir el suyo (`$alEnviar` de `enviarLote()`). Si el envío se
  corta, las que quedaron en `0` las manda el cron al día siguiente. El cron solo toma las que llevan **más de
  30 min** pendientes, para no chocar con un envío en curso.
- **Aviso manual de mora** (`notificarMora()`): el mensaje al admin ya no dice cuántos se enviaron (aún no se
  sabe); el resultado real queda en `logs_auditoria` (`notificar_mora`: total → enviados).
- `FacturaModel::crear()` sin `'notificar'` deja la columna en `NULL`: las facturas de reservas y la factura
  individual (`crearFactura()`) no entran en esta cola.
- Probado por HTTP con un Brevo falso que tarda 4 s: el admin recibió el redirect en 0,02 s y la factura pasó
  de `0` a `1` al terminar el envío. La circular de noticias (`views/administrador/noticias.php`) conserva su
  copia en línea del mismo patrón.

### Configuración SMTP (`config/config.php`)
```php
define('SMTP_HOST',      '...');  // smtp.gmail.com | smtp-relay.brevo.com
define('SMTP_PORT',      587);
define('SMTP_SECURE',    'tls');
define('SMTP_USER',      '...');
define('SMTP_PASS',      '...');
define('SMTP_FROM',      '...');
define('SMTP_FROM_NAME', 'Habbit – Gestión Residencial');
define('CONJUNTO_NOMBRE','Conjunto Residencial Habbit');
```

`EmailService` activa **`SMTPKeepAlive = true`**: mantiene el socket SMTP abierto entre envíos en
lugar de rehacer TCP + TLS + AUTH por cada correo. Lo cierra el `__destruct()` de la clase. Sin eso,
un lote de 1000 correos tardaba entre 8 y 30 minutos.

### Proveedor de correo: Brevo (decidido el 30/09/2026)

Michael eligió **Brevo** frente a Mailgun. `EmailService` tiene ahora **dos transportes** y elige solo:

| `BREVO_API_KEY` | Transporte | Dónde |
|---|---|---|
| con valor | **API HTTP de Brevo** (`POST /v3/smtp/email`, vía `curl`) | copia de despliegue / producción |
| vacía | SMTP con PHPMailer, como antes | proyecto local |

- **`enviarLote($mensajes, $alEnviar)`** es el camino de todo envío masivo. Con Brevo agrupa los correos en
  `messageVersions`: una petición por tanda de hasta **1000 correos o ~2 MB** (`BREVO_MAX_VERSIONES` /
  `BREVO_MAX_BYTES`). El asunto y el HTML globales son los del primero, y cada versión solo los repite si
  difieren: una **circular** (mismo HTML para todos) de 2500 destinatarios son 3 peticiones de menos de
  50 KB; un **cobro masivo** (HTML distinto por factura, ~15 KB) se parte en tandas de ~130.
- `$alEnviar` recibe la **clave** de cada mensaje en `$mensajes` en cuanto su tanda sale. Así el cron marca
  mora y recordatorios **registro por registro** (las claves son el id de usuario / de factura), como exige
  «Notificación automática de mora».
- **Una sola dirección inválida hace que Brevo devuelva 400 y rechace la tanda entera**: solo en ese caso se
  reintenta uno por uno. Ante 0 (red) o 5xx no se reintenta, para no disparar cientos de peticiones que
  fallarían igual.
- Lo usan `FacturaController::crearCobro()` y `notificarMora()`, `habbit_notif_mora()` y
  `habbit_recordatorio_pago()` (cron), la circular de noticias (`views/administrador/noticias.php`) y la del
  sorteo (`ParqueaderoController`). Las dos circulares arman el HTML **una sola vez**. `crearCobro()` además
  creaba un `EmailService` —y con él una conexión SMTP— **por residente**; ahora acumula y envía al final.
- El remitente es siempre **`SMTP_FROM` / `SMTP_FROM_NAME`**, también con Brevo, y **tiene que estar
  verificado en Brevo** o cada envío se rechaza.
- `BREVO_API_URL` (opcional) redirige las peticiones. Sirve **solo para probar** contra un Brevo falso local
  (`php -S`), sin mandar correos reales ni gastar cuota. Así se probó `enviarLote()`.

> **La clave de API y la contraseña SMTP de Brevo nunca van en el repositorio.** `config/config.php` del
> proyecto local está en GitHub (`michaelgrillogaitan/kabahs`), y Brevo **desactiva sola** una clave que
> detecte publicada. Viven solo en `C:\xampp\htdocs\habbit\config\config.php`, que no tiene git. En local la
> constante queda vacía (o se pasa por la variable de entorno `BREVO_API_KEY`). Por eso tampoco se copian
> en este archivo.

**Estado de la cuenta al 30/09/2026** (consultado con `GET /v3/account` y `GET /v3/senders`):
- **Plan gratuito: 300 correos al día.** Basta para la **fase de pruebas actual**. No alcanza para el pico de
  ~1000 de la facturación masiva de un conjunto real: para eso haría falta un plan pago. **Michael lo descartó
  de la lista de pendientes el 05/10/2026**: el tope sigue siendo un hecho, pero no se anota ni se propone como
  tarea.
- **Remitente `habbit@webdeluxe.co` verificado y dominio `webdeluxe.co` autenticado** (DKIM + DMARC, IP
  compartida), comprobado por la API el 30/09/2026. El Gmail de Michael también figura como remitente, pero no
  se usa.
- En este equipo el `curl` de Git Bash falla (`error 43`); para consultar la API desde la terminal hay que
  usar el `curl` de PHP.

---

## Módulo de Reportes Financieros

Accesible para roles `contador` y `administrador`.

### Vistas
- `views/contador/dashboard.php` — KPIs del período + **Monitor de morosidad** (tarjeta en «Accesos rápidos» que abre el mismo modal del admin)
- `views/contador/reporte.php` — 3 tabs: Por Concepto, Por Torre, Detalle Facturas
- `views/contador/exportar.php` — genera PDF / Excel / CSV según `?format=`

### Conteo de apartamentos en los KPIs de cartera

`FacturaModel::getEstadisticasCartera()` (alimenta «Apartamentos al día», el donut y los porcentajes de
`administrador/facturas.php` y `contador/dashboard.php`) cuenta los apartamentos con **`JOIN torres`**. Ese JOIN
se puso cuando la BD local tenía 100 apartamentos huérfanos (torres 1–5 borradas por fuera de la app) que inflaban
el total; se limpiaron el 03/10/2026 y hoy la app ya no deja crear huérfanos (ver «Eliminar torres y
apartamentos»), pero el JOIN se conserva como defensa.

**«Deuda promedio en mora»** (antes «Mora promedio») del resumen de morosidad: `getMoraPromedio()` promedia la deuda
**vencida** por apartamento en mora. Antes sumaba también las facturas pendientes sin vencer y mostraba $304.000
con 0 apartamentos en mora. «Mayor deuda» sí incluye pendientes, a propósito: es deuda total, no mora.

### Formatos de exportación
| Formato | Contenido |
|---|---|
| **Excel** | Tab-aware: si `?tab=concepto\|torre\|detalle` exporta solo esa hoja; sin `tab` exporta las 3 hojas |
| **CSV** | Tab-aware: exporta el dataset del tab activo (`?tab=concepto\|torre\|detalle`) |
| **PDF** | Tab-aware: si `?tab=concepto\|torre\|detalle` exporta solo esa sección (detalle respeta `?estado=`); sin `tab` muestra KPIs + Por Concepto + Por Torre |

### XlsxWriter (`services/XlsxWriter.php`)
Genera `.xlsx` real (OOXML) usando PHP nativo `ZipArchive`. Sin dependencias externas.

```php
$xlsx = new XlsxWriter();
$xlsx->addSheet('Por Concepto');
$xlsx->setColumnTypes(['string','string','number','currency','currency','currency']);
$xlsx->addRow(['Concepto','Tipo',...], bold: true);
$xlsx->addSheet('Por Torre');
$xlsx->addRow([...]);
$xlsx->download('reporte.xlsx');  // envía el archivo y hace exit
```

Estilos disponibles: `s=0` normal · `s=1` negrita · `s=2` moneda (`$#,##0.00`) · `s=3` negrita+moneda

### Acceso desde admin
`views/administrador/facturas.php` tiene botones directos en el header:
- **Reportes** → `contador/reporte.php`
- **PDF** → `contador/exportar.php?format=pdf&desde=Y-m-01&hasta=Y-m-d`
- **Excel** → `contador/exportar.php?format=excel&...`

---

## Exportaciones PDF y Excel de los reportes

Todos los reportes tienen salida **PDF** (HTML imprimible + `window.print()`, sin librería externa) y
**Excel real `.xlsx`** (`services/XlsxWriter.php`). Donde ya existía CSV se conserva.

### Solicitudes (Administración, Contaduría y Convivencia)

`views/reportes/exportar_solicitudes.php` recibe `?rol=administrador|contador|convivencia`, `?format=pdf|excel`
y los mismos filtros de la vista (`fecha_desde`, `fecha_hasta`, `estado`, `prioridad`, `categoria_id`,
`torre_id`, `apartamento_id`, `orden`, `archivadas` y, en Administración, `rol_creador`).

- `Auth::requerir($rol)` impide que un rol descargue el listado de otro (un contador que pide
  `rol=administrador` recibe 403).
- Reutiliza `TicketModel::getParaAdministrador()`, `getParaContador()` y `getParaConvivencia()`, y filtra por
  fecha con `habbit_sol_por_fecha()`: el archivo coincide con lo que muestra la pantalla.
- **PDF**: cabecera con logo y conjunto, filtros aplicados, KPIs y tabla; abre la impresión del navegador.
- **Excel**: hoja «Solicitudes» con ID, categoría, asunto, residente, unidad, prioridad, estado, fecha y —solo
  en Administración— «Asignado a».
- Los botones **PDF / Excel** viven en `views/layouts/_filtros_solicitudes.php`; cada vista define
  `$filtroExportRol` y los enlaces conservan la URL actual (incluida la pestaña y «Ver archivadas»).
- El botón «Generar reporte» de `views/layouts/_solicitudes_mes.php` ya no imprime la página completa: abre
  el PDF del listado con los filtros y el mes actuales.

### Encuestas

`views/administrador/exportar_encuestas.php` usa los filtros de `encuestas.php` (estado, tipo y rango de
creación) y respeta el mismo criterio del listado: las cerradas se muestran al filtrar por «Cerrada»; el
resto del tiempo se exportan activas y programadas.

- **Excel**: dos hojas, «Encuestas» (código, título, pregunta, tipo, estado, destinatario, inicio, cierre,
  votos y fecha de creación) y «Resultados» (votos por opción).
- **PDF**: tabla resumen y, debajo, resultados por encuesta con votos y porcentaje.
- Los botones PDF / Excel / CSV están en el formulario de filtros de `views/administrador/encuestas.php`.

### Parqueaderos

`ParqueaderoController::reporte()` responde a `?action=reporte&format=excel` con el inventario completo
(incluye puestos libres). El PDF sigue siendo la página imprimible
(`views/administrador/reporte_parqueaderos.php`). Los botones «Reporte PDF» y «Excel» están en
`views/administrador/parqueaderos.php`, y la propia página del reporte tiene «Descargar PDF / Imprimir» y
«Descargar Excel».

### Estado de cuenta del titular

`views/titular/estado_excel.php` genera el `.xlsx` con todas las facturas del titular (período, concepto,
vencimiento, fecha de pago, base, mora, total y estado), la fila de totales y el resumen de pagado /
pendiente. El PDF sigue saliendo de `views/titular/estado_pdf.php`. Ambos botones están en el encabezado de
`views/titular/estado_cuenta.php`.

### Estado de cartera por apartamento

La tarjeta «Estado de cartera por apartamento» de `views/administrador/facturas.php` genera **PDF** y
**Excel** con el mismo formato del Estado de Cuenta del titular, para el apartamento elegido:
`views/contador/estado_apartamento_pdf.php` y `views/contador/estado_apartamento_excel.php`. Los datos salen
de `FacturaModel::getByApartamento()` y el encabezado de `FacturaModel::getApartamentoConTitular()`. Los
interruptores «Incluir historial de pagos» e «Incluir cobros pendientes» se pasan como
`?historial=0|1&pendientes=0|1`.

### Reportes financieros

`views/contador/exportar.php` ya generaba PDF, Excel (tres hojas) y CSV según `?format=`. Además:

- El panel «Reportes financieros» de `views/administrador/facturas.php` ahora tiene botones **PDF / Excel**
  que usan las fechas y el estado elegidos en el formulario (`descargarReportePeriodo(formato)`).
- `views/contador/reporte.php` y `views/contador/dashboard.php` muestran solo botones de descarga **Excel**
  y **PDF**; el CSV sigue disponible llamando directamente a `exportar.php?format=csv`.

No hay migraciones de base de datos para estas exportaciones.

---

## Módulo Chatbot IA (PHP puro)

Implementado completamente en PHP. **No requiere Node.js ni puertos adicionales.**

### Flujo RAG
1. **Admin sube el PDF** → `ChatbotService::processAndSave()` extrae texto con `smalot/pdfparser`, crea chunks ~380 palabras con overlap 40, persiste `chatbot/data/manual_index.json`
2. **Usuario pregunta** → `ChatbotService::retrieveChunks()` calcula TF-IDF coseno, devuelve top-5 fragmentos
3. **Gemini recibe** → chunks como contexto + system prompt del rol via REST curl, `temperature: 0.2`
4. **Sin contexto relevante** → el prompt fuerza "no está estipulado en el reglamento"

### Endpoints PHP
| Método | Archivo | Seguridad |
|---|---|---|
| `POST` | `routes/chatbot.php` | Sesión de administrador, celador o convivencia (401 si no) |
| `GET ?action=status` | `routes/chatbot_admin.php` | Sesión admin |
| `POST ?action=upload` | `routes/chatbot_admin.php` | Sesión admin + CSRF |

### Configuración (`config/config.php`)
```php
define('GEMINI_API_KEY', getenv('GEMINI_API_KEY') ?: 'AIzaSy...');
```
Obtener clave gratuita en: https://aistudio.google.com/app/apikey

### System Prompts por rol
El asistente se llama **Flynn**: los tres prompts empiezan con «Eres Flynn, …» y el widget lo usa en la
cabecera y en el saludo (que está dos veces: en el HTML y en `msgInicial` del JS, que lo repone al cerrar).

- **administrador**: Formal y técnico. Respuesta completa con artículos y procedimientos.
- **celador**: Directo y práctico. Pasos numerados, orientado a acción inmediata.
- **convivencia**: Diplomático y mediador. Cita el reglamento como autoridad.

### Integración en vistas PHP
Widget flotante — incluir al final de la vista (solo activo para admin, celador, convivencia):
```php
<?php include __DIR__ . '/../layouts/chatbot_widget.php'; ?>
```
Panel de configuración del administrador: sidebar → **Chatbot** → `views/administrador/chatbot_config.php`

### Directorio chatbot/data/
Debe tener permisos de escritura en el servidor (chmod 755). PHP crea el directorio automáticamente si no existe.

---

## Identidad del conjunto (logo y nombre)

### Logo

Cada conjunto sube su propio logo; no es el de Habbit (`assets/logos/`). Lo carga **solo el
administrador** desde el modal del botón de cámara de su dashboard → `routes/admin.php?action=subir_logo`,
que valida con `finfo` (PNG/JPG/WEBP/SVG, máx. 2 MB), **borra las extensiones anteriores** y guarda
`uploads/logo_conjunto.<ext>`. Por eso solo puede existir un archivo a la vez.

- La ruta se resuelve con **`habbit_logo_conjunto()`** (`config/helpers.php`), que recorre las extensiones
  posibles y devuelve la URL o `null`. Antes esa búsqueda estaba escrita a mano dentro de
  `administrador/dashboard.php`; ahora ese archivo también usa el helper.
- El inicio de **titular, contador, celador y convivencia** lo muestra con el partial compartido
  `views/layouts/_logo_conjunto.php`, incluido justo después de `<main>`. Va con `include_once` porque
  cada vista lo incluye una sola vez por petición.
- El inicio del **administrador no usa el partial**: tiene su propio bloque, que además lleva el botón
  de cámara para cambiar el logo.
- Si aún no se ha subido ninguno, tanto el partial como el admin caen al ícono `fa-building`.
- **`habbit_logo_conjunto()` devuelve la URL con `?v=<filemtime>`.** El logo nuevo se guarda con el mismo nombre,
  así que sin ese parámetro el navegador del admin (que acababa de ver el viejo) lo seguía sirviendo desde la
  caché mientras los demás roles veían el nuevo. No quitar el `?v=`.

> Al probar varios dashboards en un mismo proceso PHP (scripts de verificación), el `include_once` del
> partial solo corre en el primero y parece que los demás no pintan el logo. Es artefacto de la prueba:
> en producción cada petición es un proceso distinto. Verificar un rol por proceso.

### Nombre

El nombre del conjunto **lo edita el administrador** y se guarda en la BD: fila `nombre_conjunto` de
`parametros`, en la columna `valor_texto` que agregó la migración v18.

- Se lee **siempre** con **`habbit_nombre_conjunto()`** (`config/helpers.php`), nunca con la constante.
  Cachea en un `static` por petición y cae a `CONJUNTO_NOMBRE` si la migración aún no corrió, si la fila
  no existe o si la consulta falla — así una plantilla de correo renderizada desde el cron nunca se queda
  sin nombre.
- **`CONJUNTO_NOMBRE` en `config/config.php` pasó a ser solo el valor por defecto.** No usarla directo en
  vistas nuevas: quedaría congelada en «Conjunto Residencial Habbit» ignorando lo que puso el admin.
- Lo escribe `routes/admin.php?action=actualizar_nombre_conjunto` (POST + CSRF, máx. 120 caracteres) con un
  `INSERT … ON DUPLICATE KEY UPDATE`, que funciona aunque la fila semilla no exista todavía.
- El formulario vive en el mismo modal del logo del dashboard del admin, que pasó a llamarse **«Identidad
  del conjunto»**; se abre con el botón de cámara del logo o con el de lápiz junto al nombre.
- Ya lo consumen los cinco dashboards (vía el partial), el encabezado del admin y el layout de correos
  `views/emails/_layout.php`.

> Al agregar otro parámetro de texto, reutilizar `parametros.valor_texto` con `valor = 0`; y acordarse de
> sembrarlo también en los dos `.sql` de instalación, no solo en la migración de sesión.

---

## Ficha del usuario (05/10/2026)

En `views/administrador/usuarios.php`, al hacer clic en cualquier parte de la fila de un usuario (o en su nombre,
que es un botón) se abre la ventana flotante **«Información del usuario»** con todo lo que hay de él:

- **Todos los roles**: nombre, rol, estado, correo, teléfono, documento, fecha de registro y antecedentes
  (solicitudes radicadas en total).
- **Solo titulares**: vivienda (unidad, propietario o arrendatario, día de cobro, avisos de noticias), vehículos con
  todas sus placas, parqueadero asignado, residentes del hogar, cartera (saldo pendiente y facturas pendientes, en
  mora y pagadas) y llamados de atención.

- Los datos se arman en PHP una sola vez (`$fichas`) con consultas agrupadas: `UsuarioModel::getDetallesParaFicha()`
  (residentes, puestos y cartera), `ParqueaderoModel::getVehiculosPorUsuario()` y `habbit_sol_antecedentes()`. Van a
  la constante JS `FICHAS`, y `abrirFichaUsuario(id)` pinta la ventana reutilizando `htmlVehiculosTitular()`,
  `htmlParqueaderoApto()` y `htmlResidentesHogar()` de `common.js`.
- El clic en la fila lo atiende un listener (ignora botones, enlaces y formularios: editar, desactivar y eliminar
  siguen haciendo lo suyo). Se cierra con la X, Esc o clic en el fondo.
- **`password_hash` ya no sale del servidor**: `getTodos()` trae `u.*` y el botón de editar volcaba cada fila
  entera al HTML con `json_encode`, hash incluido. La vista lo quita de `$usuarios` nada más cargarlos. Cualquier
  vista nueva que vuelque filas de `usuarios` al HTML debe hacer lo mismo.

---

## Eliminar torres y apartamentos (03/10/2026)

El administrador puede eliminar desde `views/administrador/apartamentos.php` (la lógica vive en la clase local
`ApartamentoModel` de esa vista, como el resto de torres y apartamentos):

- **Un apartamento**: botón «Eliminar apartamento» al pie de su ventana de detalle (`action=eliminar_apto`).
- **Una torre con todos sus apartamentos**: botón en el modal «Editar torre» (`action=eliminar_torre`).

**Solo se elimina una unidad vacía.** `bloqueosApartamento()` devuelve los motivos que lo impiden: titular vigente,
facturas (cualquiera, también pagadas o archivadas), solicitudes que la señalan como «posible implicado» o
residentes del hogar activos. Con uno solo, no se borra nada y el admin ve el motivo. La torre exige que **todos**
sus apartamentos pasen esa prueba; si uno falla no se toca ninguno. Para vaciar una unidad ocupada hay que retirar
primero al titular en Usuarios; una unidad con facturas no se puede eliminar nunca, a propósito.

- Al borrar se van también el historial de propiedad ya cerrado y los residentes inactivos de esa unidad, en una
  transacción. Las encuestas dirigidas solo a la torre eliminada se **cierran** (`encuestas.torre_id` es
  `ON DELETE SET NULL` y quedarían sin destinatarios).
- Cada eliminación queda en `logs_auditoria` (`eliminar_apartamento` / `eliminar_torre`, con torre, número y
  cuántos apartamentos se fueron).
- El celador abre la misma vista pero no ve los botones, y el bloque POST entero se salta para él.
- En la ventana de detalle el JS adelanta el motivo y deshabilita el botón, pero **quien decide es el servidor**:
  `aptoData` solo trae las facturas recientes sin archivar.
- De paso se añadió `Auth::verificarCsrf()` al POST de esa vista: crear y editar torre enviaban el token pero
  nadie lo verificaba.

> Las torres 1–5 de la BD local se habían borrado directamente en la base, dejando 100 apartamentos y 100 filas
> de `historial_propiedad` apuntando a torres y usuarios inexistentes. Se borraron el 03/10/2026 (sin facturas,
> solicitudes ni residentes). **Nunca borrar torres, apartamentos o usuarios directamente en phpMyAdmin**: usar la app.

---

## Parqueaderos: asignación, sorteo total y reporte

Dos botones en el encabezado de `views/administrador/parqueaderos.php` (solo administrador).

### Asignar un puesto: filtros por torre y apartamento

En el panel de un puesto **libre** el administrador ya no busca al titular por nombre en una lista única:
elige **torre** y **apartamento**, y el `<select>` de titulares se reduce a esa unidad.

- `ParqueaderoModel::getTitularesParaAsignar()` trae ahora la **unidad vigente** de cada candidato
  (`torre_id`, `torre`, `apartamento_id`, `apartamento`) con el mismo `LEFT JOIN historial_propiedad …
  fecha_fin IS NULL` que usa `LlamadoAtencionModel::getTitulares()`. Se añadió en las **dos** ramas del
  método, también en la de respaldo que corre si no existe `usuarios.tipo_vehiculo`.
- El `<select>` de torres se arma **solo con las torres que tienen candidatos para ese tipo de zona**
  (carro o moto), derivándolas del propio arreglo `titularesPorTipo` — no hace falta una consulta aparte.
- El filtro de apartamento va por **`apartamento_id`, nunca por el número**: los números se repiten entre
  torres (el 504 existe en Torre 1 y en Torre 2), así que filtrar por el texto mezclaría unidades. Por lo
  mismo, mientras no haya torre elegida las opciones se rotulan «Torre 2 104».
- `filtrarTitularesSpot()` **reconstruye los `<option>`** de apartamento y de titular en vez de ocultarlos
  con CSS, por el mismo motivo ya documentado en llamados y en solicitudes. Al cambiar de torre, un
  apartamento seleccionado que ya no pertenezca a ella deja el filtro en «todos».
- Sobre el `<select>` de titulares hay un contador «N de M» y cada opción muestra la ubicación junto al
  nombre.

> El panel lo arma el JS dentro de `seleccionarSpot()`, así que **los filtros se reinician cada vez que se
> elige otro puesto**: no hay estado que arrastrar entre puestos. Es también la razón de que
> `filtrarTitularesSpot()` se llame justo después de escribir el `innerHTML` — el `<select>` de titulares
> nace vacío y lo llena esa primera llamada.

### Eliminar una zona (03/10/2026)

Botón «Eliminar zona y sus puestos» en el modal «Editar zona» → `action=eliminar_zona` →
`ParqueaderoController::eliminarZona()` (solo administrador, con CSRF) → `ParqueaderoModel::eliminarZona()`.

- **Solo si ningún puesto está asignado hoy.** Con uno solo asignado no se toca nada y el admin ve cuántos
  tiene que liberar primero. El modal ya deshabilita el botón con ese motivo, pero decide el servidor.
- **Con historial se desactiva; sin historial se borra.** Si algún puesto tuvo asignaciones en el pasado, la
  zona y sus puestos pasan a `activo = 0` (lo que ya filtran todos los listados) y las asignaciones viejas se
  conservan: `asignaciones_parqueadero` tiene llave foránea a `parqueaderos` y no dejaría borrarlos. Si nunca
  hubo asignaciones, se borran las filas.
- Queda en `logs_auditoria` como `eliminar_zona_parqueadero` (zona, puestos y si se conservó historial).

### Sorteo total

`action=sortear_total` → `ParqueaderoController::sortearTotal()`. Corre `ejecutarSorteo()` para **carro y
moto** y publica **una sola noticia y una sola circular** con los dos resultados. Ejecutar los dos sorteos
por separado generaría dos avisos a todos los titulares; ese era el punto del botón.

- **Solo se habilita cuando los dos sorteos por tipo están habilitados** (03/10/2026). Cada sorteo por tipo se
  habilita cuando **hay puestos creados de ese tipo** y más titulares con ese vehículo que puestos
  (`necesita_sorteo` de `getEstadisticas()`: `$total > 0 && $titularesVehiculo > $total`). Sin zonas no hay nada
  que sortear y el botón dice «Crea primero una zona de carros/motos»; si alcanzan los puestos dice «Hay
  suficientes parqueaderos», porque sortear solo le quitaría el suyo a quien ya lo tiene. `sortear()` revalida
  la misma condición en el servidor. La regla vive en
  `ParqueaderoModel::sorteoTotalHabilitado()`: la vista pinta el botón gris con candado cuando no se cumple, y
  `sortearTotal()` la revalida y rechaza un POST directo sin tocar asignaciones ni publicar nada.
- `publicarNoticiaSorteo()` cambió de firma: ahora recibe una **lista** de resultados
  (`publicarNoticiaSorteo([$res])` desde `sortear()`), arma un bloque por tipo con asignaciones y publica
  una única noticia. Un tipo sin asignados no aparece en el texto.
- `$_SESSION['sorteo_resultado']` lleva `tipo => 'total'` con los dos listados fusionados; la etiqueta del
  panel de la vista lo resuelve con un `match` («Carros y Motos»).
- Igual que el sorteo por tipo, **libera todas las asignaciones vigentes** de ambos tipos y reparte desde
  cero. El `confirm()` del formulario lo advierte.
- Se le añadió `Auth::verificarCsrf()` **también a `sortear()`**, que enviaba el token pero no lo
  verificaba: era un CSRF sobre una acción que rebaraja todos los parqueaderos.

> El envío de la circular sigue corriendo **dentro de la petición web** (es el comportamiento que ya tenía
> el sorteo por tipo). Con 600–1000 apartamentos eso entra en el mismo problema descrito en Pendientes.
> Unificar los dos avisos en uno lo reduce a la mitad, pero no lo resuelve.

### Reporte de parqueaderos

`action=reporte` → `ParqueaderoController::reporte()` → `views/administrador/reporte_parqueaderos.php`.
Página **independiente** (sin sidebar) pensada para imprimir o guardar como PDF desde el navegador; abre en
pestaña nueva y tiene su propio CSS con reglas `@media print`. El mismo `action=reporte` con
`&format=excel` descarga el inventario en `.xlsx` (`ParqueaderoController::descargarReporteExcel()`).

- Los datos salen de `ParqueaderoModel::getReporteParqueaderos()`: un `LEFT JOIN` desde `parqueaderos`, así
  que **incluye los puestos libres** (con las columnas del titular en NULL) y el total cuadra con el
  inventario real.
- Columnas: zona, tipo, puesto, torre, apartamento, titular, tipo de vehículo, placa, teléfono, fecha desde
  y si la asignación fue manual o por sorteo. Arriba, KPIs de totales / asignados / libres / por tipo.
- `tipo_vehiculo` y `placa_vehiculo` se piden con `columnaExiste()` porque las añadió una migración; si no
  estuvieran, la consulta devuelve NULL en vez de romperse.
- Encabeza con el logo y el nombre del conjunto (`habbit_logo_conjunto()` / `habbit_nombre_conjunto()`).

---

## Rendimiento con un conjunto grande (05/10/2026)

Se midió con una BD de prueba de **1000 apartamentos, 1005 usuarios, 12.000 facturas y 3.000 solicitudes**
(la BD se borró al terminar). Cuatro pantallas volcaban en la página los datos completos de todos los
registros; ahora traen solo lo que se ve:

| Pantalla | Antes | Después | Qué cambió |
|---|---|---|---|
| `administrador/usuarios.php` | 7066 KB | 395 KB | Paginada y filtrada **en el servidor** |
| `administrador/dashboard.php` | 3843 KB | 649 KB | Detalle de apartamento bajo demanda + monitor de morosidad compacto |
| `administrador/apartamentos.php` | 2143 KB | 700 KB | Detalle de apartamento bajo demanda |
| `contador/dashboard.php` | 1995 KB | 138 KB | Monitor de morosidad compacto |
| `administrador/facturas.php` | 1286 KB | 704 KB | Las listas de residentes se arman por JS |

Ninguna pantalla tarda más de 0,2 s en el servidor con ese volumen. Lo que queda en el inicio del admin y en
Apartamentos son las casillas del mapa (un botón por apartamento, ~0,5 KB cada uno).

- **Detalle de un apartamento bajo demanda**: `routes/apartamentos.php?action=detalle&id=N` (administrador y
  celador; JSON) → `DetalleApartamentoModel::get()`: titular con todos sus vehículos, puestos de parqueadero,
  residentes del hogar, deuda y las 6 facturas más recientes. Lo pide **`cargarDetalleApto(id)`** de `common.js`,
  y por eso `abrirDetalleApto()` (inicio del admin) y `abrirDetalle()` (Apartamentos) son `async`. Ya no existen
  `aptoMapDash` ni los mapas `$vehiculosMap` / `$residentesMap` / `$facturasMap` / `$parqMap`. En Apartamentos
  `aptoData` es solo un índice ligero (número, torre, titular y primera placa) **y solo se llena para el
  celador**, que es quien tiene el buscador.
- **`window.HABBIT_BASE`**: `head.php` deja ahí `BASE_URL` para que el JS compartido pueda pedir datos al
  servidor. Toda petición nueva desde `common.js` se arma con ella.
- **Monitor de morosidad** (`_monitor_morosidad.php`): las filas ya no se pintan en PHP. Van en un arreglo
  compacto y el JS pinta **25 por página**, con buscador por residente o unidad (ignora tildes).
- **Usuarios**: `UsuarioModel::buscarPagina($filtros, $pagina, $porPagina)` devuelve `filas`, `total` y `pagina`;
  50 por página (`USUARIOS_POR_PAGINA`). Los filtros van por GET (`q`, `rol`, `estado`, `pag`) y el formulario
  `#formFiltrosUsuarios` se envía solo al escribir (pausa de 450 ms) o al cambiar un desplegable. `q` busca en
  nombre, apellido, correo y documento. El `<select>` de apartamento de crear/editar nace vacío y
  `filtrarApartamentos()` lo arma al elegir la torre, desde un arreglo `[id, torre_id, numero]`.
- **Cartera**: `selectResidente`, `selectApartamento` y `residenteCobro` nacen vacíos y se llenan desde
  `RESIDENTES_COBRO` / `APTOS_COBRO`. `residenteCobro` solo trae los residentes de la torre elegida.
- **`.htaccess`**: compresión (`mod_deflate`, dentro de `IfModule` de `mod_deflate` **y** `mod_filter`, porque
  `AddOutputFilterByType` sin `mod_filter` da error 500) y caché de imágenes por 7 días (`mod_expires`). En XAMPP
  los dos módulos vienen apagados, así que **en local no hacen nada y no se pudieron probar**: comprobar en el
  hosting que la respuesta llega con `Content-Encoding: gzip`. CSS y JS no se cachean a propósito: no todos
  llevan `?v=`.
- La tabla de Cartera sigue limitada a las 100 facturas más recientes (`LIMIT 100`); para ver otras se filtra.
- Quedan sin tocar, porque crecen poco: `administrador/llamados.php` (518 KB, el arreglo `TITULARES` del
  formulario) y las noticias (360 KB).

> **Probar con muchos datos**: crear una BD aparte y un `php -S` con `auto_prepend_file` que defina `DB_NAME` y
> `BASE_URL` antes de `config.php` (el primer `define` gana). Para probar el JS con sesión iniciada sirve Chrome
> con `--remote-debugging-port` manejado desde Node (`Network.setCookie` + `Runtime.evaluate`): con
> `--dump-dom` no hay forma de mandar la cookie y las peticiones `fetch` fallan.

---

## Tailwind compilado (05/10/2026)

Antes cada página cargaba `<script src="https://cdn.tailwindcss.com">`, la versión de desarrollo de Tailwind: el
navegador de cada usuario descargaba ~400 KB de JavaScript y armaba los estilos al vuelo, y si ese servidor
fallaba la app se veía sin estilos. Ahora los estilos están en **`assets/css/tailwind.css`** (51 KB, minificado),
generado una vez con las clases que la app usa de verdad.

- **Cómo se carga**: `habbit_css_tailwind()` (`config/helpers.php`) devuelve el `<link>` con `?v=<filemtime>`. Lo
  pintan `views/layouts/head.php` y las tres pantallas de acceso, **siempre como último elemento del `<head>`**.
  No es capricho: el script del CDN insertaba su `<style>` al final del `<head>`, después de `dark.css` y de los
  `<style>` propios; ponerlo antes cambia qué regla gana cuando dos pesan lo mismo.
- **Cómo se compila**: doble clic en **`compilar_css.bat`**, o
  `npx --yes tailwindcss@3.4.17 -c tailwind.config.js -i assets/css/tailwind.entrada.css -o assets/css/tailwind.css --minify`.
  Necesita Node.js; no instala nada en el proyecto (no hay `node_modules` ni `package.json`). La versión va
  fija en **3.4.17**, la misma que servía el CDN: no pasar a Tailwind 4, que cambia nombres y valores.
- **Cuándo**: cada vez que se agregue o cambie una clase de Tailwind en `views/`, `controllers/`, `routes/`,
  `config/helpers.php`, `index.php` o `assets/js/` (lo que lista `content` en `tailwind.config.js`). Si se agrega
  una carpeta nueva con HTML, sumarla a `content`. Después, copiar `assets/css/tailwind.css` a la copia de
  despliegue. **Una clase que no esté en el archivo no da error: simplemente no se aplica.**
- **Clases armadas por partes**: el compilador busca nombres completos en el texto de los archivos. Las que el
  código arma (`bg-<?= $color ?>-50` en los avisos de usuarios, parqueaderos y mis_residentes; `text-<?=
  $cfg['color'] ?>-500` en las tarjetas de sorteo) no las ve, y están nombradas a mano en `safelist` de
  `tailwind.config.js`. En código nuevo, escribir la clase entera.
- La política de contenido del `.htaccess` ya no permite `cdn.tailwindcss.com` (`script-src`).
- `assets/css/tailwind.css` está fuera del análisis de SonarQube (es un archivo generado).
- **Comprobación**: 47 pantallas (todas las de los cinco roles, las de acceso y la de error 403) abiertas a la vez en el sitio de antes y en el nuevo, a 1400 px y a 390 px, en tema claro y en oscuro, con las ventanas ocultas destapadas: **los estilos calculados de todos los elementos salieron idénticos** (376 comparaciones), y las 612 clases que el CDN generó en esas pantallas están todas en el archivo compilado. La única diferencia fue ajena a Tailwind: un aviso «Deprecated» de PHP dentro de dos celdas de Reportes → «Por torre» cuando una torre no tiene facturas (`number_format(null)`; solo visible en local), que se corrigió con `(float)`.

> **Para repetir la comprobación** tras un cambio grande: dos `php -S` (uno sobre una copia del proyecto de
> antes y otro sobre el actual, cada uno con un `auto_prepend_file` que defina su `BASE_URL`), Chrome con
> `--remote-debugging-port`, y un script de Node que abra la misma página en los dos y compare
> `getComputedStyle` de todos los elementos, también con las ventanas ocultas destapadas y a 390 px de ancho.
> Diferencias que **no** son fallo: las variables `--tw-*` (el minificador escribe `rgba(59,130,246,.5)` en vez
> de `rgb(59 130 246 / 0.5)`) y `-webkit-text-decoration-color` dentro de `transition-property`.

---

## Módulo de Auditoría

La vista `views/administrador/auditoria.php` muestra los últimos 200 registros de `logs_auditoria`.

### Tipos de acción y colores
| Acción | Color |
|---|---|
| `cobro_masivo` | Morado — muestra concepto, N usuarios cobrados, monto c/u |
| `crear_*` | Azul |
| `pago_*` | Verde |
| `mora_*` | Naranja |
| `notificar_mora` | Naranja — registra total usuarios y emails enviados |
| `eliminar_*`, `desactivar_*` | Rojo |
| Sistema (id_admin NULL) | Índigo con ícono robot |

El campo `datos_json` de `logs_auditoria` se usa en `cobro_masivo` para guardar `{alcance, periodo, total_usuarios}`.

---

## Recuperación de Contraseña

Dos pasos, los dos en `views/auth/recuperar.php` y `routes/recuperar.php` (rehechos el 05/10/2026):

1. **Solicitar** (`action=solicitar`): el usuario escribe su correo y le llega un **código de 6 dígitos** (plantilla
   `codigo_verificacion`), válido 15 minutos.
2. **Confirmar** (`action=confirmar`): con el código, elige su contraseña nueva (mínimo 8 caracteres, dos veces).
   `action=cancelar` descarta el código y vuelve al paso 1.

- **La contraseña no cambia hasta el paso 2.** Antes bastaba escribir el correo de otra persona para que su
  contraseña se reemplazara al instante por una temporal: cualquiera podía dejar sin acceso a un vecino.
- El código vive en `$_SESSION['_rec']` como hash (`password_hash`), con su vencimiento y un contador: a los 5
  códigos incorrectos se anula. La vista muestra el paso 2 mientras haya uno vigente.
- **La respuesta es la misma exista o no el correo** («Si ese correo está registrado, te enviamos un código…»), y
  el paso 2 se muestra igual; con un correo inexistente ningún código coincide.
- Límite de solicitudes: ver «Freno de intentos» en Seguridad. Pasado el límite por correo no se envía nada más
  (no se le llena el buzón a nadie) pero la respuesta no cambia; pasado el de IP sí se avisa.
- El correo sale a la dirección **guardada en la cuenta**, no al texto del formulario.
- La plantilla `recuperar_contrasena` (clave temporal) quedó sin uso.
- La columna en BD es `password_hash` (no `password`).

---

## Instrucciones para Claude Code

- Código modular, estructura MVC básica, sin frameworks PHP
- Priorizar seguridad: PDO, CSRF, Auth::requerir(), ob_start() en rutas
- Para selección interactiva en frontend: JS con `classList`, NO `peer-checked:*` de Tailwind
- **Al agregar o cambiar clases de Tailwind en una vista o en un `.js`, recompilar `assets/css/tailwind.css`**
  y llevarlo a la copia de despliegue. Una clase que no esté en ese archivo simplemente no hace nada. Y **nunca
  armar una clase por partes** (`bg-<?= $color ?>-50`, `'text-' + c + '-600'`): el compilador solo ve nombres
  completos. Ver «Tailwind compilado»
- Selector de mes de las vistas de solicitudes (admin/contador/convivencia): el `<input type="month">` va encima del botón **solo** para que el calendario nativo quede anclado ahí, por eso lleva `pointer-events-none` — si se le quita, el input se traga el clic y el botón solo responde en el borde (que es donde el navegador pinta su ícono). Abrirlo siempre por `abrirSelectorMes()`: `showPicker()` devuelve `undefined`, así que `showPicker?.() ?? click()` ejecuta **las dos** y el picker se abre y se cierra
- Para nuevas tablas: agregar migración en `config/config.php` con `habbit_migracion('vN', function (PDO $__pdo): void { … });` (última: **v35**)
- Al ampliar un `ENUM` cuyos valores viejos desaparecen: ampliar primero, migrar las filas y recién entonces recortar — si se recorta de una, MySQL deja las filas afectadas con un valor vacío inválido (ya pasó con `conceptos_cobro.tipo`)
- **Toda migración de sesión que haga `ALTER TABLE … MODIFY` sobre un `ENUM` tiene que ir detrás de una guarda**
  (`SHOW COLUMNS … LIKE` + `strpos` del valor que agrega, como la v16). Las migraciones corren en **cada sesión
  nueva**, y el `sql_mode` de XAMPP **no es estricto**: redefinir un ENUM con una lista vieja no da error, sino
  que **vacía en silencio** las filas con valores que ya no están. Pasó con la v13, que en cada inicio de sesión
  redefinía `tickets.estado` sin `en_revision`/`en_tramite`/`tramitado` (v16) y dejó en `''` los tickets #9 y #16;
  y con la v3 sobre `conceptos_cobro.tipo` sin `'reserva'`, que la v14 reparaba justo después. Las dos ya tienen guarda.
  Ojo también al **probar vistas desde la terminal**: cada ejecución de PHP CLI es una sesión vacía y corre todas las
  migraciones sobre la BD real
- **Menú del sidebar**: cada rol es un heredoc con una opción por línea, `ícono | etiqueta | ruta dentro de
  views/`, que `habbit_filas()` convierte en arreglo. Para agregar una opción, agregar una línea
- El celador **reutiliza** `administrador/parqueaderos.php` y `administrador/llamados.php` en modo reducido.
  En parqueaderos, `ParqueaderoController` ya exigía `administrador` en **todas** las escrituras, así que al
  celador solo se le ocultan los controles que de todas formas fallaban: «Nueva zona», su modal, «Crear la
  primera zona», el formulario «Agregar» puesto y «Liberar parqueadero».
- Ojo con el panel lateral de parqueaderos: **lo arma el JS**, no PHP. El formulario de asignar ya estaba
  cubierto por un `if (esCelador)` dentro de `abrirDetalle()`, pero el de **desasignar** no lo estaba y se
  añadió con `${esCelador ? '' : \`…\`}` dentro del template literal. Por eso **buscar `value="asignar"`
  en el HTML de la página no prueba nada**: esos strings viven dentro del JS que construye el panel y
  aparecen aunque la rama nunca se ejecute. Verificar la rama, no el texto.
- El rol `ingeniero` es interno y oculto (ver «Rol Interno: Ingeniero»): cualquier consulta/vista nueva que liste roles o usuarios debe excluirlo explícitamente, y cualquier endpoint de creación/edición de usuario debe seguir rechazando ese rol_id
- La base de datos se llama **`habbit`**; contraseñas en columna **`password_hash`**
- El chatbot es **PHP puro** en `services/ChatbotService.php`. No crear ni modificar el código Node.js en `/chatbot/`.
- El chatbot ya tiene TF-IDF propio en PHP; no agregar dependencias de vectores o embeddings externos
- Para nuevas notificaciones de correo: usar `EmailService::renderPlantilla()` + `$mailer->enviar()` envuelto en `try { } catch (\Throwable) {}`
- La sesión solo guarda: `usuario_id`, `usuario_rol`, `usuario_nombre`. Para el email hay que consultar la BD.
- **Siempre `include_once` / `require_once`** (SonarQube marca cada `include`/`require` suelto). Un partial que
  se pinta varias veces en la misma petición (dentro de un `foreach`, o el formulario de usuario que sale en
  crear y en editar) **no puede** ir con `include_once` tal cual: solo saldría la primera vez. Esos partials
  definen una función `habbit_vista_…()` (con guarda `function_exists`): la vista hace `include_once` del
  archivo y llama a la función en cada uso, pasándole lo que necesita. Hoy son `_fila_solicitud_inicio/fin`,
  `_documentos_llamado`, `_adjuntos_noticia`, `_documentos_titular` y `partials/form_usuario`. La única
  excepción es `EmailService::renderPlantilla()`, que sigue con `include` + `// NOSONAR`: las plantillas de
  correo son código suelto que se ejecuta una vez por correo del lote.
- `Auth::requerir()` acepta string o array: `Auth::requerir(['contador', 'administrador'])`
- `Auth::requerir()` responde **403** (no redirige) cuando el rol no está en la lista. Si una pantalla
  enlazada desde el sidebar da 403, casi siempre es que a esa lista le falta un rol: pasó con
  `views/perfil.php`, que no incluía `convivencia` aunque el enlace le aparecía a todos.
- **Nunca guardar un `.php` con BOM de UTF-8.** El BOM se emite como salida antes del `<!DOCTYPE`: el navegador se come solo el primero (el del archivo que entra primero), así que si la vista *y* `head.php` lo traen, el segundo queda como carácter real antes del doctype → el documento cae en **quirks mode** y el parser empuja el `<head>` entero dentro del `<body>`, con lo que el `<link rel="icon">` deja de contar y las medidas del layout cambian. Pasó con 27 archivos (vistas + `head.php` + `sidebar.php` + `index.php`): solo las páginas cuyo archivo no tenía BOM (llamados, chatbot, convivencia/tickets) mostraban el favicon y el menú con el tamaño correcto. Guardar siempre en «UTF-8 sin BOM»
- `helpers.php` se incluye automáticamente desde `config.php`; no re-incluir manualmente
- **Fechas con nombre de mes: `habbit_fecha_es($formato, $fecha)`**, nunca `date('… F …')` ni `date('… M …')`:
  PHP da los meses en inglés («October», «Aug», «Dec») y el hosting no garantiza el locale `es_CO`. Mismo
  formato que `date()`; «F» sale «octubre» y «M» sale «Oct». Para «Octubre 2026» sigue `habbit_mes_label()`
- **En un formato de `date()`, «a las» se escribe `\a \l\a\s` y siempre entre comillas simples.** Entre comillas
  dobles `\a` no es un escape de PHP pero algunos editores lo guardan como el carácter BEL (0x07): pasó en
  `titular/reservas.php` y en el correo `reserva_pendiente_pago`, que mostraban «03/10/2026 l s 14:00»
- **`assets/js/common.js` se carga con `?v=<filemtime>`** (`views/layouts/head.php`): al agregarle una función,
  el navegador de quien ya tenía la copia vieja la recarga. Sin eso, una vista que use la función nueva falla
  hasta que el usuario refresque a mano. Ahí viven `htmlTitularApto()`, `htmlVehiculosTitular()`, `htmlParqueaderoApto()`,
  `htmlResidentesHogar()` y `htmlFacturasRecientes()` (los cuatro bloques de los dos paneles de detalle de
  apartamento: `administrador/apartamentos.php` y `administrador/dashboard.php`, que solo conservan lo propio:
  el botón de eliminar uno, la etiqueta de estado y el saldo pendiente el otro) y
  `buscadorDesplegable()` (los buscadores de apartamentos y de parqueaderos). **El archivo se carga con `defer`**:
  una función suya se puede usar dentro de un `onclick` o de otra función, pero una llamada suelta en el
  `<script>` de la vista corre antes de que exista — va dentro de `DOMContentLoaded`, como los dos buscadores
- **Los buscadores de `apartamentos.php` y `parqueaderos.php` solo los ve el celador** (van dentro de
  `if ($esCelador)`). Probarlos como administrador no encuentra el `<input>` y parece que no funcionan
- **Probar una vista como otro rol por HTTP** (sin pasar por el login ni el 2FA): crear la sesión desde PHP CLI con
  `session_save_path('C:/xampp/tmp')` + `session_id('algo')`, poner `usuario_id`, `usuario_rol`,
  `_csrf_token` y todos los `_migrated_vN = true`, y mandar la cookie `PHPSESSID=algo` con `curl`. Borrar
  `C:\xampp\tmp\sess_algo` al terminar
- **Capturas a ancho de celular**: Chrome headless (`chrome.exe --headless=new --window-size=…
  --screenshot=…`) **no baja de ~485 px**: si se pide 390 renderiza a 485 y recorta la imagen, y parece que la
  página se desborda. Usar 485. Para servir el HTML capturado, guardarlo temporalmente en `uploads/` (el
  `.htaccess` manda los `.html` de la raíz a `index.php`, pero deja pasar `uploads/`) y borrarlo después
- **Probar correos sin enviarlos**: levantar un Brevo falso con `php -S 127.0.0.1:8099` que guarde el cuerpo, y
  en el script de prueba `define('BREVO_API_URL', …)` + `putenv('BREVO_API_KEY=fake')` **antes** de incluir
  `config.php`. En local `BREVO_API_KEY` está vacía y el envío iría por el SMTP de Gmail a correos reales
- **Reglas de SonarQube que ya se limpiaron (03/10/2026) y hay que respetar en código nuevo**:
  - **`Number.parseFloat()` / `Number.parseInt(x, 10)` / `Number.isNaN()`**, no las globales. Ojo con las fechas:
    `Number.isNaN(fecha)` es siempre `false` (no convierte); se escribe `Number.isNaN(fecha.getTime())`.
  - **`replaceAll()` en vez de `replace()` con expresión regular global**: `texto.replaceAll('"', '""')` para un
    carácter fijo, `texto.replaceAll(/\D/g, '')` cuando hace falta el patrón. Dentro de un atributo `oninput="…"`
    se deja la forma con expresión regular: unas comillas dobles cerrarían el atributo.
  - **Todo campo con su etiqueta**: `<label for="…">` (con `class="sr-only"` si no debe verse, como el selector de
    mes) o `aria-label` en los campos que arma el JS (respuesta, nota interna, estado y documento de las solicitudes).
  - **Toda `<table>` con `<th>`**: en una tabla de dos columnas tipo «rótulo / valor» (los totales de la factura) el
    rótulo es `<th scope="row">`, con `font-normal` si no va en negrita. Las tablas de los correos (`views/emails/`)
    van dentro de texto PHP y Sonar no las analiza: no se tocaron.
  - **Sin hashes de contraseña ni contraseñas en el código**, tampoco en los `.sql` de instalación (ver «Solo se
    crea por base de datos»).
  - **Sin `md5()` ni `sha1()`**, ni siquiera para algo inofensivo como un nombre de archivo: `hash('sha256', …)`
    (el candado de `cron/diario.php`).
  - **Lo que venga de fuera no entra crudo a `error_log()`**: en `EmailService` pasa por `paraLog()`, que quita
    saltos de línea y caracteres de control y corta a 500 caracteres (direcciones de correo, respuestas de Brevo,
    mensajes de excepción). `routes/recuperar.php` envía a la dirección **guardada en la cuenta**, no al texto
    que llegó del formulario.
  - **Sin `autofocus`** en los formularios (se quitó de `recuperar.php` y `verificar_2fa.php`).
  - **Nada de `onclick` en `<div>`, `<tr>`, `<td>` ni `role="button"`**: lo que se pulsa es un `<button type="button">`
    (o un `<a>`). Dentro de un botón solo va contenido de frase: `<span class="block">`, no `<p>` ni `<div>`. Si
    la tarjeta lleva otro botón dentro (zonas de parqueo: el lápiz), se cubre con un botón transparente
    `absolute inset-0` y el botón interior va con `relative z-10`. Los clics «de comodidad» que no tienen
    elemento nativo —toda la fila de una solicitud, el fondo de una ventana flotante— se atienden con
    `addEventListener` en el JS, no con atributos; el acceso por teclado lo da el botón nativo que ya existe
    (el «Abrir» de la fila, la X y Esc de la ventana).
- **Código duplicado (SonarQube)**: el repo se analiza con **SonarQube Cloud, análisis automático**, que lee
  **`.sonarcloud.properties`** e ignora `sonar-project.properties` (ese solo sirve con SonarScanner; se
  mantienen los dos iguales). Ahí se sacan de la detección de duplicados los `.sql` de `database/`, que son
  el mismo script a propósito. Si aun así aparecen, configurar *Analysis Scope → Duplications* en la UI.
  **Ojo con reindentar código**: Sonar mide el duplicado del «código nuevo», y una línea solo reindentada
  cuenta como nueva — por eso el primer refactor de las migraciones subió el indicador.
  Para medir como Sonar en local (normaliza los textos), el script del 02/10/2026 tokenizaba con
  `token_get_all()`, cambiaba literales por un marcador y buscaba secuencias de ≥100 tokens en ≥10 líneas. Para
  medir duplicados en local sin SonarQube: `npx jscpd@4 --format php --ignore "**/vendor/**,**/chatbot/**" .`
  (no normaliza los textos como Sonar, así que da cifras menores, pero sirve para comparar antes/después).
  Helpers que existen para no volver a duplicar, en `config/helpers.php`: `habbit_proteger_directorio()`,
  `habbit_contenido_noticia()`, `habbit_badge_tipo_encuesta()`, `habbit_mes_label()` y los `habbit_sol_…()` de
  las vistas de solicitudes (filtros y rango de la URL, filtro por fecha, badge de prioridad, comentarios,
  documentos y datos comunes del panel). `UsuarioModel::guardarCampos()` arma los UPDATE de perfil y de usuario.
  El bloque de `define('SMTP_…', getenv(…) ?: …)` de `config.php` se ve «duplicado» para Sonar pero se dejó
  así a propósito: cada línea es un ajuste distinto y tocarlo implica tocar las credenciales de producción
- **Lo que pasa cuando un titular paga una factura vive en `PagoService`** (`registrar()` + `notificar()`), que usa
  el pago en línea. El «Pagado» del administrador (`marcarPagado()`) sigue aparte
- **El titular solo paga por la pasarela**: no volver a ponerle método de pago, referencia ni un botón que dé la
  factura por pagada sin verificar el dinero
- **Una ruta a la que se llega desde otro sitio** (el retorno de una pasarela, un aviso de servidor a servidor) no
  recibe la cookie de sesión, que es `SameSite=Strict`. Tiene que poner `ini_set('session.use_cookies', '0')`
  **antes** de incluir `config.php`, o le pisa la sesión al usuario. Ver «La sesión: por qué el retorno y los eventos
  van sin cookie»
- **No probar formularios de configuración con POST vacíos** contra la BD real: aunque no cambien nada, registran
  la acción en `logs_auditoria` (pasó con `actualizar_config_financiera`, registro #115 del 02/10/2026)
- `actualizarMora()` sí puede ir en una vista nueva (es recalculo en BD). **`habbit_notif_mora($fm)` no**:
  envía correos a todos los morosos y debe quedarse solo en `cron/diario.php` (ver «Notificación automática de mora»).
- Ningún envío masivo de correo debe correr dentro de una petición web: va al cron. Y se marca como
  enviado **dentro del bucle**, registro por registro, nunca al final — si el lote se corta, lo ya
  enviado tiene que quedar registrado o se reenvía. Todo envío masivo pasa por
  **`EmailService::enviarLote()`**, y ese marcado va en su callback `$alEnviar`, que llega por cada correo.

---

## Configuración para Producción (webdeluxe.co / cPanel)

### Copia de despliegue: `C:\xampp\htdocs\habbit`

El proyecto de trabajo sigue siendo `C:\xampp\htdocs\Kabash Retail_1` (con git y credenciales locales).
Aparte existe **`C:\xampp\htdocs\habbit`**, una copia lista para subir al hosting: los mismos archivos
pero **sin** `.git/`, `.gitignore`, `.gitattributes` ni `chatbot/node_modules/` (esos 65 MB de Node legacy
no se usan), y con las credenciales de producción ya puestas. Al 02/10/2026 eran 2036 archivos y 22 MB. El 03/10/2026 se le llevaron los cambios de la factura (v28 incluida).
El **07/10/2026** se sincronizó con la pasarela Wompi: los 8 archivos nuevos, los 12 que habían cambiado, este
`CLAUDE.md`, y en su `config.php` las cuatro llaves de Wompi y las migraciones v32 y v33. Se comparó archivo por
archivo **por contenido**: la copia no tenía ningún cambio propio.

> Al tocar código en el proyecto principal, la copia **no** se actualiza sola. Hay que volver a copiarla
> (excluyendo lo de arriba) y reaplicar el bloque de configuración de producción, o copiar solo los
> archivos modificados.

> Para resincronizarla de golpe conviene `robocopy` con exclusiones, que evita el problema de raíz:
> `/E` para subcarpetas, `/XD` excluyendo `.git`, `chatbot\node_modules` y `uploads`, y `/XF` excluyendo
> `.gitignore`, `.gitattributes` y **`config\config.php`** — esa última exclusión es la que impide pisar
> las credenciales de producción. Ojo: **robocopy devuelve 1 cuando copió archivos correctamente**
> (0–7 son códigos de éxito), así que un `exit 1` ahí no es un error.

> **Antes de sincronizar, mirar con `/L` (no copia nada) y comparar CONTENIDO, no fechas.** robocopy decide por
> fecha y tamaño, y cada `cp` hacia la copia le pone la fecha del momento: tras una sesión de copiar archivos
> sueltos, `/L` lista decenas como «Más antiguo» aunque sean idénticos. Compararlos con `cmp` antes de
> sobrescribir evita pisar algo que se haya editado directamente en la copia. `/MIR` además borra en la copia
> lo que ya no existe en el proyecto: revisar esa lista («EXTRA») antes de usarlo.

> **`uploads/` se excluye a propósito.** Es contenido subido, no código: en local acumula documentos de
> prueba —tarjetas de propiedad y SOAT de los permisos de vehículo— que son **datos personales reales** y
> no deben viajar al hosting. Lo único que sí conviene llevar es `uploads/logo_conjunto.<ext>`, copiándolo
> a mano y **borrando la extensión anterior** si cambió: `habbit_logo_conjunto()` prueba png → jpg → jpeg →
> webp → svg y se queda con la primera que encuentre, así que dejar dos a la vez da un resultado ambiguo.

> **Para llevar un archivo a la copia, comprobar antes que la copia no tenga cambios propios**: compararla con
> `git show HEAD:<archivo>` (o con el archivo del proyecto, revisando que las líneas que difieren sean solo las
> recién editadas). Si coincide, se puede copiar encima; si no, editarla a mano. Las migraciones nuevas se
> insertan en el `config.php` de la copia como bloque `habbit_migracion(...)`, justo antes de
> `require_once __DIR__ . '/helpers.php';`. Para comprobar que las migraciones de la copia y del proyecto
> coinciden, comparar solo los bloques `habbit_migracion('vN', …});`: el resto del archivo difiere a propósito.

> ⚠️ **Nunca copiar `config/config.php` del proyecto principal a la copia sin más**: le borra las
> credenciales de producción y la deja apuntando a la BD local `habbit` y a `localhost/Kabash%20Retail_1/`.
> Ya pasó. Si hay que llevar un cambio de ese archivo (por ejemplo una migración nueva), copiarlo y
> **reaplicar de inmediato** el bloque de abajo, o editar la copia a mano.

### Diferencias de `config/config.php` en la copia de despliegue

```php
// Base de datos (cPanel de webdeluxe.co)
define('DB_HOST', 'localhost');
define('DB_PORT', '3306');
define('DB_NAME', 'webdeluxe_wp516');
define('DB_USER', 'webdeluxe_wp516');
define('DB_PASS', 'CpD15S-7Q]');

// La app vive en la subcarpeta /habbit del dominio.
// La barra final es obligatoria: todo se arma como BASE_URL . 'views/...'
define('BASE_URL', 'https://webdeluxe.co/habbit/');

// SMTP de Brevo: solo se usa si BREVO_API_KEY quedara vacía
define('SMTP_HOST',   getenv('SMTP_HOST')       ?: 'smtp-relay.brevo.com');
define('SMTP_PORT',   (int)(getenv('SMTP_PORT') ?: 587));
define('SMTP_SECURE', getenv('SMTP_SECURE')     ?: 'tls');
define('SMTP_USER',   getenv('SMTP_USER')       ?: 'bbea1b001@smtp-brevo.com');
define('SMTP_PASS',   getenv('SMTP_PASS')       ?: '…');   // solo en la copia: no se versiona
define('SMTP_FROM',   getenv('SMTP_FROM')       ?: 'habbit@webdeluxe.co');

// API de Brevo: con valor, todos los correos salen por ella (ver «Proveedor de correo: Brevo»)
define('BREVO_API_KEY', getenv('BREVO_API_KEY') ?: 'xkeysib-…');   // solo en la copia: no se versiona

// Wompi: las cuatro llaves del panel de comercios, las cuatro del mismo ambiente (ver «Pasarela de
// pagos: Wompi»). La copia las tiene desde el 07/10/2026, con las llaves de PRODUCCIÓN (pub_prod_…).
// En el config.php del proyecto estas cuatro líneas van siempre vacías.
define('WOMPI_PUBLIC_KEY',       getenv('WOMPI_PUBLIC_KEY')       ?: 'pub_test_…');        // solo en la copia
define('WOMPI_PRIVATE_KEY',      getenv('WOMPI_PRIVATE_KEY')      ?: 'prv_test_…');        // solo en la copia
define('WOMPI_EVENTS_SECRET',    getenv('WOMPI_EVENTS_SECRET')    ?: 'test_events_…');     // solo en la copia
define('WOMPI_INTEGRITY_SECRET', getenv('WOMPI_INTEGRITY_SECRET') ?: 'test_integrity_…');  // solo en la copia
```

Y el path de la cookie de sesión (línea ~40), que debe coincidir con la subcarpeta del dominio:
```php
'path' => '/habbit/',   // en lugar de '/Kabash%20Retail_1/'
```

> El DSN de `config/database.php` sí usa `DB_PORT`, así que definirlo es suficiente (no hay que tocar nada más).

### Checklist de despliegue
1. Subir el contenido de `C:\xampp\htdocs\habbit` por FTP a la carpeta `habbit/` del dominio (incluir `vendor/`)
2. phpMyAdmin → seleccionar la BD `webdeluxe_wp516` → importar **`database/kabash_retail - copia.sql`**
   (⚠ **no** `kabash_retail.sql`: ese trae `CREATE DATABASE habbit` + `USE habbit` y apuntaría a la BD equivocada)
3. Dar permisos de escritura a `uploads/`, `uploads/documentos/` y `chatbot/data/` (chmod 755)
4. Verificar PHP >= 8.1 en cPanel → MultiPHP, y en **MultiPHP INI Editor** `upload_max_filesize = 10M`,
   `post_max_size = 64M`, `max_file_uploads = 20` (el `php_value` del `.htaccess` puede no aplicar con PHP-FPM)
5. ~~Configurar el cron diario (ver «Cron diario»)~~ — hecho el 03/10/2026. En una instalación nueva hay que
   repetirlo, ajustando el usuario de cPanel en la ruta, y comprobar al día siguiente que el aviso ámbar del panel
   del admin desapareció
6. Iniciar sesión como admin → Chatbot → Subir el PDF del manual
7. Pagos en línea: poner las cuatro llaves de Wompi en `config.php`, registrar la URL de eventos en el panel de
   Wompi y pulsar «Probar conexión con Wompi» en Cartera y Finanzas (ver «Poner en marcha»)

> La BD `webdeluxe_wp516` (antes `webdeluxe_wp570`, cambiada el 30/09/2026) es la de un WordPress: sus
> credenciales salieron de un `wp-config.php`. Ahí la contraseña se llama `DB_PASSWORD`, pero Habbit lee
> **`DB_PASS`**, y `DB_CHARSET`/`DB_COLLATE` no aplican (la conexión fija `utf8mb4`). El script de instalación solo hace
> `DROP TABLE` de las 24 tablas propias de Habbit, así que no toca las `wp_*` — pero conviene confirmarlo
> antes de importar.

### Lo que NO subir
- `chatbot/node_modules/` — no se usa (el chatbot corre 100% en PHP)
- `chatbot/.env` — las claves van en `config/config.php`
- `.git/`, `.gitignore`, `.gitattributes`
- `.sonarcloud.properties` y `sonar-project.properties` — configuración de SonarQube, no hace falta en el hosting
- `tailwind.config.js`, `compilar_css.bat` y `assets/css/tailwind.entrada.css` — solo sirven para compilar los
  estilos en el equipo. Lo que **sí** hay que subir es `assets/css/tailwind.css`
- Opcional: `CLAUDE.md`, `.claude/` y `setup_hosts.bat` son documentación interna y utilidades de
  desarrollo local. El `.htaccess` enruta esas peticiones a `index.php` (no se sirven como archivo),
  pero eso depende de que `mod_rewrite` esté activo en el hosting.

---

## Estado del Proyecto

**Fase**: **Modo prueba** (desde el 30/09/2026): funcionalidades core completas y desplegadas en webdeluxe.co
solo para pruebas, todavía sin lanzamiento a un conjunto real. **Antes del lanzamiento a 600–1000 apartamentos**
falta generar llaves nuevas de Wompi y hacer un pago real de principio a fin (ver Pendientes). El cron ya está programado.

### Completados
- Autenticación y 5 roles (titular, administrador, contador, celador, convivencia)
- Recuperación de contraseña por email (clave temporal)
- Noticias con toggle de notificaciones por titular
- Sistema de Solicitudes/Tickets rediseñado (v11): prioridad automática por categoría (el usuario no la elige ni la ve), enrutamiento a Administrador/Contador/Convivencia según categoría, excepción de visibilidad para casos graves de Convivencia (solo lectura para admin), escalamiento Convivencia→Admin con transferencia de control, nueva vista de gestión para Contador
- Ciclo de estados propio del Administrador (v16): En Revisión → En Trámite → Tramitado / Terminado para las solicitudes con `destino_rol='administrador'` (el Contador conserva Abierto/En proceso/Cerrado)
- Archivado automático (v16): pasar un caso a «Tramitado / Terminado» (Admin) o «Archivado» (Convivencia) marca `status_archivado = 1` y saca la solicitud de todos los listados; se recupera con el filtro «Ver archivadas» de Admin y Convivencia y con la pestaña «Archivadas» de «Mis Solicitudes» del titular
- Documentos de proceso en solicitudes (v16-v17): administrador y convivencia adjuntan comprobantes PDF/Word **internos** (nunca salen del staff), y el contador adjunta documentos **dirigidos al propietario**, que los descarga desde «Mis Solicitudes». Todos se guardan fuera del alcance web directo y solo se sirven, tras revalidar rol y destinatario, por `routes/tickets.php?action=descargar_documento`
- Ciclo de estados propio para casos de Convivencia (v13): 8 estados (En Revisión de Convivencia → ... → Archivado) en vez de Abierto/En proceso/Cerrado, visibles para Convivencia, Administrador (casos escalados) y el titular que reportó; edición sigue la misma regla de propiedad que el escalamiento (Convivencia edita hasta que se escala a Admin, luego solo Admin)
- Aviso de "reporte responsable" antes de crear una solicitud: al titular le aparece un modal con el aviso al entrar a "Nueva solicitud", que debe aceptar ("Acepto los términos") antes de ver el formulario
- Dashboard del rol convivencia con KPIs y tickets asignados
- Logo de la plataforma: **FAVICON.png** en sidebar, login y favicon (LOGO.png existe pero no se usa en ninguna vista); pantalla de carga con GIF animado al iniciar sesión (`assets/img/loading.gif.gif`, ~4,3 s) sobre un overlay `#f2f2f2` — el mismo tono del fondo del GIF, para que no se vea el borde del rectángulo. Si se cambia el GIF hay que reajustar ese color y la constante `DURACION` de `login.php`
- Notificaciones de correo: ticket creado (al admin y al creador), respondido, pago, factura, multa, mora automática, noticia, recuperar contraseña
- Mora automática: el aviso lo despacha **`cron/diario.php`**, una sola vez por factura. Antes salía en la carga de página de tres vistas; se movió al cron (ver «Notificación automática de mora»)
- Recordatorio de pago automático: email N días antes del vencimiento vía cron diario (configurable en `parametros`)
- Notificaciones de reserva: email al titular al confirmar y al cancelar una reserva
- Perfil de usuario completo: cambio de datos personales, contraseña y vehículo
- Cron diario (`cron/diario.php`): procesa mora + recordatorios; configurable vía cPanel o Task Scheduler
- Pagos y facturación con auditoría de cobro masivo
- Encuestas con votación desde noticias
- Llamados de atención a titulares (v15): los emiten celador, convivencia o administrador; quedan en la información del titular indefinidamente hasta que cualquiera de esos roles los retire (retiro lógico, con historial); al titular le llegan por correo y como alerta en su panel de inicio. El formulario tiene filtros por torre, apartamento y nombre, y el listado su propio buscador
- El panel de inicio del titular muestra su **torre y número de apartamento** (`UsuarioModel::getApartamentoTitular()`), o un aviso si aún no tiene unidad asignada
- **Identidad del conjunto** (logo + nombre) visible en el inicio de los cinco roles: el logo lo sube el
  administrador (`uploads/logo_conjunto.<ext>`) y el nombre lo edita desde el mismo modal, guardándose en
  `parametros.nombre_conjunto` (v18). Se leen con `habbit_logo_conjunto()` y `habbit_nombre_conjunto()`;
  los cuatro roles no-admin lo pintan con el partial `views/layouts/_logo_conjunto.php`. Ver «Identidad del conjunto»
- El titular tiene **«Llamados de Atención» en su menú** → `views/titular/mis_llamados.php` (vigentes +
  historial de retirados), y en su inicio una tarjeta en la fila del semáforo que indica si tiene o no
  llamados. Reemplazó al bloque de alerta que solo aparecía cuando había alguno
- **Envío masivo de correo fuera de la petición web**: `habbit_notif_mora()` salió de las tres vistas y de
  los dos POST de `FacturaController`, y vive solo en `cron/diario.php`. `EmailService` reutiliza la conexión
  SMTP (`SMTPKeepAlive`) y tanto la mora como los recordatorios marcan cada registro **al enviarlo**, no al
  final del lote, para que un corte no provoque reenvíos
- **Correo por Brevo (30/09/2026)**: `EmailService` envía por la API de Brevo cuando hay `BREVO_API_KEY` y por
  SMTP cuando no. Los seis envíos masivos van por `enviarLote()`, en tandas de hasta 1000 con
  `messageVersions`. Ver «Proveedor de correo: Brevo»
- El panel de inicio del titular muestra también su **puesto de parqueadero** (`ParqueaderoModel::getAsignacionesPorUsuario()`): zona + número, con icono de carro o moto según `zonas_parqueadero.tipo`. Devuelve **lista** porque un titular con `tipo_vehiculo = 'ambos'` puede tener dos puestos. Solo cuentan las asignaciones vigentes (`asignaciones_parqueadero.fecha_fin IS NULL`), igual que `historial_propiedad`. Si tiene vehículo registrado pero ningún puesto, ve un aviso ámbar; si no tiene ni vehículo ni puesto, no se renderiza nada
- **Filtros por torre y apartamento al asignar un parqueadero**: en el panel del puesto libre el admin
  filtra por unidad en vez de buscar al titular por nombre en una lista única. Ver «Asignar un puesto:
  filtros por torre y apartamento»
- Copia de despliegue en `C:\xampp\htdocs\habbit` con las credenciales de webdeluxe.co (ver «Configuración para Producción»)
- Reservas de espacios comunes con cobro (v14): sin espacios por defecto, cada espacio tiene valor por hora, la reserva genera una factura y **solo se confirma al registrarse el pago**, con código de confirmación que el celador verifica en portería desde `views/celador/reservas.php`
- **Permiso de cambio de información de vehículo (v24)**: el formulario está bloqueado para todos los titulares
  (también el primer registro, desde el 02/10/2026) y el titular debe pedir autorización adjuntando tarjeta de
  propiedad + SOAT. Le llega al
  admin como solicitud con solo respuesta y los botones Aprobado/Denegado; al aprobar se emite un código de
  un solo uso que el titular recibe por correo y en «Mis Solicitudes», lo pega en su perfil y desbloquea el
  formulario. Ver «Permiso de cambio de vehículo»
- **Dos estados en paralelo en casos escalados (v21)**: el Admin usa siempre su ciclo (En Revisión → En
  Trámite → Tramitado) sobre `estado_admin`, y Convivencia conserva el suyo congelado en `estado`, además de
  una columna «Estado designado por admin» que solo ella ve
- **Notas internas en las solicitudes (v22)**: comentarios privados de administrador y convivencia, separados
  de la conversación con quien radicó. La lectura excluye las internas **por defecto**
- **Checklist de medidas (v23)**: llamado formal, restricción de zonas comunes, multa, retiro de parqueadero
  y proceso legal. Solo en la vista del admin, con catálogo ampliable sin migración
- **«Posible implicado» en los reportes del celador**: torre + apartamento opcionales, visibles en el panel
  de detalle de administrador, contador y convivencia
- **Filtro por torre y apartamento** en las tres vistas de solicitudes, por la unidad de quien radica; la
  columna «Residente / Apto» ahora sí muestra el apartamento
- **El detalle de la solicitud abre como ventana flotante** centrada (antes era un panel lateral de 440 px):
  la tabla va a todo el ancho y se cierra con la X, Esc o clic fuera
- **Vehículos múltiples del titular (v20)**: declara cuántos carros y motos tiene y registra una placa por
  vehículo; la selección de tipo ya se marca al cambiar de opción
- Plazo de pago de reservas (v19): una reserva sin pagar se cancela sola a las 24 h (o al llegar su hora de
  inicio, lo que ocurra primero), se elimina su factura para que el titular no quede debiéndola y el horario
  vuelve a quedar libre. El aviso al titular sale por el cron. Ver «Plazo de 24 h para pagar»
- Auditoría de acciones (con detalle de cobros masivos y notificaciones mora)
- Gestión de residentes del hogar (por titular). En `titular/mis_residentes.php` la lista se titula «Personas que
  residen en el apartamento» y el formulario lleva arriba la nota «Si tu habitas en el apartamento, por favor
  diligencia tus datos como residente.»
- Exportar estado de cuenta PDF y Excel (titular)
- Reportes financieros: Excel real multi-hoja (.xlsx), CSV tab-aware, PDF imprimible; botones PDF/Excel/CSV en el panel de Cartera y accesos a Excel en el dashboard del contador
- Exportación PDF/Excel en solicitudes (Admin, Contaduría y Convivencia), encuestas, parqueaderos y estado de cuenta
- Admin tiene acceso a reportes financieros (mismo que contador)
- Chatbot IA con RAG en PHP puro (sin Node.js)
- Panel contador con gráficas (`views/contador/dashboard.php`): gráfica de barras de recaudo mensual (cobrado vs mora, 12 meses) y gráfica de cartera por torre (cobrado / pendiente / mora). Usa Chart.js 4 vía CDN. Datos desde `getReporteMensual()` y `getReportePorTorre()`.
- Cambio de contraseña con código de verificación por email (sin requerir contraseña actual): flujo de 2 pasos, código 6 dígitos en sesión con expiración 15 min, plantilla `views/emails/codigo_verificacion.php`

- 2FA para el rol administrador (e ingeniero): al iniciar sesión, si el rol es `administrador` o `ingeniero`, se envía código 6 dígitos al correo (válido 10 min, máx. 5 intentos). Flujo: `AuthController::iniciar2fa()` → `views/auth/verificar_2fa.php` → `AuthController::verificar2fa()`. Plantilla: `views/emails/codigo_2fa.php`. Se puede reenviar o cancelar (vuelve a login).
- Rol interno `ingeniero` (v12): invisible en toda la UI, todos los poderes de administrador (heredados centralizadamente en `Auth::requerir()`), solo creable con un `UPDATE`/`INSERT` directo en la BD, recibe 2FA igual que administrador, y es el único que puede editar `parametros.cargo_gestion_sistema` (el cargo de $1.000 por factura, antes hardcodeado). Ver «Rol Interno: Ingeniero».

- **Importación de usuarios con placas (02/10/2026)**: columnas `carro` y `moto` (placa sola o numeradas
  `1.ABC123 2.DEF456`); el tipo de vehículo se deduce. Ver «Importación masiva con placas»
- **Vehículo bloqueado para todos los titulares (02/10/2026)**: también el primer registro necesita el permiso
  del admin. Ver «Permiso de cambio de vehículo»
- **Limpieza (02/10/2026)**: se borraron `database/migrations/`, `database/agregar_columnas.sql` (SQL históricos
  que ningún código usaba; siguen en el historial de git), la copia duplicada `database/database/` y dos
  carpetas `habbit/` vacías (en el proyecto y en la copia de despliegue)
- **Reducción de código duplicado (02/10/2026)**, a partir de un análisis de SonarQube: migraciones con
  `habbit_migracion()`, código común de las vistas de solicitudes en `solicitudes.js`/`.css` y partials,
  menú del sidebar en forma corta, helpers para noticias y para proteger carpetas. jscpd: 6,98 % → 4,26 %
- **Factura al pagar (03/10/2026, v28)**: «Pagar» abre la factura en formato documento (con botón PSE visual) y las
  pagadas tienen «Ver factura» con el sello «Pagado»; al pie, la pieza `servicios_habbit.png`. El admin carga NIT,
  dirección, teléfono, email e información legal en «Identidad del conjunto». `registrarPago()` ya no deja pagar
  facturas ajenas. Ver «Factura al pagar»
- **Cron diario listo para producción (03/10/2026)**: acceso web solo con `CRON_TOKEN`, candado contra ejecuciones
  simultáneas, registro de la última ejecución con aviso en el panel del admin, y zona horaria `America/Bogota`
  fijada en PHP y MySQL. Ver «Cron diario»
- **Cron diario programado en cPanel (03/10/2026)**: lo dejó programado Michael. Si el aviso ámbar del panel del
  admin («Las tareas automáticas diarias no se están ejecutando») vuelve a aparecer en producción, el cron dejó de
  correr: revisar cPanel → Cron Jobs y `habbit_cron.log`
- **Funciones a medias cerradas (03/10/2026, v29)**: las encuestas programadas ya se publican solas en su fecha y
  se avisan por correo; el cobro masivo y el aviso manual de mora le responden al admin de inmediato y envían los
  correos después, con reintento por el cron de los que no salgan. Ver «Envíos después de responder»
- **Pulido (03/10/2026)**: columna «Acción» del estado de cuenta siempre visible; meses en español en toda la app
  (`habbit_fecha_es()`); «a las» reparado en reservas y en su correo; y menos código duplicado: las tres pantallas
  de acceso comparten `_cabecera.php` + `auth.css`, las dos gráficas del contador una sola función, y salieron a
  partials las tarjetas de cartera, la tabla «por concepto» y el bloque de residentes del hogar (`common.js`).
  Comprobado con capturas antes/después idénticas
- **Datos limpios y borrado de torres y apartamentos (03/10/2026, v30)**: se borraron los 100 apartamentos huérfanos
  de la BD local; la v30 repara sola, en cualquier instalación, las solicitudes que la v13 dejó con el estado vacío
  (en local ya no había: los tickets #9 y #16 ya no existen); y el admin puede eliminar torres y apartamentos
  vacíos desde la app. Ver «Eliminar torres y apartamentos». Los nombres tipo «Garc’a» **no son un fallo**: venían
  así en el Excel importado
- **Eliminar zonas de parqueo (03/10/2026)**: el admin elimina una zona con sus puestos desde «Editar zona», solo si
  ningún puesto está asignado. Ver «Eliminar una zona»
- **Últimos detalles (03/10/2026)**: «Deuda promedio en mora» ya solo cuenta la deuda vencida; y los buscadores
  de apartamentos y parqueaderos, más la tabla de facturas recientes de los dos paneles de detalle, salen de
  funciones compartidas en `common.js`
- **Sorteos condicionados (03/10/2026)**: un sorteo por tipo se bloquea si no hay zonas de ese tipo creadas (o si
  alcanzan los puestos), y el sorteo total solo se habilita si los de carros y motos están habilitados los dos.
  Ver «Sorteo total»
- **Limpieza de SonarQube (03/10/2026)**: `Number.parseFloat`/`parseInt`/`isNaN`, sin `autofocus`, y los nueve
  elementos que se pulsaban sin ser nativos (tarjetas de apartamento, mapa del inicio, tarjeta de zona, zona de
  evidencia del celador, selector de mes, fila de solicitudes y fondos de ventanas) pasaron a `<button>` o a
  listeners de JS. Ver «Reglas de SonarQube»
- **Solicitudes (05/10/2026)**: antecedentes de quien radicó (llamados de atención y solicitudes en total) en el
  detalle y en la columna «Residente / Apto» del listado, y botón «Descargar caso» con el expediente imprimible.
  En Cartera y Financiero, columna «Creada» con la fecha de creación de cada factura
- **Borrado automático (05/10/2026)**: el cron elimina facturas pagadas, solicitudes cerradas, noticias y encuestas
  con más de 2 años, y reservas con más de 1 año desde su día, junto con sus archivos. Ver «Borrado automático de
  información antigua»
- **Duplicados cerrados (05/10/2026)**: los bloques de titular y de parqueadero de los dos paneles de detalle de
  apartamento pasaron a `common.js`. Entre las vistas que SonarQube señalaba ya no queda ningún bloque repetido,
  salvo el arranque estándar de página (cargar `head.php` y `sidebar.php` y abrir `<main>`), que no es un duplicado
  real. La contraseña temporal del usuario ingeniero solo sigue en la BD **local**: en producción Michael ya usa otra
- **Vehículos y ficha del usuario (05/10/2026)**: el detalle de apartamento muestra el total de vehículos del
  titular y todas sus placas, y en Usuarios un clic en la fila abre la ventana «Información del usuario». Ver
  «Vehículos y placas en los paneles del administrador» y «Ficha del usuario»
- **Descartados por Michael (05/10/2026), no volver a proponerlos como pendientes**: la importación de usuarios
  reales (ya la probó y salió bien) y el respaldo automático de la base de datos en cPanel (decidió no anotarlo).
  Tampoco la contraseña del usuario ingeniero (en producción ya usa otra) ni la vista de solicitudes del contador
  (ya la probó con datos). Tampoco «llenar los datos de la factura»: se llenan en Inicio → «Identidad del
  conjunto» → «Datos para la factura», y Michael se encarga. Ni «subir al hosting» ni «volver a correr SonarQube»:
  son rutina de Michael, no pendientes del proyecto. Ni «pasar Brevo a un plan pago» (el tope de 300 correos al
  día del plan gratuito sigue anotado en «Proveedor de correo: Brevo», solo como dato)
- **Tres arreglos de seguridad (05/10/2026, v31)**: recuperación de contraseña en dos pasos con código, freno de
  intentos en el inicio de sesión y en la recuperación, y chatbot solo con sesión. Ver «Seguridad»
- **Tailwind compilado (05/10/2026)**: los estilos salen de `assets/css/tailwind.css` y la app ya no depende de
  `cdn.tailwindcss.com`. Ver «Tailwind compilado»
- **Sesión del 01–02/10/2026**: documentos adjuntos en llamados de atención (v25); fecha de pago en facturas
  (v26); fotos y documentos múltiples en noticias, con límites de subida corregidos (v27); Monitor de morosidad y
  pestaña Cartera y Financiero para el contador (sin configuración financiera); descuento puntual en los correos
  de factura; aviso por correo de encuesta nueva; número de solicitud y «Acciones tomadas» en «Mis Solicitudes»
  del titular; etiquetas del menú del celador; logo del conjunto sin caché vieja; conteo de cartera sin
  apartamentos huérfanos; filtros de solicitudes y pantalla de encuestas usables en celular
- **Rendimiento con un conjunto grande (05/10/2026)**: medido con 1000 apartamentos; Usuarios pasó de 7 MB a
  0,4 MB y el inicio del admin de 3,8 MB a 0,65 MB. Ver «Rendimiento con un conjunto grande»
- **Pasarela de pagos Wompi (07/10/2026, v32)**: pago en línea de facturas y reservas por el Web Checkout de Wompi,
  con confirmación por retorno, por eventos firmados y por consulta propia; apagada hasta poner las llaves. Es la
  única forma de pago del titular: se quitaron el método de pago y la referencia de su factura, y ya no puede darse
  por pagado a mano. La comisión de Wompi la paga el titular como «Costo de Transacción» (v33), y el cargo de $1.000
  pasó a llamarse «Cargo de Gestión de Sistema» en la factura. De paso: los avisos de Cartera y del estado de cuenta
  ya no se repiten en la página siguiente (`habbit_cerrar_sesion_con_avisos()`). Ver «Pasarela de pagos: Wompi»
- **«Posible implicado» editable (06/10/2026)**: en los reportes del celador, el staff que gestiona el caso lo
  corrige, lo quita o lo pone si el celador no señaló ninguno. Ver «El staff lo edita en los reportes del celador»

### Pendientes
- **Requisitos legales (anotado el 03/10/2026; nada de esto existe todavía en el código)**. Antes de operar con
  un conjunto real:
  - **Política de privacidad** (Ley 1581 de 2012): página con el texto, enlazada desde el login y desde dentro de
    la app.
  - **Consentimiento de tratamiento de datos**: pantalla al entrar que el usuario debe aceptar antes de usar la
    plataforma, guardando quién aceptó, cuándo y qué versión del texto; si el texto cambia, se vuelve a pedir.
  - **Términos y condiciones**: página propia, con su aceptación registrada igual.
  - **Banner de cookies**: informativo, porque la app solo usa la cookie de sesión (necesaria para funcionar).
  - Para construirlo faltan dos cosas de Michael: los **datos de la empresa** (razón social, NIT, dirección, correo
    para reclamos) y **decidir quién es el responsable de los datos** (Habbit, cada conjunto, o el conjunto como
    responsable y Habbit como encargado). Claude puede redactar los textos como borrador, pero **un abogado debe
    revisarlos** antes de usarlos.
  - **Contrato de prestación del servicio Habbit ↔ conjunto** (anotado el 05/10/2026, aún sin redactar). Michael
    quiere que: (a) **el conjunto sea el responsable de los datos** y se obligue a conseguir la autorización de cada
    residente, con Habbit como **encargado** (Ley 1581 de 2012), y (b) Habbit se comprometa a **usar los datos solo
    para prestar el servicio** (nunca para fines propios, ni venderlos o compartirlos) y a **guardarlos de forma
    segura**. Ya hay un borrador de esa cláusula de confidencialidad y seguridad (6 puntos) en la conversación de
    ese día. Al redactarlo: nombrar en un anexo a los terceros que reciben datos (hosting webdeluxe, Brevo para
    correos, Google Gemini para el chatbot), y prometer solo las medidas de seguridad que existen (contraseñas
    cifradas, acceso por rol, auditoría, documentos protegidos; **no** hay respaldos automáticos ni cifrado de la
    BD). Faltan de Michael: datos de la empresa (razón social, NIT, dirección, representante legal), condiciones
    comerciales (precio, pago, duración, terminación) y qué pasa con los datos al terminar. Es un borrador para
    que lo revise un abogado.
  - **Borrado automático de facturas a los 2 años vs. conservación contable de 10 años**: confirmar con el
    contador antes del lanzamiento (ver «Borrado automático de información antigua»).
  - Otros puntos legales por revisar con abogado/contador: que la tasa de mora configurada respete el tope de la
    Ley 675 de 2001 (1,5 veces el interés bancario corriente; hoy el admin la edita a mano), si el documento que
    la app llama «factura» debe llamarse «cuenta de cobro» (no es factura electrónica DIAN), y que el «cargo de
    gestión de sistema» y el **«costo de transacción»** (la comisión de Wompi, que desde el 07/10/2026 se le
    traslada al titular) estén informados y autorizados: trasladar al residente el costo del medio de pago es un
    recargo que conviene que apruebe la asamblea o el consejo y que revise el abogado.
- **Generar llaves nuevas de Wompi**: las de producción quedaron en el historial del repositorio (commit
  «versión 83»; ver «Las llaves se subieron una vez a GitHub»). Hay que regenerarlas en el panel de Wompi y poner
  las nuevas **solo** en el `config.php` de la copia de despliegue
- **Terminar de poner en marcha la pasarela Wompi** (ver «Pasarela de pagos: Wompi» → «Poner en marcha»). La copia
  de despliegue ya tiene el código, las migraciones y las llaves (07/10/2026). Falta de Michael: registrar la URL
  de eventos en el panel de Wompi y confirmar la tarifa de su cuenta. Y falta **un pago de principio a fin en el
  Wompi real** (aprobado, rechazado, PSE, cerrar la pestaña y una reserva), desde el hosting: primero con llaves de
  prueba y luego uno real pequeño. **Donde la pasarela esté apagada, el titular no tiene cómo pagar desde la app**
  (tampoco sus reservas): los pagos los registra la administración con el botón «Pagado» de Cartera
- **Sin decidir, de la pasarela**: (a) **a qué cuenta llega el dinero**: hoy hay un solo juego de llaves por
  instalación, así que todo lo recaudado —cuota y «costo de gestión»— entra a la cuenta de Wompi de esas llaves; si
  debe ser la del conjunto, la de Habbit, o repartirse, es decisión de Michael (y del contador). (b) ~~Quién asume
  la comisión de Wompi~~: **decidido el 07/10/2026**, la paga el titular (ver «Costo de transacción»); falta que
  Michael confirme que la tarifa de su cuenta es la general (2,65 % + $700 + IVA). (c) Los pagos aprobados que no se aplican (factura ya pagada o eliminada) hoy solo se ven
  en Auditoría: falta una pantalla que los liste si llegan a ser frecuentes
