'use strict';

const { adminSecretToken } = require('../config/env');

/**
 * Protege rutas de administración verificando el header X-Admin-Token.
 * El valor debe coincidir con ADMIN_SECRET_TOKEN en .env.
 */
function requireAdminToken(req, res, next) {
  const token = req.headers['x-admin-token'];

  if (!token || token !== adminSecretToken) {
    return res.status(401).json({
      success: false,
      error:   'No autorizado. Token de administrador inválido o ausente.',
    });
  }

  next();
}

module.exports = { requireAdminToken };
