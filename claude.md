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
| **Titular** | Antes llamado "Residente". Visualiza y paga obligaciones, crea solicitudes/tickets, reserva espacios, responde encuestas, registra residentes del hogar. No ve la prioridad ni el destino de sus solicitudes. Es el único rol que puede recibir llamados de atención. |
| **Administrador** | Control total: usuarios, pagos, noticias, encuestas, reservas, chatbot, reportes financieros. De tickets solo ve los que le llegan a él (`destino_rol='administrador'`) más los casos de Convivencia escalados o marcados como excepción. Adjunta comprobantes internos del proceso. |
| **Contador** | Reportes financieros, exportación de datos, y gestión completa de las solicitudes que le llegan (`destino_rol='contador'`): paz y salvo, copia de factura, trámites contables, acuerdos de pago. Puede adjuntarles documentos PDF/Word **dirigidos al propietario** que la radicó. |
| **Celador** | Reporta incidencias vía solicitudes/tickets. Verifica los códigos de confirmación de reservas en portería. Emite y retira llamados de atención. Acceso al Chatbot IA. |
| **Convivencia** | Gestiona conflictos entre residentes vía las solicitudes que le llegan (`destino_rol='convivencia'`). Puede escalar un caso al Administrador. Emite y retira llamados de atención. Adjunta comprobantes internos del proceso. Acceso al Chatbot IA. |
| **Ingeniero** *(oculto)* | Rol interno con todos los poderes de Administrador + control exclusivo de `cargo_gestion_sistema`. Nunca aparece en ninguna UI/dropdown/lista. Ver «Rol Interno: Ingeniero». |

> El rol "residente" fue renombrado a **"titular"** en toda la codebase. Los titulares pueden registrar residentes del hogar bajo su cargo.

---

## Tecnologías

### Stack principal (PHP + MySQL)
- **Backend**: PHP sin frameworks, estructura modular MVC básico
- **Base de datos**: MySQL · nombre BD: **`habbit`**
- **Frontend**: HTML + CSS + JavaScript vanilla
- **CSS Framework**: Tailwind CDN (Play CDN) con config personalizada:
  ```js
  tailwind.config = { theme: { extend: { colors: { primary: '#38b6ff' } } } }
  ```
  El bloque `tailwind.config` va SIEMPRE después del script CDN.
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
│   ├── config.php      → DB, SMTP, Gemini, Auth, migraciones v3–v17
│   ├── auth.php        → clase Auth (requerir, CSRF, sesión)
│   ├── database.php    → clase Database (PDO singleton)
│   └── helpers.php     → habbit_notif_mora() y helpers globales
├── /controllers     → Lógica de negocio
├── /models          → Consultas PDO (extienden BaseModel)
├── /services
│   ├── EmailService.php    → Envío SMTP con PHPMailer (renderPlantilla + enviar)
│   ├── ChatbotService.php  → TF-IDF RAG + llamada REST Gemini + chunking PDF
│   └── XlsxWriter.php      → Generador .xlsx nativo (ZipArchive, OOXML, multi-hoja)
├── /views
│   ├── /administrador   → dashboard, usuarios, facturas, tickets, encuestas,
│   │                       reservas, noticias, parqueaderos, apartamentos,
│   │                       auditoria, importar_usuarios, chatbot_config.php,
│   │                       llamados.php (compartida con celador y convivencia)
│   ├── /titular         → dashboard (muestra torre/apto y llamados de atención),
│   │                       estado_cuenta, estado_pdf.php, mis_tickets (con los
│   │                       documentos que le dirige el contador),
│   │                       reservas, noticias (con toggle notif), mis_residentes
│   ├── /contador        → dashboard, reporte, exportar (accesible también al admin),
│   │                       tickets (solicitudes contables + documentos al propietario)
│   ├── /celador         → dashboard, crear_ticket, mis_tickets (ve los documentos
│   │                       que le dirige el contador), reservas (verificar código)
│   ├── /convivencia     → dashboard, tickets (solicitudes asignadas, con opción de escalar a Admin)
│   ├── /auth            → login.php, recuperar.php, verificar_2fa.php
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
│   │   ├── llamado_atencion.php       → Llamado de atención emitido a un titular
│   │   ├── reserva_pendiente_pago.php → Reserva creada, pendiente de pago
│   │   ├── reserva_confirmacion.php   → Reserva confirmada al pagar (incluye el código)
│   │   ├── reserva_cancelacion.php    → Reserva cancelada
│   │   ├── codigo_2fa.php             → Código de 2FA (administrador / ingeniero)
│   │   ├── codigo_verificacion.php    → Código para cambiar contraseña sin la actual
│   │   └── recuperar_contrasena.php   → Clave temporal de recuperación de contraseña
│   ├── /layouts
│   │   ├── head.php                   → <head> completo, favicon y config de Tailwind
│   │   ├── sidebar.php                → Menú por rol (+ topbar móvil)
│   │   ├── chatbot_widget.php         → Widget flotante del chatbot
│   │   ├── _alert.php                 → Render de $_SESSION['success'] / ['error']
│   │   ├── _ticket_kpis.php           → Fila de 7 KPIs de solicitudes (espera $statsBase)
│   │   └── _documentos_titular.php    → Documentos que el contador dirige al autor (espera $docsTicket)
│   └── perfil.php       → Perfil de usuario (datos, contraseña, vehículo)
├── /assets
│   ├── /css             → dark.css y estilos globales
│   ├── /js              → common.js y scripts por módulo
│   ├── /img             → imágenes generales; incluye "pantalla de carga .mp4" (video de carga al iniciar sesión, usado en login.php)
│   └── /logos           → LOGO.png (icono + wordmark) y FAVICON.png (solo icono); usados en sidebar, login y como favicon (`<link rel="icon">` en head.php y en las vistas de /auth)
├── /routes          → admin.php, auth.php, chatbot.php, chatbot_admin.php,
│                       encuestas.php, facturas.php, import.php, llamados.php,
│                       logout.php, parqueaderos.php, recuperar.php, reservas.php,
│                       tickets.php, titular.php, usuarios.php
│                       (no existe pagos.php: los pagos van por facturas.php)
├── /cron
│   └── diario.php   → mora + recordatorios de pago (cPanel cron / Task Scheduler)
├── /utils
│   └── XlsxReader.php → lectura de .xlsx para la importación masiva de usuarios
├── /uploads         → evidencias de tickets e imágenes de noticias
│   └── /documentos  → documentos de solicitudes; `.htaccess` deniega el acceso directo
├── /vendor          → dependencias Composer (PHPMailer, pdfparser)
├── /database
│   ├── kabash_retail.sql          → instalación completa (trae CREATE DATABASE habbit)
│   ├── kabash_retail - copia.sql  → misma instalación para hosting (sin CREATE DATABASE/USE)
│   ├── agregar_columnas.sql       → parche suelto antiguo (referencia)
│   └── /migrations                → SQL históricos 001–011 + aplicar_pendientes.sql,
│                                     ya aplicados; se conservan como referencia
│
├── /chatbot                     → Código Node.js LEGACY (no se usa en producción)
│   └── /data/manual_index.json  → Índice del manual (leído también por PHP)
│
├── composer.json    → dependencias PHP
└── index.php        → Punto de entrada principal
```

---

## Base de Datos

**Nombre de la BD**: `habbit`
Script: `database/kabash_retail.sql` (importar en phpMyAdmin sobre BD vacía)

> ⚠️ **`database/kabash_retail.sql` trae su propio `CREATE DATABASE IF NOT EXISTS habbit; USE habbit;`** y empieza con `DROP TABLE IF EXISTS` de todas las tablas. Si necesitas probarlo/validarlo, **nunca** lo corras con `mysql -u... < kabash_retail.sql` sin más — eso apunta directo a la BD `habbit` real y la borra por completo (ya pasó una vez en esta sesión). Para probarlo de forma segura, edita una copia temporal cambiando el nombre de la BD, o usa `database/kabash_retail - copia.sql` (la variante "para hosting" que SÍ es segura de importar con `mysql -u... <db_de_prueba> < archivo.sql` porque no trae `CREATE DATABASE`/`USE`).

Las migraciones nuevas se hacen con flags de sesión en `config/config.php`:
```php
if (empty($_SESSION['_migrated_vN'])) {
    // ALTER TABLE ...
    $_SESSION['_migrated_vN'] = true;
}
```

**Migraciones aplicadas**: v3, v4, v5, v6, v7, v8, v9, v10, v11, v12, v13, v14, v15, v16, v17 (corren automáticamente al iniciar sesión)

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

> `database/kabash_retail.sql` ya incluye el esquema final con todas las migraciones v3–v17 aplicadas (categorías y usuario admin semilla incluidos) — un import limpio no necesita que corran las migraciones de sesión, solo las deja como no-op seguro (todas verifican existencia de columna antes de alterar).

> Al agregar una tabla nueva al script de instalación, **también hay que agregarla al bloque `DROP TABLE IF EXISTS` del encabezado** (en los dos archivos `.sql`). Si no, reimportar el script sobre una instalación existente falla con «table already exists» — ya pasó con `llamados_atencion`.

### Tablas

| Tabla | Descripción |
|---|---|
| `parametros` | Configuración global (cuotas, tasas, días, `cargo_gestion_sistema`) |
| `torres` | Torres del conjunto |
| `apartamentos` | Unidades residenciales |
| `roles` | titular, administrador, contador, celador, convivencia, **ingeniero** (interno, oculto — nunca listar en UI) |
| `usuarios` | Todos los usuarios; incluye `notif_noticias`, `tipo_vehiculo`, `dia_cobro` |
| `historial_propiedad` | Relación titular ↔ apartamento (propietario/arrendatario) |
| `residentes_hogar` | Residentes del hogar registrados por el titular |
| `zonas_parqueadero` | Zonas de parqueo por tipo (carro/moto) |
| `parqueaderos` | Puestos individuales |
| `asignaciones_parqueadero` | Asignación puesto ↔ usuario |
| `conceptos_cobro` | Tipos de cobro (admin, arriendo, multa, cuota, parqueadero, **reserva**). `nombre` tiene `UNIQUE KEY uq_concepto_nombre` (lo agregó la migración v5) |
| `facturas` | Facturas mensuales; `total` GENERATED ALWAYS; `notif_mora_enviada` y `notif_recordatorio_enviada` evitan reenvíos |
| `pagos` | Pagos registrados |
| `categorias_ticket` | Categorías predefinidas por rol (titular/celador); cada una define `criticidad` (prioridad automática) y `destino_rol` (a quién llega). `activo=0` marca las 55 categorías antiguas (deprecadas, se conservan solo por FK histórico) |
| `tickets` | Solicitudes/incidencias; `prioridad` y `destino_rol` se copian de la categoría al crear (el creador no los ve ni los elige); `visible_admin_exencion` y `escalado_admin` controlan la visibilidad cruzada con Convivencia (ver «Sistema de Tickets»). Columna vieja `reenviado_convivencia` ya no se usa en código nuevo |
| `comentarios_ticket` | Comentarios internos en tickets |
| `documentos_ticket` | Documentos (PDF/Word) adjuntos por administrador, convivencia y contador; `visibilidad` define a quién van dirigidos (`interno` = staff, `titular` = quien radicó la solicitud); el archivo vive en `uploads/documentos/` (bloqueada por `.htaccess`) y solo se sirve por `routes/tickets.php?action=descargar_documento` |
| `llamados_atencion` | Llamados de atención emitidos a titulares por celador/convivencia/administrador; `activo = 0` marca los retirados (se conserva el historial con `retirado_por`/`retirado_en`) |
| `noticias` | Comunicados publicados por el admin |
| `logs_auditoria` | Historial de acciones (BIGINT id); soporta `datos_json` |
| `encuestas` | Encuestas con tipos opcion_multiple, si_no, calificacion |
| `opciones_encuesta` | Opciones de cada encuesta |
| `votos_encuesta` | Votos con UNIQUE KEY (encuesta_id, usuario_id) |
| `espacios_reserva` | Espacios comunes reservables; `precio_hora` define el cobro. **No se siembra ninguno**: los crea el admin |
| `reservas` | Reservas con fecha, hora_inicio, hora_fin, `precio_total`, `codigo_confirmacion`, `factura_id` y estado `pendiente_pago`/`confirmada`/`cancelada` |

### Stored Procedures
- `sp_archivar_antiguos()` — archiva facturas y tickets con más de 4 meses
- `sp_generar_facturas_mes(p_periodo DATE)` — genera facturas de admin para todos los residentes activos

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
- No almacenar datos de tarjetas (pasarela de pagos pendiente)
- Recuperación de contraseña: genera clave temporal con `random_int()`, la envía por email, no usa tokens en BD

---

## Módulo de Pagos

- **Conceptos**: Administración, Arriendo, Multas, Cuotas Extraordinarias, Parqueadero
- **Estados**: Pagado (verde) · Pendiente (amarillo) · Mora/Vencido (rojo)
- **Cargo fijo**: gestión por factura, configurable en `parametros.cargo_gestion_sistema` (default $1.000) — se lee con `FacturaModel::getParametro('cargo_gestion_sistema')`; **solo el rol interno `ingeniero` puede editarlo** (ver «Rol Interno: Ingeniero»)
- **Mora**: tasa mensual configurable en `parametros`; se recalcula en cada `actualizarMora()`
- Pasarela de pagos: pendiente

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
  no cambió. Los casos escalados desde Convivencia siguen usando los 8 estados de Convivencia aunque
  los gestione el Admin: el conjunto válido se elige por `destino_rol`, no por el rol que edita.
- Los tickets viejos que quedaron en `abierto`/`en_proceso`/`cerrado` siguen mostrándose con su etiqueta
  (el `ENUM` solo se amplió), pero el `<select>` del Admin ya solo ofrece los 3 nuevos; el panel de
  detalle muestra «Estado actual: …» para que se vea el valor real antes de moverlo.

### Archivado automático (v16)
`habbit_estado_ticket_archiva()` marca los estados que además **archivan** la solicitud
(`tickets.status_archivado = 1`): `tramitado` (lo pone el Admin) y `archivado` (lo pone Convivencia).
`TicketModel::cambiarEstado()` escribe la bandera en el mismo `UPDATE`; devolver el ticket a un estado
anterior lo desarchiva. Una solicitud archivada desaparece de todos los listados normales —incluido el
del titular, que filtra `status_archivado = 0`— y solo se consulta con el checkbox «Ver archivadas» de
las vistas de Administrador y Convivencia (`?archivadas=1` → `$filtros['archivados']` en
`TicketModel::getPorDestino()`). Ambos estados son también «finales» para `habbit_estado_ticket_es_final()`,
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
  `views/layouts/_documentos_titular.php` (se incluye dentro de un `foreach`, por eso va con `include`),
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

### Acciones en `routes/tickets.php`
`crear` · `actualizar_estado` · `lista` (admin) · `lista_contador` · `lista_convivencia` · `agregar_categoria_ticket` · `escalar_admin` · `responder` · `subir_documento` · `descargar_documento` · `eliminar_documento`

---

## Módulo de Llamados de Atención (v15)

Llamados de atención formales dirigidos a **titulares**. Tabla `llamados_atencion`, modelo `models/LlamadoAtencionModel.php`, lógica en `controllers/LlamadoController.php` y ruta `routes/llamados.php` (`crear` · `retirar`).

- **Quién los emite y los retira**: `celador`, `convivencia` y `administrador` (más `ingeniero` por herencia). Cualquiera de esos roles puede retirar un llamado, **no solo quien lo emitió** — así lo pidió el dueño del proyecto.
- **A quién**: solo a usuarios con rol `titular` y activos; `LlamadoAtencionModel::esTitular()` lo valida en el servidor, no solo en el `<select>`.
- **Persistencia**: el llamado queda asociado al titular **indefinidamente** hasta que se retire. El retiro es **lógico** (`activo = 0` + `retirado_por` + `retirado_en`): desaparece de la vista del titular pero se conserva el historial para auditoría.
- **Campos**: `motivo` (VARCHAR 150) + `descripcion` (TEXT). No hay niveles de gravedad ni categorías.
- Ambas acciones quedan registradas en `logs_auditoria` (`crear_llamado_atencion` / `retirar_llamado_atencion`, con `datos_json` = usuario y motivo).

### Vistas
- **Staff**: `views/administrador/llamados.php` — vista **compartida** por los tres roles (`Auth::requerir(['administrador','celador','convivencia'])`), enlazada desde el sidebar de los tres. Sigue el mismo patrón que `administrador/apartamentos.php` y `administrador/parqueaderos.php`, que el celador ya reutilizaba. Muestra KPIs, los llamados vigentes con botón «Retirar» y un `<details>` con el historial de retirados.
- **Titular**: alerta roja al inicio de `views/titular/dashboard.php` con todos sus llamados vigentes (motivo, descripción, fecha y quién lo emitió). No puede retirarlos ni marcarlos como vistos.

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
2. El titular paga esa factura por el flujo normal de Estado de Cuenta (`routes/facturas.php?action=pagar`). No hay pantalla de pago aparte.
3. `FacturaController::registrarPago()` llama a `ReservaModel::confirmarPorFactura()` **dentro de la misma transacción del pago**: ahí la reserva pasa a `confirmada`. Si la factura era de una reserva, se envía el correo `reserva_confirmacion` (con el código) en lugar del genérico `pago_confirmacion` y se redirige a Reservas.

> El titular necesita un apartamento vigente (`historial_propiedad.fecha_fin IS NULL`) para poder reservar, porque `facturas.apartamento_id` es obligatorio. Si no lo tiene, la reserva se rechaza con un mensaje claro.

### Código de confirmación (portería)
- Se genera al crear la reserva: 6 caracteres hex en mayúscula (`bin2hex(random_bytes(3))`), con reintento si ya existe (`ReservaModel::existeCodigo()`).
- Visible para el titular en `views/titular/reservas.php` desde el momento de la reserva, y en sus correos.
- El celador (o el admin) lo valida con `action=confirmar_codigo`. Se rechaza si: no existe, la reserva está cancelada, **aún no está pagada**, no es del día de hoy, o el código ya fue verificado antes. Al validarlo se guardan `codigo_verificado_en` y `verificado_por`.
- La vista del celador **no muestra el código** de las reservas del día a propósito: el residente debe presentarlo, no leerse de la pantalla.

---

## Módulo de Encuestas

- **Admin**: crea, agrega opciones, cierra, ve resultados
- **Titular**: vota desde noticias; ve resultados tras votar
- Tipos:
  - `opcion_multiple` → admin define opciones
  - `si_no` → opciones "Sí"/"No" auto-creadas
  - `calificacion` → opciones 1-5 auto-creadas
- Votos idempotentes: `INSERT IGNORE` + `UNIQUE KEY (encuesta_id, usuario_id)`
- Selección via `elegirOpcion()` en JS (NO `peer-checked:` de Tailwind)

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

> `renderPlantilla` usa `include` (no `include_once`) para poder renderizar la misma plantilla varias veces en un mismo request (ej: loop de mora masiva). Las plantillas usan `require_once` para el layout, que tiene guards `if (!function_exists(...))`.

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
| Reserva cancelada | Titular | `reserva_cancelacion` |
| Llamado de atención emitido | Titular | `llamado_atencion` |
| Noticia publicada | Titulares con `notif_noticias = 1` | `noticia_circular` |
| Recuperación de contraseña | Usuario solicitante | `recuperar_contrasena` |
| Inicio de sesión de administrador / ingeniero (2FA) | El propio usuario | `codigo_2fa` |
| Cambio de contraseña sin la actual | El propio usuario | `codigo_verificacion` |

### Cron diario (`cron/diario.php`)

Script standalone que se ejecuta vía cPanel cron o Windows Task Scheduler:
```
# cPanel — Cron Jobs (7am diario):
0 7 * * *   php /home/usuario/public_html/cron/diario.php >> /home/usuario/logs/habbit_cron.log 2>&1
```
Tareas: (1) `actualizarMora()` + `habbit_notif_mora()`, (2) `habbit_recordatorio_pago()` con días leídos de `parametros.dias_recordatorio_pago` (default 5).

Los recordatorios usan `notif_recordatorio_enviada = 1` para no reenviar el mismo día.

### Notificación automática de mora

`config/helpers.php` expone `habbit_notif_mora(FacturaModel $fm): void`.

Se llama **después de cada `actualizarMora()`** en:
- `views/administrador/facturas.php`
- `views/titular/estado_cuenta.php`
- `views/titular/estado_pdf.php`
- `FacturaController::actualizarParametro()`
- `FacturaController::guardarConfigFinanciera()`

Flujo: detecta facturas con `estado = 'mora' AND notif_mora_enviada = 0` → envía email → marca `notif_mora_enviada = 1`. No reenvía en cargas posteriores.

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

> Para producción se recomienda **Brevo** (antes Sendinblue) — 300 correos/día gratis, no cae en spam.

---

## Módulo de Reportes Financieros

Accesible para roles `contador` y `administrador`.

### Vistas
- `views/contador/dashboard.php` — KPIs del período
- `views/contador/reporte.php` — 3 tabs: Por Concepto, Por Torre, Detalle Facturas
- `views/contador/exportar.php` — genera PDF / Excel / CSV según `?format=`

### Formatos de exportación
| Formato | Contenido |
|---|---|
| **Excel** | 3 hojas: "Por Concepto", "Por Torre", "Detalle Facturas" — generado con `XlsxWriter` |
| **CSV** | Tab-aware: exporta el dataset del tab activo (`?tab=concepto\|torre\|detalle`) |
| **PDF** | Imprimible: KPIs + tabla Por Concepto + tabla Por Torre |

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
| `POST` | `routes/chatbot.php` | Abierto (solo lectura) |
| `GET ?action=status` | `routes/chatbot_admin.php` | Sesión admin |
| `POST ?action=upload` | `routes/chatbot_admin.php` | Sesión admin + CSRF |

### Configuración (`config/config.php`)
```php
define('GEMINI_API_KEY', getenv('GEMINI_API_KEY') ?: 'AIzaSy...');
```
Obtener clave gratuita en: https://aistudio.google.com/app/apikey

### System Prompts por rol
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

- Vista: `views/auth/recuperar.php` — formulario con mismo estilo visual que login
- Ruta: `routes/recuperar.php` — valida email → genera clave temporal 10 chars → `password_hash()` → email → redirige a login con mensaje de éxito
- Plantilla: `views/emails/recuperar_contrasena.php`
- Link en login: "¿Olvidaste tu contraseña?" → `recuperar.php`
- La columna en BD es `password_hash` (no `password`)
- No usa tabla de tokens; la clave temporal reemplaza directamente la contraseña en `usuarios`

---

## Instrucciones para Claude Code

- Código modular, estructura MVC básica, sin frameworks PHP
- Priorizar seguridad: PDO, CSRF, Auth::requerir(), ob_start() en rutas
- Para selección interactiva en frontend: JS con `classList`, NO `peer-checked:*` de Tailwind
- Selector de mes de las vistas de solicitudes (admin/contador/convivencia): el `<input type="month">` va encima del botón **solo** para que el calendario nativo quede anclado ahí, por eso lleva `pointer-events-none` — si se le quita, el input se traga el clic y el botón solo responde en el borde (que es donde el navegador pinta su ícono). Abrirlo siempre por `abrirSelectorMes()`: `showPicker()` devuelve `undefined`, así que `showPicker?.() ?? click()` ejecuta **las dos** y el picker se abre y se cierra
- Para nuevas tablas: agregar migración en `config/config.php` con flag `$_SESSION['_migrated_vN']` (última: **v17**)
- Al ampliar un `ENUM` cuyos valores viejos desaparecen: ampliar primero, migrar las filas y recién entonces recortar — si se recorta de una, MySQL deja las filas afectadas con un valor vacío inválido (ya pasó con `conceptos_cobro.tipo`)
- El rol `ingeniero` es interno y oculto (ver «Rol Interno: Ingeniero»): cualquier consulta/vista nueva que liste roles o usuarios debe excluirlo explícitamente, y cualquier endpoint de creación/edición de usuario debe seguir rechazando ese rol_id
- La base de datos se llama **`habbit`**; contraseñas en columna **`password_hash`**
- El chatbot es **PHP puro** en `services/ChatbotService.php`. No crear ni modificar el código Node.js en `/chatbot/`.
- El chatbot ya tiene TF-IDF propio en PHP; no agregar dependencias de vectores o embeddings externos
- Para nuevas notificaciones de correo: usar `EmailService::renderPlantilla()` + `$mailer->enviar()` envuelto en `try { } catch (\Throwable) {}`
- La sesión solo guarda: `usuario_id`, `usuario_rol`, `usuario_nombre`. Para el email hay que consultar la BD.
- `include_once` solo se usa la **primera vez** que se incluye un partial. Si el mismo partial se incluye más de una vez en la misma ejecución, usar `include`.
- `Auth::requerir()` acepta string o array: `Auth::requerir(['contador', 'administrador'])`
- **Nunca guardar un `.php` con BOM de UTF-8.** El BOM se emite como salida antes del `<!DOCTYPE`: el navegador se come solo el primero (el del archivo que entra primero), así que si la vista *y* `head.php` lo traen, el segundo queda como carácter real antes del doctype → el documento cae en **quirks mode** y el parser empuja el `<head>` entero dentro del `<body>`, con lo que el `<link rel="icon">` deja de contar y las medidas del layout cambian. Pasó con 27 archivos (vistas + `head.php` + `sidebar.php` + `index.php`): solo las páginas cuyo archivo no tenía BOM (llamados, chatbot, convivencia/tickets) mostraban el favicon y el menú con el tamaño correcto. Guardar siempre en «UTF-8 sin BOM»
- `helpers.php` se incluye automáticamente desde `config.php`; no re-incluir manualmente
- Al agregar `actualizarMora()` en una nueva vista, también llamar `habbit_notif_mora($fm)` después

---

## Configuración para Producción (webdeluxe.co / cPanel)

### Copia de despliegue: `C:\xampp\htdocs\habbit`

El proyecto de trabajo sigue siendo `C:\xampp\htdocs\Kabash Retail_1` (con git y credenciales locales).
Aparte existe **`C:\xampp\htdocs\habbit`**, una copia lista para subir al hosting: mismos 2021 archivos
pero **sin** `.git/`, `.gitignore`, `.gitattributes` ni `chatbot/node_modules/` (esos 65 MB de Node legacy
no se usan), y con las credenciales de producción ya puestas. Pesa ~20 MB.

> Al tocar código en el proyecto principal, la copia **no** se actualiza sola. Hay que volver a copiarla
> (excluyendo lo de arriba) y reaplicar el bloque de configuración de producción, o copiar solo los
> archivos modificados.

### Diferencias de `config/config.php` en la copia de despliegue

```php
// Base de datos (cPanel de webdeluxe.co)
define('DB_HOST', 'localhost');
define('DB_PORT', '3306');
define('DB_NAME', 'webdeluxe_wp693');
define('DB_USER', 'webdeluxe_wp693');
define('DB_PASS', 'p]xASh)765');

// La app vive en la subcarpeta /public del dominio.
// La barra final es obligatoria: todo se arma como BASE_URL . 'views/...'
define('BASE_URL', 'https://webdeluxe.co/public/');

// SMTP propio del dominio (no Gmail)
define('SMTP_HOST',   getenv('SMTP_HOST')       ?: 'mail.webdeluxe.co');
define('SMTP_PORT',   (int)(getenv('SMTP_PORT') ?: 465));
define('SMTP_SECURE', getenv('SMTP_SECURE')     ?: 'ssl');
define('SMTP_USER',   getenv('SMTP_USER')       ?: 'habbit@webdeluxe.co');
define('SMTP_PASS',   getenv('SMTP_PASS')       ?: 'pruebas_habbit_sorpresa');
define('SMTP_FROM',   getenv('SMTP_FROM')       ?: 'habbit@webdeluxe.co');
```

Y el path de la cookie de sesión (línea ~40), que debe coincidir con la subcarpeta del dominio:
```php
'path' => '/public/',   // en lugar de '/Kabash%20Retail_1/'
```

> El DSN de `config/database.php` sí usa `DB_PORT`, así que definirlo es suficiente (no hay que tocar nada más).

### Checklist de despliegue
1. Subir el contenido de `C:\xampp\htdocs\habbit` por FTP a la carpeta `public/` del dominio (incluir `vendor/`)
2. phpMyAdmin → seleccionar la BD `webdeluxe_wp693` → importar **`database/kabash_retail - copia.sql`**
   (⚠ **no** `kabash_retail.sql`: ese trae `CREATE DATABASE habbit` + `USE habbit` y apuntaría a la BD equivocada)
3. Dar permisos de escritura a `uploads/`, `uploads/documentos/` y `chatbot/data/` (chmod 755)
4. Verificar PHP >= 8.1 en cPanel → MultiPHP
5. Configurar el cron diario (ver «Cron diario»), ajustando el usuario de cPanel en la ruta
6. Iniciar sesión como admin → Chatbot → Subir el PDF del manual

> La BD `webdeluxe_wp693` parece ser la de un WordPress existente. El script de instalación solo hace
> `DROP TABLE` de las 24 tablas propias de Habbit, así que no toca las `wp_*` — pero conviene confirmarlo
> antes de importar.

### Lo que NO subir
- `chatbot/node_modules/` — no se usa (el chatbot corre 100% en PHP)
- `chatbot/.env` — las claves van en `config/config.php`
- `.git/`, `.gitignore`, `.gitattributes`
- Opcional: `CLAUDE.md`, `.claude/` y `setup_hosts.bat` son documentación interna y utilidades de
  desarrollo local. El `.htaccess` enruta esas peticiones a `index.php` (no se sirven como archivo),
  pero eso depende de que `mod_rewrite` esté activo en el hosting.

---

## Estado del Proyecto

**Fase**: Listo para producción (funcionalidades core completas)

### Completados
- Autenticación y 5 roles (titular, administrador, contador, celador, convivencia)
- Recuperación de contraseña por email (clave temporal)
- Noticias con toggle de notificaciones por titular
- Sistema de Solicitudes/Tickets rediseñado (v11): prioridad automática por categoría (el usuario no la elige ni la ve), enrutamiento a Administrador/Contador/Convivencia según categoría, excepción de visibilidad para casos graves de Convivencia (solo lectura para admin), escalamiento Convivencia→Admin con transferencia de control, nueva vista de gestión para Contador
- Ciclo de estados propio del Administrador (v16): En Revisión → En Trámite → Tramitado / Terminado para las solicitudes con `destino_rol='administrador'` (el Contador conserva Abierto/En proceso/Cerrado)
- Archivado automático (v16): pasar un caso a «Tramitado / Terminado» (Admin) o «Archivado» (Convivencia) marca `status_archivado = 1` y saca la solicitud de todos los listados; se recupera con el filtro «Ver archivadas» de Admin y Convivencia
- Documentos de proceso en solicitudes (v16-v17): administrador y convivencia adjuntan comprobantes PDF/Word **internos** (nunca salen del staff), y el contador adjunta documentos **dirigidos al propietario**, que los descarga desde «Mis Solicitudes». Todos se guardan fuera del alcance web directo y solo se sirven, tras revalidar rol y destinatario, por `routes/tickets.php?action=descargar_documento`
- Ciclo de estados propio para casos de Convivencia (v13): 8 estados (En Revisión de Convivencia → ... → Archivado) en vez de Abierto/En proceso/Cerrado, visibles para Convivencia, Administrador (casos escalados) y el titular que reportó; edición sigue la misma regla de propiedad que el escalamiento (Convivencia edita hasta que se escala a Admin, luego solo Admin)
- Aviso de "reporte responsable" antes de crear una solicitud: al titular le aparece un modal con el aviso al entrar a "Nueva solicitud", que debe aceptar ("Acepto los términos") antes de ver el formulario
- Dashboard del rol convivencia con KPIs y tickets asignados
- Logos reales del proyecto (LOGO.png / FAVICON.png) en sidebar, login y favicon; pantalla de carga con video al iniciar sesión
- Notificaciones de correo: ticket creado (al admin y al creador), respondido, pago, factura, multa, mora automática, noticia, recuperar contraseña
- Mora automática: email se envía en el momento que se detecta el vencimiento (una sola vez por factura)
- Recordatorio de pago automático: email N días antes del vencimiento vía cron diario (configurable en `parametros`)
- Notificaciones de reserva: email al titular al confirmar y al cancelar una reserva
- Perfil de usuario completo: cambio de datos personales, contraseña y vehículo
- Cron diario (`cron/diario.php`): procesa mora + recordatorios; configurable vía cPanel o Task Scheduler
- Pagos y facturación con auditoría de cobro masivo
- Encuestas con votación desde noticias
- Llamados de atención a titulares (v15): los emiten celador, convivencia o administrador; quedan en la información del titular indefinidamente hasta que cualquiera de esos roles los retire (retiro lógico, con historial); al titular le llegan por correo y como alerta en su panel de inicio. El formulario tiene filtros por torre, apartamento y nombre, y el listado su propio buscador
- El panel de inicio del titular muestra su **torre y número de apartamento** (`UsuarioModel::getApartamentoTitular()`), o un aviso si aún no tiene unidad asignada
- Copia de despliegue en `C:\xampp\htdocs\habbit` con las credenciales de webdeluxe.co (ver «Configuración para Producción»)
- Reservas de espacios comunes con cobro (v14): sin espacios por defecto, cada espacio tiene valor por hora, la reserva genera una factura y **solo se confirma al registrarse el pago**, con código de confirmación que el celador verifica en portería desde `views/celador/reservas.php`
- Auditoría de acciones (con detalle de cobros masivos y notificaciones mora)
- Gestión de residentes del hogar (por titular)
- Exportar estado de cuenta PDF (titular)
- Reportes financieros: Excel real multi-hoja (.xlsx), CSV tab-aware, PDF imprimible
- Admin tiene acceso a reportes financieros (mismo que contador)
- Chatbot IA con RAG en PHP puro (sin Node.js)
- Panel contador con gráficas (`views/contador/dashboard.php`): gráfica de barras de recaudo mensual (cobrado vs mora, 12 meses) y gráfica de cartera por torre (cobrado / pendiente / mora). Usa Chart.js 4 vía CDN. Datos desde `getReporteMensual()` y `getReportePorTorre()`.
- Cambio de contraseña con código de verificación por email (sin requerir contraseña actual): flujo de 2 pasos, código 6 dígitos en sesión con expiración 15 min, plantilla `views/emails/codigo_verificacion.php`

- 2FA para el rol administrador (e ingeniero): al iniciar sesión, si el rol es `administrador` o `ingeniero`, se envía código 6 dígitos al correo (válido 10 min, máx. 5 intentos). Flujo: `AuthController::iniciar2fa()` → `views/auth/verificar_2fa.php` → `AuthController::verificar2fa()`. Plantilla: `views/emails/codigo_2fa.php`. Se puede reenviar o cancelar (vuelve a login).
- Rol interno `ingeniero` (v12): invisible en toda la UI, todos los poderes de administrador (heredados centralizadamente en `Auth::requerir()`), solo creable con un `UPDATE`/`INSERT` directo en la BD, recibe 2FA igual que administrador, y es el único que puede editar `parametros.cargo_gestion_sistema` (el cargo de $1.000 por factura, antes hardcodeado). Ver «Rol Interno: Ingeniero».

### Pendientes
- Pasarela de pagos en línea
