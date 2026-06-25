'use strict';

const multer  = require('multer');
const path    = require('path');
const os      = require('os');
const crypto  = require('crypto');

const ALLOWED_MIME = new Set([
  'application/pdf',
  'text/plain',
  'text/html',
]);

const ALLOWED_EXT = new Set(['.pdf', '.txt', '.text']);

const MAX_SIZE_MB = 20;

const storage = multer.diskStorage({
  destination: (_req, _file, cb) => cb(null, os.tmpdir()),
  filename:    (_req, file, cb) => {
    const unique = `${Date.now()}-${crypto.randomBytes(6).toString('hex')}`;
    cb(null, `manual-${unique}${path.extname(file.originalname).toLowerCase()}`);
  },
});

function fileFilter(_req, file, cb) {
  const ext = path.extname(file.originalname).toLowerCase();

  if (!ALLOWED_MIME.has(file.mimetype) && !ALLOWED_EXT.has(ext)) {
    return cb(
      new multer.MulterError('LIMIT_UNEXPECTED_FILE',
        'Solo se aceptan archivos PDF o TXT.')
    );
  }
  cb(null, true);
}

const upload = multer({
  storage,
  fileFilter,
  limits: {
    fileSize:      MAX_SIZE_MB * 1024 * 1024,
    fieldNameSize: 100,
    fieldSize:     1024,
    fields:        10,
    files:         1,
    parts:         11,
    headerPairs:   20,
  },
});

module.exports = { upload };
