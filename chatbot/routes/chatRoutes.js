'use strict';

const express = require('express');
const router  = express.Router();

const { retrieveRelevantChunks } = require('../services/ragService');
const { generateAnswer }         = require('../services/geminiService');

const VALID_ROLES = new Set(['administrador', 'celador', 'convivencia']);

// POST /api/chat
router.post('/', async (req, res) => {
  const { message, role } = req.body;

  // ── Validaciones de entrada ─────────────────────────────────────────────────
  if (!message || typeof message !== 'string' || !message.trim()) {
    return res.status(400).json({
      success: false,
      error:   'El campo "message" es obligatorio y no puede estar vacío.',
    });
  }

  if (message.trim().length > 1000) {
    return res.status(400).json({
      success: false,
      error:   'El mensaje no puede superar los 1000 caracteres.',
    });
  }

  const sanitizedRole = (role || 'administrador').toLowerCase().trim();

  if (!VALID_ROLES.has(sanitizedRole)) {
    return res.status(400).json({
      success: false,
      error:   `Rol inválido. Valores permitidos: ${[...VALID_ROLES].join(', ')}.`,
    });
  }

  // ── RAG: recuperar fragmentos relevantes ───────────────────────────────────
  const { chunks: relevantChunks, warning } = retrieveRelevantChunks(message.trim());

  // ── Generar respuesta con Gemini ───────────────────────────────────────────
  try {
    const answer = await generateAnswer(
      message.trim(),
      sanitizedRole,
      relevantChunks,
      warning
    );

    return res.json({
      success:       true,
      answer,
      role:          sanitizedRole,
      chunksUsed:    relevantChunks.length,
      manualWarning: warning ?? null,
    });
  } catch (err) {
    console.error('[chat]', err.message);

    // Distinguir error de cuota de Gemini vs error genérico
    const isQuotaError = err.message?.includes('429') || err.message?.toLowerCase().includes('quota');

    return res.status(isQuotaError ? 429 : 502).json({
      success: false,
      error: isQuotaError
        ? 'Se alcanzó el límite de solicitudes a la IA. Espera un momento e inténtalo de nuevo.'
        : 'Error al comunicarse con el servicio de IA. Verifica la API Key en la configuración.',
    });
  }
});

module.exports = router;
