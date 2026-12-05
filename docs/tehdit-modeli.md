# Tehdit Modeli

Bu belge FinanceMaster'ın neyi koruduğunu, kime karşı koruduğunu, bugün
hangi önlemlerin yerinde olduğunu (kod ve test karşılıklarıyla) ve hangi
risklerin bilerek açık bırakıldığını anlatır. Yöntem STRIDE'dır:

- **S**poofing: kimlik taklidi
- **T**ampering: verinin kurcalanması
- **R**epudiation: inkâr
- **I**nformation disclosure: bilgi sızması
- **D**enial of service: hizmet engelleme
- **E**levation of privilege: yetki yükseltme

Son gözden geçirme: 2026-12. Mimari kararlar için bkz. [ADR'ler](adr/README.md).

---

## 1. Kapsam ve varlıklar

| Varlık | Neden değerli? |
|--------|----------------|
| Finansal kayıtlar (işlemler, hesaplar, transferler, bütçeler, hedefler) | Kişisel ve gizli; değiştirilirse kullanıcı yanlış karar verir |
| Kimlik bilgileri (parola özeti, oturum çerezi, API token'ı) | Ele geçirilirse hesabın tamamı ele geçer |
| E-posta adresi | Hesabın kurtarma kanalı; kişisel veri |
| Denetim kaydı | Kim neyi değiştirdi sorusunun tek cevabı |
| Sunucu kaynakları (CPU, bellek, veritabanı, e-posta kotası) | Tükenirse hizmet durur ya da kötüye kullanılır |

Kapsam dışı: barındırma altyapısı (işletim sistemi, ağ, veritabanı sunucusu
sertleştirmesi), kullanıcının kendi cihazının güvenliği.

## 2. Aktörler

| Aktör | Yetenek |
|-------|---------|
| **Anonim ziyaretçi** | Herkese açık uç noktalar: giriş, kayıt, e-posta onayı, demo |
| **Kayıtlı kullanıcı (meraklı ya da kötü niyetli)** | Kendi oturumuyla bütün API'yi çağırabilir; başka kullanıcının verisine ulaşmaya çalışabilir |
| **Demo ziyaretçisi** | Geçici hesapla API'yi çağırabilir; demo altyapısını kötüye kullanmaya çalışabilir |
| **Oturumu çalan saldırgan** | Kullanıcının açık oturumunu ya da token'ını ele geçirmiş |
| **Kötü niyetli site** | Kullanıcının tarayıcısında, başka bir sekmede çalışır (CSRF, tıklama kaçırma) |
| **Ele geçirilmiş bağımlılık** | npm/composer paketi içinden kod çalıştırır |

## 3. Güven sınırları

```
 Tarayıcı (Next.js SPA)            Laravel API                    Veritabanı / E-posta
 ┌──────────────────────┐  HTTPS   ┌─────────────────────────┐    ┌───────────────┐
 │ HttpOnly oturum      │ ───────► │ CORS → güvenlik başlığı │──► │ MySQL         │
 │ çerezi + XSRF-TOKEN  │  ①       │ → kimlik → hız sınırı   │ ③  │ (para, oturum,│
 │                      │ ◄─────── │ → yetki (Policy)        │    │  denetim)     │
 └──────────────────────┘          │ → doğrulama → Action    │──► │ SMTP          │
        ▲                          └─────────────────────────┘ ④  └───────────────┘
        │ ② e-postadaki bağlantı              ▲
        └──── kullanıcının e-posta kutusu     │ ⑤ CSV dosyası (güvenilmeyen girdi)
```

1. Tarayıcı ↔ API: bütün girdiler güvenilmez.
2. E-posta bağlantısı: başka cihazda, oturumsuz açılabilir.
3. API ↔ veritabanı: tek uygulama kullanıcısı; yetki uygulamada uygulanır.
4. API → e-posta: dışarıya ileti gönderen tek kanal.
5. Yüklenen ekstre dosyası: içeriği tamamen kullanıcı kontrolünde.

## 4. STRIDE analizi

### 4.1 Kimlik doğrulama ve oturum

| Tehdit | Önlem (yerinde) | Kanıt |
|--------|-----------------|-------|
| **S** Parola deneme (brute force) | `POST /login` `throttle:5,1`, `POST /register` `throttle:10,1`; hatalı girişte "e-posta veya şifre hatalı" (hangisinin yanlış olduğu söylenmez) | `ApiAuthControllerTest` |
| **S** Oturum çerezinin XSS ile çalınması | Çerez `HttpOnly`; ön yüz token saklamaz | ADR 0007 |
| **S** Oturum sabitleme | Girişte oturum kimliği yenilenir | `ApiAuthController::authenticatedResponse` |
| **S** CSRF (başka siteden istek) | Sanctum stateful + `XSRF-TOKEN`; `SameSite=Lax`; CORS yalnızca `CORS_ALLOWED_ORIGINS` | `SecurityHeadersTest::test_cors_allows_only_configured_origins` |
| **S** Çalınan oturumla hesabın kalıcı ele geçirilmesi | E-posta değişikliği parola + yeni adres doğrulaması ister, eski adres bilgilendirilir; onayda bütün oturum ve token'lar silinir | `EmailChangeTest` (16 test) |
| **S** Parola değiştikten sonra eski oturumların sürmesi | API token'ları silinir; tarayıcı oturumları Sanctum `AuthenticateSession` (parola özeti) ile sonraki istekte kapanır | `PasswordAndProfileTest` |
| **I** Parolanın sızması | Bcrypt (12 tur); günlükte `password*`, `token` alanları ve giriş/kayıt/parola gövdeleri `[REDACTED]` | `ApiLoggingMiddleware` |

### 4.2 Yetkilendirme (yatay yetki yükseltme, IDOR)

| Tehdit | Önlem | Kanıt |
|--------|-------|-------|
| **E** Başka kullanıcının kaydını kimlikle okumak/değiştirmek | Her model için Policy (`OwnedResourcePolicy`); sorgular `user_id` ile süzülür; başkasının kaydı için 404/403 | `tests/Feature/Security/AuthorizationTest.php` |
| **E** Başkasının hesabına işlem/transfer/içe aktarma yazmak | `ownActiveAccount` doğrulama kuralı; transferde sahiplik kilit altında yeniden denetlenir | `TransferApiTest`, `ImportTest::test_cannot_import_into_someone_elses_account` |
| **E** Ortak (varsayılan) kategori üzerinden başkasının harcamasını görmek | Bütçe toplamları her zaman `user_id` ile süzülür | `BudgetIntegrityTest`, `BudgetListTest` |
| **E** Toplu atama ile korumalı alan yazmak (`is_demo`, `user_id`, `email_verified_at`) | `$fillable` beyaz listesi; korumalı alanlar yalnızca `forceFill` ile kodda yazılır | `DemoModeTest::test_demo_flag_cannot_be_set_through_registration` |
| **E** Başka kullanıcının e-posta onay bağlantısını kullanmak | Belirteç yalnızca kendi kaydını bulur; özeti saklanır | `EmailChangeTest` |
| **E** Başka kullanıcının idempotency yanıtını tekrar oynatmak | Anahtarlar kullanıcıya özel | `IdempotencyTest::test_keys_are_scoped_per_user` |

### 4.3 Finansal bütünlük

| Tehdit | Önlem | Kanıt |
|--------|-------|-------|
| **T** Yuvarlama hatası, birim karışması | Tamsayı alt birim + `Money`; farklı birim işlemi istisna | ADR 0001, `MoneyTest` |
| **T** Çift tıklama/yeniden denemeyle çift kayıt | `Idempotency-Key` | ADR 0004 |
| **T** Yarıda kalan işlemle tutarsız veri | Para yazan her işlem tek DB işleminde; denetim ve uyarı aynı işlemde | `RecoveryTest::test_failed_transfer_rolls_back_completely` |
| **T** Eşzamanlı transferde kilitlenme/yarış | Kimlik sırasıyla `FOR UPDATE` | ADR 0003 |
| **T** Tekrarlayan işlemin iki kez yazılması | (kural, tarih) tekil dizini + kural kilidi | ADR 0008 |
| **R** "Bu kaydı ben değiştirmedim" | Değiştirilemez denetim kaydı (önce/sonra, istek kimliği, IP) | ADR 0006 |

### 4.4 Güvenilmeyen girdi ve kaynak tüketimi

| Tehdit | Önlem | Kanıt |
|--------|-------|-------|
| **D** Bozuk/kötü niyetli CSV ile CPU/bellek tüketimi | 2 MB, ikili dosya reddi, kayıt başına 4096 bayt, 50 sütun, 2000 satır; doğrusal ayrıştırma | ADR 0009, `ImportTest` |
| **T** Yüklenen dosyayla kod çalıştırma | Ekstre diske yazılmaz; profil fotoğrafı `image|mimes:jpg,jpeg,png|max:2048`, rastgele adla saklanır | `UpdateProfilePhotoRequest` |
| **D** API'ye istek yağdırma | Genel sınır: oturumlu 120/dk (kullanıcı), oturumsuz 30/dk (IP); uç nokta başına ek sınırlar | `AppServiceProvider` |
| **D** Bütçe listesinde N+1 sorgu | Durumlar tek toplam sorgusunda | `BudgetListTest` |
| **D** E-posta gönderimini spam aracına çevirmek | E-posta değişikliği parola ister ve `throttle:10,1`; demo hesaplarına e-posta gitmez, demo adres değiştiremez | `DemoModeTest` |

### 4.5 Tarayıcı tarafı

| Tehdit | Önlem | Kanıt |
|--------|-------|-------|
| **T** Tıklama kaçırma (çerçeve içine alma) | API ve ön yüzde `X-Frame-Options: DENY`; API'de `frame-ancestors 'none'` | `SecurityHeadersTest`, `next.config.ts` |
| **I** İçerik türü tahmini (MIME sniffing) | `X-Content-Type-Options: nosniff` | aynı |
| **I** Finansal yanıtların ara önbellekte kalması | Oturumlu API yanıtları `Cache-Control: no-store, private` | `SecurityHeadersTest::test_authenticated_responses_are_never_cached` |
| **I** Bağlantıdaki belirtecin Referer ile sızması | API `Referrer-Policy: no-referrer`; doğrulama sayfası `no-referrer` + belirteci adres çubuğundan siler | ADR 0011 |
| **I** HTTPS'ten HTTP'ye düşürme | HTTPS isteklerinde HSTS (1 yıl) | `SecurityHeadersTest::test_hsts_is_sent_only_over_https` |
| **T** XSS | React metni kaçışlar; `dangerouslySetInnerHTML` kullanılmaz; API yalnızca JSON döner ve `default-src 'none'` CSP'si taşır | kod incelemesi |

### 4.6 Demo modu

Ayrıntılı tasarım ADR 0012'dedir. Özet:

| Tehdit | Önlem |
|--------|-------|
| **T/I** Ziyaretçilerin birbirinin verisini görmesi/bozması | Ziyaretçi başına ayrı hesap |
| **S** Ortak demo hesabının ele geçirilmesi | Ortak hesap yok; rastgele parola; adres/parola değiştirilemez |
| **D** Toplu demo hesabı açma | IP başına 3/10 dk; en fazla `DEMO_MAX_ACTIVE` etkin hesap; 24 saat sonra silme |
| **E** Demo bayrağını kaldırıp kısıtlardan kurtulmak | `is_demo` toplu atamaya kapalı |

### 4.7 Tedarik zinciri ve süreç

| Tehdit | Önlem |
|--------|-------|
| **E** Bilinen açığı olan bağımlılık | CI'da `composer audit` ve `npm audit --omit=dev --audit-level=high` |
| **T** İnceleme dışı değişiklik | Değişiklikler PR ile; CI'da test, statik analiz (Larastan), biçim, tip, OpenAPI uyumu |

## 5. Bilerek açık bırakılan riskler ve öneriler

Önem sırasıyla:

1. **Parola sıfırlama ve iki adımlı doğrulama yok.**
   - Durum: parolasını unutan kullanıcı hesabına dönemez; ele geçirilmiş
     parolaya karşı ikinci bir katman yoktur.
   - Öneri: zaman sınırlı, özeti saklanan sıfırlama bağlantısı (e-posta
     değişikliğiyle aynı desen) ve TOTP ile 2FA.
2. **Parola kuralı yalnızca en az 8 karakter.**
   - Öneri: `Password::min(10)->uncompromised()` ile sızmış parolaları
     reddetmek. Bunun için HIBP k-anonimlik API'sine dış istek gerekir.
3. **Hesap kilitleme e-posta başına değil, IP başına.**
   - Durum: dağıtık (çok IP'li) parola denemesi tek hesaba yönelebilir.
   - Öneri: e-posta + IP anahtarlı ek sınır ve başarısız giriş uyarısı.
4. **Ön yüzde içerik güvenlik politikası (CSP) yok.**
   - Durum: Next.js satır içi betikler kullandığından CSP için nonce
     altyapısı gerekir.
   - Öneri: nonce tabanlı `script-src` ile CSP.
5. **Günlüklerde kişisel finansal veri.**
   - Durum: API günlüğü istek gövdelerini (işlem açıklamaları, tutarlar)
     30 gün saklar; parola ve belirteçler gizlidir.
   - Öneri: gövdeyi yalnızca hata yanıtlarında ya da alan beyaz listesiyle
     yazmak; günlük dosyalarına erişimi kısıtlamak.
6. **Denetim kaydının değiştirilemezliği yalnızca uygulama katmanında.**
   - Öneri: ayrı, yalnızca-ekleme yetkili veritabanı kullanıcısı ya da
     harici günlük hedefi.
7. **Veri şifreleme ve yedek.**
   - Durum: veriler veritabanında şifresiz durur (disk şifrelemesi
     barındırmaya bırakılmıştır); otomatik yedek ve geri yükleme provası
     tanımlı değildir.
   - Öneri: günlük şifreli yedek + aylık geri yükleme testi.
8. **Hesap silme ve veri dışa aktarma (KVKK/GDPR hakları) yok.**
   - Öneri: `DemoData::purge` deseniyle kullanıcı tarafından tetiklenen
     tam silme ve JSON dışa aktarma.
9. **Demo kapasite denetimi kilitsiz.**
   - Durum: eşzamanlı isteklerde sınır birkaç hesap aşılabilir (ADR 0012).

## 6. Canlıya alma denetim listesi

- [ ] `APP_ENV=production`, `APP_DEBUG=false` (hata ayrıntısı dışarı sızmaz)
- [ ] `APP_URL`, `FRONTEND_URL` HTTPS adresleri
- [ ] `SESSION_SECURE_COOKIE=true`, `SESSION_DOMAIN` ve
      `SANCTUM_STATEFUL_DOMAINS` gerçek alan adları
- [ ] `CORS_ALLOWED_ORIGINS` yalnızca ön yüz adresi (joker yok)
- [ ] Ters vekil sunucunun arkasındaysa `TrustProxies` ayarı (IP tabanlı
      hız sınırları ve denetim kaydındaki IP için)
- [ ] `DEMO_MODE` yalnızca tanıtım sunucusunda `true`
- [ ] Zamanlayıcı (`schedule:run`) ve kuyruk işçisi çalışıyor: bütçe
      uyarıları, tekrarlayan işlemler, demo temizliği, anahtar temizliği
- [ ] Veritabanı kullanıcısının yetkileri yalnızca uygulama şeması
- [ ] Yedekleme ve geri yükleme provası
- [ ] `composer audit` / `npm audit` temiz
