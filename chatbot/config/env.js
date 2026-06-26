'use strict';

require('dotenv').config();

const REQUIRED = ['GEMINI_API_KEY', 'ADMIN_SECRET_TOKEN'];

function validateEnv() {
  const missing = REQUIRED.filter(k => !process.env[k]);
  if (missing.length) {
    throw new Error(
      `[Config] Variables de entorno faltantes: ${missing.join(', ')}\n` +
      `Copia .env.example a .env y completa los valores.`
    );
  }
}

validateEnv();

module.exports = {
  geminiApiKey:      process.env.GEMINI_API_KEY,
  port:              Number.parseInt(process.env.PORT || '3001', 10),
  allowedOrigin:     process.env.ALLOWED_ORIGIN || 'http://localhost',
  adminSecretToken:  process.env.ADMIN_SECRET_TOKEN,
  dataDir:           process.env.DATA_DIR || './data',
};
