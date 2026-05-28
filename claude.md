hola soy michael 

# 🤖 CLAUDE.md – Proyecto Kabash Retail_1

## 📌 Contexto del Proyecto

Este proyecto es una plataforma web llamada **Kabash Retail_1**, diseñada para la gestión administrativa y financiera de conjuntos residenciales.

El sistema permite manejar usuarios, pagos, tickets, facturación y comunicación interna entre diferentes roles.

---

## 🧠 Roles del Sistema

El sistema cuenta con 4 roles principales:

* **Residente**: Visualiza y paga sus obligaciones, crea tickets.
* **Administrador**: Control total del sistema, gestiona usuarios, pagos y tickets.
* **Contador**: Visualiza reportes financieros y exporta datos.
* **Celador**: Reporta incidencias mediante tickets.

---

## ⚙️ Tecnologías del Proyecto

* **Backend**: PHP (sin frameworks, estructura modular)
* **Base de Datos**: MySQL
* **Frontend**: HTML, CSS, JavaScript
* **Servidor Local**: XAMPP
* **Editor**: Visual Studio Code

---

## 🗄️ Estructura del Proyecto

/project-root
│
├── /config          → Configuración (DB, variables)
├── /controllers     → Lógica del sistema
├── /models          → Consultas a base de datos
├── /views           → Interfaces (HTML)
├── /assets          → CSS, JS, imágenes
├── /routes          → Rutas del sistema
├── /uploads         → Archivos (evidencias tickets)
│
└── index.php        → Punto de entrada principal

---

## 🔐 Reglas de Seguridad

* Usar **password_hash()** para contraseñas
* Usar **prepared statements (PDO )** para evitar SQL Injection
* Validar y sanitizar TODOS los inputs
* Implementar control de sesiones seguro
* No almacenar datos sensibles de tarjetas (usar pasarela de pagos)
* Implementar control de acceso por roles (RBAC)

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

## 📊 Panel Administrativo

* Gestión de usuarios (CRUD)
* Visualización de pagos
* Filtros por estado (semáforo)
* Gestión de tickets
* Publicación de noticias

---

## 📄 Facturación

* Generación automática mensual
* Disponible en PDF
* Asociada a cada usuario

---

## 🧪 Buenas Prácticas

* Código limpio y modular
* Separación de responsabilidades (MVC básico)
* Comentarios claros
* Evitar duplicación de código
* Usar nombres de variables descriptivos

---

## 🚀 Instrucciones para Claude Code

* Generar código modular y organizado
* Seguir estructura MVC básica
* Priorizar seguridad y validación de datos
* Evitar librerías innecesarias
* Explicar brevemente cada archivo generado
* No sobrecomplicar soluciones

---

## 📌 Estado del Proyecto

Fase actual:
→ Inicio del desarrollo

Módulo actual:
→ Pendiente (definir en cada etapa)

---
