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

## Ek: hazır demo havuzu (2026-12)

Canlı tanıtım sunucusu (1 GB RAM) bir demo hesabını 30–60 saniyede
hazırlıyordu: örnek veri yüzlerce satır yazar ve bellek takasa taşar.
Ziyaretçi bu sürede sayfayı kapatıyordu.

- `DemoPool` hesapları önceden hazırlar. Zamanlayıcı her dakika
  `finance:demo-pool` ile havuzu `DEMO_POOL_SIZE`'a (varsayılan 3) tamamlar;
  komut arka planda çalışır, diğer görevleri bekletmez.
- Havuzdaki hesap `is_demo = true`, `demo_claimed_at = null`. Rastgele
  parolası ve `.invalid` adresi olduğu için oturum açılamaz.
- Ziyaretçi bastığında hesap `FOR UPDATE SKIP LOCKED` ile kilitlenip aynı
  işlemde sahiplenilir; aynı hesap iki ziyaretçiye verilemez. Havuz boşsa
  hesap eskisi gibi istek anında hazırlanır.
- Örnek verinin tarihleri hazırlandığı güne göredir. Yalnızca bugün
  hazırlananlar verilir; eskileri ve demo modu kapanınca hepsi silinir.
- Ömür ve kapasite `demo_claimed_at`'e göre sayılır: havuz hesapları
  `DEMO_MAX_ACTIVE`'e girmez, ömür ziyaretçiye verildiği anda başlar.
- Havuz sabit boyutludur ve ziyaretçi isteğiyle büyümez; toplu hesap açma
  sınırlarını değiştirmez.

## Kodda

- `app/Actions/Demo/StartDemoSession.php`, `app/Services/Demo/DemoData.php`,
  `app/Services/Demo/DemoPool.php`, `app/Console/Commands/FillDemoPool.php`,
  `app/Http/Middleware/RestrictDemoAccount.php`,
  `app/Console/Commands/PruneDemoUsers.php`, `config/demo.php`
- Ön yüz: `src/app/(auth)/login/page.tsx`, `src/components/DemoBanner.tsx`
- Testler: `tests/Feature/Api/DemoModeTest.php` (19 test: kapalıyken erişim,
  yalıtım, toplu atama, hız ve kapasite sınırı, kısıtlı işlemler, e-posta
  gönderilmemesi, çıkışta ve süre dolunca silme, gerçek hesapların korunması),
  `tests/Feature/Api/DemoPoolTest.php` (havuz: fazla doldurmama, çift
  dağıtmama, eski hesabı vermeme, kapasite, ömür, mod kapalıyken temizlik)
