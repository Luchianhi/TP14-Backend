FROM node:22-slim

WORKDIR /usr/src/app

COPY package*.json ./
RUN npm install --omit=dev

COPY . .

ENV NODE_ENV=production \
    NODE_NO_WARNINGS=1 \
    PORT=3000

EXPOSE 3000
CMD ["node", "server.js"]
