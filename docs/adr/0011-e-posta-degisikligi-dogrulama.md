# 0011 — E-posta değişikliği yeni adres doğrulanınca tamamlanır

**Durum:** Kabul edildi

## Bağlam

E-posta adresi hesabın kurtarma kanalıdır. Adres profil formundan hemen
değişirse iki risk doğar:

- Açık bırakılmış bir oturumu ele geçiren kişi adresi kendi adresine
  çevirip hesabı kalıcı olarak alabilir.
- Kullanıcı adresini yanlış yazarsa hesabına bir daha ulaşamaz.

## Karar

1. Adres değişikliği **mevcut parola** ister.
2. Adres hemen değişmez; `pending_email` olarak bekler. Yeni adrese
   60 dakika geçerli, **tek kullanımlık** bir bağlantı gider. Eski adrese
   "değişiklik istendi" bilgisi gider.
3. Bağlantıdaki 64 karakterlik belirteç veritabanında **yalnızca SHA-256
   özeti** olarak saklanır. Veritabanı sızsa bile bağlantılar
   kullanılamaz. Belirteç hiçbir API yanıtında dönmez.
4. Yeni bir istek önceki bağlantıyı geçersiz kılar; kullanıcı bekleyen
   değişikliği iptal edebilir.
5. Onayda:
   - adres değişir;
   - bütün API token'ları ve tarayıcı oturumları silinir;
   - "beni hatırla" belirteci yenilenir;
   - eski adrese "adresiniz değişti" bildirimi gider;
   - denetim kaydı yazılır.
6. Süresi dolmuş bağlantı ya da bu arada başka hesabın aldığı adres
   reddedilir ve bekleyen değişiklik temizlenir.
7. Onay uç noktası oturum istemez (bağlantı başka cihazda açılabilir) ve
   `throttle:6,1` ile sınırlıdır.
8. Doğrulama sayfası (`/email-dogrula`):
   - belirteci okur okumaz adres çubuğundan siler;
   - `Referrer-Policy: no-referrer` ile belirtecin başka sitelere sızmasını önler;
   - arama motorlarına kapalıdır (`noindex`).

## Sonuçlar

- Ele geçirilmiş bir oturumla adres sessizce değiştirilemez: hem parola
  hem de yeni adrese erişim gerekir, eski adres de haberdar olur.
- Bedeli: kullanıcı bir adım daha atar; e-posta altyapısı çalışmalıdır.

## Kodda

- `app/Actions/Users/ChangeEmail.php`,
  `app/Notifications/VerifyEmailChangeNotification.php`,
  `finance-master-frontend/src/app/(auth)/email-dogrula/`
- Testler: `tests/Feature/Api/EmailChangeTest.php` (16 test: tek kullanım,
  süre dolumu, başka kullanıcının bağlantısı, tüm cihazlarda oturum kapatma,
  hız sınırı …)
