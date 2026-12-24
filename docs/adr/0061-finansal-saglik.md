# 0061. Finansal sağlık puanı

- Durum: Kabul edildi
- Tarih: 2026-12-23

## Bağlam

Kullanıcı modülleri tek tek gezmeden genel durumunu görmek istiyor. Tek sayı kolay yanıltır:
eksik veriyi sıfır saymak kötü puan, ağırlıkları gizlemek güvensizlik üretir.

## Karar

1. Altı bileşen ve ağırlıkları `config/financial_health.php` içindedir: nakit akışı 25,
   borç yükü 20, acil durum fonu 20, birikim oranı 15, bütçe 10, ödeme düzeni 10.
2. Hesaplanamayan bileşen puana katılmaz, ağırlığı toplamdan düşer. Hesaplanan ağırlık
   60'ın altındaysa toplam puan gösterilmez.
3. Ödeme düzeninde yalnızca kullanıcının yazdığı ödeme kanıttır. Zamanlayıcının yazdığı
   kayıt ödemenin yapıldığını göstermez.
4. Gelir düzensizse pencere üç aydan on iki aya çıkar.
5. Ayda bir özet saklanır. Kural değişirse sürüm artar; farklı sürümler karşılaştırılmaz.
   Geçmiş puan geriye dönük üretilmez.
6. Puan resmî kredi notu, tavsiye ya da değerlendirme değildir; sayfa bunu yazar.

## Sonuçlar

- Yeni kullanıcı grafiği boş görür; ay geçtikçe dolar.
- Ayrıntı: [Finansal sağlık](../financial-health.md).

## Kodda

`FinancialHealth`, `PaymentRegularity`, `HealthHistory`, `finance:record-health`;
`FinancialHealthTest`.
