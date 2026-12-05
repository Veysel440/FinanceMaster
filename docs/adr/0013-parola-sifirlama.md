# 0013 — Parola sıfırlama: hesabın varlığını söylemeyen, tek kullanımlık bağlantı

**Durum:** Kabul edildi

## Bağlam

Parolasını unutan kullanıcının hesabına dönmesinin bir yolu yoktu. Bu akış
aynı zamanda saldırganların en sevdiği kapılardan biridir:

- Yanıt farkından ya da süre farkından bir adresin kayıtlı olup olmadığı
  anlaşılabilir.
- Uç nokta, birinin adresine e-posta yağdırmak için kullanılabilir.
- Bağlantıdaki belirteç tarayıcı geçmişinde, ekran paylaşımında ya da
  Referer başlığıyla sızabilir.
- E-postasını ele geçirilen kullanıcının hesabı, parola sıfırlanınca
  tamamen ele geçer.

## Karar

1. Laravel'in parola aracısı (`Password::broker()`) kullanılır:
   - belirteç 64 karakterdir;
   - veritabanında yalnızca **bcrypt özeti** saklanır;
   - 60 dakika geçerlidir, kullanılınca silinir;
   - aynı hesaba 60 saniyede birden fazla bağlantı gönderilmez.
2. `POST /forgot-password`:
   - adres kayıtlı olsun olmasın **aynı yanıtı** döner;
   - bağlantı kuyruktaki bir işte hazırlanır (`SendPasswordResetLink`), bu
     yüzden yanıt süresi de hesabın varlığını ele vermez;
   - günlüğe adres yazılmaz.
3. Hız sınırları:
   - IP başına dakikada 5;
   - **adres başına saatte 5**: farklı IP'lerden de bir kişinin gelen
     kutusu doldurulamaz.
4. `POST /reset-password`:
   - geçersiz belirteç ile kayıtlı olmayan adres **aynı hatayı** alır;
   - IP başına dakikada 6 deneme.
5. Başarılı sıfırlamada:
   - bütün API belirteçleri ve tarayıcı oturumları silinir;
   - "beni hatırla" belirteci yenilenir;
   - denetim kaydı yazılır (`user.password_reset`);
   - kullanıcıya "şifreniz sıfırlandı" e-postası gider.
6. Sıfırlama **oturum açmaz**. Kullanıcı yeni şifresiyle giriş yapar.
   **İki adımlı doğrulama açıksa açık kalır** (ADR 0014): e-postayı ele
   geçiren kişi şifreyi değiştirse bile doğrulayıcı kod olmadan giremez.
7. Demo hesaplarına bağlantı gönderilmez ve onların şifresi sıfırlanamaz.
8. Ön yüzdeki `/sifre-yenile` sayfası:
   - belirteci ve adresi ilk çizimde okur, hemen adres çubuğundan siler;
   - `Referrer-Policy: no-referrer` ve `noindex` kullanır;
   - belirteci yalnızca istek gövdesinde gönderir.
9. API günlüğü `password` içeren yolların gövdesini tamamen gizler.

## Sonuçlar

- Parolasını unutan kullanıcı, yalnızca e-postasına erişerek hesabına döner.
- Uç nokta adres keşfi ya da e-posta bombardımanı için kullanışsızdır.
  Not: kayıt uç noktası ("bu adres zaten kayıtlı") adres keşfine hâlâ
  açıktır; bu, kayıt akışının bilinen bedelidir.
- Bedeli: e-posta altyapısı ve kuyruk işçisi çalışmalıdır. Kuyruk durursa
  bağlantı gecikir ama yanıt yine "gönderildi" der.

## Değerlendirilen alternatifler

- **E-posta değişikliğindeki gibi kendi tablosu ve SHA-256 özeti:** Laravel
  aracısı aynı güvenceleri (özet, süre, tek kullanım, sıklık sınırı) zaten
  veriyor ve bakımı çerçevede. Yeniden yazmanın getirisi yok.
- **Sıfırlamadan sonra kendiliğinden giriş:** Bağlantıyı ele geçiren kişi
  ikinci adımı atlamış olurdu; reddedildi.
- **Sıfırlamada iki adımlı doğrulamayı da kapatmak:** "Telefonu kaybettim"
  durumunu kolaylaştırır ama e-postayı ele geçireni tam yetkili yapar.
  Telefonu kaybeden kullanıcı için kurtarma kodları vardır.

## Kodda

- `app/Actions/Auth/ResetPassword.php`, `app/Jobs/SendPasswordResetLink.php`,
  `app/Http/Controllers/Api/Auth/PasswordResetController.php`,
  `app/Notifications/ResetPasswordNotification.php`
- Hız sınırları: `app/Providers/AppServiceProvider.php` (`forgot-password`,
  `reset-password`)
- Ön yüz: `src/app/(auth)/sifremi-unuttum/`, `src/app/(auth)/sifre-yenile/`
- Testler: `tests/Feature/Api/PasswordResetTest.php` (20 test: hesabın
  varlığının gizlenmesi, özet saklama, tek kullanım, süre dolumu, başka
  hesabın belirteci, bütün cihazlarda oturum kapatma, 2FA'nın korunması,
  adres ve IP başına sınır, demo hesabı),
  `tests/Feature/Api/ApiLoggingTest.php`
