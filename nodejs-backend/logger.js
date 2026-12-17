// LAB14 - Étape 14 : logger JSON structuré (Winston) écrit sur stdout.
// Promtail lit le flux stdout du conteneur Docker et l'envoie vers Loki.
const winston = require('winston');

const logger = winston.createLogger({
  level: process.env.LOG_LEVEL || 'info',
  defaultMeta: { service: 'nodejs-backend' },
  format: winston.format.combine(
    winston.format.timestamp(),
    winston.format.errors({ stack: true }),
    winston.format.json()
  ),
  transports: [new winston.transports.Console()],
});

module.exports = logger;
