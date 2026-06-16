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

### Módulo Chatbot (Node.js – servicio independiente)
- **Runtime**: Node.js · puerto **3001**
- **Framework**: Express
- **IA**: Google Gemini 2.5 Flash via `@google/genai`
- **RAG**: TF-IDF coseno sin dependencias externas (implementado en ragService.js)
- **Directorio**: `/chatbot/`

> Las variantes `peer-checked:*` de Tailwind NO funcionan con colores personalizados en el CDN. Usar siempre JS con `classList` para selección interactiva.

---

## Estructura de Archivos

```
/project-root
│
├── /config          → config.php (DB, sesiones, Auth, migraciones automáticas)
├── /controllers     → Lógica de negocio
├── /models          → Consultas PDO (extienden BaseModel)
├── /views
│   ├── /administrador   → dashboard, usuarios, facturas, tickets, encuestas,
│   │                       reservas, noticias, parqueaderos, apartamentos,
│   │                       auditoria, importar_usuarios, chatbot_config.php
│   ├── /titular         → dashboard, estado_cuenta, mis_tickets, reservas,
│   │                       noticias, mis_residentes
│   ├── /contador        → dashboard, reporte, exportar
│   ├── /celador         → dashboard, crear_ticket, mis_tickets
│   ├── /convivencia     → tickets (solicitudes asignadas)
│   ├── /auth            → login.php
│   └── /layouts         → head.php, sidebar.php, chatbot_widget.php
├── /assets
│   ├── /css             → dark.css y estilos globales
│   ├── /js              → common.js y scripts por módulo
│   ├── /img             → imágenes generales
│   └── /logos           → logos del proyecto (PNG, SVG)
├── /routes          → auth.php, tickets.php, pagos.php, encuestas.php,
│                       reservas.php, logout.php, etc.
├── /uploads         → evidencias de tickets (imágenes)
├── /database
│   └── kabash_retail.sql  → script de instalación completo (BD: habbit)
│
├── /chatbot                     → Servicio Node.js del Chatbot IA
│   ├── server.js                → Entry point Express
│   ├── package.json
│   ├── .env                     → Variables de entorno (NO subir a git)
│   ├── .env.example             → Plantilla de configuración
│   ├── /config/env.js           → Validación de env vars
│   ├── /middleware
│   │   ├── authMiddleware.js    → Protección rutas admin (X-Admin-Token)
│   │   └── uploadMiddleware.js  → Multer PDF/TXT máx 20 MB
│   ├── /routes
│   │   ├── adminRoutes.js       → POST /api/admin/upload-manual
│   │   │                          GET  /api/admin/manual-status
│   │   └── chatRoutes.js        → POST /api/chat
│   ├── /services
│   │   ├── geminiService.js     → SDK Gemini, system prompts por rol
│   │   ├── manualService.js     → Extracción PDF, chunking, persistencia JSON
│   │   └── ragService.js        → TF-IDF coseno, top-5 chunks relevantes
│   └── /data
│       └── manual_index.json    → Generado al subir el PDF (local por servidor)
│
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

### Tablas

| Tabla | Descripción |
|---|---|
| `parametros` | Configuración global (cuotas, tasas, días) |
| `torres` | Torres del conjunto |
| `apartamentos` | Unidades residenciales |
| `roles` | titular, administrador, contador, celador, convivencia |
| `usuarios` | Todos los usuarios del sistema |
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
| `logs_auditoria` | Historial de acciones (BIGINT id) |
| `encuestas` | Encuestas con tipos opcion_multiple, si_no, calificacion |
| `opciones_encuesta` | Opciones de cada encuesta |
| `votos_encuesta` | Votos con UNIQUE KEY (encuesta_id, usuario_id) |
| `espacios_reserva` | Espacios comunes reservables |
| `reservas` | Reservas con fecha, hora_inicio, hora_fin |

> El módulo Chatbot NO usa tablas MySQL. El índice del manual se guarda en `/chatbot/data/manual_index.json` de forma local por servidor.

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

## Módulo Chatbot IA

Servicio Node.js independiente que corre junto al XAMPP en el puerto 3001.

### Flujo RAG
1. **Admin sube el PDF** → `manualService` extrae texto, crea chunks ~380 palabras con overlap 40, persiste `chatbot/data/manual_index.json`
2. **Usuario pregunta** → `ragService` calcula TF-IDF coseno entre query y chunks, devuelve top-5
3. **Gemini recibe** → chunks como contexto + system prompt del rol, `temperature: 0.2`
4. **Sin contexto relevante** → el prompt fuerza la respuesta "no está estipulado en el reglamento"

### Endpoints
| Método | Ruta | Seguridad |
|---|---|---|
| `POST` | `/api/chat` | Abierto (solo lectura) |
| `POST` | `/api/admin/upload-manual` | Header `X-Admin-Token` |
| `GET` | `/api/admin/manual-status` | Header `X-Admin-Token` |
| `GET` | `/api/health` | Abierto |

### Variables de entorno (`chatbot/.env`)
```
GEMINI_API_KEY=...          # Google AI Studio (gratis)
PORT=3001
ALLOWED_ORIGIN=http://localhost
ADMIN_SECRET_TOKEN=...      # Token secreto para el endpoint de carga
```

### System Prompts por rol
- **administrador**: Formal y técnico. Respuesta completa con artículos y procedimientos.
- **celador**: Directo y práctico. Pasos numerados, orientado a acción inmediata.
- **convivencia**: Diplomático y mediador. Cita el reglamento como autoridad.

### Iniciar el servicio
```bash
cd chatbot
cp .env.example .env   # Completar las variables
npm install
npm start              # Corre en http://localhost:3001
```

### Integración en vistas PHP
Widget flotante — incluir al final de la vista (solo activo para admin, celador, convivencia):
```php
<?php include BASE_URL . 'views/layouts/chatbot_widget.php'; ?>
```
Panel de configuración del administrador: sidebar → **Chatbot** → `views/administrador/chatbot_config.php`

---

## Instrucciones para Claude Code

- Código modular, estructura MVC básica, sin frameworks PHP
- Priorizar seguridad: PDO, CSRF, Auth::requerir(), ob_start() en rutas
- Para selección interactiva en frontend: JS con `classList`, NO `peer-checked:*` de Tailwind
- Para nuevas tablas: agregar migración en `config/config.php` con flag `$_SESSION['_migrated_vN']`
- La base de datos se llama **`habbit`** (actualizado desde `kabash_retail`)
- El chatbot es un servicio Node.js separado en `/chatbot/`. No mezclar con el PHP. No necesita tablas MySQL.
- El módulo chatbot ya tiene TF-IDF propio; no agregar dependencias de vectores o embeddings externos

---

## Estado del Proyecto

**Fase**: Desarrollo en curso

### Completados
- Autenticación y roles (titular, administrador, contador, celador, convivencia)
- Noticias / Comunicados
- Tickets (titular y celador, con reenvío a convivencia)
- Pagos y facturación
- Encuestas con votación desde noticias
- Reservas de espacios comunes
- Auditoría de acciones
- Gestión de residentes del hogar (por titular)
- Chatbot IA con RAG basado en Manual de Convivencia

### Pendientes
- Pasarela de pagos
- Reportes del contador (exportar a PDF/Excel)
