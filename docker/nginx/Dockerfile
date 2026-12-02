ARG NODE_VERSION=24.18.0
ARG NODE_DIGEST=sha256:cb4e8f7c443347358b7875e717c29e27bf9befc8f5a26cf18af3c3dec80e58c5
ARG NGINX_VERSION=1.30.3-alpine3.23-slim
ARG NGINX_DIGEST=sha256:d5b51cfc7d55fc7a7bcf4d1d577b9c3738331df56d68f0b1d8ac9795b9470a5a

FROM node:${NODE_VERSION}-bookworm-slim@${NODE_DIGEST} AS frontend-assets

WORKDIR /app

COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci

COPY frontend/ ./

ARG VITE_API_BASE_URL=/api/v1
ENV VITE_API_BASE_URL=${VITE_API_BASE_URL}

RUN npm run build

FROM nginx:${NGINX_VERSION}@${NGINX_DIGEST} AS production

RUN apk upgrade --no-cache

COPY docker/nginx/nginx.conf /etc/nginx/nginx.conf
COPY docker/nginx/production.conf /etc/nginx/conf.d/default.conf
COPY docker/nginx/security-headers.conf /etc/nginx/snippets/security-headers.conf
COPY --from=frontend-assets /app/dist/ /usr/share/nginx/html/
COPY backend/public/ /var/www/backend/public/
COPY docs/openapi.json /usr/share/nginx/html/openapi.json

RUN chown -R nginx:nginx /usr/share/nginx/html /var/cache/nginx

EXPOSE 8080

USER nginx

ENTRYPOINT ["nginx"]
CMD ["-g", "daemon off;"]

HEALTHCHECK --interval=10s --timeout=3s --start-period=5s --retries=5 \
    CMD wget --quiet --spider http://127.0.0.1:8080/nginx-health || exit 1
