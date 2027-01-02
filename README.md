<h1 align="center">FinanceMaster</h1>

<p align="center">
  <strong>Kişisel finans defteri: gelir, gider, hesaplar, kartlar, borçlar, bütçeler, planlar ve net varlık.</strong><br/>
  Laravel 13 · Blade + Alpine + Tailwind arayüzü · REST API (Sanctum) · MySQL / MariaDB · PHP 8.3+
</p>

<p align="center">
  <a href="https://github.com/Veysel440/FinanceMaster/actions/workflows/ci.yml"><img src="https://github.com/Veysel440/FinanceMaster/actions/workflows/ci.yml/badge.svg?branch=master" alt="CI"></a>
  <img src="https://img.shields.io/badge/PHP-8.3%2B-777BB4?logo=php&logoColor=white" alt="PHP 8.3+">
  <img src="https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white" alt="Laravel 13">
  <img src="https://img.shields.io/badge/Alpine.js-3-8BC0D0?logo=alpinedotjs&logoColor=white" alt="Alpine.js 3">
  <img src="https://img.shields.io/badge/Tailwind-4-06B6D4?logo=tailwindcss&logoColor=white" alt="Tailwind 4">
  <img src="https://img.shields.io/badge/MySQL-8%2B-4479A1?logo=mysql&logoColor=white" alt="MySQL 8+">
  <img src="https://img.shields.io/badge/MariaDB-10.6%2B-003545?logo=mariadb&logoColor=white" alt="MariaDB 10.6+">
  <img src="https://img.shields.io/badge/PHPUnit-12-3776AB" alt="PHPUnit 12">
  <img src="https://img.shields.io/badge/Expo-SDK%2058-000020?logo=expo&logoColor=white" alt="Expo SDK 58">
  <a href="LICENSE"><img src="https://img.shields.io/badge/License-MIT-green" alt="License MIT"></a>
</p>

<p align="center">
  <img src="docs/screenshots/02-genel-bakis.jpg" alt="Genel bakış: bugün harcanabilir tutar, yaklaşan ödemeler, ayın özeti" width="720">
</p>

| Nakit akışı tahmini | Harcama planım | Telefon tarayıcısı |
|---|---|---|
| <img src="docs/screenshots/05-nakit-akisi.jpg" alt="Nakit akışı tahmini" width="320"> | <img src="docs/screenshots/09-harcama-plani.jpg" alt="Harcama planı" width="320"> | <img src="docs/screenshots/08-mobil.jpg" alt="Telefon tarayıcısında genel bakış" width="150"> |

Diğer ekranlar: [giriş ve demo](docs/screenshots/01-giris.jpg),
[işlemler](docs/screenshots/03-islemler.jpg), [bütçeler](docs/screenshots/04-butceler.jpg),
[takvim](docs/screenshots/06-takvim.jpg), [hedefler](docs/screenshots/07-hedefler.jpg),
[net varlık](docs/screenshots/10-net-varlik.jpg). Görüntüler demo hesabındandır.

**Öne çıkanlar**

- **Para doğruluğu:** tutarlar kuruş cinsinden tamsayı (`Money` değer
  nesnesi); bakiye saklanmaz, hareketlerden türetilir. İade ve iptal silmez,
  ters kayıt yazar. Değişmezler veritabanı kısıtıyla korunur ve
  `finance:ledger:check` ile denetlenir.
- **Türk kullanıcısına göre:** banka ekstresi (CSV, Excel, PDF) ve banka
  SMS'iyle kayıt, taksitli alışveriş, kart ekstre döngüsü, maaş gününe göre
  bütçe, TÜFE ile kişisel enflasyon, altın ve döviz. Arayüz Türkçe ve İngilizce.
- **Planlama:** sonraki gelire kadar günlük harcama limiti, nakit akışı
  tahmini, "ya olursa" senaryoları, acil durum fonu, proje bütçeleri.
- **Güvenlik:** iki adımlı doğrulama, sızmış parola denetimi, istek başına
  nonce'lu CSP, şifreli otomatik yedek ve geri yükleme provası, STRIDE
  tehdit modeli.
- **KVKK:** gizlilik bildirimi, verinin tamamını dışa aktarma, bekleme
  süreli hesap silme.
- **Kayıtsız demo:** her ziyaretçiye örnek verili, 24 saatlik yalıtılmış
  hesap.
- **Mühendislik:** 2.500'ü aşkın PHPUnit testi, gerçek tarayıcıyla iki dilde
  bütün sayfaların denetimi, Larastan, OpenAPI'den üretilen TypeScript
  tipleri, Docker, her PR'da CI (yedek ve geri yükleme provası dâhil).

> **In English:** FinanceMaster is a personal finance ledger (Laravel 13,
> Blade UI + versioned REST API; an Expo mobile app is in development and the
> older Next.js client is optional). Integer money with a `Money` value
> object, derived balances, reversals instead of deletes, idempotent writes,
> outbox-based budget alerts, Turkish bank statement and SMS import, credit
> card cycles and installments, cash-flow forecasting, TOTP 2FA,
> breached-password check, nonce CSP, encrypted backups with restore drills,
> KVKK/GDPR export and deletion, and a no-signup demo mode. Docs are in
> Turkish; see the ADRs for design decisions.

**Belgeler:** [Mimari karar kayıtları (ADR)](docs/adr/README.md) ·
[Tehdit modeli](docs/tehdit-modeli.md) · [OpenAPI](docs/openapi.json) ·
[Ücretsiz canlıya alma](docs/canliya-alma.md) ·
[Paylaşımlı sunucuya kurulum](docs/paylasimli-hosting.md) ·
[Güvenlik politikası](SECURITY.md) · [Değişiklik günlüğü](CHANGELOG.md)

**Hesaplama belgeleri:** [Harcama planı](docs/spending-plan.md) ·
[Acil durum fonu](docs/emergency-fund.md) · [Finansal sağlık](docs/financial-health.md) ·
[İçgörüler](docs/financial-insights.md)

**Denetim raporları:** [Teknik denetim](docs/technical-audit.md) ·
[Finansal tutarlılık](docs/financial-integrity.md) · [Başarım](docs/performance-report.md) ·
[Kalan teknik borç](docs/remaining-technical-debt.md) · [SaaS hazırlığı](docs/saas-readiness.md)

---

## İçindekiler

1. [Proje Kimliği](#1-proje-kimliği)
2. [Mimari](#2-mimari)
3. [Teknoloji Yığını](#3-teknoloji-yığını)
4. [Güvenlik](#4-güvenlik)
5. [Kurulum ve kullanım](#5-kurulum-ve-kullanım)
6. [Dizin Yapısı](#6-dizin-yapısı)
7. [API Yüzeyi](#7-api-yüzeyi)
8. [Test Altyapısı](#8-test-altyapısı)
9. [Geliştirici Akışı](#9-geliştirici-akışı)
10. [Yol Haritası](#10-yol-haritası)

---

## 1. Proje Kimliği

**FinanceMaster**, bir kişinin para akışını tek defterde toplayan bir uygulamadır:
ne kazandı, ne harcadı, ne borcu var, ayın sonunu nasıl getirir.

### Neler var

Menüdeki bölümlere göre:

| Bölüm | Sayfalar |
|-------|----------|
| **Genel** | Genel bakış, finansal sağlık puanı, içgörüler |
| **Para hareketleri** | İşlemler (iade, bölme, dışa aktarma), hesaplar ve transferler (döviz bozdurma dâhil), kredi kartları ve taksitler, krediler ve kişilerle borçlar, takvim |
| **Planlama** | Harcama planı, bütçeler, hedefler, projeler, acil durum fonu, nakit akışı tahmini, senaryolar |
| **Düzenli ödemeler** | Tekrarlayan işlemler, abonelikler, tutarı her ay değişen bekleyen faturalar |
| **Varlıklar** | Net varlık, altın ve döviz portföyü, kurlar, Borsa İstanbul hisse listesi (yalnızca izleme) |
| **Analiz** | Raporlar, yıl özeti, kişisel enflasyon |
| **Araçlar** | Ekstre içe aktarma, SMS ile kayıt, kategoriler, kategori kuralları |

### Bilerek yapılmayanlar

- **Kullanıcı adına işlem yok.** Uygulama bankaya bağlanmaz; ödeme, yatırım ya
  da abonelik iptali yapmaz. Kayıtlar elle, ekstreden ya da SMS'ten gelir.
- **Hisse alış ve satışı tutulmaz.** Bölüm izleme ve kavram öğrenme içindir
  ([ADR 0081](docs/adr/0081-hisse-yalnizca-izleme.md)). Fon ve kripto yoktur.
- **Ortak defter ve ücretli sürüm yok.** Her hesap tek kişinindir
  ([ADR 0052](docs/adr/0052-hesap-modeli.md)).
- **Yapay zekâ servisi yok.** İçgörü, öneri ve tahminler sunucudaki sabit
  kurallardır; finansal veri bunun için dışarı gönderilmez.

### Dağıtım birimleri

Ana uygulama tek parçadır; arayüz ve API aynı iş kurallarını kullanır:

| Bileşen | Konum | Sorumluluk |
|---------|-------|------------|
| **Uygulama** | repo kökü (Laravel 13) | Blade arayüzü (`resources/views`, Vite), iş kuralları, veri, kimlik doğrulama |
| **REST API** | repo kökü (`routes/api.php`, `/api/v1`) | Mobil ve üçüncü taraf istemciler; sözleşme `docs/openapi.json` |
| **Next.js istemcisi** (isteğe bağlı) | `finance-master-frontend/` | Eski arayüz; yeni sayfalar eklenmez (ADR 0033, 0044) |
| **Mobil uygulama** (geliştiriliyor) | `mobile/` | Android ve iOS, Expo; API'yi kullanır, dil dosyaları ve para hesabı Next.js istemcisiyle ortak (ADR 0082) |

---

## 2. Mimari

### 2.1 Katmanlar

```
┌──────────────────────────────────────────────────────────────┐
│  Giriş       routes/web.php (Blade)  ·  routes/api.php (v1)  │
│              routes/console.php (zamanlayıcı) · Jobs         │
├──────────────────────────────────────────────────────────────┤
│  Denetleyici Http/Controllers/Web · Http/Controllers/Api     │
│              FormRequest · Policy · Resource · Middleware    │
├──────────────────────────────────────────────────────────────┤
│  Actions     para yazan tek amaçlı işlemler, tek DB işlemi   │
│  Services    sorgu, hesap ve akış                            │
├──────────────────────────────────────────────────────────────┤
│  Domain      saf kurallar: Money, kart döngüsü, bütçe dönemi │
├──────────────────────────────────────────────────────────────┤
│  Repositories · Eloquent modelleri · veritabanı kısıtları    │
└──────────────────────────────────────────────────────────────┘
```

Web ve API denetleyicileri aynı `Actions` ve `Services` sınıflarını çağırır;
kural iki yerde yazılmaz. `Domain` sınıfları veritabanına ve HTTP'ye dokunmaz.

### 2.2 Servisler

`app/Services/` konuya göre klasörlenir:

| Klasör / sınıf | İşlev |
|----------------|-------|
| `TransactionService`, `AccountService`, `CategoryService`, `BudgetService`, `GoalService`, `ReportService`, `UserService` | Temel kayıtların okunması ve sade yazımları. İşlem ve transfer yazımı `app/Actions` içindedir |
| `AuditLogger`, `AuthLogger`, `FinancialLogger` | Denetim kaydı ve kişisel değer içermeyen günlük |
| `BudgetAlertRelay` | Bütçe uyarısı outbox'ının teslimi |
| `Auth/`, `Users/` | Giriş sınırları, oturumlar, TOTP; veri dışa aktarma ve hesap silme |
| `Budget/` | Bütçe dönemi, maaş günü tespiti, devreden tutar |
| `Cards/` | Ekstre, kart borcu, ödeme günündeki nakit, taksit denemesi, borçtan çıkış planı |
| `Categorization/`, `Rules/`, `Splits/` | Kategori önerisi ve gider sınıfı, kategori kuralları, işlem payları |
| `Debts/` | Krediler, kişilerle borçlar, fazladan ödeme hesabı |
| `Planning/` | Planlanan kalemler, takvim, nakit akışı, harcama planı, acil durum fonu, abonelikler, düzenli ödeme tespiti, senaryolar, ödeme hatırlatma |
| `Goals/`, `Projects/` | Otomatik birikim; proje maliyeti ve bütçesi |
| `Health/`, `Insights/` | Finansal sağlık puanı, içgörüler, olağandışı harcama |
| `Import/`, `Sms/`, `Export/` | Ekstre çözümleme (CSV, Excel, PDF), SMS çözümleme, CSV/Excel yazımı |
| `Inflation/`, `Market/`, `Stocks/` | TÜFE, altın ve döviz fiyatları, hisse listesi |
| `NetWorth/`, `Portfolio/`, `Reconciliation/` | Net varlık geçmişi, altın ve döviz portföyü, banka mutabakatı |
| `Backup/`, `Ops/`, `Hosting/`, `Demo/` | Şifreli yedek, işletim denetimi, paylaşımlı sunucu, demo hesapları |

### 2.3 Repository sözleşmeleri

Temel altı kaydın sorguları `app/Interface/` altındaki sözleşmelerin arkasındadır ve
`App\Providers\RepositoryServiceProvider` ile bağlanır:

| Sözleşme | Uygulama |
|----------|----------|
| `TransactionRepositoryInterface` | `App\Repositories\TransactionRepository` |
| `BudgetRepositoryInterface` | `App\Repositories\BudgetRepository` |
| `CategoryRepositoryInterface` | `App\Repositories\CategoryRepository` |
| `GoalRepositoryInterface` | `App\Repositories\GoalRepository` |
| `ReportRepositoryInterface` | `App\Repositories\ReportRepository` |
| `UserRepositoryInterface` | `App\Repositories\UserRepository` |

Servislerde tek sözleşme `UserServiceInterface`'tir. Yeni modüller Eloquent'i doğrudan
kullanır; tek uygulaması olan sınıfa arayüz yazılmaz.

### 2.4 Mimari kararlar

- **İnce denetleyici** — isteği alır, Action ya da Service çağırır, yanıtı
  döner. İş kuralı içermez.
- **Doğrulama FormRequest'te** — kurallar `app/Http/Requests` altındadır; web
  formu API'dekiyle aynı kuralları kullanır.
- **Yanıt biçimi Resource'ta** — `app/Http/Resources` modelin iç yapısını
  dışarı sızdırmaz.
- **Para yazan işlemler Action'dadır** — kayıt, denetim satırı ve bütçe uyarısı
  aynı veritabanı işlemine girer.
- **Son savunma veritabanıdır** — benzersiz anahtarlar, `CHECK` kısıtları ve
  bileşik yabancı anahtarlar kuralı uygulama atlansa da korur
  ([ADR 0070](docs/adr/0070-muhasebe-degismezleri.md)).
- **Saklama yerine hesaplama** — bakiye, bütçe dönemi, devreden tutar ve net
  varlık geçmişi kayıtlardan hesaplanır; geçmiş düzelince hepsi düzelir.

Gerekçeler ve elenen seçenekler: [mimari karar kayıtları](docs/adr/README.md).

### 2.5 Finansal alan

**Para birimi ve alt birim.** Tutarlar veritabanında `decimal` değil, alt birim
(kuruş/sent) cinsinden `bigint` olarak tutulur (`amount_minor`,
`target_amount_minor` …) ve her satır kendi `currency` sütununu taşır.
Kodda tutar her zaman `App\Domain\Money\Money` değer nesnesidir: tamsayı alt
birim + `Currency` enum'u (TRY, USD, EUR). Farklı birimdeki iki tutar
toplanamaz (`CurrencyMismatch`); kayan nokta hiç kullanılmaz. Eloquent tarafında
`AsMoney` cast'i sanal `amount` özniteliğini iki sütuna eşler. API tutarları
ondalık **metin** olarak döndürür (`"1250.00"`) ve hem metin hem sayı kabul eder;
istemcinin `"0.1"` gibi değerleri metin göndermesi önerilir.

**Hesaplar.** Her işlem bir hesaba (`bank`, `cash`, `credit_card`, `savings`)
bağlıdır ve hesabın para birimini alır. Bakiye saklanmaz, hesaplanır:
açılış + gelir − gider ± transferler. Kredi kartında eksi bakiye borçtur.
`account_id` verilmezse işlem en eski aktif hesaba yazılır; kullanıcının hiç
hesabı yoksa "Ana hesap" kendiliğinden açılır. Hareketi olan hesap silinmez,
arşivlenir.

**Transferler.** İki aktif hesap arasında yapılır; gelir/gider sayılmaz, raporlara
girmez. Para birimleri farklıysa (döviz bozdurma) çıkan ve giren tutar birlikte
yazılır, kur saklanmaz ([ADR 0076](docs/adr/0076-doviz-bozdurma.md)). Eşzamanlı
transferlerde kilitlenme olmasın diye hesaplar kimlik sırasıyla kilitlenir.
Düzenleme yoktur: yanlış transfer silinip yenisi girilir.

**İade ve iptal** ([ADR 0071](docs/adr/0071-ters-kayit.md)). Harcama silinmez ya da
küçültülmez: iade gününe, asıl harcamaya bağlı eksi tutarlı bir gider yazılır. Kısmi iade
olur; iadelerin toplamı harcamayı aşamaz. Gelir olarak kaydedilmiş iade ters kayda
çevrilebilir, para iki kez sayılmaz. İadesi olan harcamanın tutarı, tarihi, türü ve hesabı
değişmez. Bir harcamaya en çok 50 ters kayıt bağlanır.

**Muhasebe değişmezleri** ([ADR 0070](docs/adr/0070-muhasebe-degismezleri.md)). Tutarın
işareti, transferin iki ucu, para biriminin hesapla uyumu gibi kurallar veritabanı
kısıtıdır. Satırlar arası kuralları `php artisan finance:ledger:check` salt okunur
denetler; yükseltmeden önce çalıştırılır.

**Kuruş dağıtımı.** Bir tutar paylara bölünürken artan kuruşu tek sınıf dağıtır
(`MoneyAllocator`); payların toplamı her zaman tutardır
([ADR 0072](docs/adr/0072-kurus-dagitimi.md)).

**Tekrar güvenliği (idempotency).** Kayıt oluşturan `POST` uçları (§7'de **T** ile
işaretli) isteğe bağlı `Idempotency-Key` başlığını kabul eder; `/sms/commit` onu zorunlu
tutar. Aynı anahtarla
aynı gövde tekrar gelirse ilk yanıt `Idempotent-Replayed: true` başlığıyla
yeniden verilir, ikinci kayıt açılmaz. Aynı anahtar farklı gövdeyle gelirse
`422 idempotency_key_reused`, ilk istek hâlâ sürüyorsa
`409 idempotency_in_progress` döner. Başarısız yanıtlar saklanmaz; anahtarlar
24 saat tutulur (`model:prune` saatlik temizler). İstemci her fiş için bir
anahtar üretir, başarıdan sonra yeniler. Web formları aynı korumayı tek kullanımlık
gizli bir alanla sağlar (`SubmitOnce`).

**Bütçe uyarıları (outbox).** Bir gider bütçenin %80 ya da %100 eşiğini
geçtiğinde `budget_alerts` tablosuna işlemle **aynı DB işlemi içinde** `pending`
satır yazılır. Bildirim işlem tamamlandıktan sonra (`afterCommit`) gönderilir;
geri alınan işlem bildirim üretmez. Gönderilemeyenleri her dakika çalışan
`finance:deliver-budget-alerts` komutu yeniden dener (en çok 5 deneme; sonra
`failed` olur ve hata günlüğe yazılır). Satır gönderilmeden önce koşullu UPDATE
ile `sending` olarak sahiplenilir; iki süreç aynı uyarıyı göndermez. Süreç
gönderimden önce çökerse sahiplenme 10 dakika sonra geri alınır, uyarı
kaybolmaz (teslim "en az bir kez").

**Tekrarlayan işlemler.** Kira, maaş ve abonelik gibi kayıtlar kural olarak
tanımlanır (haftalık, aylık, yıllık; aralık ve bitiş tarihi). Her gün 00:10'da
`finance:generate-recurring` vadesi gelen tekrarları normal kayıt yolundan
(denetim kaydı, bütçe uyarısı) işlem olarak yazar; sunucu kapalı kaldıysa
kaçan günleri tamamlar. Tarihler her seferinde başlangıçtan hesaplanır, bu
yüzden 31 Ocak'ta başlayan aylık kural Şubat'ta 28'ine, Mart'ta yeniden
31'ine düşer. Kural satırı kilitlenir ve (kural, tekrar tarihi) tekildir;
aynı tekrar iki kez yazılmaz. Takvim alanları sonradan değişmez; tutar,
hesap, kategori ve bitiş değişikliği yalnızca sonraki tekrarları etkiler.
Durdurulan kural sürdürülünce aradaki tekrarlar yazılmaz; arşivlenmiş
hesabın kuralı bekler.

**Ekstre içe aktarma.** `POST /imports/preview` CSV, Excel
([ADR 0030](docs/adr/0030-excel-ekstre-ice-aktarma.md)) ya da PDF dosyasını saklamadan çözer:
kodlama (UTF-8 ya da Windows-1254), ayraç, banka bilgisi satırlarının
ardındaki başlık, tarih biçimi ve `1.234,56` / `1,234.56` sayı biçimleri
kendiliğinden bulunur; tutar tek sütunda ya da borç/alacak sütunlarında
olabilir. Hesapta aynı gün, tür ve tutarda kayıt varsa satır `duplicate`
işaretlenir (sayarak: hesapta bir, dosyada iki aynı kayıt varsa biri).
Kategori, kullanıcının aynı açıklamaya verdiği son kategoriden önerilir.
`POST /imports` onaylanan satırları tek DB işleminde yazar; bir satır
geçersizse hiçbiri yazılmaz. Kaynak sınırları: CSV en fazla 2 MB, Excel ve PDF
4 MB; kayıt başına 4096 bayt, 50 sütun; metin olmayan dosya reddedilir, ilk 2000 veri
satırından sonrası okunmaz (`truncated`). Kapanmamış tırnak gibi bozuk
dosyalar işlemciyi meşgul etmeden 422 ile döner.

**Düzenli kayıtla eşleşme** ([ADR 0053](docs/adr/0053-duzenli-kayit-eslesmesi.md)).
Düzenli kuralın yazdığı kayıt, ekstrede ya da SMS'te birkaç gün farkla veya zamlı
tutarla gelirse tanınır. Tutar aynıysa satır tekrar sayılır; farklıysa kullanıcı
kaydın tutarını düzeltir, ayrı işlem olarak ekler ya da atlar.

**Değişken faturalar** ([ADR 0054](docs/adr/0054-bekleyen-odemeler.md)). Tutarı her ay
değişen kural işlem yazmaz; günü gelen fatura gerçek tutarını bekler. Tutarı kullanıcı
girer ya da eşleşen ekstre/SMS satırı tamamlar. Takvim ve nakit akışı son üç ödemenin
ortalamasını kullanır. Banka ödemeyi kuralın gününden önce çekerse de ikinci kayıt yazılmaz.

**Abonelikler** ([ADR 0055](docs/adr/0055-abonelikler.md)). `/subscriptions` düzenli
giderlerin aylık ve yıllık yükünü, fiyat geçmişini ve zamları gösterir; yeni fiyat kurala
tek tıkla yazılır. Yılda bir gelen ödemeler `/recurring` sayfasında önerilir.
Kurala iptal için son gün yazılırsa (ücretsiz deneme, yenileme) ödeme hatırlatmasıyla
önceden haber verilir ([ADR 0057](docs/adr/0057-iptal-gunu.md)). Aynı sayfa yükün gelire
oranını, kullanılmayanı kapatmanın yıllık etkisini ve iptalden sonra gelen çekimi gösterir;
uygulama sağlayıcıda bir şey iptal etmez ([ADR 0063](docs/adr/0063-abonelik-merkezi.md)).

**Gider sınıfları** ([ADR 0058](docs/adr/0058-gider-siniflari.md)). `/expense-classes` kategorileri
zorunlu/isteğe bağlı ve sabit/değişken diye ayırır. Uygulama öneri gösterir; kullanıcı
kaydetmeden kullanılmaz.

**Harcama planı** ([belge](docs/spending-plan.md)). `/spending-plan` sonraki gelire kadar günlük
limiti hesaplar. Kart borcu ödeme gününde düşer; gelecek maaş bugünün parası sayılmaz.

**Acil durum fonu** ([belge](docs/emergency-fund.md)). `/emergency-fund` seçilen birikimin zorunlu
giderleri kaç ay karşılayacağını gösterir.

**Finansal sağlık** ([belge](docs/financial-health.md)). `/financial-health` altı bileşenden 0–100
puan üretir. Hesaplanamayan bileşen sıfır sayılmaz. Kredi notu ya da tavsiye değildir. Her ay
`finance:record-health` özeti saklar.

**İçgörüler** ([belge](docs/financial-insights.md)). `/insights` on altı kuralla önemli değişiklikleri
bulur; dış servis kullanmaz. `finance:refresh-insights` günde bir kez çalışır.

**Yıl özeti** ([ADR 0056](docs/adr/0056-yil-ozeti.md)). `/year-review` seçilen yılı önceki
yılla kıyaslar: gelir, gider, aylar, kategoriler, en büyük harcamalar.

**Ekstre şablonları ve PDF** ([ADR 0020](docs/adr/0020-ekstre-sablonlari-ve-pdf.md)).
Önizleme kart ekstresini PDF olarak da okur (biçim içerikten anlaşılır).
PDF'teki metin parçaları konumlarından satır ve sütunlara dizilir; iki
satıra taşan açıklama birleşir, puan sütunu tutar sanılmaz, "dönem borcu"
satırlarla karşılaştırılır (`statement.difference`). İçe aktarmada
kullanılan sütun eşlemesi başlık parmak iziyle şablon olarak öğrenilir:
aynı bankanın sonraki dosyası ayarsız açılır, sütunlar yer değiştirse de
ad ile bulunur; benzer başlıklı dosyaya kullanıcının şablonu uyarlanır.
Açıklamadaki "3/12" taksiti karttaki planla eşleşirse satır tekrar sayılır.
PDF en fazla 4 MB ve 50 sayfadır; şifreli PDF reddedilir, sıkıştırma
bombasına karşı bütün akışların açılmış boyutu önceden sayılır.

**Ayrıştırma yalıtımı** ([ADR 0031](docs/adr/0031-ayristirma-yalitimi.md)).
PDF ayrı bir PHP alt sürecinde ayrıştırılır: Laravel başlatılmaz, gizli
ortam değişkenleri geçmez, kabuk ve ağ kapalıdır; bellek, gerçek süre ve
çıktı sınırını aşan süreç öldürülür, kullanıcı 422 alır, web süreci
etkilenmez. Tüm kullanıcılar için aynı anda en fazla N dosya ayrıştırılır
(`flock` yuvaları; süreç ölse de kilit kendiliğinden düşer); kota doluysa
503 ve `Retry-After` döner. Excel'in ham kopyası ayrı ve yalnızca sahibine
açık bir dizinde tutulur; geride kalan dosyayı süre bazlı görev siler.

**SMS ile kayıt** ([ADR 0021](docs/adr/0021-sms-ile-kayit.md)). Banka
SMS'i `/sms` sayfasına yapıştırılır ya da Android'de "Paylaş → Finance
Master" ile gönderilir. Sunucu SMS'i bankadan bağımsız, tek geçişli bir
sözcükleyici ve kelime düzeyinde sözlükle çözer: sınıf (harcama, iade,
gelen/giden para, iptal), tutar (bakiye ve limit dışlanır), kartın son
dört hanesi (hesapla eşlenir), tarih, taksit ve işyeri. Önizlemede her
alan düzeltilebilir; kayıtta kullanılan eşleme o bankanın SMS biçimi için
öğrenilir. İptal SMS'i harcamayı silmez, ters kayıt yazar. Doğrulama kodu SMS'i
reddedilir ve hiçbir yere yazılmaz; kart ödemesi ve nakit çekim kaydedilmez. SMS metni saklanmaz: yalnızca
kullanıcıya özel HMAC izi tutulur (aynı SMS ikinci kez kaydedilemez) ve
istek gövdesi günlüğe yazılmaz. Ekstre içe aktarıldığında SMS'le girilen
kayıt ±1 gün içinde tanınır ve tekrar sayılır.

**Hedef katkıları.** Hedefin biriken tutarı elle yazılmaz, katkıların
toplamıdır: artı katkı hedefe ayrılan, eksi katkı geri alınan tutardır.
Katkı ve toplam, hedef satırı kilitlenerek aynı DB işleminde yazılır; toplam
eksiye düşemez. Katkı hesap bakiyesini değiştirmez; para gerçekten birikim
hesabına taşınıyorsa transfer ayrıca girilir. Yanıtta son üç ayın aylık
ortalaması (açılış birikimi hariç) ve bu hızla son tarihe yetişilip
yetişilmeyeceği (`on_track`) bulunur.

**Hedefe otomatik birikim.** Her hedefe bir plan kurulabilir: her ay seçilen
günde (1–28) sabit tutar ya da önceki ayın gelirinin yüzdesi hedefe ayrılır;
kaynak ve birikim hesabı seçilirse aynı tutar transferle de taşınır. Her gün
06:00'da `finance:run-goal-autosaves` vadesi gelen planları çalıştırır. Tutar
hedefte kalanı aşmaz, hedefe ulaşınca plan durur; kaynak bakiyesi yetmezse o
ay atlanır. Plan, hedef ve hesaplar kilitlenir; bir ay iki kez ayrılmaz
(ADR 0025).

**Projeler** ([ADR 0066](docs/adr/0066-projeler.md)). Tatil, araba, ev gibi bir amacın
kategorilere dağılan giderleri tek toplamda görünür; kategori, bütçe ve raporlar değişmez.
İşlemler projeye tek tek, topluca, kategori kuralıyla ya da düzenli ödemeyle bağlanır
([ADR 0067](docs/adr/0067-projeye-baglama.md)). İsteğe bağlı proje bütçesinde kalan tutar ve
günlük pay görünür; `finance:check-project-budgets` 15 dakikada bir %80 ve aşım için bir kez
uyarır, sürekli projede ayda bir ([ADR 0068](docs/adr/0068-proje-butcesi.md)).

**Olağandışı harcama uyarısı.** Her 15 dakikada `finance:scan-spending` yeni
giderleri birincil anahtar üzerinde ilerleyen bir imleçle tarar; elle, SMS ve
içe aktarma yolu (toplu insert) aynı şekilde görülür. Bir gider, aynı kategori
ve para birimindeki son 180 günün giderlerinin ortancası ve ortanca mutlak
sapmasıyla (MAD) kıyaslanır: en az 8 geçmiş gider, ortancanın en az 2 katı ve
değiştirilmiş z puanı 3,5'in üstündeyse uygulama içi bildirim gelir.
Tekrarlayan işlemler ve taksitler sayılmaz; her işlem bir kez uyarılır.
Ayarlar'dan kapatılabilir (ADR 0026).

**Düzenli ödemeden kural önerisi.** Her sabah `finance:suggest-recurring` yeni
kayıtları imleçle okur ve yalnızca yeni kayıt gelen hesaplarda düzenli ödeme
tespitini çalıştırır. Bir seri bu kayıtla düzenli hâle geldiyse (abonelik,
fatura, kira, maaş) "Tekrarlayan işlem olarak ekleyelim mi?" bildirimi gelir;
her seri bir kez. Düzenli işlemler sayfasında "Ekle" kuralı tek tıkla kurar:
tutar, hesap ve ilk tarih sunucuda kayıtlardan hesaplanır. Gizlenen öneri
sunucuda saklanır, bir daha gelmez. Ayarlar'dan kapatılabilir (ADR 0027).

**Kişisel enflasyon.** Resmî TÜFE'nin 13 ana grubu için aylık değişim
`cpi_rates` tablosunda tutulur: TCMB EVDS'den her gün 11:00'de çekilir
(`finance:fetch-cpi`, `EVDS_API_KEY` gerekir) ya da TÜİK verisinden hazırlanan
CSV ile yüklenir (`finance:import-cpi dosya.csv`; tek hatalı satırda hiçbir şey
yazılmaz). Her kategori addan tahminle bir TÜFE grubuna bağlanır, kullanıcı
Enflasyon sayfasında değiştirebilir. Son 12 ayın giderleriyle Laspeyres
endeksi hesaplanır: grup katkıları, aylık seyir, alım gücü (dönem başındaki
1.000 ₺'nin bugünkü değeri, gelirin reel değişimi), hedeflerin vadedeki
enflasyonlu karşılığı ve gelecek ay için bütçe önerisi. Yeni TÜFE açıklanınca
11:30'da kişisel ve resmî oran bildirilir; Ayarlar'dan kapatılabilir
([ADR 0028](docs/adr/0028-kisisel-enflasyon.md)).

**Altın ve döviz.** Altın türleri, gümüş ve 9 döviz dakikada bir ücretsiz kaynaktan
alınır (`finance:fetch-rates`, anahtar gerekmez), `market_rates` tablosunda sembol başına tek
satır tutulur. Kaynak 30 dakika susarsa başlıca dövizler TCMB'den gelir. Sayfalar
dış kaynağa hiç gitmez; açık sekme çerezsiz bir parçayla yenilenir (ADR 0034).

**Hisseler.** Borsa İstanbul hisselerinde kod ya da adla arama (`/stocks`). Liste haftada bir
OpenFIGI'den alınır (`finance:sync-stocks`, anahtar gerekmez); fiyat içermez. Varsayılan
olarak kapalıdır: `STOCKS_ENABLED=true` (ADR 0077). Bölüm yalnızca izleme içindir: fiyat grafiği
TradingView'in sayfasında açılır, borsa kavramları anlatılır, alış ve satış kaydı tutulmaz (ADR 0081).

**Akıllı öneriler.** Kategori önerisi (`App\Services\Categorization`)
kullanıcının son 1000 kaydından öğrenir: aynı açıklama, yazılanla başlayan
açıklama (en az 3 harf) ya da aynı ilk kelime, bu sırayla; her adımda önce aynı
türdeki kayıtlar. Açıklamalar karşılaştırılmadan önce küçük harfe çevrilir,
rakam ve noktalama atılır, i/ı/İ/I birleştirilir. Elle kayıtta ve ekstre içe
aktarmada aynı kurallar kullanılır (içe aktarmada önek eşleşmesi yok).
Düzenli ödeme tespiti (`RecurringDetector`) son 200 günün kurala bağlı
olmayan kayıtlarını hesap, tür ve açıklamaya göre gruplar; en az üç kaydı
olan, aralarındaki sürelerin ortancası aylık (26-35 gün) ya da haftalık (6-8
gün) olan, tutarı iki katından fazla oynamayan ve hâlâ süren seriler önerilir.
Taksitler (plandan yazılan kayıtlar) zaten planlı olduğu için seriye
girmez. Bir kez erken ya da geç ödeme seriyi bozmaz. Aynı açıklamalı ya da aynı
kategoride benzer tutarlı (±%20) bir kuralı olan seri önerilmez.

**Kredi kartı ve taksit.** Kart hesabına kesim günü (1–31; kısa ayda son gün),
son ödeme için kesimden sonraki gün sayısı (varsayılan 10) ve isteğe bağlı limit
girilir. Son ödeme günü istenirse hafta sonu ve resmî tatilden sonraki iş gününe
kayar. Ayar değiştiği günden itibaren geçerlidir, kesilmiş ekstre değişmez
([ADR 0073](docs/adr/0073-kart-dongusu.md)). Ödemeler en eski borçtan başlayarak
düşer ([ADR 0069](docs/adr/0069-kart-odeme-dagitimi.md)).
Taksitli alışveriş (2–36 taksit) plan olarak kaydedilir; taksitler önceden
borç yazılmaz. 1. taksit alışveriş günü, sonrakiler alışverişin girdiği
ekstrenin kesim gününden itibaren her ay yazılır; artan kuruş ilk taksite
eklenir. Her gün 00:15'te `finance:post-installments` vadesi gelen taksitleri
normal kayıt yolundan yazar; (plan, taksit no) tekildir ve plan satırı
kilitlenir. Erken kapama kalan taksitleri bugün yazar, iptal gelecektekileri
durdurur, silme planın yazdığı işlemleri de siler. `/cards` her kart için
borcu, kullanılabilir limiti (limit − borç − bekleyen taksitler), son ve
açık ekstreyi ve 12 aylık taksit takvimini gösterir. Asgari ödeme ve faiz
modellenmez (ADR 0018). Kart sayısı ne olursa olsun dönem toplamları tek
"kart × gün" sorgusundan önek toplamlarıyla hesaplanır; zamanlayıcı planı
taksit başına değil, bir kez kaydeder. `--date` yalnızca geçmiş ya da bugünkü
bir gün alır (geri doldurma); gelecek taksit erken yazılamaz. Kullanıcı başına
en çok 300 aktif plan.

**Ödeme hatırlatıcı.** Kullanıcı Ayarlar'da son ödemeden kaç gün önce haber
almak istediğini seçer (kapalı, 1, 2, 3, 5, 7; varsayılan 3). Her gün 08:30'da
`finance:send-payment-reminders` kart son ödemelerini, kart dışı hesaplardan
tekrarlayan giderleri, kredi taksitlerini, kişilere borçları ve aboneliklerin son
iptal gününü tek bir özet bildirimle (e-posta ve uygulama içi) hatırlatır. Taksitler ve kartla ödenen abonelikler ekstrenin içinde olduğu
için ayrıca sayılmaz; kesimden sonra ödenmiş ekstre hatırlatılmaz, kısmen
ödenmişse kalan yazılır. Her ödeme bir kez hatırlatılır (ADR 0024).

**Kategori kuralları.** Kullanıcı "açıklamasında migros geçen giderler
Market'e, adı Migros olsun" gibi kurallar yazar: açıklama içerir / ile başlar /
aynısı; isteğe bağlı tür, hesap ve tutar aralığı. Kurallar öncelik sırasıyla
denenir, ilk uyan kazanır. Karşılaştırmada büyük/küçük harf, Türkçe harf
farkları (ş/s, ı/i), rakam ve noktalama yok sayılır; kelimeler bütün olarak
eşleşir. Kurallar ekstre önizlemesinde ve kayıt fişindeki öneride geçmişten
önce gelir. Eşleştirme kelime dizinlidir: kurallar ilk kelimelerine göre
dizinlenir, satır başına maliyet kural sayısıyla büyümez. Var olan kayıtlara
uygulama önce önizlenir; sonra tek işlemde, kilit altında yeniden denetlenerek,
her kayıt için denetim satırıyla ve bütçe uyarılarıyla toplu yazılır (ADR 0019).

**Takvim ve nakit akışı.** İkisi de yalnızca okur ve aynı planlanan kalem
listesini (`App\Services\Planning\PlannedItems`) kullanır: durdurulmamış,
aktif hesaptaki tekrarlayan kuralların henüz yazılmamış tekrarları ve aktif
taksit planlarının bekleyen taksitleri, kredi taksitleri ve günü belli elden
borçlar. Vadesi
geçmiş ama zamanlayıcının henüz yazmadığı tekrar bugüne düşer. Takvim ayın
her günü için gerçekleşen gelir/gider toplamını (para birimine göre),
planlanan tekrarları, taksitleri, kart son ödeme günlerini ve hedef son
tarihlerini verir. Nakit akışı tahmini her
para birimi için ayrı hesaplanır: aktif hesapların bugünkü bakiyesine
planlanan kalemler gününde eklenir, kurala bağlı olmayan günlük harcama ise
son üç tam ayın günlük ortalamalarından çıkarılır (beklenen çizgi ortanca
ay, aralık en düşük ve en yüksek ay). Düzensiz gelirler tahmine girmez. Kart
harcaması yapıldığı gün değil, ekstrenin son ödeme gününde düşer; dönemden sonraya
kalan borç ayrıca yazılır ([ADR 0074](docs/adr/0074-nakit-akisinda-kart.md)).

**Senaryolar.** "Ya olursa" değişiklikleri (peşinat, kredi taksidi, maaşın
durması…) nakit akışı tahmininin üstüne fark olarak eklenir; gerçek kayıtlara
yazılmaz. Her gider için eksiye düşmeden en çok ne kadar harcanabileceği ve en
erken ne zaman yapılabileceği hesaplanır ([ADR 0035](docs/adr/0035-finansal-senaryolar.md)).
On iki hazır şablon vardır; sonuç hedeflere ve acil durum fonuna etkisini de gösterir
([ADR 0064](docs/adr/0064-senaryo-sablonlari.md)).

**Net varlık.** Ay sonu bakiyeleri saklanmaz, hareketlerden hesaplanır
(`App\Services\NetWorth`). Ev, araç, kredi gibi kalemlerin tarihli değerleri elle
yazılır. İki ay arasındaki fark gelir − gider, kalan taksitler, değer güncellemesi,
kur farkı ve yeni/kapanan kalemlere tam olarak bölünür. Geçmiş, o günün kuruyla
çevrilir; eksik ay sonlarını `finance:backfill-rates` TCMB arşivinden tamamlar
([ADR 0036](docs/adr/0036-net-varlik.md)). Hesaplardan ödenen borç anaparası toplamın dışında
ayrıca yazılır ([ADR 0075](docs/adr/0075-net-varlikta-borc-azalmasi.md)).

**Banka hesap mutabakatı.** Harekete "bankada göründü" işareti yazılmaz;
tamamlanan mutabakat, gün ve kayıt numaralarıyla neyi kapsadığını bilir. Onaylı
bir kayıt değişirse sapma görünür. Fark çıkınca `DiscrepancyFinder` onu kuruşu
kuruşuna açıklayan hareketleri sınırlı bir aramayla bulur
([ADR 0037](docs/adr/0037-banka-mutabakati.md)).

**Devreden bütçeler.** Kategori başına yalnızca devir kuralı saklanır; önceki
dönemlerden gelen tutar bütçelerden ve harcamalardan hesaplanır. Geçmiş bir gider
düzeltilince sonraki dönemler de düzelir
([ADR 0041](docs/adr/0041-devreden-butceler.md)).

**Borçlar.** Kredinin aylık oranı çekilen tutar, taksit ve taksit sayısından
bulunur. Her gün 00:20'de `finance:post-loans` vadesi gelen taksiti yazar: anapara
transferdir, yalnızca faiz ve vergi giderdir. Kişilerle borç da gelir ya da gider
sayılmaz ([ADR 0043](docs/adr/0043-borc-ve-krediler.md)).

**Almadan önce dene.** Taksitli alışverişin aylara göre yükü, kart limiti ve
bakiye üzerindeki etkisi kayıt oluşturmadan hesaplanır. Kart ödemeleri ekstrenin
son ödeme gününde düşülür; vade farkı aylık faiz oranına çevrilir
([ADR 0042](docs/adr/0042-taksit-denemesi.md)).

**Borçtan çıkış planı.** Kart borcu yalnızca asgari ödenirse ve ayda belli bir tutar
ödenirse ay ay yürütülür; bitiş ayı, faiz ve vergi karşılaştırılır. Yapılandırma
vadeleri de gösterilir. Seçilen plan izlenir: her ay gerçek
borçla karşılaştırılır ve Harcama Planım kart için o tutarı ayırır. Yasal oranlar `CardRules` ve `Restructuring` sınıflarındadır,
değişince elle güncellenir
([ADR 0084](docs/adr/0084-kart-borcu-plani.md)).

**Kira artışı.** Düzenli ödemeden seçilen kiranın yenileme günü ve yasal tavanı,
saklanan aylık TÜFE verisinden hesaplanır. İstenen kira tavanla karşılaştırılır;
hiçbir tutar kendiliğinden değişmez
([ADR 0085](docs/adr/0085-kira-artisi.md)). Yenileme gelince düzenli ödeme onayla yeni
tutara geçer ([ADR 0088](docs/adr/0088-yeni-kiraya-gecis.md)).

**Garanti ve iade takibi.** Ürünün teslim gününden iadenin ve garantinin son günü
hesaplanır; tamirde geçen süre garantiye eklenir. Kayıtlı bir harcamadan da eklenir
([ADR 0086](docs/adr/0086-garanti-ve-iade-takibi.md)). Bu günler ve kira yenilemesi takvimde görünür,
önceden hatırlatılır ([ADR 0087](docs/adr/0087-kira-ve-garanti-hatirlatmasi.md)).

**Gün takibi.** Altın ya da para gününün dönemleri işaretlenir; kullanıcının alacağı ya da borcu bu
işaretlerden tam sayıyla hesaplanır, saklanmaz ([ADR 0093](docs/adr/0093-gun-takibi.md)). İstenirse verilen
para hesaptan düşer, alınan altın portföye girer; kalan alacak ya da borç net varlığa, toplanma günleri takvime ve
hatırlatmalara girer ([ADR 0094](docs/adr/0094-gun-takibi-hesap-ve-net-varlik.md)).

**Araçlar.** MTV, muayene, egzoz ölçümü, trafik sigortası ve kaskonun son günleri izlenir,
takvimde görünür ve önceden hatırlatılır. Aracın gideri yeniden yazılmaz: aylık maliyet bağlanan
sürekli projeden okunur ([ADR 0089](docs/adr/0089-araclar-ve-son-gunleri.md)). Yakıt giderine litre ve
kilometre yazılırsa 100 km'deki tüketim ve kilometre başına maliyet hesaplanır
([ADR 0090](docs/adr/0090-yakit-ve-kilometre.md)).

**Altın ve döviz portföyü.** Yalnızca alış ve satışlar saklanır; miktar, ağırlıklı
ortalama maliyet, değer ve kâr kayıtlardan tam sayıyla hesaplanır. Hesaba bağlanan
alış gider değil, karşı ucu boş bir transferdir
([ADR 0040](docs/adr/0040-altin-doviz-portfoyu.md)).

**Maaş gününe göre bütçe.** Dönemler saklanmaz, kullanıcının kuralından
(`BudgetPeriods`) hesaplanır; bütçe satırları ve takvim ayına göre raporlar
değişmez ([ADR 0039](docs/adr/0039-maas-gunune-gore-butce.md)).

**İşlem bölme.** Bankadaki tek hareket tek kayıt kalır; yalnızca başka kategoriye
ayrılan paylar saklanır, kalan ana kategorinindir. Paylar ile tutar arasında
kuruş farkı oluşamaz ([ADR 0038](docs/adr/0038-islem-bolme.md)).

**Denetim kaydı.** İşlem, transfer, hesap, bütçe, hedef, kredi, taksit planı ve kural gibi
finansal kayıtlardaki her oluşturma/değişiklik/silme `audit_logs` tablosuna önceki ve sonraki değerlerle
(yalnızca değişen alanlar) yazılır. Kayıt değişiklikle aynı DB işlemindedir ve
yalnızca eklenebilir: model güncelleme ve silmeyi reddeder. İstek kimliği
(`request_id`) de saklanır; hata yanıtlarındaki kimlikle eşleştirilebilir.

---

## 3. Teknoloji Yığını

Kesin sürümler `composer.lock` ve `package-lock.json` dosyalarındadır; Dependabot haftalık yükseltir.

### Arka uç

| Katman | Teknoloji | Sürüm |
|--------|-----------|-------|
| Dil | PHP | `^8.3` (CI: 8.3 ve 8.4) |
| Çatı | Laravel | `^13.0` |
| API kimliği | Laravel Sanctum | `^4.3` |
| API belgesi | dedoc/scramble (OpenAPI) | `^0.13` |
| PDF okuma | smalot/pdfparser (alt süreçte) | `~2.15` |
| Test | PHPUnit, Mockery, Faker, Collision | `^12.5`, `^1.6`, `^1.23`, `^8.6` |
| Statik analiz, biçim | Larastan (seviye 5), Laravel Pint | `^3.15`, `^1.13` |
| Yalnızca geliştirme | Telescope, Pail, Tinker, Sail | — |

### Blade arayüzü (varsayılan)

| Katman | Teknoloji | Sürüm |
|--------|-----------|-------|
| Sayfalar | Laravel Blade, sunucuda çizilir | — |
| Etkileşim | Alpine.js (CSP yapımı, `eval` yok) | `^3.17` |
| Biçem | Tailwind CSS | `^4.3` |
| Derleme | Vite, laravel-vite-plugin | `^8.4`, `^3.2` |
| Yazı tipi, simge | Public Sans, Source Serif 4; lucide-static | — |
| Grafik | Sunucuda çizilen SVG, kitaplık yok | — |

Paketlerin hepsi yalnızca derlemede gerekir; sunucuda Node.js bulunmaz.

### Mobil uygulama (`mobile/`)

Expo SDK 58, React Native 0.88, expo-router, TanStack Query, use-intl; TypeScript 6.

### Next.js istemcisi (`finance-master-frontend/`, isteğe bağlı)

Next.js 16 (App Router), React 19, TanStack Query 5, next-intl 4, Tailwind CSS 4, Axios; TypeScript 5.
Grafikler elle çizilmiş SVG'dir.

### Veritabanı ve altyapı

| Katman | Teknoloji | Not |
|--------|-----------|-----|
| Veritabanı | MySQL 8+ ya da MariaDB 10.6+ | CI ikisinde de çalışır; SQLite desteklenmez (§5.6) |
| Önbellek, oturum, kuyruk | `database` sürücüsü | Redis gerekmez |
| Docker yığını | FrankenPHP, MySQL 8.4 | §5.7, ADR 0016, 0044 |
| Paylaşımlı sunucu | cPanel, tek cron | §5.9, ADR 0033 |
| Yedek | `mysqldump` + `tar`, libsodium ile şifreli | §5.8 |

---

## 4. Güvenlik

### Uygulanan önlemler

- **Kimlik doğrulama** — Blade arayüzü ve Next.js istemcisi HttpOnly oturum
  çerezi kullanır; mobil ve diğer istemciler `POST /api/v1/login` yanıtındaki
  Bearer belirteciyle çağırır. Belirteç 30 gün geçerlidir
  (`SANCTUM_TOKEN_EXPIRATION`, dakika).
- **Yetki** — her kayıt sahibine bağlıdır (`app/Policies`); başka
  kullanıcının kaydı 403 değil 404 döner.
- **Doğrulama** — bütün girdiler `app/Http/Requests` altındaki kurallardan geçer.
- **Brute-force throttle** — `POST /api/v1/login` için (adres + IP) başına
  dakikada 5 ve IP başına dakikada 20 deneme; `POST /api/v1/register` için
  `throttle:10,1`. Sınırlayıcılar `AppServiceProvider` içinde adlandırılmıştır.
- **Sızmış parola denetimi** — Kayıt, parola değiştirme ve sıfırlamada
  parola Have I Been Pwned veritabanında aranır; sızıntıda görülmüş parola
  reddedilir. Yalnızca SHA-1 özetinin ilk 5 karakteri gönderilir
  (k-anonimlik), parola sunucudan çıkmaz. Servis 3 saniyede yanıt vermezse
  kayıt engellenmez. Kapatmak için `PASSWORD_BREACH_CHECK=false`.
- **Gizlilik bildirimi (KVKK)** — `/gizlilik` sayfası hangi verinin neden
  işlendiğini, saklama sürelerini, paylaşılan hizmetleri, çerezleri ve
  hakları anlatır; kayıt sayfasından ve Profil'den bağlantı verilir.
  Hesap silme adımları herkese açık `/hesap-silme` sayfasındadır.
  Veri sorumlusu adresi `PRIVACY_CONTACT` ile verilir (Next.js istemcisinde
  derleme anında `NEXT_PUBLIC_PRIVACY_CONTACT`).
- **Parola sıfırlama** — `POST /forgot-password` adres kayıtlı olsun olmasın
  aynı yanıtı verir, bağlantıyı kuyrukta hazırlar (süre farkı yok) ve adres
  başına saatte 5 istekle sınırlıdır. Bağlantı 60 dakika geçerli, tek
  kullanımlıktır; veritabanında yalnızca özeti durur. Sıfırlama bütün
  oturumları kapatır, oturum açmaz, iki adımlı doğrulamayı kapatmaz.
  Ayrıntı: [ADR 0013](docs/adr/0013-parola-sifirlama.md).
- **İki adımlı doğrulama (TOTP)** — Profil sayfasından açılır; yaygın
  doğrulayıcı uygulamalarla çalışır. Gizli anahtar `APP_KEY` ile şifreli,
  8 kurtarma kodu yalnızca özetiyle saklanır. Aynı kod iki kez kabul
  edilmez; girişteki doğrulama belirteci 5 dakika ve 5 deneme geçerlidir.
  Açma, kapama ve kurtarma kodu kullanımı denetim kaydına yazılır,
  kullanıcıya e-posta gider. Ayrıntı:
  [ADR 0014](docs/adr/0014-iki-adimli-dogrulama.md).
- **Veri dışa aktarma ve hesap silme (KVKK/GDPR)** — Profil sayfasından
  bütün veri tek JSON dosyası olarak indirilir. Mevcut parola istenir;
  saatte en fazla 3 indirme yapılabilir, her indirme denetim kaydına yazılır
  ve e-postayla bildirilir. Dosya akışla yazılır, bellek kullanımı kayıt
  sayısına bağlı değildir. Parola özeti, belirteçler ve 2FA anahtarı dosyaya
  girmez.

  Hesap silme için parola istenir; 2FA açıksa kod da. Hesap 7 gün sonra
  silinir; bu sürede e-postayla haber verilir ve kullanıcı iptal edebilir.
  Silme tek veritabanı işlemindedir ve testi şemadaki bütün `user_id`
  tablolarını tarar. Günlük dosyalarında kalanlar ve saklama süreleri:
  [ADR 0015](docs/adr/0015-veri-disa-aktarma-ve-hesap-silme.md).
- **Şifreli otomatik yedek** — Veritabanı ve yüklenen dosyalar her gün
  açık anahtarla şifrelenir (libsodium). Sunucuda gizli anahtar durmaz:
  sunucu ya da yedek deposu ele geçirilse bile yedekler okunamaz.
  Değiştirilmiş, kesilmiş ya da yarım yedek reddedilir. Geri yükleme önce
  her şeyi doğrular, canlı veriden önce güvenlik yedeği alır; prova ayrı
  veritabanında yapılır. Ayrıntı:
  [ADR 0016](docs/adr/0016-docker-ve-sifreli-yedekleme.md).
- **Docker** — Arayüz ve API tek kaynaktan sunulur (CORS gerekmez).
  Kök olmayan kullanıcı; yalnızca `index.php` çalışır, yüklenen dosyalar asla
  PHP olarak çalışmaz; `Server`/`X-Powered-By` başlıkları gönderilmez.
  Web sunucusu günlüğüne adresin sorgu bölümü (belirteç, e-posta, arama) ve
  istek başlıkları yazılmaz (ADR 0044). Ters vekil arkasında
  yalnızca `TRUSTED_PROXIES` adreslerinin `X-Forwarded-*` başlıklarına
  güvenilir.
- **CSRF** — Bütün web formları ve çerezli API istekleri belirteç ister.
- **Oturum kuralı** — Parola değişince ya da iki adımlı doğrulama açılıp
  kapanınca öteki cihazlar kapanır; web ve API'de aynıdır
  ([ADR 0049](docs/adr/0049-oturum-kurali.md)).
- **Uygulama kilidi (mobil)** — Açılışta ve bir dakikadan uzun arkada kalınca yüz, parmak izi ya da ekran şifresi
  sorulur; doğrulamayı telefon yapar. Anlık bildirimde tutar ve ad bulunmaz
  ([ADR 0083](docs/adr/0083-anlik-bildirim-ve-uygulama-kilidi.md)).
- **Gizlilik modu** — Açıkken tutarların rakamları sayfaya hiç yazılmaz
  ([ADR 0050](docs/adr/0050-gizlilik-sinirlari.md)).
- **Giriş hatası** — Yanlış kimlik bilgisinde tek tip mesaj; hesabın var olup
  olmadığı söylenmez. Parolalar bcrypt ile saklanır (`BCRYPT_ROUNDS=12`).
- **E-posta değişikliği doğrulaması** — `PUT /profile` adresi hemen
  değiştirmez: mevcut parola istenir, yeni adrese 60 dakika geçerli tek
  kullanımlık bağlantı, eski adrese bilgi e-postası gider. Veritabanında
  yalnızca bağlantı belirtecinin SHA-256 özeti saklanır. Onayda adres
  değişir, tüm oturumlar kapatılır ve eski adrese bildirim gider. Doğrulama
  sayfası belirteci adres çubuğundan siler, `Referrer-Policy: no-referrer`
  ve `noindex` kullanır. Onay uç noktası `throttle:6,1` ile sınırlıdır.
- **CORS** (yalnızca Next.js istemcisi ve mobil uygulamanın tarayıcı önizlemesi için) — `config/cors.php` izinli kaynakları `CORS_ALLOWED_ORIGINS`
  ortam değişkeninden okur (varsayılan `localhost:3000,localhost:3001`),
  `supports_credentials: true`; SPA için stateful Sanctum domain'leri
  `SANCTUM_STATEFUL_DOMAINS` ile verilir. Çerezli isteklerde joker kullanılmaz.
- **Güvenlik başlıkları** — Bütün API yanıtları (401/422 dâhil)
  `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`,
  `Referrer-Policy: no-referrer` ve `Content-Security-Policy: default-src 'none';
  frame-ancestors 'none'` taşır. Oturumlu yanıtlar `Cache-Control: no-store`
  ile hiçbir önbellekte saklanmaz; HTTPS'te HSTS gönderilir. Sayfalar çerçeve
  içine alınamaz, kamera/mikrofon/konum izinleri kapalıdır
  (`WebSecurityHeaders`).
- **CSP (nonce)** — Her sayfa isteğine rastgele bir nonce üretilir;
  `script-src 'nonce-…' 'strict-dynamic'` yalnızca o nonce'u taşıyan betikleri
  çalıştırır. Sayfaya HTML ya da betik sızsa bile (XSS) çalışmaz; satır içi olay
  işleyicileri (`onerror=` …) engellenir, `eval` yoktur. `object-src`,
  `base-uri` ve `frame-ancestors` kapalıdır. Next.js istemcisinde aynı kuralı
  `src/proxy.ts` uygular ve CI `scripts/check-csp.mjs` ile denetler. Ayrıntı:
  [ADR 0017](docs/adr/0017-on-yuz-csp.md).
- **Günlükte gizleme** — API günlüğü giriş, kayıt, parola, iki adımlı
  doğrulama ve e-posta onayı isteklerinin gövdesini hiç yazmaz; diğer
  yollarda `password*`, `token`, `code`, `recovery_code`, `challenge`,
  `secret` alanları `[REDACTED]` olur.
- **İşletim izleme** — Zamanlanmış görev ve kuyruk hataları
  `OPS_ALERT_EMAIL`'e bildirilir; `php artisan finance:ops:check` gecikmiş
  görevleri, başarısız işleri ve eski yedeği bulur, sorun varsa sıfırdan
  farklı çıkış koduyla biter (dış izleme için). Saklama süreleri ve CI
  kuralları: [ADR 0023](docs/adr/0023-isletim-izleme-ve-saklama.md).
- **Demo modu** — Her ziyaretçiye ayrı, geçici hesap; ortak demo parolası
  yoktur. Demo hesabı e-posta, parola, fotoğraf ve iki adımlı doğrulamayı
  değiştiremez, veri dışa aktaramaz ve silme isteyemez; ona e-posta gitmez; IP başına ve toplam kapasite sınırı vardır. Ayrıntı:
  [ADR 0012](docs/adr/0012-demo-modu.md).

### Açık riskler

Bilerek açık bırakılan riskler ve öneriler (sızıntı denetiminin dış servise bağlılığı, CSP'deki stil ödünü,
diskteki veritabanı …) önem sırasıyla
[tehdit modelinin 5. bölümündedir](docs/tehdit-modeli.md#5-bilerek-açık-bırakılan-riskler-ve-öneriler).
Canlıya almadan önce aynı belgedeki denetim listesi uygulanmalıdır.

---

## 5. Kurulum ve kullanım

### 5.1 Gereksinimler

- **PHP 8.3+** (`pdo_mysql` eklentisi yüklü)
- **Composer 2.x**
- **Node.js 22.18+** (arayüz varlıklarını derlemek, mobil uygulama ve Next.js istemcisi için; CI ve Docker Node 22 kullanır)
- **MySQL 8+** ya da **MariaDB 10.6+**
- **Yedekleme için:** PHP `sodium` eklentisi, `mysqldump`/`mysql` (ya da
  `mariadb-dump`/`mariadb`) ve `tar`. Windows'ta `php.ini` içinde
  `;extension=sodium` satırının başındaki `;` kaldırılır. Eklenti yoksa
  yedek testleri atlanır; tek seferlik çalıştırma için
  `php -d extension=sodium vendor/bin/phpunit` kullanılabilir.
- **Docker ile çalıştırmak için:** Docker Engine 24+ ve Compose v2 (§5.7)

### 5.2 Kurulum

```bash
git clone https://github.com/Veysel440/FinanceMaster.git
cd FinanceMaster

composer install
cp .env.example .env
php artisan key:generate

# .env içinde DB_DATABASE, DB_USERNAME, DB_PASSWORD doldurulduktan sonra:
php artisan migrate
php artisan db:seed --class=CategorySeeder

npm install                 # Blade arayüzünün varlıkları (Vite)
composer dev                # sunucu, kuyruk, günlük ve Vite birlikte
# → http://localhost:8000
```

`composer dev` yerine yalnızca `php artisan serve` kullanılacaksa varlıklar bir
kez `npm run build` ile derlenir; yoksa sayfalar "Vite manifest not found" verir.

### 5.3 Arayüz, istemciler ve kullanım

#### 5.3.1 Arayüz kullanımı

Bütün sayfalar menüdeki sekiz bölümden açılır; telefonda alttaki "Menü" düğmesindedir.

**Genel**

- **Dil:** arayüz Türkçe ve İngilizcedir. Oturumda Ayarlar'daki dil, giriş
  sayfasında tarayıcının dili ya da sağ üstteki TR/EN seçimi geçerlidir. Metinler
  `resources/lang/{tr,en}` altında sayfa başına bir dosyadadır.
- **Kısayol:** `N` her sayfadan yeni kayıt formunu açar. Yazı alanındayken devre dışıdır.
- **Gizlilik modu:** göz simgesi tutarları `₺•••` olarak gösterir; rakamlar sayfaya
  hiç yazılmaz. Tercih tarayıcıdaki çerezde durur.
- **Tema:** açık, koyu ya da sistem.
- **İlk giriş:** yeni kullanıcı `/welcome` adımlarıyla karşılanır (para birimi,
  ilk hesap, ilk kayıt, ilk bütçe); her adım atlanabilir.
- **Genel bakış:** "Bugün" bölümü bugün harcanabilecek tutarı ve yaklaşan ödemeleri
  gösterir; altında ayın özeti, günlük harcama ve bütçeler vardır.

**Para hareketleri**

- **Kayıt:** açıklama yazılırken kategori geçmiş kayıtlardan seçilir; elle seçilmişse
  öneri yalnızca yanında görünür. "Kategorilere böl" tek fişi birden çok kategoriye
  ayırır. İşlem listesinden harcamanın tümü ya da bir bölümü iade edilir; liste
  filtreleriyle CSV ya da Excel olarak indirilir.
- **Kartlar:** `/cards` kart başına limit çubuğunu, son ve açık ekstreyi, taksit
  planlarını (erken kapama, iptal, silme) ve 12 ayın taksit yükünü gösterir. Kesim günü
  ve limit Hesaplar'da kart düzenlenirken girilir. "Almadan önce dene" taksitli bir
  alışverişin aylara, limite ve bakiyeye etkisini kayıt oluşturmadan hesaplar; "Borçtan
  çıkış planı" kart borcunun ne zaman biteceğini ve ne kadar faiz tutacağını gösterir.
- **Borçlar:** `/debts` kredilerin kalan borcunu, bitişini ve faizini, kişilerle
  borçları gösterir; "Fazladan ödersem?" kaç ay ve ne kadar faiz kazanılacağını hesaplar.
- **Mutabakat:** Hesaplar'daki "Mutabakat yap" bağlantısı hesabın bakiyesini
  bankadakiyle karşılaştırır ve farkın nedenini arar.
- **Takvim:** `/calendar` gerçekleşen gelir ve giderleri, yaklaşan düzenli işlemleri,
  taksitleri, kart son ödeme günlerini ve hedef son tarihlerini gün gün gösterir.

**Planlama**

- **Harcama planı:** `/spending-plan` sonraki gelire kadar günlük limiti ve paranın
  yetmeyebileceği ilk günü gösterir.
- **Bütçeler:** "Bütçe dönemi" ile dönem maaş gününden başlar; hafta sonuna gelen maaş
  önceki ya da sonraki iş gününe kayar, erken yatan maaş için tek dönem elle
  değiştirilebilir. Bütçeyi düzenlerken "Devir" bölümünden, kalanın sonraki döneme geçip
  geçmeyeceği seçilir.
- **Nakit akışı:** `/cashflow` önümüzdeki 30/60/90 günün bakiye tahminini olası
  aralığıyla çizer; bakiyenin eksiye düşeceği gün varsa uyarır.
- **Senaryolar:** `/scenarios` hazır şablonlardan ya da boştan başlar, mevcut planla
  karşılaştırır; 6, 12 ya da 24 aylık sonuç görülür.
- **Projeler ve acil durum fonu:** `/projects` bir amacın toplam maliyetini ve bütçesini,
  `/emergency-fund` birikimin zorunlu giderleri kaç ay karşılayacağını gösterir.

**Düzenli ödemeler**

- **Düzenli işlemler:** `/recurring` sayfasında kira, maaş, abonelik kuralları
  tanımlanır; durdurulup sürdürülebilir. Elle girilmiş düzenli ödemeler önerilir:
  "Ekle" kuralı kurar, gizlenen öneri bir daha gelmez. Tutarı değişen faturalar burada
  gerçek tutarını bekler.
- **Abonelikler:** `/subscriptions` aylık ve yıllık yükü, zamları ve iptal günlerini gösterir.
- **Kira artışı:** `/rent` kiranın yenileme gününü ve yasal tavanını gösterir, istenen kirayı dener.
- **Kira beyanı:** `/rent-tax` konut kirası için beyanname gerekip gerekmediğini ve tahmini vergiyi gösterir, götürü ve gerçek
  gideri karşılaştırır, son günleri hatırlatır; beyanname göndermez.

**Varlıklar ve analiz**

- **Net varlık:** `/net-worth` varlıkları, borçları, aylık geçmişi ve neyin
  değiştiğini gösterir; ev, araç, kredi gibi kalemler buradan eklenir.
- **Portföy:** `/portfolio` altın, gümüş ve dövizin miktarını, maliyetini, bugünkü
  değerini ve kârını gösterir; istenirse alış ve satış bir hesaptan düşer.
- **Hisseler:** `STOCKS_ENABLED=true` iken `/stocks` hisse arar ve fiyat grafiğini
  TradingView'de açar; takip listesi ve not tutar. `/stocks/gunler` yazdığın halka arz, temettü ve bilanço günlerini takvime ekler ve hatırlatır, `/stocks/rehber`
  halka arzı ve hisse vergisini anlatır. `/stocks/hesapla` kaldıraç, zarar durdur, F/K ve bedelli gibi hesapları yazdığın
  sayılarla yapar, `/stocks/baslangic` başlamadan önce kendi durumunu gösterir, `/stocks/kavramlar` kavramları anlatır.
- **Garanti ve iade:** `/warranties` ürünlerin iade ve garanti sürelerinde kalan günü gösterir.
- **Maaş ve vergi dilimi:** `/salary` brüt maaştan her ayın netini ve hangi ay üst vergi dilimine geçildiğini gösterir; zam,
  ikramiye ve iş değişikliğini hesaba katar (2027 kuralları). Düzenli gelire bağlanınca nakit akışı aylık neti kullanır.
- **Vadeli hesap:** `/term-deposits` vade gününü, vergi kesildikten sonra eline geçecek tutarı ve aynı bankadaki toplamın güvence
  sınırını aşıp aşmadığını gösterir. Hesap seçilirse anapara o hesaptan çıkar ve getirisiyle döner; vadedeki para net varlığa girer.
- **Zekât:** `/zakat` nisabı, kayıtlarına göre zekâtını, zekât gününü, verdiklerini ve kalanı gösterir. Günü takvimde ve hatırlatmalarda, verilen istenirse hesapta gider olarak görünür.
- **Gün takibi:** `/savings-circles` altın ya da para gününde sıranı, kime ne zaman ne vereceğini ve kalan alacağını ya da borcunu gösterir.
- **Araç takibi:** `/vehicles` aracın vergi, muayene ve sigorta günlerini ve aylık maliyetini gösterir.
- **Raporlar, yıl özeti, enflasyon:** `/reports`, `/year-review`, `/inflation`.

**Araçlar**

- **İçe aktarma:** `/import` banka CSV'si, Excel dosyası ya da kart PDF'i alır. Sütun
  eşlemesi düzeltilebilir ve sonraki dosya için hatırlanır; hatalı ve zaten var olan
  satırlar ayrılır, onaylananlar tek seferde yazılır.
- **SMS ile kayıt:** SMS `/sms` sayfasına yapıştırılır ya da ana ekrana eklenmiş
  uygulamaya Android'in paylaş menüsünden gönderilir.
- **Kurallar:** `/rules` kategori kurallarını denenme sırasıyla listeler; bir kural var
  olan kayıtlara uygulanmadan önce değişecek kayıtlar gösterilir.

**Hesap**

- **İki adımlı doğrulama:** Profil'den açılır: şifre, doğrulama uygulamasına girilecek anahtar
  (telefonda bağlantıyla da açılır), uygulamadaki kod. Ardından 8 kurtarma kodu bir kez gösterilir ve `.txt`
  olarak indirilebilir.
- **Verilerimi indir / hesabı sil:** Profil → "Verilerin ve hesabın". İndirme mevcut
  şifreyi ister ve `financemaster-YYYY-AA-GG.json` dosyasını verir. Silmede hesap
  bekleme süresinin sonunda silinir; o zamana kadar "Silmeyi iptal et" düğmesi görünür.
  Yerelde beklemeden denemek için `ACCOUNT_DELETION_GRACE_DAYS=0` (hemen siler).
- **Şifremi unuttum:** e-postadaki bağlantı `/sifre-yenile` sayfasını açar. Yerelde
  e-postalar `MAIL_MAILER=log` ile `storage/logs/laravel.log` dosyasına yazılır;
  bağlantı oradan açılabilir.
- **Demo:** `DEMO_MODE=true` iken giriş sayfasında "Kayıt olmadan demoyu dene" düğmesi
  çıkar; ziyaretçiye 6 aylık örnek verili, yalnızca kendisinin gördüğü geçici bir hesap
  açılır. Çıkış yapınca demo verisi hemen silinir.

#### 5.3.2 Mobil uygulama

Android ve iOS uygulamasında şimdiye kadar yazılanlar:

- Giriş, iki adımlı doğrulama, demo, aylık özet, 30 günlük bakiye tahmini, günlük harcama haritası, işlem ekleme, düzeltme, silme ve arama, dil ve tutar gizleme.
- Yeni kullanıcı için dört adımlık kurulum: para birimi, ilk hesap, ilk kayıt, ilk bütçe.
- Hesap ve kart açma, düzeltme, kapatma ve geri açma; hesaplar arası transfer ve geri alma.
- İade, işlemi kategorilere bölme, işlem filtreleri, Excel ve CSV olarak dışa aktarma, banka mutabakatı.
- Bütçeler, hedefler ve otomatik birikim, düzenli ödemeler ve bekleyen faturalar, takvim, nakit akışı, kartlar ve
  taksitler, taksitli alışverişi "Almadan önce dene", kartta "Borçtan çıkış planı", önceki dönemle kıyaslı raporlar.
- Krediler (ara ödeme, erken kapama ve "Fazladan ödersem?" dahil), kişilerle borç, altın ve döviz portföyü, net varlık.
- Abonelikler ve faturalar, kategoriler, kategori kuralları, gider sınıfları, bütçe dönemi ve bütçe devri.
- Kira artışı ve yeni kiraya onayla geçiş, garanti ve iade takibi.
- Kira beyanı hazırlığı: yıllık kira, istisna soruları, gerçek giderler ve vergi tahmini.
- Araç takibi: son günler, maliyet, yakıt tüketimi; gider formunda litre ve kilometre.
- Harcama planı, acil durum fonu, finansal sağlık ve içgörüler; özet sayfasında dördünün "Bugün" bölümü.
- Profil, şifre, fotoğraf ve iki adımlı doğrulama; para birimi ve bildirim tercihleri; yıl özeti, altın ve döviz kurları,
  BIST hisselerinde arama, takip listesi, borsa günleri, hesaplayıcılar ve rehber (yalnızca izleme,
  [ADR 0081](docs/adr/0081-hisse-yalnizca-izleme.md)).
- Projeler, senaryolar, kişisel enflasyon, uygulama içi bildirimler, SMS yapıştırarak kayıt, CSV, Excel ve PDF ekstre
  aktarma. Uygulama telefonun SMS'lerini okumaz; seçilen dosyayı telefonda saklamaz.
- Kayıt olma, şifre sıfırlama bağlantısı isteme, bütün veriyi indirme, hesabı silme; yüz, parmak izi ya da ekran
  şifresiyle uygulama kilidi; anlık bildirim ([ADR 0083](docs/adr/0083-anlik-bildirim-ve-uygulama-kilidi.md)).

Uygulama mağazada değildir ve gerçek bir telefonda henüz denenmedi
([ADR 0082](docs/adr/0082-mobil-uygulama.md)). Yayın adımları, beyanlar ve mağaza metinleri:
[mağazaya çıkış rehberi](docs/magazaya-cikis.md).

```bash
cd mobile
npm install
cp .env.example .env    # EXPO_PUBLIC_API_URL: sunucunun kök adresi
npm run web             # tarayıcıda önizleme
npm start               # telefonda: Expo Go ile QR kodu okutulur
```

Telefonda denerken adres `localhost` olamaz (telefonun kendisidir): bilgisayarın yerel ağ adresi
yazılır ve sunucu o adresten açılır (`php artisan serve --host=0.0.0.0`). Tarayıcı önizlemesi için
sunucunun `CORS_ALLOWED_ORIGINS` ayarında `http://localhost:8081` olmalıdır; telefonda gerekmez.

**Anlık bildirim** kapalı gelir. Açmak için sunucuda `PUSH_ENABLED=true`, derlemede expo.dev'deki projenin numarası
(`EAS_PROJECT_ID` ya da `app.json` içinde `extra.eas.projectId`) gerekir; Android ayrıca Firebase'in `google-services.json` dosyasını (`GOOGLE_SERVICES_JSON`)
ve Expo'ya yüklenmiş FCM anahtarını, iOS ücretli Apple hesabını ister. Anlık bildirim ve Face ID Expo Go'da çalışmaz:
geliştirme derlemesi (`npx expo run:android`, `run:ios`) gerekir.

Dil dosyaları, para hesabı ve API tipleri `finance-master-frontend/src` ile ortaktır;
o klasör taşınmadan silinemez. Kredi, borç, portföy, net varlık, proje, senaryo ve SMS metinleri
`resources/lang` dosyalarından üretilir; orada bir metin değişince `php artisan mobile:texts` çalıştırılır.

#### 5.3.3 Next.js istemcisi (isteğe bağlı)

Eski arayüzdür; yeni sayfalar yalnızca Blade arayüzüne eklenir. Bu istemciyle çalışırken
`.env` içinde `FRONTEND_URL=http://localhost:3000` yazılır; e-postalardaki bağlantılar bu
adrese gider.

```bash
cd finance-master-frontend
npm install
cp .env.example .env.local   # NEXT_PUBLIC_API_ORIGIN=http://localhost:8000
npm run dev
# → http://localhost:3000
```

> Sanctum'un çerez tabanlı oturumunu kullanır: giriş öncesi
> `/sanctum/csrf-cookie` çağrılır, sonra `/api/v1/login` oturum açar; token
> saklanmaz. Bunun için istemci ile API aynı ana makinede olmalıdır
> (`localhost:3000` ve `localhost:8000`; birini `127.0.0.1` diğerini
> `localhost` ile açmayın). Farklı bir alan adı veya port kullanılacaksa
> `SANCTUM_STATEFUL_DOMAINS`, `SESSION_DOMAIN` ve `CORS_ALLOWED_ORIGINS`
> güncellenmelidir.

### 5.4 Ortam değişkenleri

Değerler `.env.example`'daki örneklerdir; `*` işaretli değişken dosyada yoktur, yazılan
değer koddaki varsayılandır. Docker için `.env.docker.example`, paylaşımlı sunucu için
`.env.shared.example` vardır.

**Temel**

| Değişken | Açıklama | Örnek |
|----------|----------|-------|
| `APP_NAME` | Uygulama adı | `Laravel` |
| `APP_ENV` | Çalışma ortamı (`local`, `production`) | `local` |
| `APP_DEBUG` | Hata ayrıntısını göster (yayında **false**) | `true` |
| `APP_URL` | Uygulamanın adresi | `http://localhost:8000` |
| `FRONTEND_URL` | E-postalardaki bağlantıların adresi | `http://localhost:8000` |
| `APP_LOCALE` | Varsayılan dil | `tr` |
| `APP_BUSINESS_TIMEZONE` * | "Bugün"ün ve günlük görevlerin saat dilimi ([ADR 0022](docs/adr/0022-is-takvimi-ve-saat-dilimi.md)) | `Europe/Istanbul` |
| `PRIVACY_CONTACT` | Gizlilik bildirimindeki veri sorumlusu adresi | (boş) |
| `DB_CONNECTION` | Sürücü; MariaDB için de `mysql` | `mysql` |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Veritabanı bağlantısı | `127.0.0.1`, `3306`, `finance`, `root`, (boş) |
| `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION` | Oturum, önbellek, kuyruk | `database` |
| `SESSION_DOMAIN` | Oturum çerezinin alanı | `localhost` |
| `MAIL_MAILER` | E-posta gönderimi (geliştirmede `log`) | `log` |
| `BCRYPT_ROUNDS` | Parola özetinin maliyeti | `12` |

**Erişim ve güvenlik**

| Değişken | Açıklama | Örnek |
|----------|----------|-------|
| `REGISTRATION_ENABLED` | Yeni hesap açılabilir mi; tanıtım sunucusunda `false` | `true` |
| `SANCTUM_TOKEN_EXPIRATION` | Bearer belirtecinin ömrü (dakika) | `43200` |
| `SANCTUM_STATEFUL_DOMAINS` | Çerezle API çağırabilen adresler (Next.js istemcisi) | `localhost:3000,127.0.0.1:3000` |
| `CORS_ALLOWED_ORIGINS` | API'yi tarayıcıdan çağırabilecek adresler (virgülle) | `http://localhost:3000,http://localhost:3001` |
| `TRUSTED_PROXIES` | `X-Forwarded-*` başlıklarına güvenilen vekiller (IP/CIDR, virgülle); boşsa başlıklar yok sayılır | (boş) |
| `PASSWORD_BREACH_CHECK` | Parolayı Have I Been Pwned'de ara | `true` |
| `PASSWORD_BREACH_TIMEOUT` | Sızıntı servisinin en uzun bekleme süresi (sn) | `3` |
| `ACCOUNT_DELETION_GRACE_DAYS` | Hesap silme isteği ile silme arasındaki gün (`0`: hemen sil) | `7` |
| `DATA_EXPORT_PER_HOUR` | Kullanıcı başına saatlik veri dışa aktarma sınırı | `3` |

**Demo**

| Değişken | Açıklama | Örnek |
|----------|----------|-------|
| `DEMO_MODE` | Giriş sayfasında "demoyu dene" ve geçici demo hesapları | `false` |
| `DEMO_TTL_HOURS` | Demo hesabının ömrü (saat) | `24` |
| `DEMO_MAX_ACTIVE` | Aynı anda en fazla demo hesabı | `200` |
| `DEMO_POOL_SIZE` | Önceden hazırlanan demo hesabı (`0`: havuz kapalı) | `3` |

**Dış veri**

| Değişken | Açıklama | Örnek |
|----------|----------|-------|
| `MARKET_RATES_ENABLED` | Altın ve döviz fiyatları (anahtar gerekmez) | `true` |
| `EVDS_API_KEY` | TÜFE için TCMB EVDS anahtarı (ücretsiz); boşsa CSV ile yüklenir | (boş) |
| `STOCKS_ENABLED` | Borsa İstanbul hisse listesi ve arama | `false` |
| `PUSH_ENABLED` | Mobil uygulamaya anlık bildirim; Expo'nun hizmetiyle gider (ADR 0083) | `false` |
| `EXPO_ACCESS_TOKEN` | Yalnızca Expo hesabında bildirim için ek güvenlik açıksa | (boş) |

**Dosya ve hesap sınırları**

| Değişken | Açıklama | Örnek |
|----------|----------|-------|
| `EXPORT_TRANSACTIONS_MAX_ROWS` | CSV/Excel dosyasında en çok satır | `100000` |
| `EXPORT_TRANSACTIONS_PER_MINUTE` | Kullanıcı başına dakikalık indirme | `6` |
| `IMPORT_PARSE_CONCURRENCY` * | Aynı anda ayrıştırılan dosya (bütün kullanıcılar) | `2` |
| `IMPORT_PDF_MEMORY_LIMIT` *, `IMPORT_PDF_TIMEOUT_SECONDS` * | PDF alt sürecinin bellek ve süre sınırı | `128M`, `20` |
| `SPENDING_ALERT_MIN_DIFFERENCE_TRY` *, `_USD` *, `_EUR` * | Olağandışı harcama uyarısı için en küçük fark | `250`, `10`, `10` |

**Zamanlayıcı, izleme ve yedek**

| Değişken | Açıklama | Örnek |
|----------|----------|-------|
| `SCHEDULE_MODE` * | `auto`, `process` ya da `inline`: alt süreç açılamayan sunucuda görevler aynı süreçte çalışır | `auto` |
| `QUEUE_VIA_SCHEDULE` * | Kuyruğu işçi yerine zamanlayıcı boşaltır (paylaşımlı sunucu) | `false` |
| `OPS_ALERT_EMAIL` | Görev, kuyruk ve yedek uyarıları (boşsa `BACKUP_ALERT_EMAIL`) | (boş) |
| `OPS_TASK_GRACE_MINUTES` *, `OPS_STUCK_ALERT_MINUTES` * | Görevin gecikmiş, bütçe uyarısının takılmış sayılması (dakika) | `15`, `30` |
| `OPS_ALERT_THROTTLE_MINUTES` * | Aynı konu için iki e-posta arasındaki en kısa süre | `60` |
| `BACKUP_ENABLED` | Günlük şifreli yedeği zamanla | `false` |
| `BACKUP_TIME` | Yedek saati (UTC) | `03:30` |
| `BACKUP_PUBLIC_KEY` | Yedek açık anahtarı; boşsa yedek alınmaz | (boş) |
| `BACKUP_KEEP_DAILY`, `_WEEKLY`, `_MONTHLY` | Saklanacak günlük, haftalık, aylık yedek | `7`, `4`, `6` |
| `BACKUP_INCLUDE_FILES` | Yüklenen dosyaları (profil fotoğrafları) da yedekle | `true` |
| `BACKUP_ALERT_EMAIL` | Yedek başarısız olursa haber verilecek adres | (boş) |
| `BACKUP_MAX_AGE_HOURS` | Son tam yedek bundan eskiyse sorun sayılır | `26` |
| `BACKUP_PATH` * | Yedek klasörü | `storage/app/backups` |
| `BACKUP_DUMP_BINARY` *, `BACKUP_CLIENT_BINARY` * | Döküm ve istemci programı | `mysqldump`, `mysql` |

Bütün değişkenler ve açıklamaları `config/` altındadır.

### 5.5 Kuyruk, zamanlayıcı ve komutlar

E-postalar, ödeme hatırlatmaları, aylık özet ve otomatik birikim kuyruktan geçer; bildirim
işçi çalışınca oluşur. `composer dev` işçiyi de başlatır. Tek başına:

```bash
php artisan queue:work --tries=3 --backoff=60,600
php artisan schedule:work     # zamanlanmış görevler, geliştirmede
```

Yayında zamanlayıcıyı Docker'daki `scheduler` hizmeti ya da dakikada bir çalışan tek cron
(`php artisan schedule:run`) yürütür. Görevler `routes/console.php` içindedir; saatler
Türkiye saatiyledir:

| Ne zaman | Komut | İş |
|----------|-------|----|
| Dakikada bir | `finance:deliver-budget-alerts` | Bekleyen bütçe uyarıları |
| | `finance:fetch-rates` | Altın ve döviz fiyatları |
| | `finance:demo-pool` | Hazır demo hesapları |
| 10 dakikada bir | `finance:import:prune-temp` | Kalan geçici ekstre dosyaları |
| 15 dakikada bir | `finance:scan-spending`, `finance:check-project-budgets` | Olağandışı harcama, proje bütçesi uyarısı |
| Saatte bir | `finance:refresh-insights`, `finance:record-health`, `finance:backfill-rates` | İçgörü, sağlık özeti ve ay sonu kurları (eksik olan kadar) |
| | `finance:delete-scheduled-accounts`, `finance:prune-demo-users`, `model:prune` | Süresi dolan hesaplar, demolar, tekrar anahtarları |
| | `finance:ops:check --alert` | İşletim denetimi |
| | `finance:sync-stocks` | Hisse listesi (`STOCKS_ENABLED=true`; haftası dolunca indirir) |
| 00:10, 00:15, 00:20 | `finance:generate-recurring`, `finance:post-installments`, `finance:post-loans` | Tekrarlayan işlemler, kart taksitleri, kredi taksitleri |
| 03:00 | `finance:prune`, `queue:prune-failed`, `sanctum:prune-expired`, `auth:clear-resets` | Saklama süresi dolan kayıtlar |
| 06:00 | `finance:run-goal-autosaves` | Hedefe otomatik birikim |
| `BACKUP_TIME` | `finance:backup` | Şifreli yedek (`BACKUP_ENABLED=true`) |
| 08:00, ayın 1–7'si | `finance:send-monthly-summaries` | Aylık özet, kullanıcıya bir kez |
| 08:30, 09:00 | `finance:send-payment-reminders`, `finance:suggest-recurring` | Ödeme hatırlatma, düzenli ödeme önerisi |
| 09:00 | `finance:backup:check --alert` | Yedek eskiyse uyarı (`BACKUP_ENABLED=true`) |
| 11:00, 11:30 | `finance:fetch-cpi`, `finance:notify-inflation` | TÜFE ve kişisel enflasyon bildirimi |

Elle çalıştırılanlar:

| Komut | İş |
|-------|----|
| `finance:ledger:check` | Muhasebe değişmezlerini salt okunur denetler; yükseltmeden önce çalıştırılır |
| `finance:ops:check` | Görevleri, kuyruğu, uyarıları ve yedeği denetler; sorun varsa çıkış kodu sıfır değildir |
| `finance:hosting:check` | Paylaşımlı sunucu kurulumunu denetler |
| `finance:import-cpi dosya.csv` | TÜFE oranlarını CSV'den yükler |
| `finance:autosave:legacy-report` | Ayrışmış eski otomatik birikim kayıtlarını listeler ([ADR 0032](docs/adr/0032-otomatik-birikim-geri-alma-ve-hedef-arsivi.md)) |
| `finance:backup:keygen`, `:list`, `:check`, `:restore` | Yedek anahtarı, liste, tazelik, geri yükleme (§5.8) |
| `api:openapi` | API belgesini üretir (§7.11) |
| `mobile:texts` | Mobil uygulamanın sunucudan alınan metinlerini üretir (§5.3.2) |

### 5.6 Veritabanı

MySQL 8+ ve MariaDB 10.6+ desteklenir. **SQLite desteklenmez:** muhasebe kuralları sonradan
eklenen `CHECK` ve bileşik yabancı anahtar kısıtlarıyla korunur, SQLite bunları var olan
tabloya ekleyemez ve `php artisan migrate` hata verip durur.

### 5.7 Docker ile çalıştırma

`compose.yaml` üretime benzer bütün yığını kurar. Tarayıcı yalnızca `app`
hizmetiyle konuşur; Blade arayüzünü, API'yi ve statik dosyaları o sunar. Arayüz
varlıkları imaj derlenirken üretilir, sunucuda Node.js gerekmez
([ADR 0044](docs/adr/0044-docker-blade-arayuzu.md)).

| Hizmet | Görev |
|--------|-------|
| `app` | FrankenPHP (Caddy + PHP), dışarıya açık tek bağlantı noktası (8080); açılışta göçleri çalıştırır |
| `worker` | Kuyruk işçisi (e-postalar, bütçe uyarıları) |
| `scheduler` | Zamanlanmış işler, yedek dâhil |
| `mysql` | MySQL 8.4 (yalnızca iç ağda); kök parolası rastgele ve yalnızca kapsayıcı içinden |

```bash
cp .env.docker.example .env.docker
# .env.docker içinde en az şunları doldurun:
#   APP_KEY         → php artisan key:generate --show (ya da: echo "base64:$(openssl rand -base64 32)")
#   MYSQL_PASSWORD  → uzun, rastgele bir parola (ör. openssl rand -hex 24)
docker compose up -d --build
# → http://localhost:8080   (başka bağlantı noktası: FINANCEMASTER_PORT=9000 docker compose up -d)
```

Notlar:

- `.env.docker` gizli bilgi içerir, depoya girmez (`.gitignore`). İmaja da
  hiçbir `.env` dosyası kopyalanmaz.
- Giriş betiği `APP_KEY` ya da veritabanı parolası yoksa, ya da
  `APP_ENV=production` iken `APP_DEBUG=true` ise kapsayıcıyı başlatmaz.
- `compose.yaml` TLS sonlandırmaz. Herkese açık sunucuda
  `compose.public.yaml` eklenir: Let's Encrypt sertifikasını kendisi alan
  bir Caddy ön kapısı 80/443'ü dinler, 8080 dışarıya kapanır. Adım adım
  ücretsiz kurulum: [docs/canliya-alma.md](docs/canliya-alma.md). O zaman
  `APP_URL`/`FRONTEND_URL` `https://…`, `SESSION_SECURE_COOKIE=true`,
  `SANCTUM_STATEFUL_DOMAINS` gerçek alan adı ve `TRUSTED_PROXIES` ön
  kapının adresi (`172.30.0.10`) olmalıdır.
- 1 GB RAM'li sunucuda `compose.small.yaml` da eklenir (MySQL ~470 MB yerine
  ~140 MB; ayrıntı rehberde).
- Gizlilik bildirimindeki veri sorumlusu adresi `.env.docker`'daki
  `PRIVACY_CONTACT` ile verilir. Verilmezse sayfa haklar için Profil'deki
  araçları gösterir.
- **Next.js arayüzü** istenirse `compose.next.yaml` eklenir; `web` hizmeti
  iç ağda çalışır, adres ve veriler aynı kalır:
  `docker compose -f compose.yaml -f compose.next.yaml up -d --build`.
  Göreli adreslerle derlenir (`NEXT_PUBLIC_API_ORIGIN=""`); gizlilik adresi
  derlemede `PRIVACY_CONTACT_EMAIL` ile verilir.
- **Next.js'li eski kurulumu güncellerken** bir kez `--remove-orphans` eklenir:
  `docker compose up -d --build --wait --remove-orphans`. Eski `web`
  kapsayıcısı kapanır; sayfa adresleri ve birimler (veritabanı, dosyalar,
  yedekler) değişmez.
- Çalışan yığın `bash docker/duman-testi.sh http://localhost:8080` ile
  denetlenir (CI'daki duman testi).
- Günlükler `docker compose logs` ile okunur (`LOG_CHANNEL=stderr`). Adresler
  sorgu bölümü olmadan yazılır.

### 5.8 Yedekleme ve geri yükleme

Tasarım ve gerekçeler: [ADR 0016](docs/adr/0016-docker-ve-sifreli-yedekleme.md).

**1. Anahtar çifti (bir kez).** Gizli anahtar sunucuda **bırakılmaz**;
kaybedilirse yedekler açılamaz, bu yüzden en az iki ayrı yerde (parola
yöneticisi, çevrim dışı ortam) saklanır.

```bash
# Docker'da
docker compose exec scheduler php artisan finance:backup:keygen --output=/tmp/backup.key
(umask 077 && docker compose exec -T scheduler cat /tmp/backup.key > ~/financemaster-backup.key)
docker compose exec scheduler rm /tmp/backup.key

# Docker'sız
php artisan finance:backup:keygen --output=/güvenli/bir/yer/backup.key
```

Anahtar dosyası depo klasörünün dışında tutulur (depoya girmesin diye
`.gitignore` ve `.dockerignore` ayrıca `*.key` dosyalarını dışlar). Komut ekrana yalnızca
`BACKUP_PUBLIC_KEY=…` satırını yazar. Bu satır `.env`
(`.env.docker`) dosyasına eklenir, `BACKUP_ENABLED=true` yapılır ve
`BACKUP_ALERT_EMAIL` verilir. Docker'da ardından `docker compose up -d`
çalıştırılır. Var olan anahtar dosyasının üzerine yazılmaz.

**2. Yedek.** Zamanlayıcı her gün `BACKUP_TIME` saatinde (UTC) yedek alır
ve eski yedekleri saklama kuralına göre siler. Elle:

```bash
php artisan finance:backup          # Docker'da: docker compose exec scheduler php artisan finance:backup
php artisan finance:backup:list     # yedekler, boyutları, tamamlanmamış olanlar
```

Her yedek `fm-YYYYMMDD-HHMMSS` adlı bir klasördür (Docker'da `backups`
biriminde). İçindeki dosyalar şifreli olduğu için klasör başka bir depoya
(nesne deposu, başka bir makine) olduğu gibi kopyalanabilir; disk
kaybına karşı bu önerilir.

**3. Doğrulama ve prova (ayda en az bir kez).** Gizli anahtar yalnızca
iş süresince kapsayıcıya, yalnızca uygulama kullanıcısının okuyabileceği
biçimde konur ve sonra silinir:

```bash
docker compose exec -T scheduler sh -c 'umask 077 && cat > /tmp/backup.key' < ~/financemaster-backup.key

# Yalnızca doğrula (hiçbir şey yüklemez)
docker compose exec scheduler php artisan finance:backup:restore --key-file=/tmp/backup.key --verify-only

# Prova: ayrı veritabanına yükle, tablo satır sayılarını yedekle karşılaştır
docker compose exec scheduler php artisan finance:backup:restore --key-file=/tmp/backup.key --database=finance_restore_check

docker compose exec scheduler rm /tmp/backup.key
```

Docker kurulumu `<MYSQL_DATABASE>_restore_check` veritabanını ve
yetkisini ilk açılışta hazırlar. Docker'sız kurulumda bu veritabanı elle
oluşturulup uygulama kullanıcısına yetki verilir. Prova dosyalara
dokunmaz.

**4. Canlı geri yükleme.** Ad verilmezse en yeni yedek kullanılır:

```bash
php artisan finance:backup:restore fm-20261205-033000 --key-file=/güvenli/bir/yer/backup.key
```

Önce bütün parçalar çözülüp doğrulanır, onay istenir ve mevcut durumun
güvenlik yedeği alınır. Ardından veritabanı yeniden yüklenir; dosya
klasörü değiştirilir, eskisi `public.before-restore-<zaman>` olarak
kenarda kalır. Seçenekler:

- `--no-files`: dosyaları geri yükleme;
- `--no-safety-backup`: güvenlik yedeği alma;
- `--force`: etkileşimsiz ortamda onay sorma;
- `--allow-unsigned`: `APP_KEY` kaybolduysa imzasız manifesti kabul et.
  Parçaların şifrelemesi bütünlüğü yine korur.

> Eski bir yedek yüklendiğinde, yedek tarihinden sonra silinmiş hesaplar
> geri gelir; bunların yeniden silinmesi gerekir (tehdit modeli, açık risk 6).

### 5.9 Paylaşımlı sunucu (cPanel)

Blade arayüzü Node.js, Docker ve sürekli çalışan işçi istemeden, bir alt dizinde
bile çalışır. `php scripts/paket.php` yüklenecek arşivi hazırlar;
`php artisan finance:hosting:check` sunucudaki kurulumu denetler. Adım adım:
[docs/paylasimli-hosting.md](docs/paylasimli-hosting.md).

---

## 6. Dizin Yapısı

```
FinanceMaster/
├── app/
│   ├── Actions/          # para yazan tek amaçlı işlemler (Transactions, Transfers, Import, Sms …)
│   ├── Casts/            # AsMoney
│   ├── Console/Commands/ # finance:* komutları, api:openapi, mobile:texts
│   ├── Domain/           # saf kurallar: Money, Card, Budget, Debt, Calendar, Inflation …
│   ├── Exceptions/       # API hata biçimi, 409 çakışmaları
│   ├── Http/
│   │   ├── Controllers/Api/   # /api/v1 denetleyicileri, konu başına klasör
│   │   ├── Controllers/Web/   # Blade sayfalarının denetleyicileri
│   │   ├── Middleware/        # güvenlik başlıkları, tekrar anahtarı, demo kısıtı, dil
│   │   ├── Requests/          # doğrulama kuralları
│   │   └── Resources/         # API yanıt biçimleri
│   ├── Interface/, Repositories/   # temel altı kaydın sorguları
│   ├── Jobs/, Notifications/       # kuyruk işleri, bildirimler
│   ├── Models/, Policies/
│   ├── Services/         # sorgu, hesap ve akış (§2.2)
│   └── View/             # tutar, yüzde ve grafik biçimleri
├── bin/                  # PDF alt süreci ve bekçisi
├── bootstrap/app.php     # rota, ara katman ve hata ayarı
├── config/
├── database/             # migrations, factories, seeders (kategoriler, demo)
├── docker/               # imaj, MySQL ve TLS dosyaları, duman testi
├── docs/                 # ADR'ler, rehberler, denetim raporları, openapi.json
├── finance-master-frontend/   # Next.js istemcisi (isteğe bağlı) ve mobil ile ortak dosyalar
├── mobile/               # Expo uygulaması (Android, iOS)
├── public/               # index.php, service worker, manifest, derlenmiş varlıklar
├── resources/            # views (Blade), css, js, icons, lang (tr, en)
├── routes/               # web.php, api.php, console.php (zamanlayıcı)
├── scripts/              # paylaşımlı sunucu paketi, simge üretimi
├── tests/                # §8
└── compose*.yaml         # Docker yığını ve ekleri (public, small, next)
```

---

## 7. API Yüzeyi

Bütün yollar `/api/v1` altındadır; yerelde `http://localhost:8000/api/v1`. Alanlar, türler ve
örnek yanıtlar [OpenAPI belgesindedir](docs/openapi.json).

- §7.1 dışındaki bütün uçlar oturum ister (`auth:sanctum`).
- **T**: `Idempotency-Key` başlığı desteklenir (§2.5).
- Hız sınırı kullanıcı başına dakikada 120, oturumsuz istekte IP başına 30'dur. Hesaplama
  yapan ve yazan uçların ayrıca kendi sınırı vardır (`routes/api.php`); aşılınca 429 döner.

### 7.1 Oturum açmadan

| Yöntem | Yol | Hız sınırı | Açıklama |
|--------|-----|-----------|----------|
| `POST` | `/login` | (adres + IP) başına dakikada 5, IP başına 20 | E-posta + parola → Bearer belirteci (ya da çerezli oturum). 2FA açıksa oturum açılmaz, `data.two_factor: true` ve `data.challenge` döner |
| `POST` | `/two-factor-challenge` | IP başına dakikada 10 | `challenge` + `code` (6 hane) ya da `recovery_code` → girişi tamamlar. `challenge` alanında hata: belirteç geçersiz, yeniden giriş gerekir |
| `POST` | `/forgot-password` | IP başına dakikada 5, adres başına saatte 5 | Sıfırlama bağlantısı ister; yanıt hesabın varlığını söylemez |
| `POST` | `/reset-password` | IP başına dakikada 6 | `token`, `email`, `password`, `password_confirmation` → yeni parola (oturum açmaz) |
| `GET`  | `/registration` | dakikada 30 | Yeni hesap açma açık mı (`enabled`) |
| `POST` | `/register` | dakikada 10 | Yeni kullanıcı + belirteç. `REGISTRATION_ENABLED=false` iken doğrulamadan önce 403 |
| `GET`  | `/demo` | dakikada 30 | Demo açık mı ve hesapların ömrü (`enabled`, `ttl_hours`) |
| `POST` | `/demo` | 10 dakikada 3 | Örnek verili geçici hesap açıp oturum başlatır (kapalıysa 404, kapasite doluysa 503) |
| `POST` | `/email-change/confirm` | dakikada 6 | E-postadaki bağlantının belirteciyle yeni adresi onaylar |

`POST /logout` oturum ister; kullanılan belirteci geçersiz kılar.

### 7.2 İşlemler, hesaplar, transferler

| Yöntem | Yol | Açıklama |
|--------|-----|----------|
| `GET` | `/transactions` | Liste: `type`, `category_id`, `account_id`, `project_id`, `without_project`, `q` metin araması, `from`/`to`; `per_page` en çok 50, varsayılan 10 |
| `POST` | `/transactions` | Yeni işlem (`account_id` isteğe bağlı); gider ise bütçe eşikleri denetlenir. **T** |
| `GET/PUT/DELETE` | `/transactions/{id}` | Tek işlem |
| `GET` | `/transactions/{id}/refund-incomes` | Harcamanın iadesi olabilecek gelirler (en çok 20) |
| `POST` | `/transactions/{id}/refunds` | Harcamanın tümünü ya da bir bölümünü iade eder (ters kayıt). **T** |
| `GET` | `/transactions/export` | Listedeki filtrelerle CSV ya da Excel (`format`); satır sınırı aşılırsa 422 |
| `GET/POST` | `/accounts` | Hesaplar ve hesaplanmış bakiyeler (`?archived=1` arşivdekiler); yeni hesap **T** |
| `GET/PUT/DELETE` | `/accounts/{id}` | Para birimi değişmez. Silme: hareket varsa arşivler, yanıtta `result: archived\|deleted` |
| `POST` | `/accounts/{id}/restore` | Arşivlenen hesabı geri açar |
| `GET/POST` | `/transfers` | Liste (20/sayfa); iki hesap arasında transfer **T**, birimler farklıysa `to_amount` zorunlu |
| `DELETE` | `/transfers/{id}` | Transferi siler; iki bakiye de geri döner |
| `GET/POST` | `/accounts/{id}/reconciliation` | Süren mutabakat, fark ve olası nedenleri; bankadaki bakiyeyi yaz |
| `POST` | `/accounts/{id}/reconciliation/complete` | Mutabakatı tamamlar. **T** |
| `GET` | `/accounts/{id}/reconciliations` | Tamamlanmış mutabakatlar |
| `DELETE` | `/accounts/{id}/reconciliations/{reconciliation}` | Süren mutabakattan vazgeçer ya da sonuncusunu geri alır |
| `GET` | `/audit-log` | Kullanıcının denetim kaydı (`subject_type`, `subject_id`) |

### 7.3 Kategoriler, kurallar, bütçeler, projeler

| Yöntem | Yol | Açıklama |
|--------|-----|----------|
| `GET/POST` | `/categories` | Kullanıcının ve hazır kategoriler; yeni kategori |
| `GET/PUT/DELETE` | `/categories/{id}` | Hazır ya da kullanılan kategori silinemez |
| `GET` | `/categories/usage` | Kayıtlarca kullanılan, silinemeyen kendi kategorilerinin kimlikleri |
| `GET` | `/categories/suggest` | `description` (isteğe bağlı `type`, `account_id`, `amount`) için öneri; kural uyarsa `match: "rule"`, `rule_id`, `rename_to` |
| `PUT` | `/categories/{id}/classification` | Kategorinin gider sınıfı |
| `GET/PUT` | `/expense-classifications` | Zorunlu/isteğe bağlı ve sabit/değişken toplamlar, kategorilerin sınıfı ve önerisi; `PUT` sınıfları tek seferde kaydeder |
| `POST` | `/expense-classifications/preview` | Gönderilen sınıflarla toplamlar; hiçbir şey kaydedilmez |
| `GET/POST` | `/transaction-rules` | Kategori kuralları, denenme sırasıyla (en çok 200); `meta.shadowed` hiç çalışmayacak olanlar |
| `GET/PUT/DELETE` | `/transaction-rules/{id}` | Tek kural; `is_active` ile aç/kapat |
| `POST` | `/transaction-rules/{id}/apply` | Var olan kayıtlara uygular; `dry_run: true` önce sayar. Bir seferde en çok 500 kayıt (`truncated`) |
| `GET/POST` | `/budgets` | Bütçeler ve anlık durumları; yeni bütçe |
| `GET/PUT/DELETE` | `/budgets/{id}` | Tek bütçe |
| `POST` | `/budgets/copy` | Önceki ayın bütçelerini `month` ayına kopyalar; var olanlara dokunmaz |
| `PUT/DELETE` | `/budgets/{id}/rollover` | Devir kuralını koyar ya da kaldırır |
| `GET` | `/budget-rollovers` | Devreden kategoriler ve kuralları |
| `DELETE` | `/budget-rollovers/{category}` | Bütçesi silinmiş olsa da kategorinin devir kuralını kaldırır |
| `GET` | `/budget-periods/suggestion` | Gelirlerin gününe göre dönem önerisi; yoksa `null` |
| `GET/PUT` | `/budget-periods/{month}` | Dönemin ilk ve son günü; tek dönemin başlangıcını seç |
| `GET/POST` | `/projects` | Projeler; yeni proje **T** |
| `GET/PUT/DELETE` | `/projects/{id}` | Maliyet, kategori dağılımı, bütçe. Silince işlemler kalır |
| `POST` | `/projects/{id}/transactions` | Var olan işlemleri projeye bağlar |

### 7.4 Düzenli işlemler ve abonelikler

| Yöntem | Yol | Açıklama |
|--------|-----|----------|
| `GET/POST` | `/recurring-rules` | Kurallar ve sıradaki tarihler; yeni kural **T** (`frequency`: weekly/monthly/yearly, `interval`, `start_date`, `end_date`). Geçmiş tekrarlar hemen yazılır; `meta.outlook`: bu ay kalan, gelecek ay ve aylık yük |
| `GET/PUT/DELETE` | `/recurring-rules/{id}` | Takvim değişmez; `paused` ile durdur/sürdür. Silince yazılmış işlemler kalır |
| `GET` | `/recurring-rules/pending` | Günü gelmiş, gerçek tutarı beklenen faturalar |
| `POST` | `/recurring-rules/{id}/occurrences/{date}/pay` | Bekleyeni ya da sıradaki tekrarı gerçek tutarla yazar. **T** |
| `POST` | `/recurring-rules/{id}/occurrences/{date}/skip` | Bu dönem ödeme yok |
| `GET` | `/recurring-rules/suggestions` | Elle girilmiş kayıtlarda bulunan düzenli ödemeler ve gelirler |
| `POST` | `/recurring-rules/suggestions/{key}/accept`, `/dismiss` | Öneriyi kurala çevirir **T** ya da gizler |
| `GET` | `/subscriptions` | Süren gider kuralları, yıllık yükleri ve fiyat geçmişi |
| `GET` | `/subscriptions/summary` | Yük, gelire oran, yenilemeler, iptaller, fatura eşleşmeleri |
| `PUT` | `/subscriptions/{id}/details` | Kullanım, önem ve deneme bitişi gibi işaretler |
| `POST` | `/subscriptions/{id}/cancel`, `/restart`, `/link` | Kuralı durdur (sağlayıcıda iptal yapılmaz), sürdür, elle yazılmış gideri bekleyen faturaya bağla |

### 7.5 Ekstre ve SMS

| Yöntem | Yol | Açıklama |
|--------|-----|----------|
| `POST` | `/imports/preview` | CSV, Excel ya da PDF önizleme (multipart `file`, `account_id`, isteğe bağlı sütun eşlemesi ve `invert`). Yanıtta `source`, `template` ve PDF için `statement`. Ayrıştırma kotası doluysa 503 + `Retry-After` |
| `POST` | `/imports` | Onaylanan satırları tek işlemde yazar (en çok 2000); isteğe bağlı `template` öğrenilir. **T** |
| `GET` | `/import-templates` | Öğrenilmiş ekstre şablonları (en çok 50); `DELETE /import-templates/{id}` siler |
| `POST` | `/sms/preview` | En çok 50 SMS'i çözer; hiçbir şey yazılmaz. Doğrulama kodu SMS'inden içerik dönmez |
| `POST` | `/sms/commit` | Onaylanan SMS'leri tek işlemde yazar (işlem, taksit planı ya da iptal). `Idempotency-Key` **zorunlu** |
| `GET` | `/sms-patterns` | Öğrenilmiş SMS biçimleri (en çok 50); `DELETE /sms-patterns/{id}` siler |

### 7.6 Kartlar, taksitler, borçlar

| Yöntem | Yol | Açıklama |
|--------|-----|----------|
| `GET` | `/cards` | Kart başına borç, limit, son ve açık ekstre, aktif plan sayısı, 12 aylık taksit takvimi |
| `GET/POST` | `/installment-plans` | Taksit planları (`account_id`, `status=active\|completed\|cancelled`); taksitli alışveriş **T**: 2–36 taksit, `already_charged` |
| `GET/DELETE` | `/installment-plans/{id}` | Silme planın yazdığı işlemleri de siler |
| `POST` | `/installment-plans/{id}/close`, `/cancel` | Kalan taksitleri bugün yazar; gelecek taksitleri durdurur |
| `POST` | `/installment-plans/trial` | "Almadan önce dene"; kayıt oluşturmaz |
| `POST` | `/cards/payoff` | "Borçtan çıkış planı": kart borcu ne zaman biter, ne kadar faiz işler; hiçbir şey kaydedilmez |
| `GET` `PUT` `DELETE` | `/cards/payoff-plan` | İzlenen borçtan çıkış planı ve bugünkü durumu; yaz, değiştir, bırak |
| `GET/POST` | `/loans` | Krediler, `meta.totals` para birimi başına; yeni kredi **T** |
| `GET/PUT/DELETE` | `/loans/{id}` | Kredi, ödemeleri ve kalan planı; `meta.duplicate_rule` aynı tutardaki düzenli gider |
| `POST` | `/loans/payoff` | "Fazladan ödersem?": bitiş ve faiz farkı; hiçbir şey kaydedilmez |
| `POST` | `/loans/{id}/extra-payments`, `/close`, `/undo` | Ara ödeme, erken kapama, son ödemeyi geri al. **T** |
| `GET/POST` | `/rents` | Kiralar: yenileme günü ve yasal tavan; ekleme **T**. `GET /rents/candidates`: eklenebilecek düzenli ödemeler |
| `POST` | `/rents/{id}/trial` | İstenen kirayı tavanla karşılaştırır; hiçbir şey kaydedilmez |
| `PUT` | `/rents/{id}/amount` | Onaylanan kirayı düzenli ödemeye yazar; `DELETE /rents/{id}` listeden kaldırır |
| `GET` | `/rent-tax` | Kira beyanı hazırlığı: yılın konut kirası, istisna ve iki yöntemle vergi tahmini (`?year=`). `GET /rent-tax/sources`: kiranın okunabileceği kaynaklar |
| `PUT` | `/rent-tax/answers` | Yılın istisna soruları |
| `POST` | `/rent-tax/homes`, `/rent-tax/expenses` | Ev ya da gerçek gider ekler **T**; `PUT/DELETE /rent-tax/homes/{id}` evi düzeltir, siler, `PUT …/total` yıllık toplamı yazar, `DELETE /rent-tax/expenses/{id}` gideri siler |
| `GET/POST` | `/warranties` | İade ve garanti süresi izlenen ürünler; ekleme **T** |
| `PUT/DELETE` | `/warranties/{id}` | Ürünü düzelt, sil; `PUT /warranties/{id}/closed` izlemeyi bırakır ya da başlatır |
| `GET/POST` | `/vehicles` | Araçlar: son günler, maliyet ve yakıt tüketimi; ekleme **T** |
| `PUT/DELETE` | `/vehicles/{id}` | Aracı düzelt, sil; `PUT …/mtv` taksiti ödendi işaretler, `PUT …/closed` izlemeyi bırakır ya da başlatır |
| `GET/POST` | `/personal-debts` | Kişilerle borç ve alacak; yeni kayıt **T** |
| `GET/PUT/DELETE` | `/personal-debts/{id}` | Borç ve ödemeleri |
| `POST` | `/personal-debts/{id}/payments` | Geri ödeme **T**; `DELETE /personal-debts/{id}/payments/{payment}` siler |

### 7.7 Planlama ve hedefler

| Yöntem | Yol | Açıklama |
|--------|-----|----------|
| `GET` | `/calendar` | `month=YYYY-AA`: günlük gerçekleşen toplamlar (`days`) ve planlananlar (`events`) |
| `GET` | `/cashflow/forecast` | `days=7..90`: para birimi başına gün gün bakiye, aralık, en düşük nokta, kart ödemeleri |
| `GET` | `/spending-plan` | Sonraki gelire kadar günlük limit; `PUT /spending-plan/settings` ayarlar |
| `GET` | `/emergency-fund` | Fon, aylık ihtiyaç, süre, hedef; `PUT /emergency-fund/settings` ayarlar, `POST /emergency-fund/goal` bağlı hedef açar |
| `GET/POST` | `/scenarios` | Senaryolar (`months`); yeni senaryo **T** |
| `GET/PUT/DELETE` | `/scenarios/{id}` | Mevcut planla karşılaştırma ve bakiye çizgileri |
| `POST` | `/scenarios/{id}/copy`, `/changes` | Kopyala, değişiklik ekle. **T** |
| `PUT/DELETE` | `/scenarios/{id}/changes/{change}` | Tek değişiklik |
| `GET/POST` | `/goals` | Hedefler: kalan, ayda gereken, son 3 ayın ortalaması, `on_track`; yeni hedef **T** |
| `GET/PUT/DELETE` | `/goals/{id}` | Biriken tutar burada değişmez. Katkısı ya da otomatik birikim geçmişi olan hedef silinmez, arşivlenir (`result`) |
| `POST` | `/goals/{id}/restore` | Arşivden çıkarır |
| `GET/POST` | `/goals/{id}/contributions` | Katkılar; artı tutar ayırır, eksi geri alır **T**. `DELETE /goals/{id}/contributions/{contribution}` siler |
| `PUT/DELETE` | `/goals/{id}/autosave` | Otomatik birikim planı: `mode` (fixed/percent), `day` (1–28), isteğe bağlı hesaplar, `paused` |
| `GET` | `/goals/{id}/autosave/runs` | Aylık çalışmalar |
| `POST` | `/goals/{id}/autosave/runs/{run}/reverse` | Bir ayı katkısı ve transferiyle geri alır. **T** |

### 7.8 Varlıklar, analiz, raporlar

| Yöntem | Yol | Açıklama |
|--------|-----|----------|
| `GET` | `/net-worth` | Toplam, geçmiş, değişim nedenleri (`months` 1–24), `debt_repaid` |
| `GET/POST` | `/net-worth/items` | Elle izlenen varlık ve borçlar; yeni kalem **T** |
| `GET/PUT/DELETE` | `/net-worth/items/{id}` | Kalem ve bütün değerleri |
| `PUT` | `/net-worth/items/{id}/values` | Bir günün değeri; `DELETE /net-worth/items/{id}/values/{value}` siler |
| `GET` | `/portfolio` | Altın ve döviz: eldekiler, değer ve kâr; `stale` olan yaklaşıktır |
| `GET/POST` | `/portfolio/trades` | Alış ve satışlar (25/sayfa); yeni kayıt **T** |
| `GET/PUT/DELETE` | `/portfolio/trades/{id}` | Tek kayıt |
| `GET` | `/market-rates` | Son altın ve döviz fiyatları |
| `GET/POST` | `/stocks` | BIST hisselerinde arama (`q`, `page`); listede olmayan kodu ekle (`code`, günde en çok 10). Fiyat vermez; `STOCKS_ENABLED=false` ise 404 |
| `GET/PUT/DELETE` | `/stocks/watches` | Hisse takip listesi: ekle ya da notunu değiştir (`code`, `note`), çıkar (`/{id}`) |
| `GET/POST/DELETE` | `/stocks/days` | Borsa günleri: ekle (`kind`, `name`, `on_date`), sil (`/{id}`) |
| `GET` | `/stocks/start` | "Borsaya başlamadan önce": acil durum fonu, geciken kart borcu, yakındaki ödemeler |
| `POST` | `/stocks/calc` | Kaldıraç, zarar durdur, oranlar, bedelli ve bedelsiz hesabı; kaydetmez |
| `GET` | `/stocks/dividend-limits` | Yıllara göre temettü beyan sınırı |
| `GET` | `/financial-health` | Puan, bileşenler, kapsam; `/financial-health/history` aylık özetler |
| `GET` | `/insights` | Sayfalı içgörüler (`status`, `per_page`); `PUT /insights/preferences` tercihler |
| `GET` | `/insights/{id}` | Tek içgörü |
| `POST` | `/insights/refresh` | İçgörüleri yeniden hesaplar |
| `POST` | `/insights/{id}/read`, `/dismiss`, `/snooze`, `/restore` | Okundu, gizle, ertele, geri al |
| `GET` | `/reports/summary` | Toplam gelir, gider, bakiye |
| `GET` | `/reports/period` | Tek para biriminde dönem raporu, aynı sayıda günlük önceki dönemle kıyaslı; `period=custom` ile en çok 366 gün |
| `GET` | `/reports/category-breakdown` | Kategoriye göre gider |
| `GET` | `/reports/trend` | Aylık gelir ve gider |
| `GET` | `/reports/daily` | Bir ayın günlük giderleri (`month`) |
| `GET` | `/year-review` | Yılın özeti, tek para biriminde (`year`, `currency`) |
| `GET` | `/inflation` | Son 12 ayın kişisel enflasyonu ve gelir eşiği (`threshold`); `PUT /inflation/categories/{id}` TÜFE grubunu seçer |

Rapor uçları `?period=daily|weekly|monthly|yearly|custom` ve
`?start_date=YYYY-MM-DD&end_date=YYYY-MM-DD` alır. Tutarlar metin olarak `amounts`,
`income_amounts` ve `expense_amounts` alanlarındadır; sayı alanları grafik içindir.

### 7.9 Profil, ayarlar, bildirimler

| Yöntem | Yol | Açıklama |
|--------|-----|----------|
| `GET/PUT` | `/profile` | Profil. `email` değişirse `current_password` gerekir; adres doğrulanana kadar `pending_email` olarak bekler. `security.next` sıradaki güvenlik adımıdır |
| `DELETE` | `/profile/email-change` | Bekleyen e-posta değişikliğini iptal eder |
| `PUT` | `/profile/password` | Parola değiştir (`current_password`); kullanıcıya e-posta gider |
| `POST/DELETE` | `/profile/two-factor` | 2FA kurulumunu başlat (`password` → `secret`, `otpauth_url`); kapat (`password` + `code`) |
| `POST` | `/profile/two-factor/confirm` | Uygulamadaki `code` ile etkinleştir → `recovery_codes` (yalnızca bu yanıtta) |
| `POST` | `/profile/two-factor/recovery-codes` | Kurtarma kodlarını yenile; eskiler geçersiz olur |
| `POST` | `/profile/export` | Bütün veriyi JSON dosyası olarak indir (`password`) |
| `POST/DELETE` | `/profile/deletion` | Hesap silme iste (202, `deletion_scheduled_for`) ya da isteği iptal et |
| `POST/DELETE` | `/profile/photo` | Profil fotoğrafı |
| `GET/PUT/DELETE` | `/profile/push-device` | İsteği yapan telefonun anlık bildirimi: açık mı, kaydet (`token`, `platform`), kapat. Yalnızca Bearer oturumu; çıkışta kendiliğinden silinir |
| `GET/PUT` | `/settings` | Para birimi, dil, hatırlatma ve bildirim tercihleri |
| `GET` | `/notifications` | Bildirimler (20/sayfa) |
| `POST` | `/notifications/{id}/read`, `/notifications/read-all` | Okundu işaretle |

### 7.10 Yanıt biçimi

**Başarılı yanıt:** `{ data, meta?, message? }`

```json
{
  "data": [ { "id": 1, "amount": "450.00", "type": "expense", "...": "..." } ],
  "meta": { "current_page": 1, "last_page": 5, "per_page": 10, "total": 42 }
}
```

- Tek kayıt: `{ "data": { ... } }`
- Değişiklik (oluştur/güncelle/sil): `{ "data": { ... }, "message": "İşlem güncellendi." }` ya da yalnızca `message`
- Para tutarları kayıpsız ondalık metin olarak gelir (`"450.00"`); iade ve iptalde eksidir.

**Hata yanıtı:** her hatada aynı biçim (`App\Exceptions\ApiExceptionRenderer`)

```json
{
  "message": "Kayıt bulunamadı.",
  "code": "not_found",
  "request_id": "9f1c..."
}
```

| HTTP | `code` | Not |
|------|--------|-----|
| 401 | `unauthenticated` | Oturum ya da belirteç yok |
| 403 | `forbidden`, `demo_restricted` | Yetki yok; demo hesabında kapalı işlem |
| 404 | `not_found` | Başka kullanıcının kaydı da 404 döner |
| 405 | `method_not_allowed` | |
| 409 | `category_in_use` | İşlemi olan kategori silinemez |
| 409 | `transaction_reversed`, `reversal_managed`, `not_reversible`, `reversal_exceeds_amount`, `reversal_before_original`, `income_not_a_refund`, `too_many_reversals` | İade ve iptal kuralları ([ADR 0071](docs/adr/0071-ters-kayit.md)) |
| 409 | `installment_managed`, `loan_managed`, `deposit_managed`, `zakat_managed`, `goal_archived` | Kayıt planın, kredinin, vadeli hesabın, zekât kaydının ya da arşivdeki hedefindir |
| 409 | `idempotency_in_progress` | Aynı anahtarlı istek sürüyor |
| 419 | `csrf_mismatch` | Çerezli istekte CSRF belirteci eksik |
| 422 | `validation_failed` | Ek olarak `errors: { alan: [mesajlar] }` |
| 422 | `idempotency_key_invalid`, `idempotency_key_reused` | Anahtar bozuk ya da farklı gövdeyle kullanıldı |
| 428 | `idempotency_key_required` | `/sms/commit` anahtarsız çağrıldı |
| 429 | `too_many_requests` | Hız sınırı |
| 500 | `server_error` | Ayrıntı yalnızca `APP_DEBUG=true` iken |
| 503 | `service_unavailable` | Ayrıştırma kotası ya da demo kapasitesi dolu |

`request_id`, `X-Request-Id` başlığıyla aynıdır; günlüklerde aramak için kullanılır.

**Belirteçle giriş (login/register):**

```json
{
  "data": {
    "token": "1|...",
    "token_type": "Bearer",
    "user": { "id": 1, "name": "...", "email": "...", "currency": "TRY", "locale": "tr" }
  }
}
```

### 7.11 OpenAPI belgesi ve TypeScript tipleri

Belge koddan üretilir ([Scramble](https://scramble.dedoc.co)); elle yazılmaz.

```bash
php artisan api:openapi           # docs/openapi.json yazar
php artisan api:openapi --check   # belge güncel değilse hata verir (CI)
```

- Komut göçleri çalıştırılmış bir MySQL/MariaDB bağlantısı ister; yoksa kimlik türleri yanlış çıkar.
- Etkileşimli belge: `http://localhost:8000/docs/api` (yalnızca yerel ortamda).
- Next.js istemcisi ve mobil uygulama tipleri bu belgeden üretilen aynı dosyadan alır:

```bash
cd finance-master-frontend
npm run api:types   # src/api/schema.d.ts
```

Arka uçta bir yanıt değişirse önce `api:openapi`, sonra `api:types` çalıştırılır; tip
denetimi istemcilerdeki uyumsuzluğu hemen gösterir.

---

## 8. Test Altyapısı

Testler MySQL ya da MariaDB üzerinde, ayrı `finance_test` veritabanında çalışır (`phpunit.xml`).
Yalnızca adında `test` geçen bir veritabanında başlarlar (`tests/TestCase.php`):
`RefreshDatabase` tabloları silip yeniden kurar.

| Klasör | Kapsam |
|--------|--------|
| `tests/Unit` | Para, kuruş dağıtımı, kart döngüsü, kredi planı, bütçe dönemi, iş günü, SMS çözümleyici, TOTP, yedek şifreleme, CI kuralları, tehdit modelinin kanıtları |
| `tests/Feature` | Muhasebe değişmezleri, ters kayıt, kart, proje, planlama ve sağlık modülleri; iki bağlantıyla yarış testleri |
| `tests/Feature/Api` | Uçların sözleşmesi, tekrar anahtarı, outbox, ekstre ve SMS, demo, dışa aktarma, hesap silme |
| `tests/Feature/Web` | Blade sayfaları, formlar, gizlilik modu, tekrar gönderme koruması |
| `tests/Feature/Auth`, `Security` | Giriş, parola kuralı, sahiplik denetimi |
| `tests/Feature/Console` | Zamanlanmış komutlar, yedek ve geri yükleme, işletim denetimi |
| `tests/Feature/Hosting` | Paylaşımlı sunucu zamanlayıcısı ve denetimi |
| `tests/js` | Service worker ve paylaşım kutusu (Node) |
| `tests/browser` | Kritik akışlar ve bütün sayfalar, gerçek tarayıcıyla |
| `mobile/tests`, `finance-master-frontend/scripts` | İstemcilerin birim testleri (Node) |

### Çalıştırma

```bash
php artisan test
# Yedek testleri sodium eklentisi ister; php.ini'de kapalıysa:
php -d extension=sodium vendor/bin/phpunit

# CI ile aynı denetimler
composer check
npm --prefix finance-master-frontend run check
npm --prefix mobile run check
# Commit öncesi kanca (Pint, ESLint, .env koruması)
composer hooks
```

`BackupToolsTest` gerçek `tar`, `mysqldump` ve `mysql` programlarını
kullanır; bulunamazlarsa atlanır. CI'da hepsi çalışır. CI'daki `docker`
işi ise yığını kurar ve şu adımları gerçekten dener: Blade arayüzünün duman
testi, yedek, doğrulama, prova veritabanına geri yükleme ve Next.js arayüzüne
geçiş.

**Tarayıcı testleri** kurulu Chrome ya da Edge'i kullanır; ek paket gerekmez. Kritik
akışları ve bütün sayfaları iki dilde, 360–1440 piksel genişlikte dener. Yalnızca
geliştirme kurulumunda çalıştırın, kullanıcı oluşturur:

```bash
# .env: DEMO_MODE=true, sonra npm run build && php artisan serve
BASE_URL=http://localhost:8000 npm run test:browser
```

---

## 9. Geliştirici Akışı

### 9.1 Branch stratejisi

| Prefix | Kullanım |
|--------|----------|
| `master` | Her zaman çalışır, deploy edilebilir |
| `feat/*` | Yeni özellik |
| `fix/*` | Hata düzeltme |
| `refactor/*` | Davranış değişmeyen yeniden yapılandırma |
| `docs/*` | Dokümantasyon |
| `security/*` | Güvenlik yaması |
| `chore/*` | Bağımlılık güncellemesi, build |

### 9.2 Commit formatı (Conventional Commits)

```
feat: BIST hisselerinde arama sayfası
fix: işletim denetimi kendini gecikmiş görev saymıyor
fix: iade sorguları bütün tabloyu taramıyor, iade sayısı sınırlı
docs: canlıya çıkış sırası ve geri dönüş koşulları
refactor: kuruş dağıtımını tek sınıfta topla, bütçe önerisini düzelt
```

Başlık Türkçedir. Mesaj gövdesi **ne** yapıldığından çok **neden** yapıldığını anlatmalı:
hangi sorun çözüldü, hangi alternatif düşünüldü, hangi davranışsal
sonuçları olduğu.

### 9.3 Kod kalite kontrolleri ve CI

Her push ve PR'da `.github/workflows/ci.yml` yedi iş çalıştırır: arka uç (MySQL 8
ve MariaDB 10.6), arayüz varlıkları, tarayıcı, Next.js, mobil ve Docker yığını. Aynı denetimler
yerelde de çalıştırılabilir. Uygulamanın kimliği, bağımlılıkları ya da simgeleri değişince `mobil-cihaz.yml` de çalışır:
Android ve iPhone uygulamasını derler, benzeticide gezer, ekran görüntülerini çeker (Actions'tan elle de başlatılır).

**Arka uç** (PHP 8.4, MySQL 8):

```bash
vendor/bin/pint --test              # biçim (laravel ön ayarı, pint.json)
vendor/bin/phpstan analyse          # Larastan seviye 5, baseline yok
php artisan test                    # testler
php artisan api:openapi --check     # OpenAPI belgesi güncel mi
composer audit                      # bilinen güvenlik açıkları
```

**Arayüz varlıkları** (Node 22, repo kökünde):

```bash
npm test                            # service worker, paylaşım kutusu
npm run build                       # Vite üretim derlemesi (public/build)
npm audit --audit-level=high        # paketlerin hepsi devDependencies'te
```

**Next.js arayüzü** (Node 22, `finance-master-frontend/` içinde):

```bash
npm run lint                        # ESLint
npm run typecheck                   # tsc --noEmit
npm run i18n:check                  # tr/en ileti anahtarları eşleşiyor mu
npm test                            # birim testleri (CSP üreticisi, node --test)
npm run api:types && git diff --exit-code src/api/schema.d.ts
npm run build                       # Next üretim derlemesi
npm run start                       # (ayrı terminalde) derlenmiş sürümü çalıştırır
node scripts/check-csp.mjs http://127.0.0.1:3000   # CSP gerçekten uygulanıyor mu
npm audit --omit=dev --audit-level=high
```

**Mobil uygulama** (Node 22, `mobile/` içinde):

```bash
npm run check                       # ESLint, tsc --noEmit, node --test
npx expo export --platform android --platform ios   # iki platformun JavaScript paketi
npm audit --omit=dev --audit-level=high
```

### 9.4 PR akışı

1. Master'dan yeni branch (`fix/`, `feat/` vb.) aç.
2. Küçük, kendi içinde tamamlanmış commit'ler at.
3. Pre-merge checklist:
   - Yeni API ucu varsa §7'ye satır eklendi, `api:openapi` çalıştırıldı mı?
   - `resources/lang` altında mobilin de kullandığı bir metin değiştiyse `mobile:texts` çalıştırıldı mı?
   - Yeni ortam değişkeni ya da zamanlanmış görev varsa §5.4 / §5.5 güncel mi?
   - Tasarım kararı varsa [ADR](docs/adr/README.md) ve [CHANGELOG](CHANGELOG.md) yazıldı mı?
   - Göç eklendiyse dolu ve boş veritabanında, geri almayla birlikte denendi mi?
   - Test eklenmemişse PR description'da nedeni belirtildi mi?
4. PR description'a **before/after** davranışı yaz (özellikle bug fix'lerde).

---

## 10. Yol Haritası

Ayrıntılar [değişiklik günlüğünde](CHANGELOG.md) ve [ADR'lerdedir](docs/adr/README.md).

### Tamamlananlar

| Aşama | Kapsam |
|-------|--------|
| **Temel** | Hesaplar, işlemler, transferler, bütçeler, hedefler, raporlar; kuruş cinsinden tutar, tekrar anahtarı, outbox, denetim kaydı |
| **Güvenlik ve KVKK** | İki adımlı doğrulama, parola sıfırlama, sızmış parola denetimi, CSP, veri dışa aktarma, hesap silme, tehdit modeli |
| **Türkiye modülleri** | Kart ekstre döngüsü ve taksit, ekstre (CSV, Excel, PDF) ve SMS ile kayıt, maaş gününe göre bütçe, kişisel enflasyon, altın ve döviz |
| **Yayın** | Docker, paylaşımlı sunucu paketi, şifreli yedek ve geri yükleme provası, işletim denetimi, demo modu |
| **Arayüz** | Next.js'ten Blade'e geçiş, gruplu menü, grafikler ve sayfa hareketi, gerçek tarayıcıyla sayfa denetimi |
| **Planlama** | Senaryolar, net varlık, borç ve krediler, mutabakat, devreden bütçeler, harcama planı, acil durum fonu, finansal sağlık, içgörüler, abonelik merkezi, yıl özeti |
| **Projeler** | Bir amacın toplam maliyeti, toplu ve kuralla bağlama, proje bütçesi |
| **Muhasebe doğruluğu** | Veritabanı değişmezleri ve denetim komutu, ters kayıt ve iade, kart ödemesi dağıtımı, tarihli kart döngüsü, nakit akışında kart, döviz bozdurma (ADR 0069–0076) |
| **Hisse izleme** | Borsa İstanbul listesi, arama, kavramlar; alış ve satış kaydı bilerek yok (ADR 0081) |

### Sürenler ve açık işler

| İş | Durum |
|----|-------|
| **Mobil uygulama** | Beş aşamanın depodaki işi yazıldı. Sırada mağaza hesapları, gerçek telefonda deneme ve kapalı test ([rehber](docs/magazaya-cikis.md)) |
| **Hisse listesinin kaynağı** | Yayında açmadan önce OpenFIGI'den kullanım için yazılı onay (ADR 0077) |
| **Statik analiz** | Larastan seviye 5; yükseltilmesi [teknik borç listesindedir](docs/remaining-technical-debt.md) |

Kapsam dışı bırakılanlar [§1'dedir](#bilerek-yapılmayanlar).

---

## Lisans

[MIT](LICENSE)
