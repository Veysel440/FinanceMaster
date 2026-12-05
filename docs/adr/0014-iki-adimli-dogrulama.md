# 0014 — İki adımlı doğrulama: TOTP, şifreli anahtar, tek kullanımlık kodlar

**Durum:** Kabul edildi

## Bağlam

Şifre tek başına zayıf bir kapıdır: başka bir sitede sızan şifre burada da
denenebilir, oltalama ile ele geçirilebilir. Finansal veri tutan bir
uygulamada ikinci bir katman beklenir. İstekler:

- yaygın doğrulayıcı uygulamalarla çalışmalı (SMS yok: maliyetli ve SIM
  değiştirme saldırısına açık);
- hem çerezli SPA hem Bearer istemcilerle çalışmalı;
- telefonu kaybeden kullanıcı hesabına dönebilmeli;
- veritabanı sızsa bile ikinci adım aşılamamalı.

## Karar

### Algoritma

- RFC 6238 TOTP: HMAC-SHA1, 30 saniye, 6 hane. Google Authenticator,
  Microsoft Authenticator, 1Password, Aegis ile uyumlu.
- Bağımlılık eklenmedi; `Totp` sınıfı RFC 6238 test vektörleriyle sınanır.
- Saat kaymasına karşı ±1 adım (±30 sn) kabul edilir.
- **Aynı kod ikinci kez kabul edilmez**: son kullanılan zaman adımı
  saklanır, yalnızca daha yenisi geçer. Kontrol kullanıcı satırı
  kilitlenerek yapılır, eşzamanlı iki istekte de geçerlidir.

### Saklama

- Gizli anahtar (160 bit) `APP_KEY` ile **şifrelenerek** saklanır
  (`encrypted` cast). Veritabanı tek başına sızarsa anahtar okunamaz.
- 8 kurtarma kodu (`xxxxx-xxxxx`, ~51 bit) yalnızca **bir kez** gösterilir;
  veritabanında yalnızca SHA-256 özetleri, şifreli JSON olarak durur.
  Büyük/küçük harf, boşluk ve tire fark etmez.
- Bu alanlar toplu atamaya kapalıdır ve hiçbir API yanıtında dönmez;
  profil yalnızca `two_factor_enabled` bilgisini verir.

### Kurulum ve yönetim (profil)

1. `POST /profile/two-factor` (mevcut şifre ile):
   - anahtar ve karekod adresi döner;
   - henüz etkin değildir.
2. `POST /profile/two-factor/confirm` (uygulamadaki kod ile):
   - doğrulama etkinleşir;
   - kurtarma kodları döner.
3. `DELETE /profile/two-factor`:
   - şifre **ve** geçerli bir kod (ya da kurtarma kodu) ister.
4. `POST /profile/two-factor/recovery-codes` (şifre ile):
   - yeni kodlar üretir; eskilerin hepsi geçersiz olur.
5. Açma, kapatma, kod yenileme ve kurtarma kodu kullanımı için:
   - denetim kaydı yazılır;
   - kullanıcıya e-posta gider.
6. Karekod tarayıcıda çizilir (`qrcode` paketi). Anahtar üçüncü bir
   sunucuya gitmez ve yalnızca bileşen belleğinde tutulur.

### Giriş

1. `POST /login` şifreyi doğrular. 2FA açıksa:
   - oturum ve token **açılmaz**;
   - 64 karakterlik bir doğrulama belirteci (`challenge`) döner.
2. Belirteç önbellekte yalnızca SHA-256 özetiyle tutulur (oturumda değil):
   - hem SPA hem Bearer istemcilerle çalışır;
   - 5 dakika geçerlidir, tek kullanımlıktır;
   - **en fazla 5 hatalı deneme**ye izin verir; sonra silinir ve şifre
     yeniden istenir;
   - aynı belirteçle eşzamanlı istekler kilitle sıraya girer.
3. `POST /two-factor-challenge` kod ya da kurtarma kodunu alır. Doğruysa
   oturumu (SPA) ya da token'ı (Bearer) açar.
4. "challenge" alanındaki hata, ön yüze şifre adımına dönmesini söyler.

### Hız sınırları

- `login`: (adres + IP) başına dakikada 5, IP başına dakikada 20.
  Dağıtık saldırı tek hesaba yönelemez; bir saldırgan başkasını kendi
  IP'sinden kilitleyemez.
- `two-factor`: IP başına dakikada 10.
- Profil uçları: kullanıcı başına dakikada 6.

### Günlük

API günlüğü `two-factor` yollarının gövdesini tamamen gizler. `code`,
`recovery_code`, `challenge`, `secret` alanları her yolda gizlenir.

### Demo

Demo hesapları 2FA uçlarını kullanamaz (403 `demo_restricted`).

## Sonuçlar

- Şifresi sızan hesap, telefon olmadan açılamaz. 6 haneli kodu tahmin
  etmek, belirteç başına 5 deneme ve giriş sınırlarıyla pratikte
  imkânsızdır.
- Parola sıfırlama 2FA'yı kapatmaz (ADR 0013).
- **Bedeli ve bilinen sınırlar:**
  - `APP_KEY` değişirse anahtarlar çözülemez. Anahtar döndürürken eski
    anahtar `APP_PREVIOUS_KEYS` içinde tutulmalıdır.
  - Hem telefonunu hem kurtarma kodlarını kaybeden kullanıcı için
    self-servis yol yoktur; yönetici müdahalesi gerekir.
  - TOTP oltalamaya karşı tam koruma değildir (kod gerçek zamanlı
    aktarılabilir). WebAuthn/passkey bunu çözer; ileriki iş.

## Değerlendirilen alternatifler

- **Laravel Fortify:** Aynı akışı verir, ama Blade/oturum varsayımları ve
  rota yapısı bu API'nin `/api/v1` zarfıyla örtüşmüyor. Gereken kısım küçük
  ve test edilebilir.
- **`pragmarx/google2fa`:** Olgun bir paket; ama TOTP ~120 satırlık bir
  sınıf ve RFC vektörleriyle doğrulanabildiği için bağımlılık eklenmedi.
- **SMS/e-posta ile kod:** SIM değiştirme saldırısı, maliyet; e-posta zaten
  sıfırlama kanalı olduğu için ikinci faktör sayılmaz.
- **Belirteci oturumda tutmak:** Bearer istemcilerinde oturum yoktur.

## Kodda

- `app/Services/Auth/Totp.php`, `app/Services/Auth/TwoFactorChallenge.php`,
  `app/Actions/Auth/TwoFactor.php`,
  `app/Http/Controllers/Api/Auth/TwoFactorController.php`,
  `ApiAuthController::login` / `twoFactorChallenge`
- Ön yüz: `src/components/TwoFactorSection.tsx`,
  `src/app/(auth)/login/page.tsx`
- Testler:
  - `tests/Unit/TotpTest.php` (RFC 6238 vektörleri, pencere, tekrar
    kullanım);
  - `tests/Feature/Api/TwoFactorTest.php` (28 test: şifre onayı, şifreli
    saklama, tek kullanım, deneme sınırı, süre dolumu, kurtarma kodları,
    kapatma, toplu atama, demo, SPA oturumu, hız sınırları);
  - `tests/Feature/Api/ApiLoggingTest.php`
