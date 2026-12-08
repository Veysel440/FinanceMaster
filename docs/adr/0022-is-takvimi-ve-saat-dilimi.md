# 0022 — Zaman damgası UTC, "bugün" Türkiye takvimine göre

**Durum:** Kabul edildi

## Bağlam

Uygulama saat dilimi UTC. Zaman damgaları için doğru; ama "bugün" de UTC
ile hesaplanıyordu. Türkiye UTC+3 (yaz saati yok) olduğu için her gece
00:00–03:00 arası "bugün" hâlâ dündü:

- Bugün başlayan tekrar kuralı yazılmıyor, taksit düşmüyordu.
- Bugünkü alışveriş ya da hedef katkısı "gelecek tarih" diye reddediliyordu.
- Ayın ilk gecesi "bu ay" raporu geçen ayı gösteriyordu.
- Zamanlanmış görevler 00:10 UTC'de, yani Türkiye'de 03:10'da çalışıyordu.

## Karar

- Zaman damgaları (`created_at`, `claimed_at` …) UTC kalır; veritabanında
  saat dilimi dönüşümü yapılmaz.
- Tarih mantığı tek yerden geçer: `App\Support\BusinessDate`.
  `today()` iş saat diliminin (`APP_BUSINESS_TIMEZONE`, varsayılan
  `Europe/Istanbul`) tarihini **UTC gece yarısı** olarak döndürür. `date`
  sütunları da UTC gece yarısı olarak okunduğu için ikisi doğrudan
  karşılaştırılır.
- Doğrulama kuralları `before_or_equal:today` yerine
  `before_or_equal:`.BusinessDate::todayString() kullanır (Laravel'in `today`
  sözcüğü UTC'dir).
- Rapor dönemleri (`monthly`, `weekly` …) iş gününden hesaplanır ve tarih
  aralığıyla sorgulanır (`MONTH()` sütunu sardığı için dizini bozuyordu).
- Günlük görevler `->timezone(BusinessDate::timezone())` ile Türkiye
  saatinde çalışır.
- **İleri tarihli hareket bakiyeye girmez (ADR 0002 eki):** bakiye bugüne
  kadarki hareketlerdir; ileri tarihli olanlar hesapta `upcoming` alanında
  ayrı gösterilir ve nakit akışı tahmininde kendi günlerine planlanmış kalem
  olarak (`source: transaction`) girer. Banka da vadesi gelmemiş talimatı
  bakiyeden düşmez; kart borcu ve limit hesabı da buna göre düzelir.

## Sonuçlar

- Gece yarısından sonraki üç saatte tarih hataları kalmadı.
- İş saat dilimi tek ayar; çok bölgeli kullanıma geçilirse kullanıcıya
  özel saat dilimine dönüşür (bugün tek bölge, bilinçli basitlik).
- `CarbonImmutable::today()` ve `now()->month` yeni kodda kullanılmamalı;
  `BusinessDate` kullanılır.

## Değerlendirilen alternatifler

- **`app.timezone = Europe/Istanbul`:** Laravel zaman damgalarını uygulama
  saat diliminde, ofsetsiz yazar. Mevcut UTC verisi kayardı; yedek, günlük
  ve kuyruk zamanları karışırdı.
- **Kullanıcı başına saat dilimi:** Doğru ama bugün tek bölge var;
  `BusinessDate` arayüzü buna geçişi tek noktadan yapmaya izin verir.

## Kodda

- `app/Support/BusinessDate.php`, `config/app.php` (`business_timezone`),
  `routes/console.php`, `app/Repositories/ReportRepository.php::applyDateFilter`,
  `app/Services/AccountService.php::attachBalances`,
  `app/Services/Planning/CashflowForecast.php`
- Testler: `tests/Feature/Api/FinancialIntegrityTest.php` (Türkiye'de gece
  01:30'da bugün, bugün başlayan kural, bugünkü alışveriş, ayın ilk gecesi
  raporu, ileri tarihli hareket)
