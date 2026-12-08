# syntax=docker/dockerfile:1

# FinanceMaster ön yüzü (Next.js, standalone çıktı). Tarayıcı API'ye aynı
# kökenden ulaşır: istekleri arka uç kapsayıcısındaki Caddy yönlendirir.

# Özetle sabitlenir; Dependabot (docker) günceller.
ARG NODE_IMAGE=node:22-alpine@sha256:4e5e4d771c83a7427bf92fa7706b43a3bb0e0374ff2583319a4af2e46e05e694

FROM ${NODE_IMAGE} AS deps
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

FROM ${NODE_IMAGE} AS build
WORKDIR /app
COPY --from=deps /app/node_modules ./node_modules
COPY . .
# Derleme anında koda gömülür. Boş: API ile aynı köken (önerilen kurulum).
ARG NEXT_PUBLIC_API_ORIGIN=""
# Gizlilik bildirimindeki veri sorumlusu iletişim adresi (boşsa gösterilmez).
ARG NEXT_PUBLIC_PRIVACY_CONTACT=""
ENV NEXT_PUBLIC_API_ORIGIN=${NEXT_PUBLIC_API_ORIGIN} \
    NEXT_PUBLIC_PRIVACY_CONTACT=${NEXT_PUBLIC_PRIVACY_CONTACT} \
    NEXT_OUTPUT=standalone \
    NEXT_TELEMETRY_DISABLED=1
RUN npm run build

FROM ${NODE_IMAGE} AS runtime
WORKDIR /app
ENV NODE_ENV=production \
    NEXT_TELEMETRY_DISABLED=1 \
    HOSTNAME=0.0.0.0 \
    PORT=3000
COPY --from=build --chown=node:node /app/.next/standalone ./
COPY --from=build --chown=node:node /app/.next/static ./.next/static
USER node
EXPOSE 3000
HEALTHCHECK --interval=15s --timeout=5s --start-period=30s --retries=4 \
    CMD wget -q -O /dev/null http://127.0.0.1:3000/login || exit 1
CMD ["node", "server.js"]
