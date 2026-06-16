'use strict';

const { loadIndex } = require('./manualService');

// ── Parámetros de recuperación ────────────────────────────────────────────────
const TOP_K              = 5;
const MIN_SCORE          = 0.03;

// Stopwords en español (reducen ruido en el TF-IDF)
const STOPWORDS = new Set([
  'de','la','el','en','y','a','que','los','se','del','las','un',
  'una','por','con','no','su','para','es','al','lo','como','más',
  'pero','sus','le','ya','o','fue','este','ha','si','sobre','este',
  'entre','cuando','muy','sin','ser','también','me','hasta','hay',
  'donde','quien','desde','nos','durante','uno','ni','contra','ese',
  'esta','eso','ante','ellos','e','esto','mí','antes','algunos',
  'qué','unos','yo','otro','otras','otra','él','tanto','esa','estos',
  'mucho','quienes','nada','muchos','cual','poco','ella','estar',
  'estas','algunas','algo','nosotros','mi','mis','tú','te','ti',
  'tu','tus','vosotros','vosotras','os','mío','mía','míos','mías',
  'tuyo','tuya','tuyos','tuyas','suyo','suya','suyos','suyas',
  'nuestro','nuestra','nuestros','nuestras',
]);

// ── Tokenización ──────────────────────────────────────────────────────────────

function tokenize(text) {
  return text
    .toLowerCase()
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')  // quitar tildes para comparación
    .replace(/[^a-z0-9\s]/g, ' ')
    .split(/\s+/)
    .filter(t => t.length > 2 && !STOPWORDS.has(t));
}

// ── TF (Term Frequency) ───────────────────────────────────────────────────────

function computeTF(tokens) {
  const tf    = {};
  const total = tokens.length || 1;
  tokens.forEach(t => { tf[t] = (tf[t] || 0) + 1; });
  Object.keys(tf).forEach(t => { tf[t] /= total; });
  return tf;
}

// ── IDF (Inverse Document Frequency) – calculado sobre todos los chunks ───────

function computeIDF(chunks) {
  const df  = {};
  const N   = chunks.length;

  chunks.forEach(chunk => {
    const uniqueTerms = new Set(tokenize(chunk.text));
    uniqueTerms.forEach(t => { df[t] = (df[t] || 0) + 1; });
  });

  const idf = {};
  Object.keys(df).forEach(t => {
    idf[t] = Math.log((N + 1) / (df[t] + 1)) + 1;  // suavizado
  });
  return idf;
}

// ── Similitud coseno entre dos vectores TF-IDF ────────────────────────────────

function cosineSimilarity(vecA, vecB) {
  const keys  = new Set([...Object.keys(vecA), ...Object.keys(vecB)]);
  let dot = 0, normA = 0, normB = 0;

  keys.forEach(k => {
    const a = vecA[k] || 0;
    const b = vecB[k] || 0;
    dot   += a * b;
    normA += a * a;
    normB += b * b;
  });

  return normA > 0 && normB > 0
    ? dot / (Math.sqrt(normA) * Math.sqrt(normB))
    : 0;
}

// ── Vectorizar un texto dado el IDF global ────────────────────────────────────

function vectorize(text, idf) {
  const tokens = tokenize(text);
  const tf     = computeTF(tokens);
  const vec    = {};

  Object.keys(tf).forEach(t => {
    vec[t] = tf[t] * (idf[t] || Math.log(2));  // fallback IDF para términos nuevos
  });

  return vec;
}

// ── Búsqueda de fragmentos relevantes ────────────────────────────────────────

function retrieveRelevantChunks(query, topK = TOP_K) {
  const index = loadIndex();

  if (!index || !index.chunks || index.chunks.length === 0) {
    return { chunks: [], warning: 'El manual aún no ha sido cargado en este servidor.' };
  }

  const { chunks } = index;
  const idf        = computeIDF(chunks);
  const queryVec   = vectorize(query, idf);

  const scored = chunks.map(chunk => ({
    chunk,
    score: cosineSimilarity(queryVec, vectorize(chunk.text, idf)),
  }));

  const relevant = scored
    .filter(({ score }) => score >= MIN_SCORE)
    .sort((a, b) => b.score - a.score)
    .slice(0, topK)
    .map(({ chunk, score }) => ({ ...chunk, score: +score.toFixed(4) }));

  return { chunks: relevant, warning: null };
}

module.exports = { retrieveRelevantChunks };
