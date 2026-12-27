# Finansal sağlık

Tarih: 2026-12-23.

## Kullanıcı ihtiyacı

Genel durumu tek bakışta, nedeniyle birlikte görmek. Karar: [ADR 0061](adr/0061-finansal-saglik.md). Sayfa: `/financial-health`.

Puan uygulama içi bir özettir. Resmî kredi notu, kredi uygunluğu ya da finansal tavsiye değildir.

## Hesaplama yöntemi

| Bileşen | Ağırlık | Ölçü | 0 puan | 100 puan |
|---------|---------|------|--------|----------|
| Nakit akışı | 25 | giren / çıkan para (anapara dahil) | %70 | %100 |
| Borç yükü | 20 | aylık taksitler / gelir | %50 | %10 |
| Acil durum fonu | 20 | karşılanan ay | 0 | 6 |
| Birikim oranı | 15 | (gelir − gider) / gelir | %0 | %20 |
| Bütçe | 10 | harcanan / bütçe, son 3 dönem | %150 | %100 |
| Ödeme düzeni | 10 | zamanında ödenen / günü gelen, 180 gün | 0 | hepsi |

Aralar doğrusaldır. Toplam = Σ(ağırlık × puan) / Σ(hesaplanan ağırlık). Değerler
`config/financial_health.php` içindedir; değişirse `version` artırılır.

## Veri kaynakları

Aylık gelir ve gider özeti, krediler, kart taksitleri, bütçeler ve devirleri, acil durum fonu, kullanıcının yazdığı ödemeler.

## Finansal varsayımlar

- Düzenli gelirde son üç, düzensizde son on iki tam ay kullanılır. Düzensiz: son altı kayıtlı ayda (en az üç) en düşük ay en yüksek ayın yarısından az.
- Kredi anaparası nakit akışında çıkıştır, birikim oranında gider değildir.
- Ödemede üç gün gecikme zamanında sayılır (`grace_days`); kararı verilmemiş ödeme hesaba girmez.
- Zamanlayıcının yazdığı kayıt ödeme kanıtı sayılmaz. Kartta son güne kadar ödeme yapılmış ya da kesim günü borç kalmamış olması yeterlidir.

## Eksik veri davranışı

Hesaplanamayan bileşen puan almaz, nedeni yazar ve ağırlığı düşer. Hesaplanan ağırlık yüzde 60'ın altındaysa toplam puan yoktur. Gelir ve gider bileşenleri için en az iki kayıtlı ay, ödeme düzeni için en az üç ödeme gerekir. Yalnızca kredi taksidi yazılmış ay kayıtlı ay sayılmaz.

## Yuvarlama yöntemi

Bileşen puanı aşağı, toplam en yakın tam sayıya yuvarlanır. Oranlar on binde bir çözünürlükte tam sayıdır.

## Para birimi davranışı

Yalnızca ana para birimi. Aylık özet, birimiyle birlikte saklanır; birim değişince eski özetler karışmaz.

## Sınır durumları

Gelirsiz ay düzensiz gelirde tek başına ceza değildir. Borcu olmayan, geliri bilinmese de borç yükünden tam puan alır. Devirle aşılmış bütçe sıfır puandır.

## Performans yaklaşımı

Aylık özet, fon ve sağlık arasında paylaşılır. Geçmiş, ayda bir satırlık özettir (`finance:record-health`). Ölçüm: [başarım](performance-report.md).

## Test kanıtları

`tests/Feature/FinancialHealthTest.php`: bileşenler, eksik veri, düzensiz gelir, ödeme kanıtı, sürüm, geçmiş, gizlilik, API ve kullanıcı ayrımı.

## Bilinen sınırlamalar

Ağırlıklar bir tasarım kararıdır, istatistiksel model değildir. Modül kurulmadan önceki aylar için geçmiş puan üretilmez. Son 90 günde işlemi olmayan kullanıcı için aylık kayıt yazılmaz.
