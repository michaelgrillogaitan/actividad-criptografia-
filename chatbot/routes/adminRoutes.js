'use strict';

const express  = require('express');
const fs       = require('fs');
const router   = express.Router();

const { requireAdminToken }                 = require('../middleware/authMiddleware');
const { upload }                            = require('../middleware/uploadMiddleware');
const { processAndSaveManual, indexExists } = require('../services/manualService');

// POST /api/admin/upload-manual
router.post(
  '/upload-manual',
  requireAdminToken,
  upload.single('manual'),
  async (req, res) => {
    if (!req.file) {
      return res.status(400).json({
        success: false,
        error:   'No se recibió ningún archivo. Envía el campo "manual" con el PDF o TXT.',
      });
    }

    const { path: tmpPath, mimetype, originalname } = req.file;

    try {
      const index = await processAndSaveManual(tmpPath, mimetype, originalname);

      return res.status(200).json({
        success: true,
        message: 'Manual procesado y guardado correctamente.',
        summary: {
          originalName: originalname,
          totalChunks:  index.totalChunks,
          updatedAt:    index.updatedAt,
          characters:   index.meta?.characterCount ?? 0,
        },
      });
    } catch (err) {
      console.error('[upload-manual]', err.message);
      return res.status(422).json({
        success: false,
        error:   `Error al procesar el archivo: ${err.message}`,
      });
    } finally {
      // Eliminar el archivo temporal independientemente del resultado
      fs.unlink(tmpPath, () => {});
    }
  }
);

// GET /api/admin/manual-status – estado del manual cargado
router.get('/manual-status', requireAdminToken, (_req, res) => {
  const { loadIndex } = require('../services/manualService');
  const index = loadIndex();

  if (!index) {
    return res.json({ loaded: false });
  }

  return res.json({
    loaded:       true,
    totalChunks:  index.totalChunks,
    updatedAt:    index.updatedAt,
    originalName: index.meta?.originalName ?? 'desconocido',
  });
});

module.exports = router;
