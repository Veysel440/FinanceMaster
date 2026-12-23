# 0062. Kural tabanlı finansal içgörüler

- Durum: Kabul edildi
- Tarih: 2026-12-23

## Bağlam

Verideki değişiklik (artan kategori, düşen gelir, yaklaşan açık) sayfalara dağılmıştı.

## Karar

1. On altı kural vardır; hepsi belirlenimcidir ve eşikleri `config/insights.php` içindedir.
   Yapay zekâ ve dış servis kullanılmaz, veri dışarı gitmez.
2. Kayıtta metin değil sayı saklanır. Metin gösterilirken üretilir; dil değişince ve
   gizlilik modu açılınca doğru görünür.
3. (tür, konu, dönem) tekildir. Aynı bulgu yeniden bulunursa güncellenir; okundu, gizlendi
   ve ertelendi seçimi korunur. Koşulu kalkan içgörü kapanır.
4. Aynı haber iki kez verilmez: gelir düştüğünde ayrıca "birikim oranı düştü" denmez.
5. Günde bir kez arka planda ya da sayfa açılınca hesaplanır. Genel bakış hesaplamaz, okur.
6. Tasarruf örneği varsayımdır ve öyle yazılır; "Senaryoda dene" bağlantısı verir.

## Sonuçlar

- Genel bakıştaki içgörü en çok bir gün eski olabilir; daha eskisi gösterilmez.
- Kapanan içgörü 400 gün sonra silinir.
- Ayrıntı: [Finansal içgörüler](../financial-insights.md).

## Kodda

`InsightFinder`, `FinancialInsights`, `InsightText`, `finance:refresh-insights`;
`FinancialInsightsTest`.
