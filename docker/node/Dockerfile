ARG NODE_VERSION=24.18.0
ARG NODE_DIGEST=sha256:cb4e8f7c443347358b7875e717c29e27bf9befc8f5a26cf18af3c3dec80e58c5
FROM node:${NODE_VERSION}-bookworm-slim@${NODE_DIGEST} AS node-base

ENV NPM_CONFIG_AUDIT=false \
    NPM_CONFIG_FUND=false \
    NPM_CONFIG_UPDATE_NOTIFIER=false

WORKDIR /app

RUN mkdir -p /app/node_modules \
    && chown -R node:node /app

FROM node-base AS development

COPY --chmod=755 docker/node/entrypoint.sh /usr/local/bin/delo-hub-node-entrypoint

USER node

ENTRYPOINT ["delo-hub-node-entrypoint"]
CMD ["npm", "run", "dev", "--", "--host", "0.0.0.0", "--port", "5173"]

FROM node-base AS build

COPY --chown=node:node frontend/package.json frontend/package-lock.json ./

USER node

RUN npm ci

COPY --chown=node:node frontend/ ./

RUN npm run build
