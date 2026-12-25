# 0078. Hisse portföyü: açılış, alış, satış, bölünme ve elle fiyat

- Durum: Kabul edildi
- Tarih: 2026-12-25

## Bağlam

Hisse listesi hazır ([ADR 0077](0077-hisse-listesi.md)); kullanıcı elindeki hisseyi, maliyetini, değerini ve kârını
görmek istiyor. Ücretsiz ve izinli fiyat kaynağı yok. Bedelsiz ve birleştirme yazılmazsa adet de kâr da yanlış çıkar.

## Karar

1. **Ayrı üç tablo:** `stock_trades` (açılış, alış, satış), `stock_events` (bölünme günü başına tek satır, yalnızca oran)
   ve `stock_prices` (kullanıcının yazdığı fiyat). `portfolio_trades` genişletilmedi: sembolü kapalı bir listedir ve API
   sözleşmesidir. Adet, maliyet, değer ve kâr saklanmaz; `StockBook` her açılışta kayıtlardan çıkarır.
2. **Tam sayı:** adet ve fiyat on binde bir, oran on milyonda bir, para kuruş. Bölünmüş fiyat içeride on milyonda bir TL
   tutulur. Yuvarlama en yakınadır; bölünmeden doğan kesir de (plandaki "aşağı" yerine) böyledir.
3. **Maliyet ağırlıklı ortalamadır** ve altınla aynı `Ledger` sınıfından gelir. Bölünme maliyeti değiştirmez. Ekran, aracı
   kurumun FIFO hesabından farklı çıkabileceğini söyler.
4. **Fiyatın kaynağı** kullanıcının alışı, satışı ve yazdığı fiyattır; sonraki bölünme fiyatı da böler. Yeni fiyat
   yazılana kadar adet artar, değer aynı kalır. Fiyat her yerde günüyle görünür; 7 günden eskiyse "eski" denir.
5. **Aynı gün sırası sabittir:** bölünme (önce azaltım, sonra bedelsiz), açılış, alış, satış, yazılan fiyat.
6. **Kaçan bölünme sorulur.** Yazılan fiyat son bilinenden beşte birden çok sapıyorsa kayıttan önce onay istenir; onay o
   fiyata bağlıdır. Bölünme formu da önce sonucu gösterir ve sonradan yazılmış eski fiyatları çevirmek için sorar.
7. **Her yazma bütün defteri yeniden yürütür.** Hesap, sonra kullanıcı satırı kilitlenir. Bir gün eldekinden fazla satış
   çıkarsa ya da 100 milyon lot, 100 milyar TL aşılırsa değişikliğin tamamı geri alınır; okunan defter hep geçerlidir.
8. **Hesaba bağlı alış ve satış,** altındaki gibi karşı ucu boş transferdir (`TradeTransfers` ortaktır); gelir ve gider
   sayılmaz. Transfer tek başına silinemez: 409 `stock_linked`.
9. **Açılış** ("Elimde vardı") hesaptan para düşürmez. Net varlıkta o günkü değer "eklenen varlık" sayılır; takipten
   önceki kâr piyasa kazancı diye gösterilmez.
10. **Net varlık, acil durum fonu, veri dışa aktarma, hesap silme ve defter denetimi** (`stock.transfer`) hisseleri de
    kapsar. Yazılan fiyat denetim kaydına girmez, dışa aktarmada vardır.
11. `STOCKS_ENABLED=false` yalnızca yazmayı ve menüyü kapatır; yazılmış kayıt görünür ve net varlıkta kalır.

Kullanıcı başına en çok 2.000 işlem, 500 bölünme ve 100.000 fiyat.

## Sonuçlar

- Bedelli sermaye artırımı ve temettü yoktur (planın 3. ve 4. aşaması). Sütunları açıldı, boş kalır. Bedelli yapan
  hissenin değeri o güne kadar yanlış çıkabileceği için özellik 3. aşamadan önce açılmamalıdır.
- API'de hisse yazma ve okuma uç noktası yoktur; yalnızca transfer ve net varlık yanıtları hisseyi tanır.
- Yanlış oran ya da günle kaydedilip fiyatları çevrilen bölünme düzeltilirse o fiyatlar yeniden çevrilmez; önizleme son fiyatı gösterir.
- Açılış silinir ya da günü değişirse o gün için yazılmış fiyat da silinir.
- Göç geri alınırsa hisse kayıtları ve onlara bağlı transferler silinir.

## Kodda

`StockBook`, `LastPrice`, `StockPortfolio`, `StockTrades`, `TradeTransfers`, `StockTradeController`,
`StockEventController`, `StockPriceController`; `tests/Unit/StockBookTest.php`,
`tests/Feature/Web/StockPortfolioPageTest.php`, `tests/Feature/StockConcurrencyTest.php`
