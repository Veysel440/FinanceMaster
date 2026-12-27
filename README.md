<h1 align="center">FinanceMaster</h1>

<p align="center">
  <strong>Kişisel finans defteri: gelir, gider, hesaplar, bütçeler, hedefler.</strong><br/>
  Laravel 13 · Blade + Alpine + Tailwind arayüzü · REST API (Sanctum) · MySQL / MariaDB · PHP 8.3+
</p>

<p align="center">
  <a href="https://github.com/Veysel440/FinanceMaster/actions/workflows/ci.yml"><img src="https://github.com/Veysel440/FinanceMaster/actions/workflows/ci.yml/badge.svg?branch=master" alt="CI"></a>
  <img src="https://img.shields.io/badge/PHP-%5E8.3-777BB4?logo=php&logoColor=white" alt="PHP 8.3+">
  <img src="https://img.shields.io/badge/Laravel-%5E13.0-FF2D20?logo=laravel&logoColor=white" alt="Laravel 13">
  <img src="https://img.shields.io/badge/Sanctum-%5E4.3-FF2D20" alt="Sanctum 4.3">
  <img src="https://img.shields.io/badge/Next.js-16.5.0-000?logo=next.js&logoColor=white" alt="Next.js 16">
  <img src="https://img.shields.io/badge/React-19.3-61DAFB?logo=react&logoColor=white" alt="React 19">
  <img src="https://img.shields.io/badge/TypeScript-%5E5-3178C6?logo=typescript&logoColor=white" alt="TypeScript 5">
  <img src="https://img.shields.io/badge/Tailwind-%5E4.1-06B6D4?logo=tailwindcss&logoColor=white" alt="Tailwind 4">
  <img src="https://img.shields.io/badge/MySQL-8%2B-4479A1?logo=mysql&logoColor=white" alt="MySQL 8+">
  <img src="https://img.shields.io/badge/PHPUnit-%5E13.5-3776AB" alt="PHPUnit 13">
  <a href="LICENSE"><img src="https://img.shields.io/badge/License-MIT-green" alt="License MIT"></a>
</p>

<p align="center">
  <img src="docs/screenshots/02-genel-bakis.jpg" alt="Genel bakış: ayın kalan tutarı, günlük harcama ısı haritası, bütçe çubukları" width="720">
</p>

| Nakit akışı tahmini | Bütçeler | Mobil |
|---|---|---|
| <img src="docs/screenshots/05-nakit-akisi.jpg" alt="Nakit akışı tahmini" width="320"> | <img src="docs/screenshots/04-butceler.jpg" alt="Bütçeler" width="320"> | <img src="docs/screenshots/08-mobil.jpg" alt="Mobil görünüm" width="150"> |

Diğer ekranlar: [giriş ve demo](docs/screenshots/01-giris.jpg),
[işlemler](docs/screenshots/03-islemler.jpg), [takvim](docs/screenshots/06-takvim.jpg),
[hedefler](docs/screenshots/07-hedefler.jpg).

**Öne çıkanlar**

- **Para doğruluğu:** tutarlar kuruş cinsinden tamsayı (`Money` değer
  nesnesi); bakiye saklanmaz, hareketlerden türetilir; transferler kilit
  sırasıyla ve tekrar anahtarıyla (idempotency) çift kayda karşı korunur.
- **Türk kullanıcısına göre:** Windows-1254 ve Türk sayı biçimli banka
  ekstresi (CSV) içe aktarma, mükerrer tespiti, Türkçe/İngilizce arayüz.
- **Güvenlik:** iki adımlı doğrulama, sızmış parola denetimi, istek başına
  nonce'lu CSP, şifreli otomatik yedek ve geri yükleme provası, STRIDE
  tehdit modeli.
- **KVKK:** gizlilik bildirimi, verinin tamamını dışa aktarma, bekleme
  süreli hesap silme.
- **Kayıtsız demo:** her ziyaretçiye örnek verili, 24 saatlik yalıtılmış
  hesap.
- **Mühendislik:** 400+ PHPUnit testi, Larastan, OpenAPI'den üretilen
  TypeScript tipleri, Docker, her PR'da CI (yedek-geri yükleme provası dâhil).

> **In English:** FinanceMaster is a personal finance ledger (Laravel 13,
> Blade UI + versioned REST API; the older Next.js client is optional). Integer money with a `Money` value object,
> derived balances, idempotent transfers, outbox-based budget alerts,
> Turkish bank statement import, TOTP 2FA, breached-password check, nonce
> CSP, encrypted backups with restore drills, KVKK/GDPR export and
> deletion, and a no-signup demo mode. Docs are in Turkish; see the ADRs
> for design decisions.

**Belgeler:** [Mimari karar kayıtları (ADR)](docs/adr/README.md) ·
[Tehdit modeli](docs/tehdit-modeli.md) · [OpenAPI](docs/openapi.json) ·
[Ücretsiz canlıya alma](docs/canliya-alma.md) ·
[Paylaşımlı sunucuya kurulum](docs/paylasimli-hosting.md) ·
[Güvenlik politikası](SECURITY.md) · [Değişiklik günlüğü](CHANGELOG.md)

**Denetim raporları:** [Teknik denetim](docs/technical-audit.md) ·
[Finansal tutarlılık](docs/financial-integrity.md) · [Başarım](docs/performance-report.md) ·
[Kalan teknik borç](docs/remaining-technical-debt.md) · [SaaS hazırlığı](docs/saas-readiness.md)

---

## İçindekiler

1. [Proje Kimliği](#1-proje-kimliği)
2. [Mimari](#2-mimari)
3. [Teknoloji Yığını](#3-teknoloji-yığını)
4. [Güvenlik](#4-güvenlik)
5. [Kurulum](#5-kurulum)
6. [Dizin Yapısı](#6-dizin-yapısı)
7. [API Yüzeyi](#7-api-yüzeyi)
8. [Test Altyapısı](#8-test-altyapısı)
9. [Geliştirici Akışı](#9-geliştirici-akışı)
10. [Yol Haritası](#10-yol-haritası)

---

## 1. Proje Kimliği

**FinanceMaster**, bireylerin para akışlarını tek bir arayüzden yönetmek
için tasarlanmış, **API-first** bir kişisel finans takip uygulamasıdır. Gelir-gider kaydı, kategorize edilmiş aylık bütçeler,
finansal hedefler ve dönemsel raporlama mevcut sürümün temel modülleridir.

### Vizyon

Uzun vadede uygulamanın kapsamı şu eksenlere genişletilecek:

- **Çoklu hesap takibi** — banka hesapları, kredi kartları, nakit cüzdan,
  e-cüzdan; hesaplar arası transfer ve toplam net değer hesaplama
- **Yatırım takibi** — hisse senedi, yatırım fonu, kripto para alım-satım
  geçmişi, gerçek-zamanlı portföy değerlemesi, kar/zarar raporlaması
- **Döviz ve emtia takibi** — TRY / USD / EUR / GBP, altın / gümüş;
  günlük kurla otomatik dönüşüm ve çoklu para birimli raporlar
- **Tekrarlayan işlemler** — kira, abonelik, fatura için otomatik
  kayıt ve hatırlatıcı
- **Kişisel enflasyon** — harcamalarının ağırlığıyla kendi enflasyonun,
  resmî TÜFE ile karşılaştırma, alım gücü, enflasyonlu hedef ve bütçe önerisi
- **Bildirim ve uyarı sistemi** — bütçe aşımı, hedef yaklaşma,
  alışılmadık harcama tespiti

Hedef: kullanıcının finansal hayatını gözlemleyen, modelleyen ve
proaktif uyarı üreten bir **finans asistanı**.

### Dağıtım birimleri

Ana uygulama tek parçadır; arayüz ve API aynı iş kurallarını kullanır:

| Bileşen | Konum | Sorumluluk |
|---------|-------|------------|
| **Uygulama** | repo kökü (Laravel 13) | Blade arayüzü (`resources/views`, Vite), iş kuralları, veri, kimlik doğrulama |
| **REST API** | repo kökü (`routes/api.php`, `/api/v1`) | Mobil ve üçüncü taraf istemciler; sözleşme `docs/openapi.json` |
| **Next.js istemcisi** (isteğe bağlı) | `finance-master-frontend/` | Eski arayüz; yeni sayfalar eklenmez (ADR 0033, 0044) |
| **Mobil uygulama** (geliştiriliyor) | `mobile/` | Android ve iOS, Expo; API'yi kullanır, dil dosyaları ve para hesabı Next.js istemcisiyle ortak (ADR 0082) |

Web denetleyicileri de API denetleyicileri de aynı `app/Actions` ve
`app/Services` sınıflarını çağırır; kural iki yerde yazılmaz.

---

## 2. Mimari

### 2.1 Katmanlı Yapı

```
┌──────────────────────────────────────────────────────────────┐
│  HTTP Katmanı  routes/api.php · FormRequest · Middleware     │
│  Controller    (App\Http\Controllers\Api\...)                │
│    → yalnızca köprü: Request → Service → JsonResponse        │
├──────────────────────────────────────────────────────────────┤
│  Service Layer  (App\Services\...)                           │
│    iş kuralları · bütçe kontrol · bildirim tetikleme         │
├──────────────────────────────────────────────────────────────┤
│  Repository Sözleşmeleri  (App\Interface\...)                │
│  Eloquent Uygulamaları    (App\Repositories\...)             │
├──────────────────────────────────────────────────────────────┤
│  Model / Eloquent ORM · Resource · Notification · Migration  │
└──────────────────────────────────────────────────────────────┘
```

Her katman yalnızca bir alt katmanı bilir; üst katmana referans tutmaz.
DI container, interface'leri concrete sınıflara
`App\Providers\RepositoryServiceProvider` üzerinden bağlar.

### 2.2 Servisler

`app/Services/` altında 7 servis bulunur:

| Servis | İşlev |
|--------|-------|
| `TransactionService` | İşlem CRUD, kullanıcı kapsamı, expense sonrası `BudgetService::checkBudgetsForTransaction` tetikleme |
| `BudgetService` | Bütçe CRUD; harcama ile karşılaştırma; limit aşımında `BudgetLimitExceededNotification` gönderme |
| `CategoryService` | Kullanıcıya özel + varsayılan kategori CRUD |
| `GoalService` | Finansal hedef CRUD; `getGoalProgress` ile ilerleme yüzdesi |
| `ReportService` | `getSummary`, `getCategoryBreakdown`, `getTrendData` — period/tarih filtreli |
| `UserService` | Profil, ayar, profil fotoğrafı; `UserServiceInterface` sözleşmesini uygular |
| `NotificationService` | `BudgetLimitExceededNotification` ve `MonthlySummaryNotification` gönderim sarmalayıcı |

### 2.3 Repository Sözleşmeleri

`app/Interface/` altında 6 sözleşme tanımlıdır:

| Sözleşme | Uygulama |
|----------|----------|
| `TransactionRepositoryInterface` | `App\Repositories\TransactionRepository` |
| `BudgetRepositoryInterface` | `App\Repositories\BudgetRepository` |
| `CategoryRepositoryInterface` | `App\Repositories\CategoryRepository` |
| `GoalRepositoryInterface` | `App\Repositories\GoalRepository` |
| `ReportRepositoryInterface` | `App\Repositories\ReportRepository` |
| `UserRepositoryInterface` | `App\Repositories\UserRepository` |

Servis sözleşmeleri `app/Services/Contracts/` altında tutulur — şu an
yalnızca `UserServiceInterface` mevcuttur (PR-04). Diğer servisler için
sözleşmeler PR-09'da eklenecektir.

### 2.4 Mimari Kararlar

- **Thin controller** — controller yalnızca request'i deserialize eder,
  ilgili service'i çağırır, JsonResponse döndürür. İş kuralı içermez.
- **Repository pattern** — DB sorguları service'ten yalıtık; testlerde
  Eloquent uygulamasını in-memory bir sahte ile değiştirmek mümkün.
- **FormRequest validation** — her endpoint için ayrı `App\Http\Requests\*\*`
  sınıfı; controller validation'ı hiç görmez.
- **API Resource transformer** — response şekli `App\Http\Resources\*\*`
  ile sabitlenir; modelin internal yapısı dışarı sızmaz.
- **Driver-agnostik raporlar** — `ReportRepository::yearMonthExpression()`
  helper'ı MySQL/MariaDB/SQLite/PostgreSQL için uygun SQL üretir.
- **Para yazan işlemler Action'dadır** — işlem ve transfer yazımı
  `app/Actions/` altındaki tek amaçlı sınıflarda, tek bir DB işlemi içinde
  yapılır; denetim kaydı ve bütçe uyarısı aynı işleme girer.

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
girmez. Para birimleri farklıysa çıkan ve giren tutar birlikte yazılır (ADR 0076). Eşzamanlı transferlerde kilitlenme
olmasın diye hesaplar kimlik sırasıyla kilitlenir. Düzenleme yoktur: yanlış
transfer silinip yenisi girilir.

**Tekrar güvenliği (idempotency).** `POST /transactions`, `/transfers`,
`/accounts`, `/recurring-rules`, `/imports` ve `/goals/{id}/contributions` isteğe bağlı `Idempotency-Key` başlığını kabul eder. Aynı anahtarla
aynı gövde tekrar gelirse ilk yanıt `Idempotent-Replayed: true` başlığıyla
yeniden verilir, ikinci kayıt açılmaz. Aynı anahtar farklı gövdeyle gelirse
`422 idempotency_key_reused`, ilk istek hâlâ sürüyorsa
`409 idempotency_in_progress` döner. Başarısız yanıtlar saklanmaz; anahtarlar
24 saat tutulur (`model:prune` saatlik temizler). Ön yüz her fiş için bir
anahtar üretir, başarıdan sonra yeniler.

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

**Ekstre içe aktarma.** `POST /imports/preview` CSV'yi saklamadan çözer:
kodlama (UTF-8 ya da Windows-1254), ayraç, banka bilgisi satırlarının
ardındaki başlık, tarih biçimi ve `1.234,56` / `1,234.56` sayı biçimleri
kendiliğinden bulunur; tutar tek sütunda ya da borç/alacak sütunlarında
olabilir. Hesapta aynı gün, tür ve tutarda kayıt varsa satır `duplicate`
işaretlenir (sayarak: hesapta bir, dosyada iki aynı kayıt varsa biri).
Kategori, kullanıcının aynı açıklamaya verdiği son kategoriden önerilir.
`POST /imports` onaylanan satırları tek DB işleminde yazar; bir satır
geçersizse hiçbiri yazılmaz. Kaynak sınırları: dosya en fazla 2 MB, kayıt
başına 4096 bayt, 50 sütun; metin olmayan dosya reddedilir, ilk 2000 veri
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
zorunlu/isteğe bağlı ve sabit/değişken diye ayırır. Aşağıdaki dört modül bu ayrımı kullanır.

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
öğrenilir. Doğrulama kodu SMS'i reddedilir ve hiçbir yere yazılmaz; kart
ödemesi ve nakit çekim kaydedilmez. SMS metni saklanmaz: yalnızca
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

**Proje bütçesi uyarısı.** Her 15 dakikada `finance:check-project-budgets`
bütçesinin %80'i dolan ya da bütçesini aşan projeler için uygulama içi bildirim
yazar; her eşik bir kez, sürekli projede ayda bir kez uyarır (ADR 0068).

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
(ADR 0028). API: `GET /api/inflation`, `PUT /api/inflation/categories/{id}`.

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

**Kredi kartı ve taksit.** Kart hesabına kesim günü (1–28), son ödeme için
kesimden sonraki gün sayısı (varsayılan 10) ve isteğe bağlı limit girilir.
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
`finance:send-payment-reminders` kart son ödemelerini ve kart dışı hesaplardan
tekrarlayan giderleri tek bir özet bildirimle (e-posta ve uygulama içi)
hatırlatır. Taksitler ve kartla ödenen abonelikler ekstrenin içinde olduğu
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
ay, aralık en düşük ve en yüksek ay). Düzensiz gelirler tahmine girmez.

**Senaryolar.** "Ya olursa" değişiklikleri (peşinat, kredi taksidi, maaşın
durması…) nakit akışı tahmininin üstüne fark olarak eklenir; gerçek kayıtlara
yazılmaz. Her gider için eksiye düşmeden en çok ne kadar harcanabileceği ve en
erken ne zaman yapılabileceği hesaplanır (ADR 0035).

**Net varlık.** Ay sonu bakiyeleri saklanmaz, hareketlerden hesaplanır
(`App\Services\NetWorth`). Ev, araç, kredi gibi kalemlerin tarihli değerleri elle
yazılır. İki ay arasındaki fark gelir − gider, kalan taksitler, değer güncellemesi,
kur farkı ve yeni/kapanan kalemlere tam olarak bölünür. Geçmiş, o günün kuruyla
çevrilir; eksik ay sonlarını `finance:backfill-rates` TCMB arşivinden tamamlar
(ADR 0036).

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

**Denetim kaydı.** İşlem, transfer, hesap, bütçe, hedef ve hedef katkısı üzerindeki her
oluşturma/değişiklik/silme `audit_logs` tablosuna önceki ve sonraki değerlerle
(yalnızca değişen alanlar) yazılır. Kayıt değişiklikle aynı DB işlemindedir ve
yalnızca eklenebilir: model güncelleme ve silmeyi reddeder. İstek kimliği
(`request_id`) de saklanır; hata yanıtlarındaki kimlikle eşleştirilebilir.

---

## 3. Teknoloji Yığını

### Backend

| Katman | Teknoloji | Sürüm |
|--------|-----------|-------|
| Dil | PHP | `^8.3` |
| Framework | Laravel | `^13.0` |
| API Auth | Laravel Sanctum | `^4.5` |
| API belgesi | dedoc/scramble (OpenAPI) | `^0.13` |
| REPL | Laravel Tinker | `^3.0` |
| Logs (dev) | Laravel Pail | `^1.2` |
| Hata ayıklama (yalnız yerel) | Laravel Telescope | `^5.20` |
| Kod biçimi | Laravel Pint | `^1.13` |
| Statik analiz | Larastan | `^3.15` (seviye 5) |

### Frontend SPA (`finance-master-frontend/`)

| Katman | Teknoloji | Sürüm |
|--------|-----------|-------|
| Framework | Next.js (App Router) | `16.5` |
| UI Library | React + React DOM | `19.3` |
| Sunucu durumu | TanStack Query | `5.108` |
| Dil | TypeScript | `5.9` |
| CSS | Tailwind CSS | `4.3` (PostCSS eklentisi) |
| Grafik | Elle çizilmiş SVG (`components/Charts.tsx`), kitaplık yok | — |
| Form | Denetimli React bileşenleri ve HTML doğrulaması; asıl doğrulama API'de (422) | — |
| i18n | next-intl (Türkçe, İngilizce) | `4.16` |
| HTTP | Axios | `1.22` |
| Icon | lucide-react | `1.88` |
| Bildirim | react-hot-toast | `2.6` |
| Lint | ESLint + `eslint-config-next` | `10 / 16.5` |

### Test

| Katman | Teknoloji | Sürüm |
|--------|-----------|-------|
| Test runner | PHPUnit | `^12.0` |
| Mock | Mockery | `^1.6` |
| Faker | fakerphp/faker | `^1.23` |
| Hata raporu | Collision (dev) | `^8.6` |

### Veritabanı & altyapı

| Katman | Teknoloji | Not |
|--------|-----------|-----|
| RDBMS (önerilen) | MySQL | 8+ |
| RDBMS (alternatif) | SQLite | `pdo_sqlite` PHP extension gerekir |
| Cache / Session / Queue driver | `database` | `cache`, `sessions`, `jobs` tabloları |
| Local container (opsiyonel) | Laravel Sail | `^1.41` |
| Üretim yığını | Docker Compose: FrankenPHP, MySQL 8.4; isteğe bağlı Next.js `standalone` | §5.7, ADR 0016, 0044 |
| Yedek | `mysqldump` + `tar`, libsodium ile şifreli | §5.8 |

> İki arayüz vardır: repo kökündeki Laravel Blade arayüzü (`resources/views`,
> varsayılan; Docker'da da paylaşımlı sunucuda da çalışır, ADR 0033 ve 0044) ve
> `finance-master-frontend/` içindeki Next.js uygulaması (isteğe bağlı).
> `composer dev` uygulama sunucusunu (<http://localhost:8000>), kuyruğu, günlük
> izlemeyi ve Vite geliştirme sunucusunu birlikte başlatır; önce bir kez
> `npm install` gerekir.

---

## 4. Güvenlik

### Mevcut (PR-01..05 ile yerinde)

- **Sanctum token tabanlı kimlik doğrulama** — `POST /api/v1/login` ve
  `POST /api/v1/register` `1|...` formatında Bearer token üretir;
  korunan endpoint'ler `Authorization: Bearer <token>` header'ı bekler.
- **Route-level `auth:sanctum` middleware** — kimlik kontrolü
  `routes/api.php` içindeki grup seviyesinde uygulanır; controller
  constructor'larında middleware çağrısı bulunmaz (Laravel 11+ yapısı).
- **FormRequest validation** — `app/Http/Requests/*` altında her
  endpoint için kurallar tanımlanır; controller validation'ı görmez.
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
  Veri sorumlusu adresi derleme anında `NEXT_PUBLIC_PRIVACY_CONTACT`
  (Docker'da `PRIVACY_CONTACT_EMAIL`) ile verilir.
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
- **Docker** — Ön yüz ve API tek kaynaktan sunulur (CORS gerekmez).
  Kök olmayan kullanıcı; yalnızca `index.php` çalışır, yüklenen dosyalar asla
  PHP olarak çalışmaz; `Server`/`X-Powered-By` başlıkları gönderilmez.
  Web sunucusu günlüğüne adresin sorgu bölümü (belirteç, e-posta, arama) ve
  istek başlıkları yazılmaz (ADR 0044). Ters vekil arkasında
  yalnızca `TRUSTED_PROXIES` adreslerinin `X-Forwarded-*` başlıklarına
  güvenilir.
- **CSRF** — Laravel 13 `PreventRequestForgery`, default `web` grubunda otomatik etkin
  (Blade login akışı için).
- **Hash::check + ValidationException** — yanlış kimlik bilgilerinde
  generic "These credentials do not match our records." mesajı,
  kullanıcı varlığı sızdırılmaz.
- **Bcrypt** — `BCRYPT_ROUNDS=12`.
- **E-posta değişikliği doğrulaması** — `PUT /profile` adresi hemen
  değiştirmez: mevcut parola istenir, yeni adrese 60 dakika geçerli tek
  kullanımlık bağlantı, eski adrese bilgi e-postası gider. Veritabanında
  yalnızca bağlantı belirtecinin SHA-256 özeti saklanır. Onayda adres
  değişir, tüm oturumlar kapatılır ve eski adrese bildirim gider. Doğrulama
  sayfası belirteci adres çubuğundan siler, `Referrer-Policy: no-referrer`
  ve `noindex` kullanır. Onay uç noktası `throttle:6,1` ile sınırlıdır.
- **CORS** — `config/cors.php` izinli kaynakları `CORS_ALLOWED_ORIGINS`
  ortam değişkeninden okur (varsayılan `localhost:3000,localhost:3001`),
  `supports_credentials: true`; SPA için stateful Sanctum domain'leri
  `SANCTUM_STATEFUL_DOMAINS` ile verilir. Çerezli isteklerde joker kullanılmaz.
- **Güvenlik başlıkları** — Bütün API yanıtları (401/422 dâhil)
  `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`,
  `Referrer-Policy: no-referrer` ve `Content-Security-Policy: default-src 'none';
  frame-ancestors 'none'` taşır. Oturumlu yanıtlar `Cache-Control: no-store`
  ile hiçbir önbellekte saklanmaz; HTTPS'te HSTS gönderilir. Ön yüz sayfaları
  çerçeve içine alınamaz, kamera/mikrofon/konum izinleri kapalıdır
  (`next.config.ts`).
- **Ön yüzde CSP (nonce)** — `src/proxy.ts` her sayfa isteğine 128 bit
  rastgele bir nonce üretir; `script-src 'nonce-…' 'strict-dynamic'`
  yalnızca o nonce'u taşıyan betikleri çalıştırır. Sayfaya HTML ya da betik
  sızsa bile (XSS) çalışmaz; satır içi olay işleyicileri (`onerror=` …)
  engellenir. Üretimde `eval` yoktur; `object-src`, `base-uri`,
  `frame-ancestors` kapalıdır. CI hem `next start` hem Docker yığınında her
  `<script>` etiketinin o isteğin nonce'unu taşıdığını denetler
  (`scripts/check-csp.mjs`). Ayrıntı:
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

## 5. Kurulum

### 5.1 Gereksinimler

- **PHP 8.3+** (`pdo_mysql` extension yüklü; SQLite kullanılacaksa
  `pdo_sqlite` da gereklidir)
- **Composer 2.x**
- **Node.js 22.18+** (frontend SPA için; CI ve Docker Node 22 kullanır, ön yüz testleri TypeScript'i Node'un kendisine ayıklatır)
- **MySQL 8+** (önerilen) veya SQLite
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

### 5.3 Next.js istemcisi (isteğe bağlı)

Bu istemciyle çalışırken `.env` içinde `FRONTEND_URL=http://localhost:3000`
yazılır; e-postalardaki bağlantılar bu adrese gider.

```bash
cd finance-master-frontend
npm install
cp .env.example .env.local   # NEXT_PUBLIC_API_ORIGIN=http://localhost:8000
npm run dev
# → http://localhost:3000
```

> SPA, Sanctum'un çerez tabanlı oturumunu kullanır: giriş öncesi
> `/sanctum/csrf-cookie` çağrılır, sonra `/api/v1/login` oturum açar; token
> saklanmaz. Bunun için SPA ile API aynı ana makinede olmalıdır
> (`localhost:3000` ve `localhost:8000`; birini `127.0.0.1` diğerini
> `localhost` ile açmayın). Farklı bir alan adı veya port kullanılacaksa
> `SANCTUM_STATEFUL_DOMAINS`, `SESSION_DOMAIN` ve `config/cors.php`
> güncellenmelidir. Mobil gibi diğer istemciler `Authorization: Bearer`
> token akışını kullanmaya devam eder.

### 5.3.1 Ön yüz kullanımı

- **Dil:** arayüz Türkçe ve İngilizcedir. Oturumda kullanıcının Ayarlar'daki
  dili, giriş/kayıt ekranında tarayıcı dili ya da sağ üstteki TR/EN seçimi
  geçerlidir. Metinler `src/messages/{tr,en}/*.json` dosyalarındadır; yeni metin
  önce Türkçe dosyaya eklenir (anahtarlar tip denetimine girer), sonra
  `npm run i18n:check` İngilizce karşılığını ister.
- **Kısayollar:** `N` her sayfadan hızlı kayıt panelini açar, `/` işlem
  aramasına gider. Yazı alanındayken devre dışıdır.
- **Gizlilik modu:** göz simgesi tüm tutarları `₺•••` olarak gizler; tercih
  tarayıcıda saklanır.
- **Düzenli işlemler:** `/recurring` sayfasında kira, maaş, abonelik kuralları
  tanımlanır; durdurulup sürdürülebilir. Gider kurallarının aylık karşılığı
  liste başında görünür.
- **Akıllı öneriler:** kayıt fişinde açıklama yazılırken kategori geçmiş
  kayıtlardan kendiliğinden seçilir; kategori elle seçildiyse öneri yalnızca
  yanında gösterilir. `/recurring` sayfası elle girilmiş düzenli ödemeleri
  listeler; "Kural yap" formu doldurur (ilk tarih bir sonraki beklenen gün),
  gizlenen öneriler tarayıcıda saklanır.
- **Kartlar:** `/cards` kart başına limit çubuğu, son ve açık ekstre, aktif
  taksit planları (erken kapama, iptal, silme) ve önümüzdeki 12 ayın taksit
  yükünü gösterir. Taksitli alışveriş formu taksit tutarını önceden hesaplar.
  Kesim günü ve limit Hesaplar sayfasında kart hesabı düzenlenirken girilir.
- **Kurallar:** `/rules` kuralları cümle olarak listeler ("Açıklama migros
  içeriyorsa → Market"). Üstteki deneme kutusuna banka metni yazılınca onu
  hangi kuralın yakaladığı gösterilir. Sihirli değnek kuralı var olan kayıtlara
  uygular: önce kaç kaydın değişeceği sorulur. İçe aktarma ekranında kuralın
  seçtiği satırlar "Kural" etiketi ve dosyadaki asıl metinle görünür.
- **Takvim:** `/calendar` ayın gerçekleşen gelir/giderlerini, yaklaşan düzenli
  işlemleri, taksitleri, kart son ödeme günlerini ve hedef son tarihlerini gün ızgarasında gösterir; gün seçilince
  ayrıntısı açılır. Dar ekranda tutarlar yerine renkli işaretler görünür.
- **Nakit akışı:** `/cashflow` önümüzdeki 30/60/90 gün için bakiye tahminini
  olası aralığıyla çizer; bakiyenin eksiye düşeceği gün varsa uyarır.
- **Senaryolar:** `/scenarios` denemeleri mevcut planla karşılaştırır; senaryo
  sayfasında değişiklikler eklenir ve 6, 12 ya da 24 aylık sonuç görülür.
- **Net varlık:** `/net-worth` varlıkları, borçları, aylık geçmişi ve neyin
  değiştiğini gösterir; ev, araç, kredi gibi kalemler buradan eklenir.
- **Portföy:** `/portfolio` altın, gümüş ve dövizin miktarını, maliyetini, bugünkü
  değerini ve kârını gösterir; alış ve satışlar buradan yazılır, istenirse bir
  hesaptan düşer.
- **Borçlar:** `/debts` kredilerin kalan borcunu, bitişini ve faizini, kişilerle
  borçları gösterir; "Fazladan ödersem?" kaç ay ve ne kadar faiz kazanılacağını hesaplar.
- **Almadan önce dene:** Kartlar sayfasındaki düğmeden tutarı ve taksit sayısını
  yaz; aylık yükü, limiti, bakiyeyi ve diğer taksit seçeneklerini gör.
- **Devreden bütçeler:** Bütçeyi düzenlerken "Devir" bölümünden, kalanın sonraki
  döneme geçip geçmeyeceği seçilir.
- **Maaş gününe göre bütçe:** Bütçeler sayfasındaki "Bütçe dönemi" ile dönem
  maaş gününden başlar; hafta sonuna gelen maaş önceki ya da sonraki iş gününe
  kayar, erken yatan maaş için tek dönem elle değiştirilebilir.
- **İşlem bölme:** Kayıt fişindeki "Kategorilere böl" ile tek fişin tutarı birden
  çok kategoriye ayrılır; bütçe ve raporlar payları kendi kategorisinde sayar.
- **Mutabakat:** Hesaplar'daki "Mutabakat yap" bağlantısı hesabın bakiyesini bankadakiyle
  karşılaştırır ve farkın nedenini arar.
- **İçe aktarma:** `/import` sayfasında banka CSV'si ya da kart PDF'i
  seçilir; sütun eşlemesi düzeltilebilir ve bir sonraki dosya için
  hatırlanır, hatalı ve zaten var olan satırlar (taksit planındakiler dâhil)
  ayrılır, PDF'in dönem borcu satırlarla karşılaştırılır, her satırın
  kategorisi seçilir, onaylananlar tek seferde yazılır. Kayıtlı şablonlar
  aynı sayfada listelenir ve silinebilir.
- **Demo:** `DEMO_MODE=true` iken giriş sayfasında "Kayıt olmadan demoyu dene"
  düğmesi çıkar; ziyaretçiye 6 aylık örnek verili, yalnızca kendisinin
  gördüğü geçici bir hesap açılır. Her sayfanın üstündeki bant hesabın
  geçici olduğunu söyler; "Kendi defterini aç" demodan çıkıp kayıt sayfasına
  götürür. Çıkış yapınca demo verisi hemen silinir. Zamanlayıcı birkaç hesabı
  önceden hazırlar; düğmeye basan ziyaretçi beklemez.
- **Şifremi unuttum:** giriş sayfasındaki bağlantı `/sifremi-unuttum`
  sayfasını açar; e-postadaki bağlantı `/sifre-yenile` sayfasında yeni şifre
  belirletir. Yerelde e-postalar `MAIL_MAILER=log` ile
  `storage/logs/laravel.log` dosyasına yazılır; bağlantı oradan açılabilir.
- **İki adımlı doğrulama:** Profil → "İki adımlı doğrulamayı aç": şifre,
  karekod (ya da elle girilecek anahtar), uygulamadaki kod. Ardından 8
  kurtarma kodu bir kez gösterilir; kopyalanabilir ya da `.txt` olarak
  indirilebilir. Girişte şifreden sonra kod istenir; "Kurtarma kodu kullan"
  ile telefonsuz giriş yapılır.
- **Verilerimi indir / hesabı sil:** Profil → "Verilerin ve hesabın".
  İndirme mevcut şifreyi ister ve `financemaster-YYYY-AA-GG.json` dosyasını
  verir. Silme için şifre istenir, 2FA açıksa kod da istenir, onay için
  e-posta adresi yazılır. Hesap bekleme süresi sonunda silinir; o zamana
  kadar her sayfanın üstünde tarih ve "Silmeyi iptal et" düğmesi görünür.
  Yerelde beklemeden denemek için `ACCOUNT_DELETION_GRACE_DAYS=0` (hemen
  siler) ya da `php artisan finance:delete-scheduled-accounts`.
- **İlk giriş:** yeni kullanıcı `/welcome` adımlarıyla karşılanır (para birimi,
  ilk hesap, ilk kayıt, ilk bütçe); her adım atlanabilir.
- **Veri:** sayfalar TanStack Query önbelleğini paylaşır. Para hareketini
  etkileyen her yazma `ledger` grubunu geçersiz kılar; hesaplar, işlemler,
  bütçeler ve raporlar birlikte tazelenir.

### 5.3.2 Mobil uygulama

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

### 5.4 Ortam değişkenleri

`.env.example`'daki kritik değişkenler:

| Değişken | Açıklama | Varsayılan |
|----------|----------|------------|
| `APP_NAME` | Uygulama adı | `Laravel` |
| `APP_ENV` | Çalışma ortamı (`local`, `production`) | `local` |
| `APP_DEBUG` | Hata detayı göster (production'da **false**) | `true` |
| `APP_URL` | Public base URL | `http://localhost:8000` |
| `SESSION_DOMAIN` | Oturum çerezinin alanı | `localhost` |
| `SANCTUM_STATEFUL_DOMAINS` | Çerezle oturum açabilen SPA adresleri | `localhost:3000,127.0.0.1:3000` |
| `APP_LOCALE` | Varsayılan dil | `en` |
| `DB_CONNECTION` | DB driver — `mysql` (önerilen) veya `sqlite` | `mysql` |
| `DB_HOST` | DB host | `127.0.0.1` |
| `DB_PORT` | DB port | `3306` |
| `DB_DATABASE` | DB adı | `finance` |
| `DB_USERNAME` | DB kullanıcı | `root` |
| `DB_PASSWORD` | DB parola | (boş) |
| `SESSION_DRIVER` | Session storage | `database` |
| `CACHE_STORE` | Cache backend | `database` |
| `QUEUE_CONNECTION` | Queue backend | `database` |
| `MAIL_MAILER` | Mail driver (dev için `log`) | `log` |
| `BCRYPT_ROUNDS` | Bcrypt cost factor | `12` |
| `CORS_ALLOWED_ORIGINS` | API'yi çağırabilecek ön yüz adresleri (virgülle) | `http://localhost:3000,http://localhost:3001` |
| `REGISTRATION_ENABLED` | Yeni hesap açılabilir mi; tanıtım sunucusunda `false` (yalnızca demo) | `true` |
| `DEMO_MODE` | Giriş sayfasında "demoyu dene" ve geçici demo hesapları | `false` |
| `DEMO_TTL_HOURS` | Demo hesabının ömrü (saat) | `24` |
| `DEMO_MAX_ACTIVE` | Aynı anda en fazla demo hesabı | `200` |
| `DEMO_POOL_SIZE` | Önceden hazırlanan demo hesabı (`0`: havuz kapalı) | `3` |
| `ACCOUNT_DELETION_GRACE_DAYS` | Hesap silme isteği ile silme arasındaki gün (`0`: hemen sil) | `7` |
| `DATA_EXPORT_PER_HOUR` | Kullanıcı başına saatlik veri dışa aktarma sınırı | `3` |
| `PASSWORD_BREACH_CHECK` | Parolayı Have I Been Pwned'de ara (testlerde kapalı) | `true` |
| `PASSWORD_BREACH_TIMEOUT` | Sızıntı servisinin en uzun bekleme süresi (sn) | `3` |
| `TRUSTED_PROXIES` | `X-Forwarded-*` başlıklarına güvenilen vekil adresleri (IP/CIDR, virgülle); boşsa başlıklar yok sayılır | (boş) |
| `BACKUP_ENABLED` | Günlük şifreli yedeği zamanla | `false` |
| `BACKUP_TIME` | Yedek saati (UTC) | `03:30` |
| `BACKUP_PUBLIC_KEY` | Yedek açık anahtarı (`finance:backup:keygen`) | (boş) |
| `BACKUP_KEEP_DAILY` / `_WEEKLY` / `_MONTHLY` | Saklanacak günlük / haftalık / aylık yedek | `7` / `4` / `6` |
| `BACKUP_INCLUDE_FILES` | Yüklenen dosyaları (profil fotoğrafları) da yedekle | `true` |
| `BACKUP_ALERT_EMAIL` | Yedek başarısız olursa haber verilecek adres | (boş) |
| `BACKUP_MAX_AGE_HOURS` | `finance:backup:check`: son tam yedek bundan eskiyse sorun | `26` |
| `OPS_ALERT_EMAIL` | Zamanlanmış görev, kuyruk işi ve yedek uyarıları (boşsa `BACKUP_ALERT_EMAIL`); aynı konu için saatte bir e-posta | (boş) |
| `OPS_TASK_GRACE_MINUTES` | `finance:ops:check`: görevin gecikmiş sayılması için bekleme payı (dakika) | `15` |
| `OPS_STUCK_ALERT_MINUTES` | `finance:ops:check`: bütçe uyarısı bu kadar dakikadır bekliyorsa sorun | `30` |
| `OPS_ALERT_THROTTLE_MINUTES` | Aynı konu için iki e-posta arasındaki en kısa süre (dakika) | `60` |
| `BACKUP_PATH` | Yedek klasörü | `storage/app/backups` |
| `BACKUP_DUMP_BINARY` / `BACKUP_CLIENT_BINARY` | Döküm ve istemci programı | `mysqldump` / `mysql` |

> **Neden `database` driver?** Tek bir MySQL instance kurulumunu sadeleştirir;
> `cache`, `sessions`, `jobs` tabloları varsayılan migration setiyle birlikte
> gelir. Production'da yüksek trafikte `redis`'e geçiş önerilir (kolay swap).

### 5.5 Kuyruk işçisi (bildirimler)

`BudgetLimitExceededNotification`, `MonthlySummaryNotification`, ödeme
hatırlatma işi (`SendPaymentReminders`) ve otomatik birikim işi
(`RunGoalAutosave`) kuyruğa yazılır; hem e-posta hem uygulama içi bildirim (Bildirimler sayfası) işçi
çalışınca oluşur. Geliştirme sırasında ayrı bir terminalde:

```bash
php artisan queue:work --tries=3 --backoff=60,600
```

Tekrarlayan işlemlerin yazılması, bütçe uyarısı yeniden denemeleri, süresi
dolan tekrar anahtarlarının ve demo hesaplarının (`finance:prune-demo-users`,
saatlik) temizliği ve bekleme süresi dolan hesapların silinmesi
(`finance:delete-scheduled-accounts`, saatlik) zamanlayıcıyla çalışır;
geliştirmede:

```bash
php artisan schedule:work
```

### 5.6 SQLite alternatifi

`pdo_sqlite` PHP extension'ı yüklü ise MySQL yerine SQLite kullanılabilir:

```ini
# .env
DB_CONNECTION=sqlite
# (DB_HOST, DB_PORT vb. yorum satırı yapılmalı)
```

Extension Windows'ta `php.ini` içinde `;extension=pdo_sqlite` satırından
`;` kaldırılarak etkinleştirilir.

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
│   ├── Actions/                      # para yazan işlemler (Transactions/, Transfers/)
│   ├── Casts/                        # AsMoney
│   ├── Domain/Money/                 # Money değer nesnesi, Currency enum'u
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Api/
│   │   │   │   ├── Auth/             # ApiAuthController (login/2FA/register/logout), PasswordReset, TwoFactor
│   │   │   │   ├── Budget/           # BudgetController
│   │   │   │   ├── Category/         # CategoryController
│   │   │   │   ├── Goal/             # GoalController
│   │   │   │   ├── Notification/     # NotificationController
│   │   │   │   ├── Report/           # ReportController (summary/breakdown/trend)
│   │   │   │   ├── Transaction/      # TransactionController
│   │   │   │   └── User/             # UserController (profile, settings, photo)
│   │   │   └── Controller.php        # base
│   │   ├── Middleware/
│   │   │   └── SetLocale.php         # Auth::user()->locale ile App::setLocale
│   │   ├── Requests/                 # FormRequest sınıfları
│   │   └── Resources/                # API Resource transformer'ları
│   ├── Interface/                    # Repository sözleşmeleri (6 adet)
│   ├── Models/                       # 5 domain modeli
│   ├── Notifications/                # BudgetLimitExceeded, MonthlySummary
│   ├── Providers/
│   │   ├── AppServiceProvider.php
│   │   └── RepositoryServiceProvider.php   # interface → implementation bind
│   ├── Repositories/                 # 6 Eloquent repository
│   └── Services/                     # 7 servis + Contracts/ alt klasörü
├── bootstrap/
│   └── app.php                       # routing & middleware konfig
├── config/                           # auth, cors, sanctum, database, ...
├── database/
│   ├── factories/                    # UserFactory
│   ├── migrations/                   # 9 migration
│   └── seeders/                      # DatabaseSeeder, CategorySeeder
├── routes/
│   ├── api.php                       # /api/v1 uçları
│   ├── console.php                   # zamanlanmış görevler
│   └── web.php                       # kök bilgi yanıtı (JSON)
├── resources/
│   └── lang/                         # en.json, tr.json
├── docs/
│   └── openapi.json                  # üretilen API belgesi
├── tests/                            # bkz. §8
├── finance-master-frontend/          # Next.js 16 + React 19 + TS 5 SPA
│   ├── src/
│   │   ├── api/                      # axios istemcisi, OpenAPI'den üretilen tipler
│   │   ├── components/
│   │   ├── context/                  # React Context provider'ları
│   │   ├── app/                      # App Router: (app) oturumlu, (auth) giriş/kayıt
│   │   ├── hooks/                    # useApi (TanStack Query), useDebouncedValue
│   │   ├── i18n/                     # next-intl sağlayıcısı, ileti tipleri
│   │   ├── messages/                 # tr/ ve en/ altında sayfa başına ileti dosyası
│   │   ├── security/                 # CSP üreticisi (csp.ts)
│   │   ├── proxy.ts                  # her sayfa isteğine CSP nonce'u
│   │   ├── styles/
│   │   └── utils/
│   ├── scripts/                      # i18n denetimi, CSP birim testleri ve canlı CSP denetimi
│   ├── public/
│   ├── package.json
│   ├── next.config.ts
│   ├── postcss.config.mjs
│   ├── tsconfig.json
│   └── eslint.config.mjs
├── mobile/                           # Expo (React Native): Android ve iOS uygulaması
│   ├── src/                          # app/ ekranlar, api/, auth/, i18n/, theme/, ui/, utils/
│   └── tests/                        # node --test
├── composer.json
├── phpunit.xml
└── README.md
```

---

## 7. API Yüzeyi

Tüm endpoint'ler `/api/v1` prefix'i altındadır. Base URL: `http://localhost:8000`.

### 7.1 Auth (public)

| Method | URI | Middleware | Açıklama |
|--------|-----|-----------|----------|
| `POST` | `/api/v1/login` | `throttle:login` | Email + parola → Bearer token (ya da SPA oturumu). 2FA açıksa oturum açılmaz, `data.two_factor: true` ve `data.challenge` döner |
| `POST` | `/api/v1/two-factor-challenge` | `throttle:two-factor` | `challenge` + `code` (6 hane) ya da `recovery_code` → girişi tamamlar. `challenge` alanında hata: belirteç geçersiz, yeniden giriş gerekir |
| `POST` | `/api/v1/forgot-password` | `throttle:forgot-password` | Sıfırlama bağlantısı ister; yanıt hesabın varlığını söylemez |
| `POST` | `/api/v1/reset-password` | `throttle:reset-password` | `token`, `email`, `password`, `password_confirmation` → yeni şifre (oturum açmaz) |
| `GET`  | `/api/v1/registration` | `throttle:30,1` | Yeni hesap açma açık mı (`enabled`) |
| `POST` | `/api/v1/register` | `throttle:10,1` | Yeni kullanıcı + Bearer token. `REGISTRATION_ENABLED=false` iken doğrulamadan önce 403 |
| `GET`  | `/api/v1/demo` | `throttle:30,1` | Demo modu açık mı ve demo hesaplarının ömrü (`enabled`, `ttl_hours`) |
| `POST` | `/api/v1/demo` | `throttle:3,10` | Örnek verili geçici demo hesabı açıp oturum başlatır (kapalıysa 404, kapasite doluysa 503) |
| `POST` | `/api/v1/email-change/confirm` | `throttle:6,1` | E-postadaki bağlantının belirteciyle yeni adresi onayla (oturum gerekmez) |
| `POST` | `/api/v1/logout` | `auth:sanctum` | Mevcut token'ı revoke et |

### 7.2 Transactions

| Method | URI | Middleware | Açıklama |
|--------|-----|-----------|----------|
| `GET`    | `/api/v1/transactions`         | `auth:sanctum` | Liste (type, category_id, account_id, `q` metin araması, `from`/`to` tarih aralığı; `per_page` en çok 50, varsayılan 10/sayfa) |
| `POST`   | `/api/v1/transactions`         | `auth:sanctum` | Yeni işlem (`account_id` isteğe bağlı); gider ise bütçe eşikleri denetlenir. `Idempotency-Key` desteklenir |
| `GET`    | `/api/v1/transactions/{id}`    | `auth:sanctum` | Tek işlem detayı |
| `PUT`    | `/api/v1/transactions/{id}`    | `auth:sanctum` | Güncelle |
| `DELETE` | `/api/v1/transactions/{id}`    | `auth:sanctum` | Sil |

### 7.2.1 Accounts, Transfers, Audit log

| Method | URI | Middleware | Açıklama |
|--------|-----|-----------|----------|
| `GET`    | `/api/v1/accounts`          | `auth:sanctum` | Hesaplar ve hesaplanmış bakiyeler (`?archived=1` arşivdekiler) |
| `POST`   | `/api/v1/accounts`          | `auth:sanctum` | Yeni hesap (ad, tür, para birimi, açılış bakiyesi). `Idempotency-Key` desteklenir |
| `GET`    | `/api/v1/accounts/{id}`     | `auth:sanctum` | Detay |
| `PUT`    | `/api/v1/accounts/{id}`     | `auth:sanctum` | Ad, tür, açılış bakiyesi; para birimi değiştirilemez |
| `DELETE` | `/api/v1/accounts/{id}`     | `auth:sanctum` | Hareket varsa arşivler, yoksa siler; yanıtta `result: archived\|deleted` |
| `POST`   | `/api/v1/accounts/{id}/restore` | `auth:sanctum` | Arşivlenen hesabı geri açar (denetim kaydı `account.restored`) |
| `GET`    | `/api/v1/transfers`         | `auth:sanctum` | Transfer listesi (20/sayfa) |
| `POST`   | `/api/v1/transfers`         | `auth:sanctum` | İki aktif hesap arasında transfer; birimler farklıysa `to_amount` zorunlu. `Idempotency-Key` desteklenir |
| `DELETE` | `/api/v1/transfers/{id}`    | `auth:sanctum` | Transferi sil (iki bakiye de geri döner) |
| `GET`    | `/api/v1/audit-log`         | `auth:sanctum` | Kullanıcının denetim kaydı (`subject_type`, `subject_id` filtre) |

### 7.2.2 Recurring rules, Imports

| Method | URI | Middleware | Açıklama |
|--------|-----|-----------|----------|
| `GET`    | `/api/v1/recurring-rules`      | `auth:sanctum` | Kurallar ve sıradaki tekrar tarihleri |
| `POST`   | `/api/v1/recurring-rules`      | `auth:sanctum` | Yeni kural (`frequency`: weekly/monthly/yearly, `interval`, `start_date`, `end_date`). Geçmiş tekrarlar hemen yazılır. `Idempotency-Key` desteklenir |
| `GET`    | `/api/v1/recurring-rules/{id}` | `auth:sanctum` | Detay |
| `PUT`    | `/api/v1/recurring-rules/{id}` | `auth:sanctum` | Tutar, hesap, kategori, açıklama, bitiş; `paused` ile durdur/sürdür. Takvim değişmez |
| `DELETE` | `/api/v1/recurring-rules/{id}` | `auth:sanctum` | Kuralı sil; yazılmış işlemler kalır |
| `GET`    | `/api/v1/recurring-rules/suggestions` | `auth:sanctum` | Elle girilmiş kayıtlarda bulunan düzenli ödemeler/gelirler (sıklık, ortanca tutar, sonraki beklenen tarih); gizlenenler hariç |
| `POST`   | `/api/v1/recurring-rules/suggestions/{key}/accept` | `auth:sanctum` | Öneriyi tek tıkla kurala çevirir; değerler sunucuda kayıtlardan hesaplanır. Dakikada 20 istek, `Idempotency-Key` desteklenir |
| `POST`   | `/api/v1/recurring-rules/suggestions/{key}/dismiss` | `auth:sanctum` | Öneriyi gizler; seri bir daha önerilmez ve bildirilmez. Dakikada 20 istek |
| `GET`    | `/api/v1/categories/suggest`   | `auth:sanctum` | `description` (ve isteğe bağlı `type`) için önerilen kategori ve eşleşme türü |
| `POST`   | `/api/v1/imports/preview`      | `auth:sanctum`, `throttle:30,1` | CSV, Excel ya da PDF önizleme (multipart `file`, `account_id`, isteğe bağlı sütun eşlemesi ve `invert`). Yanıtta `source`, `template` (eşlemenin kaynağı) ve PDF için `statement` (mutabakat). Ayrıştırma kotası doluysa 503 + `Retry-After` |
| `POST`   | `/api/v1/imports`              | `auth:sanctum`, `throttle:10,1` | Onaylanan satırları tek işlemde yaz (en çok 2000). İsteğe bağlı `template` (başlıklar + eşleme) öğrenilir. `Idempotency-Key` desteklenir |
| `GET`    | `/api/v1/import-templates`     | `auth:sanctum` | Öğrenilmiş ekstre şablonları (en çok 50) |
| `DELETE` | `/api/v1/import-templates/{id}`| `auth:sanctum` | Şablonu sil |
| `POST`   | `/api/v1/sms/preview`          | `auth:sanctum`, `throttle:30,1` | En çok 50 SMS'i çözer; hiçbir şey yazılmaz. Doğrulama kodu SMS'inden içerik dönmez |
| `POST`   | `/api/v1/sms/commit`           | `auth:sanctum`, `throttle:10,1`, `Idempotency-Key` zorunlu | Onaylanan SMS'leri tek işlemde yazar (işlem, taksit planı ya da iptal) |
| `GET`    | `/api/v1/sms-patterns`         | `auth:sanctum` | Öğrenilmiş SMS biçimleri (en çok 50) |
| `DELETE` | `/api/v1/sms-patterns/{id}`    | `auth:sanctum` | Biçimi sil |

### 7.2.3 Planlama (takvim, nakit akışı)

| Method | Endpoint | Middleware | Açıklama |
|--------|----------|------------|----------|
| `GET`  | `/api/v1/calendar`          | `auth:sanctum` | `month=YYYY-AA` (varsayılan bu ay): günlük gerçekleşen toplamlar (`days`), planlanan tekrarlar ve hedef son tarihleri (`events`) |
| `GET`  | `/api/v1/cashflow/forecast` | `auth:sanctum` | `days=7..90` (varsayılan 30): para birimi başına başlangıç bakiyesi, planlanan gelir/gider, günlük değişken harcama, dönem sonu bakiye aralığı, en düşük nokta, gün gün bakiye ve planlanan kalemler |

| `GET` | `/api/v1/spending-plan` | `auth:sanctum` | Sonraki gelire kadar günlük limit; `PUT /settings` ayarlar |
| `GET` | `/api/v1/emergency-fund` | `auth:sanctum` | Fon, aylık ihtiyaç, süre, hedef; `PUT /settings` ayarlar |
| `GET` | `/api/v1/financial-health` | `auth:sanctum` | Puan, bileşenler, kapsam; `/history?months=6\|12` aylık özetler |
| `GET` | `/api/v1/insights` | `auth:sanctum` | Sayfalı içgörüler; `/{id}`, `/{id}/read\|dismiss\|snooze\|restore`, `PUT /preferences` |
| `GET` | `/api/v1/expense-classifications` | `auth:sanctum` | Kategorilerin sınıfı ve önerisi; `PUT /categories/{id}/classification` |
| `GET` | `/api/v1/subscriptions/summary` | `auth:sanctum` | Yük, gelire oran, yenilemeler, iptaller; `/{id}/details\|cancel\|restart\|link` |

### 7.2.4 Kartlar ve taksitler

| Method | Endpoint | Middleware | Açıklama |
|--------|----------|------------|----------|
| `GET`    | `/api/v1/cards`                          | `auth:sanctum` | Kart başına borç, limit, son/açık ekstre, aktif plan sayısı ve 12 aylık taksit takvimi |
| `GET`    | `/api/v1/installment-plans`              | `auth:sanctum` | Taksit planları (`account_id`, `status=active\|completed\|cancelled` süzgeçleri) |
| `POST`   | `/api/v1/installment-plans`              | `auth:sanctum` | Taksitli alışveriş: kart, kategori, tutar, 2–36 taksit, tarih, `already_charged`. `Idempotency-Key` desteklenir |
| `GET`    | `/api/v1/installment-plans/{id}`         | `auth:sanctum` | Tek plan |
| `POST`   | `/api/v1/installment-plans/{id}/close`   | `auth:sanctum` | Erken kapama: kalan taksitleri bugün yazar |
| `POST`   | `/api/v1/installment-plans/{id}/cancel`  | `auth:sanctum` | Gelecek taksitleri durdurur |
| `DELETE` | `/api/v1/installment-plans/{id}`         | `auth:sanctum` | Planı ve yazdığı işlemleri siler |

### 7.2.5 Kategori kuralları

| Method | Endpoint | Middleware | Açıklama |
|--------|----------|------------|----------|
| `GET`    | `/api/v1/transaction-rules`            | `auth:sanctum` | Kurallar, denenme sırasıyla |
| `POST`   | `/api/v1/transaction-rules`            | `auth:sanctum`, `throttle:30,1` | Kural ekle (kullanıcı başına en çok 200) |
| `GET`    | `/api/v1/transaction-rules/{id}`       | `auth:sanctum` | Tek kural |
| `PUT`    | `/api/v1/transaction-rules/{id}`       | `auth:sanctum`, `throttle:30,1` | Verilen alanları değiştir (`is_active` ile aç/kapat) |
| `DELETE` | `/api/v1/transaction-rules/{id}`       | `auth:sanctum` | Kuralı sil; değiştirdiği kayıtlar kalır |
| `POST`   | `/api/v1/transaction-rules/{id}/apply` | `auth:sanctum`, `throttle:10,1` | Var olan kayıtlara uygula; `dry_run: true` önce sayar. Bir seferde en çok 500 kayıt (`truncated`) |

`GET /categories/suggest` isteğe bağlı `account_id` ve `amount` alır; kural
uyarsa `match: "rule"`, `rule_id` ve `rename_to` döner.

### 7.3 Budgets

| Method | URI | Middleware | Açıklama |
|--------|-----|-----------|----------|
| `GET`    | `/api/v1/budgets`         | `auth:sanctum` | Liste + her bütçe için anlık durum (spent/remaining) |
| `POST`   | `/api/v1/budgets`         | `auth:sanctum` | Yeni bütçe (kategori + ay + tutar) |
| `GET`    | `/api/v1/budgets/{id}`    | `auth:sanctum` | Detay |
| `PUT`    | `/api/v1/budgets/{id}`    | `auth:sanctum` | Güncelle |
| `DELETE` | `/api/v1/budgets/{id}`    | `auth:sanctum` | Sil |

### 7.4 Categories

| Method | URI | Middleware | Açıklama |
|--------|-----|-----------|----------|
| `GET`    | `/api/v1/categories`         | `auth:sanctum` | Kullanıcı + varsayılan kategoriler |
| `POST`   | `/api/v1/categories`         | `auth:sanctum` | Yeni özel kategori |
| `GET`    | `/api/v1/categories/{id}`    | `auth:sanctum` | Detay |
| `PUT`    | `/api/v1/categories/{id}`    | `auth:sanctum` | Güncelle |
| `DELETE` | `/api/v1/categories/{id}`    | `auth:sanctum` | Sil (default veya bağlı kategoriler silinemez) |

### 7.5 Goals

| Method | URI | Middleware | Açıklama |
|--------|-----|-----------|----------|
| `GET`    | `/api/v1/goals`         | `auth:sanctum` | Liste; kalan tutar, kalan ay, ayda gereken, son 3 ayın aylık ortalaması ve `on_track` |
| `POST`   | `/api/v1/goals`         | `auth:sanctum` | Yeni hedef (title, target_amount, end_date; isteğe bağlı `current_amount` açılış katkısı olur) |
| `GET`    | `/api/v1/goals/{id}`    | `auth:sanctum` | Detay |
| `PUT`    | `/api/v1/goals/{id}`    | `auth:sanctum` | Başlık, hedef tutar, son tarih (kısmi). Biriken tutar burada değişmez |
| `DELETE` | `/api/v1/goals/{id}`    | `auth:sanctum` | Sil (katkılarıyla birlikte) |
| `GET`    | `/api/v1/goals/{id}/contributions` | `auth:sanctum` | Katkılar, en yeniden eskiye |
| `POST`   | `/api/v1/goals/{id}/contributions` | `auth:sanctum` | Katkı: artı tutar ayırır, eksi geri alır; toplam eksiye düşemez. `Idempotency-Key` desteklenir |
| `DELETE` | `/api/v1/goals/{id}/contributions/{contribution}` | `auth:sanctum` | Katkıyı sil (toplam eksiye düşecekse 422) |
| `PUT`    | `/api/v1/goals/{id}/autosave` | `auth:sanctum` | Otomatik birikim planı: `mode` (fixed/percent), `amount` ya da `percent`, `day` (1–28), isteğe bağlı `from_account_id` + `to_account_id`, `paused` |
| `DELETE` | `/api/v1/goals/{id}/autosave` | `auth:sanctum` | Planı kaldır (geçmiş katkılar ve transferler kalır) |

### 7.5.1 Borçlar, portföy, net varlık, senaryo, mutabakat (ADR 0051)

Hepsi `auth:sanctum` ister. (T): `Idempotency-Key` desteklenir.

| Method | URI | Açıklama |
|--------|-----|----------|
| `GET` | `/api/v1/loans` | Krediler; `meta.totals` para birimi başına |
| `POST` | `/api/v1/loans` | Kredi ekle (T) |
| `GET/PUT/DELETE` | `/api/v1/loans/{id}` | Kredi, ödemeleri ve kalan planı |
| `POST` | `/api/v1/loans/{id}/extra-payments`, `/close`, `/undo` | Ara ödeme, erken kapama, son ödemeyi geri al (T) |
| `GET/POST` | `/api/v1/personal-debts` | Kişilerle borç ve alacak (T) |
| `GET/PUT/DELETE` | `/api/v1/personal-debts/{id}` | Borç ve ödemeleri |
| `POST` | `/api/v1/personal-debts/{id}/payments` | Ödeme (T); tek ödeme `DELETE` ile silinir |
| `GET` | `/api/v1/portfolio` | Eldekiler, değer ve kâr; `stale` olan yaklaşıktır |
| `GET/POST` | `/api/v1/portfolio/trades` | Alış ve satışlar (T); tekil kayıt `GET/PUT/DELETE` |
| `GET` | `/api/v1/market-rates` | Son altın ve döviz fiyatları |
| `POST` | `/api/v1/installment-plans/trial` | Taksit denemesi; kayıt oluşturmaz |
| `GET` | `/api/v1/net-worth` | Toplam, geçmiş ve kalemler (`months` 1–24) |
| `GET/POST` | `/api/v1/net-worth/items` | Elle izlenen varlık ve borçlar (T) |
| `GET/POST` | `/api/v1/scenarios` | Senaryolar (T); kopyalama ve değişiklikler altındadır |
| `GET/POST` | `/api/v1/accounts/{id}/reconciliation` | Açık mutabakat; `/complete` bitirir (T) |
| `GET/PUT` | `/api/v1/budget-periods/{month}` | Bütçe döneminin başlangıcı |
| `PUT/DELETE` | `/api/v1/budgets/{id}/rollover` | Devir kuralı; hepsi `GET /budget-rollovers` |

### 7.6 Reports

| Method | URI | Middleware | Açıklama |
|--------|-----|-----------|----------|
| `GET` | `/api/v1/reports/summary`             | `auth:sanctum` | Toplam gelir / gider / bakiye |
| `GET` | `/api/v1/reports/category-breakdown`  | `auth:sanctum` | Kategoriye göre gider kırılımı (chart-ready) |
| `GET` | `/api/v1/reports/trend`               | `auth:sanctum` | Aylık trend (driver-aware GROUP BY year-month) |

Tümü `?period=daily|weekly|monthly|yearly|custom` ve opsiyonel
`?start_date=YYYY-MM-DD&end_date=YYYY-MM-DD` query parametrelerini kabul eder.

### 7.7 Profile & Settings

| Method | URI | Middleware | Açıklama |
|--------|-----|-----------|----------|
| `GET`    | `/api/v1/profile`         | `auth:sanctum` | Mevcut kullanıcı |
| `PUT`    | `/api/v1/profile`         | `auth:sanctum`, `throttle:10,1` | Profil güncelle. `email` değişirse `current_password` gerekir; adres doğrulanana kadar `pending_email` olarak bekler (`data.email_change_pending`) |
| `DELETE` | `/api/v1/profile/email-change` | `auth:sanctum` | Bekleyen e-posta değişikliğini iptal et |
| `PUT`    | `/api/v1/profile/password` | `auth:sanctum`, `throttle:6,1` | Şifre değiştir (`current_password` gerekir); kullanıcıya bilgi e-postası gider |
| `POST`   | `/api/v1/profile/two-factor` | `auth:sanctum`, `throttle:6,1` | 2FA kurulumunu başlat (`password`) → `secret`, `otpauth_url` |
| `POST`   | `/api/v1/profile/two-factor/confirm` | `auth:sanctum`, `throttle:6,1` | Uygulamadaki `code` ile etkinleştir → `recovery_codes` (yalnızca bu yanıtta) |
| `DELETE` | `/api/v1/profile/two-factor` | `auth:sanctum`, `throttle:6,1` | 2FA'yı kapat (`password` + `code` ya da kurtarma kodu) |
| `POST`   | `/api/v1/profile/two-factor/recovery-codes` | `auth:sanctum`, `throttle:6,1` | Kurtarma kodlarını yenile (`password`); eskiler geçersiz olur |
| `POST`   | `/api/v1/profile/export` | `auth:sanctum`, `throttle:data-export` | Bütün veriyi JSON dosyası olarak indir (`password`); denetim kaydı + e-posta |
| `POST`   | `/api/v1/profile/deletion` | `auth:sanctum`, `throttle:6,1` | Hesap silme iste (`password`, 2FA açıksa `code`) → 202 `deletion_scheduled_for`; bekleme süresi 0 ise 200 `deleted: true` |
| `DELETE` | `/api/v1/profile/deletion` | `auth:sanctum`, `throttle:6,1` | Bekleyen silme isteğini iptal et → `cancelled` |
| `POST`   | `/api/v1/profile/photo`   | `auth:sanctum` | Profil fotoğrafı yükle (multipart) |
| `DELETE` | `/api/v1/profile/photo`   | `auth:sanctum` | Profil fotoğrafını sil |
| `GET`    | `/api/v1/settings`        | `auth:sanctum` | currency + locale |
| `PUT`    | `/api/v1/settings`        | `auth:sanctum` | currency / locale güncelle |

### 7.8 Standart yanıt zarfı

Tüm uçlar `/api/v1` altındadır. Eski `/api/...` yolları artık 404 döner.

**Başarılı yanıt:** `{ data, meta?, message? }`

```json
{
  "data": [ { "id": 1, "amount": "450.00", "type": "expense", "...": "..." } ],
  "meta": { "current_page": 1, "last_page": 3, "per_page": 15, "total": 42 }
}
```

- Tek kayıt: `{ "data": { ... } }`
- Değişiklik (oluştur/güncelle/sil): `{ "data": { ... }, "message": "İşlem güncellendi." }` ya da yalnızca `message`
- Para tutarları kayıpsız ondalık metin olarak gelir (`"450.00"`).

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
| 401 | `unauthenticated` | Oturum ya da token yok |
| 403 | `forbidden` | Policy reddetti |
| 404 | `not_found` | Başka kullanıcının kaydı da 404 döner |
| 405 | `method_not_allowed` | |
| 409 | `category_in_use` | İşlemi olan kategori silinemez |
| 419 | `csrf_mismatch` | SPA oturumunda CSRF çerezi eksik |
| 422 | `validation_failed` | Ek olarak `errors: { alan: [mesajlar] }` |
| 429 | `too_many_requests` | Hız sınırı |
| 500 | `server_error` | Ayrıntı yalnızca `APP_DEBUG=true` iken |

`request_id`, `X-Request-Id` başlığıyla aynıdır; günlüklerde aramak için kullanılır.

**Token ile giriş (login/register):**

```json
{
  "data": {
    "token": "1|...",
    "token_type": "Bearer",
    "user": { "id": 1, "name": "...", "email": "...", "currency": "TRY", "locale": "tr" }
  }
}
```

### 7.9 OpenAPI belgesi ve TypeScript tipleri

Belge koddan üretilir ([Scramble](https://scramble.dedoc.co)); elle yazılmaz.

```bash
php artisan api:openapi           # docs/openapi.json yazar
php artisan api:openapi --check   # belge güncel değilse hata verir (CI)
```

- Etkileşimli belge: `http://localhost:8000/docs/api` (yalnızca yerel ortamda).
- Komut, tüm 4xx/5xx yanıtlarını tek `ApiError` şemasına bağlar.
- Ön yüz tipleri bu belgeden üretilir:

```bash
cd finance-master-frontend
npm run api:types   # src/api/schema.d.ts
```

`src/api/types.ts` elle tip yazmaz, `schema.d.ts` içinden türetir. Arka uçta bir
yanıt değişirse önce `api:openapi`, sonra `api:types` çalıştırılır; tip denetimi
ön yüzdeki uyumsuzluğu hemen gösterir.

---

## 8. Test Altyapısı

Testler MySQL üzerinde, ayrı `finance_test` veritabanında çalışır (`phpunit.xml`).

```
tests/
├── Feature/
│   ├── Api/
│   │   ├── AccountApiTest.php           # hesaplar, türetilen bakiye
│   │   ├── AccountDeletionTest.php      # bekleme süreli hesap silme, iptal
│   │   ├── AccountEraserTest.php        # silmede hiçbir tabloda artık kalmaması
│   │   ├── ApiLoggingTest.php           # günlükte yalnızca alan adları, kişisel değer yok
│   │   ├── AuditLogTest.php             # yalnızca eklenebilir denetim kaydı
│   │   ├── BudgetConcurrencyTest.php    # iki bağlantıyla bütçe eşiği yarışı
│   │   ├── BudgetIntegrityTest.php
│   │   ├── BudgetListTest.php           # bütçe durumları tek sorguda
│   │   ├── BudgetOutboxTest.php
│   │   ├── DataExportTest.php           # JSON dışa aktarma, gizli alan yokluğu
│   │   ├── DemoModeTest.php             # demo hesabı yalıtımı ve kısıtları
│   │   ├── EmailChangeTest.php          # e-posta değişikliği doğrulaması
│   │   ├── AutoEntryTest.php            # transfer tekrarı, ayraç, eksi, başlıksız dosya, toplu yazma, SMS iptali
│   │   ├── FinancialIntegrityTest.php   # taksit kilidi, saat dilimi, ileri tarih, sınırlar
│   │   ├── GoalContributionTest.php
│   │   ├── IdempotencyTest.php
│   │   ├── IdentityPrivacyTest.php      # hesap başına giriş/2FA sayacı, ortak şifre sayacı, KVKK
│   │   ├── ImportTest.php               # CSV ekstre, kaynak sınırları
│   │   ├── ImportIsolationTest.php      # PDF alt süreci: süre, bellek, çökme, çıktı; eşzamanlılık kotası
│   │   ├── PdfImportTest.php            # PDF ekstre, mutabakat, taksit, bomba
│   │   ├── StatementTemplateTest.php    # Parmak izi, öğrenen ve hazır şablonlar
│   │   ├── NotificationApiTest.php
│   │   ├── PasswordAndProfileTest.php
│   │   ├── PasswordResetTest.php        # şifremi unuttum
│   │   ├── PlanningTest.php             # takvim, nakit akışı
│   │   ├── RecoveryTest.php             # yarıda kalan işlem, outbox kurtarma
│   │   ├── RecurringRuleTest.php
│   │   ├── ReportApiTest.php
│   │   ├── ResponseEnvelopeTest.php     # yanıt/hata zarfı, /api/v1
│   │   ├── SecurityHeadersTest.php      # güvenlik başlıkları, CORS
│   │   ├── SmartSuggestionTest.php
│   │   ├── SmsCaptureTest.php           # SMS önizleme/kayıt, OTP, HMAC izi, kalıp, iptal
│   │   ├── TransactionApiTest.php
│   │   ├── TransactionFilterTest.php
│   │   ├── TransferApiTest.php
│   │   ├── TrustedProxiesTest.php       # X-Forwarded-* yalnızca güvenilen vekilden
│   │   └── TwoFactorTest.php            # iki adımlı doğrulama, giriş sınırları
│   ├── Auth/
│   │   ├── ApiAuthControllerTest.php
│   │   └── PasswordPolicyTest.php       # sızmış parola, k-anonimlik, servis kesintisi
│   ├── Console/
│   │   ├── BackupTest.php               # yedek, doğrulama, geri yükleme, saklama, anahtar
│   │   ├── BackupToolsTest.php          # gerçek tar/mysqldump/mysql ile uçtan uca
│   │   ├── MonthlySummaryTest.php
│   │   ├── OperationsTest.php           # görev/iş hatası uyarısı, gecikme, kilit, yedek tazeliği, saklama
│   │   ├── GoalAutosaveTest.php         # otomatik birikim: ayda bir, tavan, bakiye, bozuk plan, kuyruk seçimi
│   │   ├── ImportTempFilesTest.php      # ayrıştırma geçici dosyaları: 0700/0600, kilitli dosya korunur, süre bazlı temizlik
│   │   ├── PaymentRemindersTest.php     # kart/tekrarlayan ödeme hatırlatması, bir kez, ödenmiş ekstre, ayar
│   │   ├── RecurringSuggestionsTest.php # düzenli ödeme bildirimi: bir kez, dokunulan seri, tek tıkla kural, gizleme
│   │   └── SpendingAlertsTest.php       # ortanca/MAD ölçüsü, imleç, toplu insert, planlı kayıt, eşzamanlı tarama
│   └── Security/AuthorizationTest.php   # IDOR, Policy
├── Unit/
│   ├── BudgetServiceTest.php
│   ├── CiHygieneTest.php                # SHA'ya sabit eylemler, özetli imajlar, süre sınırı
│   ├── MoneyTest.php
│   ├── Sms/SmsParserTest.php            # SMS çözümleyici: külliyat, uç durumlar, düşmanca girdi
│   ├── ImageMetadataTest.php            # fotoğraftan EXIF/konum atma, yön korunur
│   ├── ThreatModelEvidenceTest.php      # tehdit modelindeki her test gerçekten var
│   ├── TotpTest.php                     # RFC 6238 test vektörleri
│   └── Backup/
│       ├── BackupCipherTest.php         # şifreleme; değiştirme, kesme, sıra bozma
│       ├── BackupRetentionTest.php      # dede–baba–oğul saklama
│       └── StreamingProcessTest.php     # kabuksuz süreç, akış, hata
└── TestCase.php
```

### Çalıştırma

```bash
php artisan test
# Yedek testleri sodium eklentisi ister; php.ini'de kapalıysa:
php -d extension=sodium vendor/bin/phpunit

# CI ile aynı denetimler
composer check
npm --prefix finance-master-frontend run check
# Commit öncesi kanca (Pint, ESLint, .env koruması)
composer hooks
```

`BackupToolsTest` gerçek `tar`, `mysqldump` ve `mysql` programlarını
kullanır; bulunamazlarsa atlanır. CI'da hepsi çalışır. CI'daki `docker`
işi ise yığını kurar ve şu adımları gerçekten dener: Blade arayüzünün duman
testi, yedek, doğrulama, prova veritabanına geri yükleme ve Next.js arayüzüne
geçiş.

Testler yalnızca adında `test` geçen bir veritabanında başlar (`tests/TestCase.php`):
`RefreshDatabase` tabloları silip yeniden kurar.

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
feat(transactions): add recurring transaction support
fix(auth): resolve Sanctum guard not defined error
refactor(budget): extract notification logic to BudgetAlertNotifier
security(idor): add category ownership validation to StoreTransactionRequest
docs(readme): update API surface and architecture sections
chore(deps): bump laravel/sanctum to ^4.4
```

Mesaj gövdesi **ne** yapıldığından çok **neden** yapıldığını anlatmalı:
hangi sorun çözüldü, hangi alternatif düşünüldü, hangi davranışsal
sonuçları olduğu.

### 9.3 Kod kalite kontrolleri ve CI

Her push ve PR'da `.github/workflows/ci.yml` yedi iş çalıştırır: arka uç (MySQL 8
ve MariaDB 10.6), arayüz varlıkları, tarayıcı, Next.js, mobil ve Docker yığını. Aynı denetimler
yerelde de çalıştırılabilir:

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
   - Yeni endpoint varsa README §7'ye satır eklendi mi?
   - Yeni servis/repository varsa §2.2 / §2.3 güncel mi?
   - Migration eklendiyse `php artisan migrate` taze DB'de çalıştırıldı mı?
   - Test eklenmemişse PR description'da nedeni belirtildi mi?
4. PR description'a **before/after** davranışı yaz (özellikle bug fix'lerde).

---

## 10. Yol Haritası

| Faz | PR | Açıklama | Durum |
|-----|------|----------|-------|
| **Faz 1 — Altyapı** | PR-01 | API route dosyasının `bootstrap/app.php`'de aktive edilmesi | ✅ Tamamlandı |
| Faz 1 | PR-02 | Sanctum kurulumu, `sanctum` + `api` guard tanımı, CORS | ✅ Tamamlandı |
| Faz 1 | PR-03 | Controller `$this->middleware()` çağrılarının route layer'a taşınması, `Http\Kernel.php` silinmesi | ✅ Tamamlandı |
| Faz 1 | PR-04 | `ApiAuthController` (login/register/logout token akışı) + `UserServiceInterface` | ✅ Tamamlandı |
| Faz 1 | PR-05 | `BudgetService::checkBudgetsForTransaction` + driver-aware `ReportRepository` + MySQL migration | ✅ Tamamlandı |
| **Faz 2 — Güvenlik** | PR-06 | IDOR koruması: `category_id` kullanıcı kapsamlı doğrulama; hız sınırları | ✅ Tamamlandı |
| Faz 2 | PR-07 | Toplu atama sıkılaştırma; parola `hashed` cast ile (mutator kaldırıldı) | ✅ Tamamlandı |
| Faz 2 | PR-08 | `UpdateProfilePhotoRequest` MIME ve boyut kuralları (piksel boyutu sınırı yok) | 🟡 Kısmen |
| **Faz 3 — Kalite** | PR-09 | `Policy` sınıfları + `Gate::authorize` | ✅ Tamamlandı |
| Faz 3 | PR-10 | Enum'lar: `Currency` var; `TransactionType`, `ReportPeriod` hâlâ metin | 🟡 Kısmen |
| Faz 3 | PR-11 | `BaseApiController` + `ApiResponse` trait (hata zarfı `ApiExceptionRenderer` ile tek tip) | 🔄 Planlandı |
| Faz 3 | PR-12 | Larastan statik analiz CI'da (seviye 5; hedef 6+) | 🟡 Kısmen |
| Faz 3 | PR-13 | Alan test paketi: 230+ özellik ve birim testi (kapsam yüzdesi ölçülmüyor) | ✅ Tamamlandı |
| **Faz 4 — Özellikler** | PR-14 | Çoklu hesap (banka / kart / nakit) — `accounts` tablosu, `Transaction.account_id`, transfer; alt birimde tutar, idempotency, outbox, denetim kaydı | ✅ Tamamlandı |
| Faz 4 | PR-15 | Yatırım takibi — hisse yalnızca izlenir (liste, arama, grafiğe bağlantı); fon ve kripto yok | 🟡 Kısmen |
| Faz 4 | PR-16 | Döviz ve emtia takibi (USD/EUR/altın/gümüş), portföy ve net varlık | ✅ Tamamlandı |
| Faz 4 | PR-17 | Tekrarlayan işlemler (recurring) — kira, abonelik, fatura; CSV ekstre içe aktarma | ✅ Tamamlandı |
| Faz 4 | PR-18 | Excel + PDF export (`maatwebsite/excel` + `dompdf`) | 🔄 Planlandı |
| Faz 4 | PR-19 | Bildirim genişletme — push, Slack, gelişmiş eşik ayarları | 🔄 Planlandı |
| **Faz 5 — Olgunluk** | PR-20 | OpenAPI belgesi + üretilen TS tipleri + GitHub Actions CI | ✅ Tamamlandı |
| Faz 5 | — | Takvim, nakit akışı tahmini, akıllı kategori ve düzenli ödeme önerileri | ✅ Tamamlandı |
| Faz 5 | — | Sağlamlaştırma: e-posta değişikliği doğrulaması, CSV kaynak sınırları, bütçe N+1, outbox kurtarma, güvenlik başlıkları | ✅ Tamamlandı |
| Faz 5 | — | Demo modu, ADR'ler, tehdit modeli, ekran görüntüleri | ✅ Tamamlandı |
| **Faz 6 — Canlıya hazırlık** | — | Parola sıfırlama, iki adımlı doğrulama (TOTP), hesap+IP giriş sınırı | ✅ Tamamlandı |
| Faz 6 | — | Hesap silme ve veri dışa aktarma (KVKK) | ✅ Tamamlandı |
| Faz 6 | — | Docker, otomatik şifreli yedek ve geri yükleme provası | ✅ Tamamlandı |
| Faz 6 | — | Ön yüzde nonce tabanlı CSP ve CI denetimi | ✅ Tamamlandı |
| Faz 6 | — | Yayın hazırlığı: HTTPS ön kapısı, kayıt kapatma, ücretsiz yayın rehberi, LICENSE/SECURITY/CHANGELOG | ✅ Tamamlandı |
| Faz 6 | — | Blade uçtan uca tarayıcı testleri (`tests/browser`) | ✅ Tamamlandı |
| **Faz 7 — Türkiye modülleri** | — | Kredi kartı ekstre döngüsü ve taksit takvimi | ✅ Tamamlandı |
| Faz 7 | — | Otomatik giriş: kategori kuralları (dizinli eşleştirme, toplu uygulama) | ✅ Tamamlandı |
| Faz 7 | — | Otomatik giriş: banka ekstre şablonları ve PDF (parmak izi, PDF tablo çıkarma, mutabakat) | ✅ Tamamlandı |
| Faz 7 | — | Otomatik giriş: SMS ile kayıt (sözlük + öğrenen kalıp, Android paylaş menüsü) | ✅ Tamamlandı |

---

## Lisans

[MIT](LICENSE)
