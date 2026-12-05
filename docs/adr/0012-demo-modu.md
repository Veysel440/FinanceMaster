# 0012 — Demo modu: ziyaretçi başına geçici, yalıtılmış hesap

**Durum:** Kabul edildi

## Bağlam

Projeyi inceleyen birinin kayıt olmadan, örnek veriyle uygulamayı
deneyebilmesi isteniyor. En yaygın çözüm herkesin aynı kullanıcı adı ve
parolayla girdiği tek bir demo hesabıdır. Bunun sorunları:

- Ziyaretçiler birbirinin değişikliklerini görür; biri verileri silerse
  ya da çirkin metinler yazarsa sonraki herkes onu görür.
- Ortak hesabın e-posta adresi ya da parolası değiştirilip hesap ele
  geçirilebilir.
- Profil fotoğrafı yükleme ya da e-posta değişikliği, sunucuyu dosya
  barındırma ya da istenmeyen e-posta gönderme aracına çevirebilir.

## Karar

- Demo modu `DEMO_MODE=true` ile açılır; **varsayılan kapalıdır**.
- "Kayıt olmadan demoyu dene" düğmesi (`POST /demo`) her ziyaretçiye **kendi
  geçici hesabını** açar:
  - 6 aylık örnek veri yazılır: hesaplar, işlemler, transferler, bütçeler,
    hedefler, düzenli ödemeler;
  - adres `@demo.financemaster.invalid` alanındadır ve parola 64 karakterlik
    rastgele bir dizedir; hesaba yalnızca açılan oturumla girilir.
- `is_demo` toplu atamaya kapalıdır; kayıt ya da ayarlar isteğiyle
  açılıp kapatılamaz.
- Demo hesabı şunları **yapamaz** (`RestrictDemoAccount`, 403
  `demo_restricted`): e-posta, ad, parola ve profil fotoğrafı değişikliği,
  iki adımlı doğrulama, veri dışa aktarma ve hesap silme isteği (demo
  verisi zaten kendiliğinden silinir, bkz. ADR 0015). Parola sıfırlama
  bağlantısı da gönderilmez.
  Finansal veriyle serbestçe oynanabilir.
- Demo hesabına **hiç e-posta gitmez** (`routeNotificationForMail` null);
  aylık özet de hazırlanmaz.
- Kötüye kullanıma karşı:
  - IP başına `throttle:3,10`;
  - aynı anda en fazla `DEMO_MAX_ACTIVE` (varsayılan 200) demo hesabı;
    sınır dolunca 503 döner.
- Temizlik:
  - çıkış yapılınca hesap ve bütün verisi hemen silinir;
  - kalanlar `DEMO_TTL_HOURS` (varsayılan 24) sonra saatlik
    `finance:prune-demo-users` komutuyla silinir;
  - gerçek hesaplara ve ortak kategorilere dokunulmaz.
- Örnek veriyi `DemoData` servisi üretir. Sabit demo hesabını kuran
  `DemoSeeder` da aynı servisi kullanır. Silme, gerçek hesaplarla aynı
  `AccountEraser` yolundan geçer.

## Sonuçlar

- Ziyaretçiler birbirini etkilemez; ortak bir demo parolası yoktur.
- Demo, sunucuyu e-posta ya da dosya barındırma aracına çeviremez.
- **Bilinen sınırlar:**
  - Kapasite denetimi sayım ile oluşturma arasında kilitsizdir;
    eşzamanlı isteklerde sınır birkaç hesap aşılabilir. IP başına hız
    sınırı ve saatlik temizlik bunu sınırlar.
  - Hız sınırı IP'ye göredir; sunucu bir ters vekil sunucunun arkasındaysa
    gerçek istemci IP'si için `TrustProxies` doğru ayarlanmalıdır, yoksa
    tüm ziyaretçiler tek IP gibi görünür.
  - Her demo yaklaşık 150 satır yazar. Saldırgan çok sayıda IP ile kapasiteyi
    doldurabilir, ama en fazla `DEMO_MAX_ACTIVE` kadar.

## Kodda

- `app/Actions/Demo/StartDemoSession.php`, `app/Services/Demo/DemoData.php`,
  `app/Http/Middleware/RestrictDemoAccount.php`,
  `app/Console/Commands/PruneDemoUsers.php`, `config/demo.php`
- Ön yüz: `src/app/(auth)/login/page.tsx`, `src/components/DemoBanner.tsx`
- Testler: `tests/Feature/Api/DemoModeTest.php` (19 test: kapalıyken erişim,
  yalıtım, toplu atama, hız ve kapasite sınırı, kısıtlı işlemler, e-posta
  gönderilmemesi, çıkışta ve süre dolunca silme, gerçek hesapların korunması)
