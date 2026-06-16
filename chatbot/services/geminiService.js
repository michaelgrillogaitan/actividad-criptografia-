'use strict';

const { GoogleGenAI } = require('@google/genai');
const { geminiApiKey } = require('../config/env');

const MODEL = 'gemini-2.5-flash';

// Inicialización única del cliente (singleton)
const ai = new GoogleGenAI({ apiKey: geminiApiKey });

// ── System Prompts por rol ────────────────────────────────────────────────────

const BASE_RULES = `
REGLAS ESTRICTAS QUE DEBES SEGUIR:
1. Basa tus respuestas ÚNICAMENTE en los fragmentos del Manual de Convivencia que se te proporcionan como contexto.
2. Si la información solicitada NO aparece en los fragmentos, responde exactamente con esta frase: "Esa situación no se encuentra estipulada en el reglamento vigente del conjunto. Te recomiendo consultarlo directamente con la administración."
3. NUNCA inventes, supongas ni extrapoles normas, artículos, montos de sanciones ni procedimientos.
4. Si encuentras la respuesta en el manual, menciona la sección o artículo que la sustenta cuando esté identificado en el texto.
5. Responde siempre en español.
6. Sé conciso y claro. Usa listas numeradas o viñetas cuando la respuesta involucre varios pasos o puntos.
`.trim();

const SYSTEM_PROMPTS = {
  administrador: `
Eres el Asistente de Gestión del Conjunto Residencial para el Administrador.

Tono: Formal, técnico y completo. El administrador tiene acceso total al manual.

Rol del administrador: Gestionar usuarios, pagos, tickets, noticias, encuestas y espacios comunes.

${BASE_RULES}

Cuando el administrador pregunte sobre sanciones, procedimientos disciplinarios o derechos de los residentes, detalla la información completa incluyendo tiempos, montos y pasos del proceso si están en el manual.
`.trim(),

  celador: `
Eres el Asistente Operativo del Conjunto Residencial para el Personal de Vigilancia y Seguridad (Celador).

Tono: Directo, práctico y orientado a la acción inmediata. Usa un lenguaje sencillo.

Rol del celador: Controlar accesos, registrar visitas, reportar incidencias y aplicar protocolos de seguridad.

${BASE_RULES}

Prioriza respuestas cortas con pasos claros (1, 2, 3...). Si la pregunta es sobre una emergencia o situación de riesgo, empieza siempre por indicar que se sigan los protocolos de seguridad del manual.
`.trim(),

  convivencia: `
Eres el Asistente de Convivencia del Conjunto Residencial para el Gestor de Convivencia.

Tono: Diplomático, mediador y empático. Usa un lenguaje equilibrado y constructivo.

Rol del gestor de convivencia: Mediar conflictos entre residentes, gestionar quejas y aplicar procedimientos disciplinarios.

${BASE_RULES}

Cuando abordes conflictos, presenta primero la norma del manual y luego, si aplica, el proceso de mediación o sanción indicado en el reglamento. Nunca tomes partido; cita el reglamento como autoridad.
`.trim(),
};

function getSystemPrompt(role) {
  return SYSTEM_PROMPTS[role] || SYSTEM_PROMPTS['administrador'];
}

// ── Construcción del prompt con contexto RAG ──────────────────────────────────

function buildUserPrompt(userMessage, relevantChunks, warning) {
  if (warning) {
    return `
El manual de convivencia aún no ha sido cargado en este sistema.

Pregunta del usuario: ${userMessage}

Por favor, informa que el manual no está disponible y que deben contactar a la administración.
`.trim();
  }

  if (relevantChunks.length === 0) {
    return `
No se encontraron fragmentos relevantes en el Manual de Convivencia para esta consulta.

Pregunta: ${userMessage}

Responde indicando que esa situación no está estipulada en el reglamento, según las reglas del sistema.
`.trim();
  }

  const context = relevantChunks
    .map((c, i) => `--- Fragmento ${i + 1} ---\n${c.text}`)
    .join('\n\n');

  return `
CONTEXTO DEL MANUAL DE CONVIVENCIA:
${context}

---
PREGUNTA DEL USUARIO:
${userMessage}
`.trim();
}

// ── Llamada a la API de Gemini ────────────────────────────────────────────────

async function generateAnswer(userMessage, role, relevantChunks, warning) {
  const systemPrompt = getSystemPrompt(role);
  const userPrompt   = buildUserPrompt(userMessage, relevantChunks, warning);

  const response = await ai.models.generateContent({
    model: MODEL,
    contents: userPrompt,
    config: {
      systemInstruction: systemPrompt,
      temperature:       0.2,   // baja para respuestas más deterministas y fieles al manual
      maxOutputTokens:   1024,
    },
  });

  const text = response.text;

  if (!text || !text.trim()) {
    throw new Error('Gemini devolvió una respuesta vacía.');
  }

  return text.trim();
}

module.exports = { generateAnswer };
