'use strict';

// Cargar config primero (valida variables de entorno al inicio)
const { port, allowedOrigin } = require('./config/env');

const express = require('express');
const cors    = require('cors');

const adminRoutes = require('./routes/adminRoutes');
const chatRoutes  = require('./routes/chatRoutes');

const app = express();

// Ocultar cabecera X-Powered-By para no revelar el framework
app.disable('x-powered-by');

// ── Middlewares globales ──────────────────────────────────────────────────────

app.use(cors({
  origin:      allowedOrigin,
  methods:     ['GET', 'POST'],
  allowedHeaders: ['Content-Type', 'X-Admin-Token'],
}));

app.use(express.json({ limit: '1mb' }));
app.use(express.urlencoded({ extended: false, limit: '1mb' }));

// ── Rutas ─────────────────────────────────────────────────────────────────────

app.use('/api/admin', adminRoutes);
app.use('/api/chat',  chatRoutes);

// Health check – útil para monitoreo en producción
app.get('/api/health', (_req, res) => {
  const { indexExists } = require('./services/manualService');
  res.json({
    status:       'ok',
    service:      'Habbit Chatbot',
    manualLoaded: indexExists(),
    timestamp:    new Date().toISOString(),
  });
});

// ── Manejo de rutas no encontradas ────────────────────────────────────────────

app.use((_req, res) => {
  res.status(404).json({ success: false, error: 'Ruta no encontrada.' });
});

// ── Manejo global de errores ──────────────────────────────────────────────────

app.use((err, _req, res, _next) => {
  console.error('[Server Error]', err);

  // Error de Multer (tamaño o tipo de archivo)
  if (err.name === 'MulterError') {
    const msg = err.code === 'LIMIT_FILE_SIZE'
      ? 'El archivo supera el tamaño máximo permitido (20 MB).'
      : err.message;
    return res.status(400).json({ success: false, error: msg });
  }

  res.status(500).json({
    success: false,
    error:   'Error interno del servidor. Revisa los logs.',
  });
});

// ── Inicio del servidor ───────────────────────────────────────────────────────

app.listen(port, () => {
  console.log(`\n✅  Habbit Chatbot corriendo en http://localhost:${port}`);
  console.log(`    Health:  GET  http://localhost:${port}/api/health`);
  console.log(`    Chat:    POST http://localhost:${port}/api/chat`);
  console.log(`    Upload:  POST http://localhost:${port}/api/admin/upload-manual\n`);
});

module.exports = app;
