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
8. **Oltalama aracı olmaz.** Doğrulama postası henüz sahipliği kanıtlanmamış
   bir adrese gider. Bu yüzden içinde kullanıcının yazdığı hiçbir metin
   yoktur ("Merhaba," sabit selamlama). Eskiden ad alanı selamlamaya
   yazılıyordu: adına "Ödülünüz için kotu.example'a girin" yazıp
   başkasının adresini hedef gösteren biri, sitenin kendi e-postasıyla
   oltalama yapabiliyordu.
9. Bir adrese 24 saatte en çok 3 doğrulama bağlantısı gider (adresin
   SHA-256'sı anahtarıyla, hak gönderimden önce atomik ayrılır). Kullanıcı
   başına sınır yetmez: çok sayıda hesapla aynı adrese bağlantı
   yağdırılabilirdi. Bedeli: saldırgan bir adresin günlük hakkını
   tüketirse o adrese o gün geçilemez.
10. Doğrulama sayfası (`/email-dogrula`):
   - belirteci okur okumaz adres çubuğundan siler;
   - `Referrer-Policy: no-referrer` ile belirtecin başka sitelere sızmasını önler;
   - arama motorlarına kapalıdır (`noindex`).

## Sonuçlar

- Ele geçirilmiş bir oturumla adres sessizce değiştirilemez: hem parola
  hem de yeni adrese erişim gerekir, eski adres de haberdar olur.
- Bedeli: kullanıcı bir adım daha atar; e-posta altyapısı çalışmalıdır.

## Kodda

- `app/Actions/Users/ChangeEmail.php`,
  `app/Notifications/VerifyEmailChangeNotification.php`
- Testler: `tests/Feature/Api/EmailChangeTest.php`,
  `IdentityPrivacyTest::test_email_change_mail_has_a_fixed_greeting`,
  `test_one_address_receives_a_limited_number_of_change_links`
- Ön yüz:
  `finance-master-frontend/src/app/(auth)/email-dogrula/`
- Testler: `tests/Feature/Api/EmailChangeTest.php` (16 test: tek kullanım,
  süre dolumu, başka kullanıcının bağlantısı, tüm cihazlarda oturum kapatma,
  hız sınırı …)
