# FinanceMaster — Next.js istemcisi

İsteğe bağlı, eski web arayüzü. Varsayılan arayüz kök projedeki Blade'dir; yeni sayfalar yalnızca
oraya eklenir ([ADR 0044](../docs/adr/0044-docker-blade-arayuzu.md)).

> **Bu klasörü silmeyin ya da taşımayın:** mobil uygulama ([mobile/](../mobile/)) dil dosyalarını, kuruş
> hesabını ve API tiplerini `src/messages`, `src/utils` ve `src/api/schema.d.ts` içinden alır (`@shared/*`,
> [ADR 0082](../docs/adr/0082-mobil-uygulama.md)). Bu dosyaları değiştirince mobilin denetimlerini de çalıştırın.

## Çalıştırma

Node.js 22 ve çalışan bir Laravel API gerekir ([kurulum](../README.md#5-kurulum-ve-kullanım)). Kök projenin
`.env` dosyasında `FRONTEND_URL=http://localhost:3000` yazın; e-postalardaki bağlantılar bu adrese gider.

```bash
npm ci
cp .env.example .env.local   # NEXT_PUBLIC_API_ORIGIN=http://localhost:8000
npm run dev                  # http://localhost:3000
```

Oturum Sanctum çereziyle açılır. İstemci ile API aynı ana makinede olmalıdır: ikisi de `localhost`, biri
`127.0.0.1` değil.

## Komutlar

| Komut | Ne yapar |
|-------|----------|
| `npm run check` | ESLint, TypeScript, çeviri anahtarları ve testler; CI ile aynı |
| `npm run build` | Üretim derlemesi |
| `npm run api:types` | `docs/openapi.json` değişince `src/api/schema.d.ts` dosyasını yeniden üretir |

## Yapı

| Klasör | İçerik |
|--------|--------|
| `src/app` | Sayfalar (App Router): `(auth)` girişsiz, `(app)` girişli |
| `src/api` | İstekler ve üretilen API tipleri |
| `src/messages` | Türkçe ve İngilizce metinler (next-intl) |
| `src/utils` | Para, tarih ve form yardımcıları |
| `src/security`, `src/proxy.ts` | Nonce'lu CSP ([ADR 0017](../docs/adr/0017-on-yuz-csp.md)) |
| `src/pwa` | Service worker ve SMS paylaşımı |
| `scripts` | Testler, çeviri ve CSP denetimi |

## Docker

Kök klasörde, `compose.next.yaml` ile Blade'in yerine sunulur:

```bash
docker compose -f compose.yaml -f compose.next.yaml up -d --build
```

Ürün ve tasarım ilkeleri: [PRODUCT.md](PRODUCT.md).
