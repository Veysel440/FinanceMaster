# Finansal içgörüler

Tarih: 2026-12-23.

## Kullanıcı ihtiyacı

Önemli değişiklikleri sayfa sayfa aramadan görmek. Karar: [ADR 0062](adr/0062-icgoruler.md). Sayfa: `/insights`.

## Hesaplama yöntemi

| Grup | İçgörüler |
|------|-----------|
| Harcama | kategori artışı, isteğe bağlı artış, zorunlu giderin payı, mevsimlik artış |
| Gelir | gelir düşüşü, birikim oranı düşüşü |
| Ödemeler | nakit açığı, yoğun ödeme haftası, borç yükü artışı |
| Planlama | hızlı tükenen bütçe, yetişmeyen hedef, azalan fon |
| Abonelikler | fiyat artışı, yıllık yük, yeni düzenli gider |
| Tasarruf | varsayımsal azaltma örneği |

Aylık kıyas, son tam ay ile ondan önceki üç kayıtlı ayın ortalaması arasındadır. Yüzde eşiği
ve en az tutar farkı birlikte aranır (`config/insights.php`). Sıralama önce önem, sonra türdür.

Tasarruf örneği: isteğe bağlı en büyük kategorinin yüzde 15'i. Ayda 4.000 lira için ayda 600,
yılda 7.200 lira.

## Veri kaynakları

Aylık özet, bütçe hızı, hedef tahmini, abonelik fiyat geçmişi, düzenli gider adayları, harcama planı ve acil durum fonu. Hepsi mevcut servislerdir.

## Finansal varsayımlar

Tasarruf örneği gerçekleşmiş tasarruf değildir ve böyle yazılır. Nakit açığı tahmine dayanır. İçgörü para taşımaz, kayıt değiştirmez.

## Eksik veri davranışı

Yeterli ay yoksa kıyas yapılmaz. Sınıflandırılmamış gider yüzde 30'a ulaşırsa zorunlu giderin payı hesaplanmaz. Hiçbir şey bulunmazsa sayfa bunu söyler, içgörü uydurmaz.

## Yuvarlama yöntemi

Yüzdeler aşağı yuvarlanan tam sayılardır; tutarlar kuruştur.

## Para birimi davranışı

Yalnızca ana para birimi. En az tutar farkı birime göre ayrı ayarlanır.

## Sınır durumları

Aynı (tür, konu, dönem) bir kez yazılır; okundu, gizlendi ve ertelendi seçimi yeniden hesapta korunur. Gelir düşünce ayrıca birikim uyarısı verilmez. Dönemin ilk beşte birinde bütçe hızı değerlendirilmez; aşılmış bütçe yine bildirilir.

## Performans yaklaşımı

Günde bir kez: saatlik `finance:refresh-insights` ya da sayfa ilk açıldığında. Kullanıcı elle de yenileyebilir (dakikada en çok 10). Web'in genel bakışı yalnızca kayıtlı içgörüyü okur; mobil özet günün ilk açılışında hesaplatır. Ölçüm: [başarım](performance-report.md).

## Test kanıtları

`tests/Feature/FinancialInsightsTest.php`: kurallar, yinelenmeme, gizleme, erteleme, tercihler, kapanma, gizlilik, TR/EN, API ve kullanıcı ayrımı.

## Bilinen sınırlamalar

Eşikler sabittir, kullanıcıya göre öğrenmez. Genel bakıştaki içgörü en çok bir gün eski olabilir; daha eskisi gösterilmez, sayfaya yönlendirilir. 14 gündür kayıt girmeyen kullanıcının içgörüsü yalnızca sayfayı açınca hesaplanır.
