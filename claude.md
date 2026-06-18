hola soy michael

# CLAUDE.md – Proyecto Habbit

## Contexto del Proyecto

**Habbit** es una plataforma web para la gestión administrativa y financiera de conjuntos residenciales.

Permite manejar usuarios, pagos, tickets, facturación, noticias, encuestas, reservas de espacios comunes y un asistente IA basado en el Manual de Convivencia.

---

## Roles del Sistema

El sistema tiene **5 roles**:

| Rol | Descripción |
|---|---|
| **Titular** | Antes llamado "Residente". Visualiza y paga obligaciones, crea tickets, reserva espacios, responde encuestas, registra residentes del hogar. |
| **Administrador** | Control total: usuarios, pagos, tickets, noticias, encuestas, reservas, chatbot. |
| **Contador** | Reportes financieros y exportación de datos. |
| **Celador** | Reporta incidencias vía tickets. Acceso al Chatbot IA. |
| **Convivencia** | Gestiona conflictos entre residentes. Acceso al Chatbot IA. |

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
├── /config          → config.php (DB, SMTP, Gemini, Auth, migraciones v3–v7)
├── /controllers     → Lógica de negocio
├── /models          → Consultas PDO (extienden BaseModel)
├── /services
│   ├── EmailService.php    → Envío SMTP con PHPMailer (renderPlantilla + enviar)
│   └── ChatbotService.php  → TF-IDF RAG + llamada REST Gemini + chunking PDF
├── /views
│   ├── /administrador   → dashboard, usuarios, facturas, tickets, encuestas,
│   │                       reservas, noticias, parqueaderos, apartamentos,
│   │                       auditoria, importar_usuarios, chatbot_config.php
│   ├── /titular         → dashboard, estado_cuenta, estado_pdf.php, mis_tickets,
│   │                       reservas, noticias (con toggle notif), mis_residentes
│   ├── /contador        → dashboard, reporte, exportar
│   ├── /celador         → dashboard, crear_ticket, mis_tickets
│   ├── /convivencia     → tickets (solicitudes asignadas)
│   ├── /auth            → login.php
│   ├── /emails          → plantillas HTML de correo:
│   │   ├── _layout.php               → Layout base de todos los correos
│   │   ├── ticket_confirmacion.php   → Confirmación al titular/celador
│   │   ├── ticket_nueva_solicitud.php → Aviso al admin de nuevo ticket
│   │   ├── ticket_respuesta.php      → Respuesta del admin al titular/celador
│   │   ├── pago_confirmacion.php     → Confirmación de pago al titular
│   │   ├── factura_administracion.php → Nueva factura al titular (cualquier concepto)
│   │   └── noticia_circular.php      → Noticia a titulares con notif activa
│   └── /layouts         → head.php, sidebar.php, chatbot_widget.php, _alert.php
├── /assets
│   ├── /css             → dark.css y estilos globales
│   ├── /js              → common.js y scripts por módulo
│   ├── /img             → imágenes generales
│   └── /logos           → logos del proyecto (PNG, SVG)
├── /routes          → auth.php, tickets.php, pagos.php, encuestas.php,
│                       reservas.php, logout.php, usuarios.php,
│                       chatbot.php, chatbot_admin.php
├── /uploads         → evidencias de tickets e imágenes de noticias
├── /vendor          → dependencias Composer (PHPMailer, pdfparser)
├── /database
│   └── kabash_retail.sql  → script de instalación completo (BD: habbit)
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

Las migraciones nuevas se hacen con flags de sesión en `config/config.php`:
```php
if (empty($_SESSION['_migrated_vN'])) {
    // ALTER TABLE ...
    $_SESSION['_migrated_vN'] = true;
}
```

**Migraciones aplicadas**: v3, v4, v5, v6, v7 (corren automáticamente al iniciar sesión)

### Columnas añadidas por migraciones (no están en el SQL original)

| Tabla | Columna | Migración |
|---|---|---|
| `usuarios` | `dia_cobro TINYINT` | v3 |
| `usuarios` | `placa_vehiculo VARCHAR(20)` | v3 |
| `usuarios` | `tipo_vehiculo ENUM(...)` | v6 |
| `usuarios` | `notif_noticias TINYINT(1) DEFAULT 1` | v7 |
| `historial_propiedad` | `tipo_parqueadero ENUM(...)` | v3 |

### Tablas

| Tabla | Descripción |
|---|---|
| `parametros` | Configuración global (cuotas, tasas, días) |
| `torres` | Torres del conjunto |
| `apartamentos` | Unidades residenciales |
| `roles` | titular, administrador, contador, celador, convivencia |
| `usuarios` | Todos los usuarios; incluye `notif_noticias`, `tipo_vehiculo`, `dia_cobro` |
| `historial_propiedad` | Relación titular ↔ apartamento (propietario/arrendatario) |
| `residentes_hogar` | Residentes del hogar registrados por el titular |
| `zonas_parqueadero` | Zonas de parqueo por tipo (carro/moto) |
| `parqueaderos` | Puestos individuales |
| `asignaciones_parqueadero` | Asignación puesto ↔ usuario |
| `conceptos_cobro` | Tipos de cobro (admin, arriendo, multa, cuota, parqueadero) |
| `facturas` | Facturas mensuales; columna `total` es GENERATED ALWAYS |
| `pagos` | Pagos registrados |
| `categorias_ticket` | Categorías predefinidas por rol (titular/celador) |
| `tickets` | Incidencias y reportes; campo `reenviado_convivencia` |
| `comentarios_ticket` | Comentarios internos en tickets |
| `noticias` | Comunicados publicados por el admin |
| `logs_auditoria` | Historial de acciones (BIGINT id); soporta `datos_json` |
| `encuestas` | Encuestas con tipos opcion_multiple, si_no, calificacion |
| `opciones_encuesta` | Opciones de cada encuesta |
| `votos_encuesta` | Votos con UNIQUE KEY (encuesta_id, usuario_id) |
| `espacios_reserva` | Espacios comunes reservables |
| `reservas` | Reservas con fecha, hora_inicio, hora_fin |

### Stored Procedures
- `sp_archivar_antiguos()` — archiva facturas y tickets con más de 4 meses
- `sp_generar_facturas_mes(p_periodo DATE)` — genera facturas de admin para todos los residentes activos

### Vista
- `v_residentes_activos` — titulares con `historial_propiedad.fecha_fin IS NULL`

---

## Seguridad

- `password_hash()` para contraseñas
- PDO con prepared statements en todos los modelos
- Sanitizar y validar todos los inputs
- RBAC via `Auth::requerir('rol')` al inicio de cada vista protegida
- CSRF en todos los formularios POST: `Auth::campoCsrf()` / `Auth::verificarCsrf()`
- `ob_start()` en todos los archivos de rutas para proteger los `header()` redirects
- No almacenar datos de tarjetas (pasarela de pagos pendiente)

---

## Módulo de Pagos

- **Conceptos**: Administración, Arriendo, Multas, Cuotas Extraordinarias, Parqueadero
- **Estados**: Pagado (verde) · Pendiente (amarillo) · Mora/Vencido (rojo)
- **Cargo fijo**: $1.000 de gestión por factura
- **Mora**: tasa mensual configurable en `parametros`
- Pasarela de pagos: pendiente

---

## Sistema de Tickets

- Roles que crean: titular (~24 categorías) y celador (~27 categorías)
- Estados: `abierto` · `en_proceso` · `cerrado`
- Campos clave: `prioridad`, `asignado_a`, `reenviado_convivencia`, `evidencia_url`
- El rol `convivencia` ve los tickets con `reenviado_convivencia = 1`

---

## Módulo de Reservas

- **Admin**: CRUD de espacios comunes (salón, BBQ, cancha, piscina…)
- **Titular**: reserva con fecha + hora_inicio + hora_fin; puede cancelar futuras activas
- **Conflictos**: validados en `ReservaModel::hayConflicto()`
- Aparece en noticias: reservas próximas activas del conjunto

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

### Notificaciones implementadas

| Evento | Destinatario | Plantilla |
|---|---|---|
| Ticket creado | Administrador(es) | `ticket_nueva_solicitud` |
| Ticket respondido por admin/convivencia | Titular o Celador (quien creó) | `ticket_respuesta` |
| Pago registrado | Titular | `pago_confirmacion` |
| Factura creada (`crearCobro`) | Titular | `factura_administracion` |
| Noticia publicada | Titulares con `notif_noticias = 1` | `noticia_circular` |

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
| `eliminar_*`, `desactivar_*` | Rojo |
| Sistema (id_admin NULL) | Índigo con ícono robot |

El campo `datos_json` de `logs_auditoria` se usa en `cobro_masivo` para guardar `{alcance, periodo, total_usuarios}`.

---

## Instrucciones para Claude Code

- Código modular, estructura MVC básica, sin frameworks PHP
- Priorizar seguridad: PDO, CSRF, Auth::requerir(), ob_start() en rutas
- Para selección interactiva en frontend: JS con `classList`, NO `peer-checked:*` de Tailwind
- Para nuevas tablas: agregar migración en `config/config.php` con flag `$_SESSION['_migrated_vN']` (última: v7)
- La base de datos se llama **`habbit`**
- El chatbot es **PHP puro** en `services/ChatbotService.php`. No crear ni modificar el código Node.js en `/chatbot/`.
- El chatbot ya tiene TF-IDF propio en PHP; no agregar dependencias de vectores o embeddings externos
- Para nuevas notificaciones de correo: usar `EmailService::renderPlantilla()` + `$mailer->enviar()` envuelto en `try { } catch (\Throwable) {}`
- La sesión solo guarda: `usuario_id`, `usuario_rol`, `usuario_nombre`. Para el email hay que consultar la BD.
- `include_once` solo se usa la **primera vez** que se incluye un partial. Si el mismo partial se incluye más de una vez en la misma ejecución, usar `include`.

---

## Configuración para Producción (Dongee / cPanel)

Cambiar en `config/config.php`:

```php
// Base de datos (datos del cPanel de Dongee)
define('DB_HOST', 'localhost');
define('DB_NAME', 'tuusuario_habbit');
define('DB_USER', 'tuusuario_dbuser');
define('DB_PASS', 'password_db');

// URL real del dominio
define('BASE_URL', 'https://tudominio.com/');

// Gemini — generar clave nueva en aistudio.google.com
define('GEMINI_API_KEY', 'AIzaSy...nueva_clave');

// Nombre real del conjunto
define('CONJUNTO_NOMBRE', 'Nombre Real del Conjunto');
```

Cambiar también el path de la cookie de sesión (línea ~37):
```php
'path' => '/',  // en lugar de '/Kabash%20Retail_1/'
```

### Checklist de despliegue
1. Editar `config/config.php` con valores de producción
2. Subir todos los archivos por FTP (incluir `vendor/`)
3. phpMyAdmin → crear BD `habbit` → importar `database/kabash_retail.sql`
4. Dar permisos escritura a `uploads/` y `chatbot/data/` (chmod 755)
5. Verificar PHP >= 8.1 en cPanel → MultiPHP
6. Iniciar sesión como admin → Chatbot → Subir el PDF del manual

### Lo que NO subir
- `chatbot/node_modules/` — no se usa
- `chatbot/.env` — las claves van en `config/config.php`

---

## Estado del Proyecto

**Fase**: Listo para producción (funcionalidades core completas)

### Completados
- Autenticación y 5 roles (titular, administrador, contador, celador, convivencia)
- Noticias con toggle de notificaciones por titular
- Tickets (titular y celador, reenvío a convivencia)
- Notificaciones de correo: ticket creado, respondido, pago, factura, noticia
- Pagos y facturación con auditoría de cobro masivo
- Encuestas con votación desde noticias
- Reservas de espacios comunes
- Auditoría de acciones (con detalle de cobros masivos)
- Gestión de residentes del hogar (por titular)
- Exportar estado de cuenta PDF (titular)
- Reportes financieros contador (CSV + PDF imprimible)
- Chatbot IA con RAG en PHP puro (sin Node.js)

### Pendientes
- Pasarela de pagos en línea
- Exportar reportes a Excel real (actualmente CSV)
