# 0099. Borsa bölümünün API'si ve telefon ekranları

- Durum: Kabul edildi
- Tarih: 2027-01-01

## Bağlam

Takip listesi, borsa günleri, hesaplayıcılar, başlangıç sayfası ve rehber yalnızca web'deydi
([ADR 0097](0097-borsa-takip-ve-hesaplayicilar.md), [ADR 0098](0098-borsa-gunleri-ve-rehber.md)).

## Karar

1. Kurallar tektir: API, web formlarının doğrulamasını (`SaveStockWatchForm`, `SaveStockDayForm`), `StockMath` ve `StockStart`
   hesaplarını kullanır. Hesaplayıcının kuralları `StockMathRequest`'tedir; web formu buna yalnızca yerel yazımı ve oturumu ekler.
2. Hesap sunucudadır; telefon sonucu yalnızca yazar. `POST /stocks/calc` hiçbir şey kaydetmez, sayılar adreste görünmez.
   Tutar ve yüzde ondalık metindir (`"-60.0"`), float kullanılmaz.
3. `PUT /stocks/watches` kod üzerinden ekler ya da notu değiştirir; tekrarı zararsızdır. `POST /stocks/days` `Idempotency-Key` alır.
4. Telefonda "Hisseler" sayfası takip listesini ve diğer borsa ekranlarının bağlantılarını gösterir. Takvimdeki borsa günü
   "Borsa günleri"ni açar.
5. Gizlilik modunda sonuçtaki tutarlar, lotlar ve fonun kaç ay yettiği gizlenir. Oranlar ve herkese aynı olan beyan sınırı görünür.
   Yazılan sayılar, telefondaki öteki formlarda olduğu gibi alanda görünür.
6. Fiyat, emir ve öneri yoktur ([ADR 0081](0081-hisse-yalnizca-izleme.md)). `STOCKS_ENABLED=false` iken uçlar 404 döner.

## Sonuçlar

- Veri modeli ve dışa aktarma biçimi değişmedi.
- Son deneme telefonda saklanmaz; ekrandan çıkınca silinir.
- Rehberdeki kaynak adresleri web sayfasında ve telefonda ayrı yazılıdır; biri değişince öteki de değiştirilir.

## Kodda

`App\Http\Controllers\Api\Stock`, `App\Http\Requests\Stock\StockMathRequest`, `App\Http\Resources\Stock`, telefonda `borsa-*.tsx`,
`takip-notu.tsx` ve `utils/stocks.ts`. Testler: `tests/Feature/Api/StockToolsApiTest.php`, `mobile/tests/borsa.test.mjs`.
