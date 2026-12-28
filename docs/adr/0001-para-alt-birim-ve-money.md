# 0001 — Tutarlar tamsayı alt birim ve `Money` değer nesnesi

**Durum:** Kabul edildi

**Sonradan değişenler (2026-12-27):** Rapor ve bütçede dönüşüm hâlâ yoktur. Net varlık, tutarları kurla kullanıcının birimine çevirir ([ADR 0036](0036-net-varlik.md)).

## Bağlam

İlk sürümde tutarlar `decimal` sütunlarda tutuluyor, PHP tarafında `float`
olarak toplanıyordu. Kayan noktalı sayılarda `0.1 + 0.2` tam olarak `0.3`
etmez. Bu yüzden bütçe sınırına tam ulaşan bir kullanıcı "aşıldı" uyarısı
alabiliyordu. Ayrıca farklı para birimindeki tutarlar (TRY ile USD) fark
edilmeden toplanabiliyordu.

## Karar

- Her tutar veritabanında **alt birim (kuruş/sent) cinsinden `bigint`**
  olarak (`amount_minor`, `target_amount_minor`, …) ve yanında kendi
  `currency` sütunuyla saklanır.
- Kodda tutar her zaman `App\Domain\Money\Money` değer nesnesidir: tamsayı
  alt birim + `Currency` enum'u (TRY, USD, EUR). Nesne değiştirilemez;
  işlemler yeni nesne döndürür.
- Farklı birimdeki iki tutar toplanamaz, çıkarılamaz, karşılaştırılamaz:
  `CurrencyMismatch` fırlatılır.
- Yüzde tamsayı aritmetiğiyle hesaplanır (`Money::percentOf`, kuruşun
  yüzde biri hassasiyetinde, metin döner); eşik karşılaştırması `bccomp`
  ile yapılır. Hesaplamada `float` kullanılmaz. Girdi olarak sayı gelirse
  önce 6 basamaklı metne çevrilir, sonra alt birime ayrıştırılır.
- Eloquent'te `AsMoney` cast'i sanal `amount` özniteliğini iki sütuna eşler.
- API tutarları **ondalık metin** olarak döndürür (`"1250.00"`); girdide
  metin ve sayı kabul edilir, metin önerilir.

## Sonuçlar

- Kuruş kaybı ya da yuvarlama sürprizi olmaz; testler `0.10 + 0.20 = 0.30`
  durumunu açıkça doğrular.
- Birim karışıklığı derleme anında değil ama ilk işlemde, sessizce değil
  istisnayla yakalanır.
- Bedeli: her sorgu ve kaynak sınıfı dönüşüm yapmak zorunda; ham SQL
  toplamları alt birim döndürür ve `Money::ofMinor` ile sarılmalıdır.
- Kur dönüşümü bilinçli olarak yoktur; raporlar ve bütçeler tek para
  biriminde çalışır.

## Değerlendirilen alternatifler

- **`decimal` + `bcmath`:** Doğruluk sağlanır ama birim bilgisi tutarla
  birlikte taşınmaz; karışma riski kalır.
- **`moneyphp/money` paketi:** Olgun ama bu projenin ihtiyacından büyük.
  Üç para birimi için küçük, test edilmiş bir değer nesnesi yeterli.

## Kodda

- `app/Domain/Money/Money.php`, `Currency.php`, `CurrencyMismatch.php`
- `app/Casts/AsMoney.php`
- Testler: `tests/Unit/MoneyTest.php`,
  `tests/Feature/Api/BudgetIntegrityTest.php::test_money_is_exact_decimal_not_float`
