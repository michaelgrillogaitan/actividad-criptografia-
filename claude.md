hola soy michael 

# 🤖 CLAUDE.md – Proyecto Kabash Retail_1

## 📌 Contexto del Proyecto

Este proyecto es una plataforma web llamada **Kabash Retail_1**, diseñada para la gestión administrativa y financiera de conjuntos residenciales.

El sistema permite manejar usuarios, pagos, tickets, facturación y comunicación interna entre diferentes roles.

---

## 🧠 Roles del Sistema

El sistema cuenta con 4 roles principales:

* **Titular**: (antes llamado "Residente") Visualiza y paga sus obligaciones, crea tickets, reserva espacios comunes, responde encuestas. Puede registrar residentes del hogar.
* **Administrador**: Control total del sistema, gestiona usuarios, pagos, tickets, encuestas y espacios de reserva.
* **Contador**: Visualiza reportes financieros y exporta datos.
* **Celador**: Reporta incidencias mediante tickets.

> ⚠️ El rol "residente" fue renombrado a **"titular"** en toda la codebase. Los titulares pueden además registrar residentes del hogar bajo su cargo.

---

## ⚙️ Tecnologías del Proyecto

* **Backend**: PHP (sin frameworks, estructura modular)
* **Base de Datos**: MySQL
* **Frontend**: HTML, CSS, JavaScript
* **CSS Framework**: Tailwind CDN (Play CDN) — config personalizada con `primary: '#38b6ff'` definida vía `tailwind.config = {...}` DESPUÉS del script CDN
* **Servidor Local**: XAMPP
* **Editor**: Visual Studio Code

> ⚠️ Las variantes `peer-checked:*` de Tailwind **NO funcionan** con colores personalizados en el CDN (el CDN procesa el DOM antes de que se cargue `tailwind.config`). Usar JS con `classList` para selección de opciones interactivas.

---

## 🗄️ Estructura del Proyecto

```
/project-root
│
├── /config          → Configuración (DB, variables, auth, migraciones)
├── /controllers     → Lógica del sistema
├── /models          → Consultas a base de datos (extienden BaseModel)
├── /views           → Interfaces (HTML + PHP)
│   ├── /administrador
│   ├── /titular
│   ├── /contador
│   ├── /celador
│   └── /layouts     → head.php, sidebar.php
├── /assets          → CSS, JS, imágenes
├── /routes          → Rutas del sistema (archivos PHP por módulo)
├── /uploads         → Archivos (evidencias tickets)
│
└── index.php        → Punto de entrada principal
```

---

## 🗄️ Base de Datos – Tablas Clave

Las migraciones se realizan automáticamente usando flags de sesión (`$_SESSION['_migrated_vN']`) en `config/config.php`.

| Tabla | Descripción |
|---|---|
| `usuarios` | Todos los usuarios del sistema |
| `apartamentos` | Unidades residenciales |
| `historial_propiedad` | Relación titular ↔ apartamento |
| `noticias` | Comunicados publicados |
| `tickets` | Incidencias y reportes |
| `facturas` | Facturas mensuales |
| `pagos` | Pagos registrados |
| `encuestas` | Encuestas creadas por admin |
| `opciones_encuesta` | Opciones de cada encuesta |
| `votos_encuesta` | Votos de los titulares (UNIQUE por encuesta+usuario) |
| `espacios_reserva` | Espacios comunes reservables |
| `reservas` | Reservas de espacios por titulares |

---

## 🔐 Reglas de Seguridad

* Usar **password_hash()** para contraseñas
* Usar **prepared statements (PDO)** para evitar SQL Injection
* Validar y sanitizar TODOS los inputs
* Implementar control de sesiones seguro
* No almacenar datos sensibles de tarjetas (usar pasarela de pagos)
* Implementar control de acceso por roles (RBAC) via `Auth::requerir()`
* Usar `ob_start()` en rutas para evitar que warnings PHP rompan los `header()` redirects
* CSRF en todos los formularios POST: `Auth::campoCsrf()` / `Auth::verificarCsrf()`

---

## 💳 Módulo de Pagos

* Tipos de pago:
  * Administración
  * Arriendo
  * Multas
  * Cuotas

* Estados:
  * Verde → Pagado
  * Amarillo → Pendiente
  * Rojo → Vencido

* Lógica:
  * Calcular intereses automáticamente
  * Agregar cargo fijo de $1000
  * Integrar pasarela de pagos (pendiente)

---

## 🎫 Sistema de Tickets

* Crear tickets con:
  * Tipo
  * Descripción
  * Evidencia (imagen)

* Estados:
  * Abierto
  * En proceso
  * Cerrado

---

## 📅 Módulo de Reservas ✅ COMPLETADO

* **Admin**: crea/edita/activa/desactiva/elimina espacios comunes (salón, BBQ, canchas, piscina, etc.)
* **Titular**: reserva espacios con fecha, hora_inicio y hora_fin. Ve sus reservas y puede cancelar las futuras activas.
* **Noticias**: las reservas activas próximas aparecen en la página de noticias (solo nombre del espacio, fecha y horario).
* Validación de conflictos de horario en `ReservaModel::hayConflicto()`.
* Tablas: `espacios_reserva`, `reservas`.
* Archivos: `models/ReservaModel.php`, `routes/reservas.php`, `views/administrador/reservas.php`, `views/titular/reservas.php`.

---

## 📊 Módulo de Encuestas ✅ COMPLETADO

* **Admin**: crea encuestas (tipo: opción múltiple, sí/no, calificación), agrega opciones, cierra encuestas. Ve resultados en su panel y en noticias.
* **Titular**: ve encuestas activas en la página de noticias y puede responder desde allí. Una vez respondida, ve los resultados.
* Tipos de encuesta y opciones por defecto:
  * `si_no` → opciones "Sí" / "No" (auto-creadas si no hay)
  * `calificacion` → opciones 1-5 (auto-creadas si no hay)
  * `opcion_multiple` → el admin define las opciones
* Votos idempotentes con `INSERT IGNORE` + `UNIQUE KEY (encuesta_id, usuario_id)`.
* Selección de opción via JS (`elegirOpcion()`) — no usa `peer-checked:*` de Tailwind.
* Archivos: `models/EncuestaModel.php`, `controllers/EncuestaController.php`, `routes/encuestas.php`.

---

## 📰 Noticias (titular y admin)

* Muestra comunicados publicados (acordeón expandible).
* Sección "Encuestas": encuestas activas con formulario de votación (titular) o resultados (admin).
* Sección "Espacios Reservados": reservas próximas activas (solo espacio, fecha y hora).
* Archivos: `views/titular/noticias.php`, `views/administrador/noticias.php`.

---

## 📊 Panel Administrativo

* Gestión de usuarios (CRUD)
* Visualización de pagos
* Filtros por estado (semáforo)
* Gestión de tickets
* Publicación de noticias
* Gestión de encuestas
* Gestión de espacios y reservas

---

## 📄 Facturación

* Generación automática mensual
* Disponible en PDF
* Asociada a cada usuario

---

## 🧪 Buenas Prácticas

* Código limpio y modular
* Separación de responsabilidades (MVC básico)
* Evitar duplicación de código
* Usar nombres de variables descriptivos
* Migraciones automáticas en `config/config.php` con flags de sesión
* `ob_start()` en todos los archivos de rutas para proteger redirects

---

## 🚀 Instrucciones para Claude Code

* Generar código modular y organizado
* Seguir estructura MVC básica
* Priorizar seguridad y validación de datos
* Evitar librerías innecesarias
* No sobrecomplicar soluciones
* Para selección interactiva en frontend: usar JS con `classList`, NO `peer-checked:*` de Tailwind (no funciona con colores custom en CDN)
* Para nuevas tablas: agregar migración en `config/config.php` con nuevo flag `_migrated_vN`

---

## 📌 Estado del Proyecto

Fase actual:
→ Desarrollo en curso

Módulos completados:
- ✅ Autenticación y roles (titular, administrador, contador, celador)
- ✅ Noticias / Comunicados
- ✅ Tickets
- ✅ Pagos y facturación
- ✅ Encuestas (con votación desde noticias)
- ✅ Reservas de espacios comunes

Módulos pendientes:
- ⏳ Pasarela de pagos
- ⏳ Reportes del contador
- ⏳ Gestión de residentes del hogar (por titular)

---
