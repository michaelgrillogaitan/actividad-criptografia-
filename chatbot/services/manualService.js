'use strict';

const fs   = require('fs');
const path = require('path');

const { dataDir } = require('../config/env');

const INDEX_FILE = path.resolve(dataDir, 'manual_index.json');

// ── Constantes de chunking ────────────────────────────────────────────────────
const CHUNK_SIZE_WORDS   = 380;
const CHUNK_OVERLAP_WORDS = 40;

// ── Extracción de texto ───────────────────────────────────────────────────────

async function extractText(filePath, mimetype) {
  const ext = path.extname(filePath).toLowerCase();

  if (ext === '.pdf' || mimetype === 'application/pdf') {
    const pdfParse = require('pdf-parse');
    const buffer   = fs.readFileSync(filePath);
    const data     = await pdfParse(buffer);
    return data.text;
  }

  // Texto plano
  return fs.readFileSync(filePath, 'utf8');
}

// ── Tokenización básica ───────────────────────────────────────────────────────

function tokenizeWords(text) {
  return text.trim().split(/\s+/).filter(Boolean);
}

// ── Chunking con overlap ──────────────────────────────────────────────────────

function buildChunks(rawText) {
  // 1. Normalizar saltos de línea excesivos
  const normalized = rawText
    .replaceAll('\r\n', '\n')
    .replaceAll(/\n{3,}/g, '\n\n')
    .trim();

  // 2. Dividir en párrafos
  const paragraphs = normalized.split(/\n\n+/).map(p => p.trim()).filter(Boolean);

  // 3. Convertir párrafos en palabras agrupadas por chunk
  const allWords = [];
  paragraphs.forEach(para => {
    allWords.push(...tokenizeWords(para), '__PARA_BREAK__');
  });

  const chunks  = [];
  let   start   = 0;
  let   chunkId = 0;

  while (start < allWords.length) {
    const end   = Math.min(start + CHUNK_SIZE_WORDS, allWords.length);
    const slice = allWords.slice(start, end);

    const text = slice
      .filter(w => w !== '__PARA_BREAK__')
      .join(' ')
      .trim();

    if (text.length > 20) {
      chunks.push({ id: chunkId++, text });
    }

    // Avanzar restando el overlap
    start += CHUNK_SIZE_WORDS - CHUNK_OVERLAP_WORDS;
  }

  return chunks;
}

// ── Persistencia ──────────────────────────────────────────────────────────────

function ensureDataDir() {
  const dir = path.resolve(dataDir);
  if (!fs.existsSync(dir)) fs.mkdirSync(dir, { recursive: true });
}

function saveIndex(chunks, meta = {}) {
  ensureDataDir();
  const index = {
    version:   2,
    updatedAt: new Date().toISOString(),
    totalChunks: chunks.length,
    meta,
    chunks,
  };
  fs.writeFileSync(INDEX_FILE, JSON.stringify(index, null, 2), 'utf8');
  return index;
}

function loadIndex() {
  if (!fs.existsSync(INDEX_FILE)) return null;
  try {
    return JSON.parse(fs.readFileSync(INDEX_FILE, 'utf8'));
  } catch {
    return null;
  }
}

function indexExists() {
  return fs.existsSync(INDEX_FILE) && loadIndex() !== null;
}

// ── API pública ───────────────────────────────────────────────────────────────

async function processAndSaveManual(filePath, mimetype, originalName) {
  const rawText = await extractText(filePath, mimetype);

  if (!rawText || rawText.trim().length < 100) {
    throw new Error('El archivo no contiene texto legible suficiente.');
  }

  const chunks = buildChunks(rawText);

  if (chunks.length === 0) {
    throw new Error('No se pudieron extraer fragmentos del documento.');
  }

  const meta = {
    originalName,
    characterCount: rawText.length,
  };

  return saveIndex(chunks, meta);
}

module.exports = {
  processAndSaveManual,
  loadIndex,
  indexExists,
};
