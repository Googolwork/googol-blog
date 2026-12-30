FROM node:24-bookworm-slim
RUN command -v flock
WORKDIR /app
COPY apps/frontend/package.json apps/frontend/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY apps/frontend/ ./
COPY VERSION /etc/googol-version
ENV ASTRO_TELEMETRY_DISABLED=1 NODE_OPTIONS=--max-old-space-size=512
CMD ["node","scripts/publish.mjs","--watch"]
