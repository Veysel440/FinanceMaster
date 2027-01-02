# 0015 — Veri dışa aktarma ve bekleme süreli hesap silme

**Durum:** Kabul edildi

**Sonradan değişenler (2026-12-27):**

- Kopyanın biçim sürümü 21'dir; zekât kaydının gideri ([ADR 0103](0103-zekat-baglantilari.md)), zekât kayıtları ([ADR 0102](0102-zekat-takibi.md)), maaşın bağlı olduğu gelir ([ADR 0101](0101-maasin-duzenli-gelire-baglanmasi.md)), maaş kayıtları ([ADR 0100](0100-maas-ve-vergi-dilimi.md)), borsa günleri ([ADR 0098](0098-borsa-gunleri-ve-rehber.md)), takip edilen hisseler ([ADR 0097](0097-borsa-takip-ve-hesaplayicilar.md)), vadeli hesaplar ([ADR 0095](0095-vadeli-hesap.md)) ve hesap bağı ([ADR 0096](0096-vadeli-hesap-baglantilari.md)), gün takibi ([ADR 0093](0093-gun-takibi.md)) ve hesap bağı ([ADR 0094](0094-gun-takibi-hesap-ve-net-varlik.md)), kira beyanı hazırlığı ([ADR 0091](0091-kira-beyani.md)) ve giderleri ([ADR 0092](0092-kira-gercek-gider.md)), araçlar ([ADR 0089](0089-araclar-ve-son-gunleri.md)) ve yakıt kayıtları ([ADR 0090](0090-yakit-ve-kilometre.md)), onaylanan kira artışı ([ADR 0088](0088-yeni-kiraya-gecis.md)), garantisi izlenen ürünler ([ADR 0086](0086-garanti-ve-iade-takibi.md)), kira sözleşmeleri ([ADR 0085](0085-kira-artisi.md)), izlenen kart borcu planı ([ADR 0084](0084-kart-borcu-plani.md)) ve anlık bildirim alan telefonlar da içindedir ([ADR 0083](0083-anlik-bildirim-ve-uygulama-kilidi.md)).
- Günlüklere tutar ve açıklama yazılmaz ([ADR 0050](0050-gizlilik-sinirlari.md)).
- Yedekler varsayılan olarak 7 gün, 4 hafta ve 6 ay saklanır ([ADR 0016](0016-docker-ve-sifreli-yedekleme.md)).
- İşlem listesi CSV ve Excel olarak da indirilir ([ADR 0029](0029-islem-disa-aktarma.md)).
- Veritabanı bağlantısı READ COMMITTED kullanır. Yalnızca bu kopyanın işlemi REPEATABLE READ açar; sonuç aynıdır.

## Bağlam

KVKK md. 11 ve GDPR md. 15, 17 ve 20 kullanıcıya üç hak tanır:

- verisinin bir kopyasını almak;
- onu başka bir hizmete taşıyabilmek;
- silinmesini istemek.

Bir finans uygulamasında iki yönde de risk vardır:

- **Dışa aktarma**, bütün finansal geçmişi tek dosyada toplar. Oturumu ele
  geçiren biri için en değerli istektir. Ayrıca on binlerce kayıt belleğe
  alınırsa sunucuyu yorar.
- **Silme** geri alınamaz. Oturumu çalan biri, ya da yanlışlıkla basılan
  bir düğme, yılların kaydını yok edebilir. Öte yandan "silindi" denip
  verinin bir köşede kalması da hak ihlalidir.

Silme kodunun da bakımı zordur. Tablolar yabancı anahtarlarla birbirine
bağlıdır (`restrictOnDelete`) ve yeni eklenen bir tablonun unutulması
kimsenin fark etmeyeceği bir artık bırakır.

## Karar

### Dışa aktarma (`POST /profile/export`)

- **Mevcut parola istenir.** Açık bırakılmış bir oturum tek başına dosyayı
  indirmeye yetmez.
- **Sınırlar ve izler:**
  - saatte `DATA_EXPORT_PER_HOUR` (varsayılan 3) istek, kullanıcı başına
    (`data-export` sınırlayıcısı);
  - her indirme denetim kaydına (`user.data_exported`) yazılır;
  - kullanıcıya e-postayla bildirilir: indirmeyi o yapmadıysa haberi olur.
- **Biçim:**
  - tek bir JSON belgesi (`format: financemaster-export`, `version: 1`);
  - tutarlar ondalık metin olarak yazılır, para birimi her kayıtta ayrıdır;
  - hesap bakiyesi türetilerek yazılır (ADR 0002);
  - kimlikler dosya içinde kayıtları birbirine bağlar, okunabilirlik için
    hesap ve kategori adları da yazılır.
- **Akış ve bellek:** `DataExporter` her bölümü 500'lük parçalar hâlinde
  okuyup doğrudan yanıta yazar (`streamDownload`). Bellek kullanımı kayıt
  sayısından bağımsızdır.
- **Tutarlılık:** bütün okumalar tek veritabanı işlemindedir. MySQL'in
  REPEATABLE READ yalıtımı sayesinde dosya tek bir andaki görüntüdür;
  indirme sürerken eklenen bir transferin yalnızca bir bacağı görünmez.
- **Erişim hakkının tamamı (KVKK md. 11):** dosya profil fotoğrafını
  (`profile.profile_photo`, data URI; yükleme sınırı 2 MB), açık
  oturumların cihaz, IP ve son etkinlik bilgisini (`sessions`) ve API
  belirteçlerinin adını, oluşturulma, son kullanım ve bitiş tarihini
  (`api_tokens`) de içerir. Eskiden yalnızca "fotoğraf var mı" yazılıyor,
  oturum ve belirteç hiç yazılmıyordu; bunlar da kişisel veridir.
- **Dışarıda kalanlar:**
  - gizli alanlar: parola özeti, oturum içeriği (`payload`), API
    belirtecinin özeti ve yetkileri, iki adımlı doğrulama anahtarı ve
    kurtarma kodları, e-posta onay belirteci;
  - iç teknik tablolar: tekrar anahtarları, uyarı kuyruğu.

  Mutasyon denetiminde oturum sorgusuna `payload` sütunu eklemek testten
  kaçar ama eşdeğerdir: satır dönüştürücü yalnızca adı geçen alanları
  yazar. Sütun yine de seçilmez (gereksiz veri okunmaz).

  Testte dosya bu değerlerin her biri için ayrıca taranır.

### Silme (`POST /profile/deletion`, iptal: `DELETE /profile/deletion`)

- **Kimlik doğrulama:** mevcut parola istenir; iki adımlı doğrulama açıksa
  ayrıca bir kod (TOTP ya da kurtarma kodu).
- **Bekleme süresi:** hesap hemen silinmez.
  `ACCOUNT_DELETION_GRACE_DAYS` (varsayılan 7) gün sonrasına işaretlenir
  (`users.deletion_scheduled_at`).
  - Kullanıcıya silme tarihini ve iptal yolunu anlatan bir e-posta gider.
    İsteği o yapmadıysa giriş yapıp iptal eder.
  - Bekleme süresince hesap normal çalışır; ön yüz her sayfada bir uyarı
    ve iptal düğmesi gösterir.
  - Tekrar istek süreyi uzatmaz ve ikinci e-posta göndermez.
  - İstek ve iptal denetim kaydına yazılır; iptal ayrıca e-postayla
    bildirilir.
- **Silme işi:** saatlik `finance:delete-scheduled-accounts` komutu süresi
  dolan hesapları siler.
  - Kullanıcı satırı kilitlenir ve koşul kilit altında yeniden denetlenir.
    Aynı anda gelen bir iptal kazanır; yarım silme olmaz.
  - Bir hesapta hata çıkarsa o hesap hata günlüğüne yazılır, diğerleri
    silinmeye devam eder ve komut başarısız döner (izleme fark eder).
- **Süre 0 ise** hesap istek anında silinir. Çerezli oturum kapatılır;
  bütün API belirteçleri zaten silinmiştir.
- **Ne silinir:** `AccountEraser` tek bir veritabanı işleminde, yabancı
  anahtar sırasıyla siler:
  - bütün finansal kayıtlar;
  - bildirimler, oturumlar, API belirteçleri, tekrar anahtarları;
  - öğrenilmiş ekstre şablonları, SMS kalıpları ve SMS izleri (başlık, kart
    sonu gibi kişisel veri taşırlar);
  - adresi yükünde taşıyan başarısız kuyruk işleri (`failed_jobs`);
  - kullanıcının kendi kategorileri;
  - parola sıfırlama belirteçleri;
  - **denetim kaydı** (aşağıya bkz.);
  - kullanıcı satırı.

  Profil fotoğrafı, işlem kesinleştikten sonra diskten silinir. İşlem geri
  alınırsa fotoğrafsız bir hesap kalmaz.

  Her tablo açıkça silinir; yabancı anahtarın basamaklı silmesine
  güvenilmez: demo temizliği kullanıcı satırını bırakıp yalnızca veriyi
  siler (`purgeData`), basamaklı silme orada hiç çalışmaz. Eskiden
  şablonlar ve SMS izleri bu yüzden demo hesaplarında kalıyordu.
- **Saklama süreleri:** başarısız kuyruk işleri 7 gün
  (`queue:prune-failed --hours=168`), süresi dolmuş API belirteçleri 1 gün
  (`sanctum:prune-expired --hours=24`) sonra her gece silinir.
- **Son bildirim:** silme tamamlanınca eski adrese tek bir "hesabınız
  silindi" e-postası gider. Adres bu iş için bellekte tutulur, hiçbir yere
  yazılmaz.
- **Tek silme yolu:** demo temizliği (`DemoData::purge`) de `AccountEraser`
  kullanır. `AccountEraserTest`, şemadaki `user_id` sütunu taşıyan **bütün**
  tabloları `Schema::getTableListing()` ile bulup sayar ve kurulumun
  hepsine satır yazdığını doğrular (boş tablo hiçbir şey kanıtlamaz).
  Silme koduna eklenmemiş yeni bir tablo testi düşürür.
- **Demo hesapları** ikisini de yapamaz (`RestrictDemoAccount`, 403). Demo
  verisi zaten kendiliğinden silinir; dışa aktarma ise demo altyapısını
  dosya üretme aracına çevirirdi.

### Denetim kaydının silinmesi

ADR 0006 denetim kaydını yalnızca eklenebilir yapar; bu kural **model
düzeyindedir** (`update`/`delete` engellenir). Hesap silinirken kayıt
sorguyla silinir. Bunun gerekçeleri:

- denetim kaydı IP adresi ve eski/yeni alan değerleri içerir, yani kişisel
  veridir;
- sahibi olmayan bir denetim kaydının kimseye hesap verme değeri kalmaz;
- silme isteğinin kendisi kayda geçer ve bekleme süresi boyunca görünür.

### Kuyruktaki bildirimler

Hesap silindiğinde kuyrukta bekleyen bir bildirim olabilir. Laravel
alıcıları geri yüklerken bulamadığı modeli atlar (`findMany`): e-posta
gitmez, iş hata vermez, `failed_jobs` tablosuna kişisel veri düşmez. Bu
çerçeve davranışı bir testle sabitlenmiştir; değişirse test haber verir.

## Sonuçlar

- Kullanıcı verisini tek düğmeyle alır ve taşınabilir bir biçimde okur.
- Oturumu çalan biri:
  - parolayı bilmeden dosyayı indiremez, hesabı silemez;
  - 2FA açıksa parola da yetmez;
  - parolayı bilse bile sahibi e-postayla haber alır ve 7 gün içinde
    iptal edebilir.
- Silme sonrası e-posta adresi yeniden kayıt için serbesttir.

**Veritabanı dışında kalanlar (bilinçli, süreli):**

| Yer | İçerik | Saklama |
|-----|--------|---------|
| `storage/logs/auth-*.log` | kullanıcı no, giriş/kayıt olaylarında e-posta, IP, tarayıcı | 30 gün |
| `storage/logs/api-*.log` | kullanıcı no, IP, istek gövdesi (parola, kod ve belirteçler gizli; işlem açıklamaları açık) | 14 gün |
| `storage/logs/financial-*.log` | kullanıcı no, kayıt no, tutar, para birimi (ad, e-posta yok) | 90 gün |
| `storage/logs/error-*.log` | hata bağlamı | 30 gün |
| Yedekler | her şey | barındırma politikası |

Bu günlükler güvenlik olaylarını incelemek için tutulur, süre dolunca
kendiliğinden döner. Gizlilik metni bu süreleri belirtmelidir. Yedeklerden
silme ayrıca yapılmaz: yedek geri yüklenirse bekleme süresi geçmiş istekler
yeniden işlenmelidir. Bu kısıt tehdit modelinde açık risk olarak durur.

## Değerlendirilen alternatifler

- **Anında silme:** en basit yoldur, ama oturum çalınması ya da yanlış
  tıklama geri dönüşsüz olur. Bekleme süresi yapılandırılabilir; 0 bu
  davranışı verir.
- **Yumuşak silme (`deleted_at`) ve anonimleştirme:** veri kalır.
  "Silindi" dendiği hâlde verinin durması silme hakkını karşılamaz.
  Ayrıca her sorgunun silinmiş hesapları dışlaması gerekir.
- **Dışa aktarmayı kuyrukta hazırlayıp e-postayla bağlantı göndermek:**
  büyük hesaplar için daha uygundur. Ama dosya bir süre sunucuda bekler ve
  bağlantının kendisi sızabilir. Akışlı yanıt bu ölçekte yeter; hacim
  büyürse bu yola geçilebilir.
- **CSV/ZIP:** ilişkili veriyi (transferin iki bacağı, hedef katkıları)
  tek dosyada kaybetmeden taşımaz. JSON hem makine hem insan için
  okunabilir. Elektronik tabloda açmak isteyenler için işlemlere özel bir
  CSV çıktısı ileride eklenebilir.
- **Veritabanında `ON DELETE CASCADE`:** silme kodunu kısaltır, ama
  tablolar arası `restrictOnDelete` bağları finansal bütünlüğü korur ve
  yanlışlıkla toplu silmeyi engeller. Açık sıra daha okunur ve testle
  korunur.

## Kodda

- `app/Services/Users/DataExporter.php`, `app/Services/Users/AccountEraser.php`,
  `app/Actions/Users/DeleteAccount.php`,
  `app/Http/Controllers/Api/User/AccountDataController.php`,
  `app/Console/Commands/DeleteScheduledAccounts.php`, `config/accounts.php`
- Ön yüz: `src/components/AccountDataSection.tsx`,
  `src/components/DeletionBanner.tsx`
- Testler:
  - `tests/Feature/Api/DataExportTest.php` (12 test): parola, hız sınırı,
    yalıtım, gizli alanların yokluğu, bakiyeler, tutarlı biçim, bildirim;
  - `tests/Feature/Api/AccountDeletionTest.php` (17 test): bekleme süresi,
    iptal, zamanlayıcı, 2FA, anında silme ve oturum kapanması, demo, toplu
    atama, kuyruktaki bildirimler;
  - `tests/Feature/Api/AccountEraserTest.php` (5 test): bütün `user_id`
    tabloları, diğer kullanıcılar, fotoğraf, iptal koşulu, geri alma;
  - `tests/Feature/Api/IdentityPrivacyTest.php`: fotoğraf, oturum ve
    belirteçlerin dışa aktarılması, `purgeData`'nın şablon ve SMS
    tabloları, `failed_jobs` ve zamanlanmış temizlik;
  - `tests/Unit/ImageMetadataTest.php`: yüklenen fotoğraftan konum ve
    cihaz bilgisinin atılması.
