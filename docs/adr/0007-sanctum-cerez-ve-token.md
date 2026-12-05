# 0007 — SPA için çerezli oturum, diğer istemciler için Bearer token

**Durum:** Kabul edildi

## Bağlam

İlk sürümde ön yüz Bearer token'ı `localStorage`'da tutuyordu. Sayfada
çalışan herhangi bir betik (bir XSS açığı ya da ele geçirilmiş bir npm
paketi) token'ı okuyup başka bir yere gönderebilir ve hesabı oturum
süresince kullanabilir.

## Karar

- **Birinci taraf SPA (Next.js):** Sanctum'un "stateful" akışı. İstek
  `SANCTUM_STATEFUL_DOMAINS` içindeki bir kaynaktan gelince oturum açılır.
  Kimlik `HttpOnly` oturum çerezindedir, JavaScript okuyamaz. Yazma
  istekleri `XSRF-TOKEN` ile CSRF korumasından geçer. Yanıtta token dönmez.
- **Diğer istemciler (betik, mobil, testler):** Bearer token üretilir.
- Girişte oturum kimliği yenilenir (oturum sabitleme saldırısına karşı).
- Parola değişince:
  - API token'ları hemen silinir;
  - diğer tarayıcı oturumları bir sonraki isteklerinde kapanır. Sanctum'un
    `AuthenticateSession` katmanı oturumdaki parola özetini karşılaştırır.
- E-posta değişikliği onaylanınca bütün oturumlar silinir; ayrıntı için
  bkz. ADR 0011.
- CORS yalnızca `CORS_ALLOWED_ORIGINS` ile verilen kaynaklara açıktır; çerezli
  isteklerle joker (`*`) kullanılmaz.

## Sonuçlar

- XSS olsa bile oturum kimliği çalınamaz. Saldırgan yine de sayfa açıkken
  kullanıcı adına istek atabilir; XSS'i önlemek ayrıca gereklidir.
- Bedeli: ön yüz ile API aynı üst alan adında (ya da yapılandırılmış
  kaynaklarda) çalışmalıdır; yerel geliştirmede `localhost` kullanılır.
- Çerez ayarları canlıda `SESSION_SECURE_COOKIE=true` ile yalnızca HTTPS
  üzerinden gönderilmelidir.

## Kodda

- `app/Http/Controllers/Api/Auth/ApiAuthController.php`,
  `bootstrap/app.php` (`statefulApi`), `config/cors.php`,
  `config/sanctum.php`
- Ön yüz: `finance-master-frontend/src/api/axios.ts` (`withCredentials`),
  `src/context/AuthContext.tsx`
- Testler: `tests/Feature/Auth/ApiAuthControllerTest.php`,
  `tests/Feature/Api/PasswordAndProfileTest.php`,
  `tests/Feature/Api/SecurityHeadersTest.php::test_cors_allows_only_configured_origins`
