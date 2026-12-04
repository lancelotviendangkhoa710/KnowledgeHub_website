FROM node:22-bookworm-slim

WORKDIR /app

ENV NEXT_TELEMETRY_DISABLED=1
ENV NEXT_PUBLIC_API_URL=/api
ENV BACKEND_INTERNAL_URL=http://nginx
ENV AI_SERVICE_INTERNAL_URL=http://ai-service:8000
# Site key công khai của Cloudflare Turnstile: điền vào đây trước khi deploy.
ENV NEXT_PUBLIC_TURNSTILE_SITE_KEY="0x4AAAAAAGgA5BqM0M6jpgES"

COPY package.json package-lock.json ./
RUN npm ci

COPY . .
RUN NODE_OPTIONS=--max-old-space-size=1536 npm run build

ENV NODE_ENV=production

RUN chown -R node:node /app
USER node

CMD ["npm", "run", "start", "--", "--hostname", "0.0.0.0"]
