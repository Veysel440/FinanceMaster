# 0081. Hisse bölümü yalnızca izleme içindir

- Durum: Kabul edildi
- Tarih: 2026-12-26
- Sonradan değişenler (2027-01-01): takip listesi, kayıt tutmayan hesaplayıcılar ve başlangıç sayfası eklendi ([ADR 0097](0097-borsa-takip-ve-hesaplayicilar.md)). Alım satım kaydı yine yoktur.

## Bağlam

Hisse portföyü ([ADR 0078](0078-hisse-portfoyu.md)) ve seviyeler ([ADR 0080](0080-hisse-seviyeleri.md)) kullanıcının kendi
alış ve satışını yazdığı bir defterdi. Deneme sırasında "Aldım" ve "Sattım" düğmeleri uygulama hisse alıp satıyormuş
izlenimi verdi. İstenen, borsadaki hisseleri bulup fiyatın nereden nereye gittiğine bakmaktı.

## Karar

1. **Kalan:** hisse listesi ve arama ([ADR 0077](0077-hisse-listesi.md)), her hissede "Grafiği aç" bağlantısı, borsa
   kavramları sayfası. Sayfa, burada hisse alınıp satılmadığını açıkça söyler.
2. **Kalkan:** açılış, alış, satış, bölünme, bedelli, elle fiyat, seviyeler, risk ve kaldıraç hesabı, demodaki örnek hisse;
   hissenin portföy, net varlık, acil durum fonu, transfer ve dışa aktarmadaki yeri. Temettü birleştirilmedi.
3. **Grafik TradingView'in sayfasında açılır.** Borsa İstanbul verisini dağıtmak "Dağıtıcı" ya da "Alt Dağıtıcı" lisansı
   ister ([Borsa İstanbul](https://borsaistanbul.com/sss/veri-dagitim-ve-endeks-lisanslama)). TradingView'in ücretsiz
   gömülü bileşeni BIST sembolünü göstermez (denendi, 2026-12-25). Yazılı izin gelirse grafik kendi sayfamıza eklenir.
4. **Tablolar yeni bir göçle kalkar,** eski göçler değişmez. Demo dışında bir kullanıcının kaydı varsa göç durur, hiçbir şey
   silinmez. Geri alma boş tabloları yeniden kurar.

## Sonuçlar

- Portföy yalnızca altın ve dövizdir. Hisse alan kullanıcı parayı isterse elle izlenen bir kalem olarak yazabilir.
- Emir iletimi, aracılık ve yatırım danışmanlığı SPK izni ister; uygulama bunların hiçbirini yapmaz. Bu kayıt hukuki
  görüş değildir.
- API'de `stock_trade_id`, `stock` kaynağı ve 409 `stock_linked` yayımlanmadan kaldırıldı.

## Kodda

`StockController` (web ve `Api/Stock`), `StockSearch`, `StockList`, `2027_01_27_090000_drop_stock_records`; `tests/Feature/Web/StockPageTest.php`,
`tests/Feature/StockRecordsMigrationTest.php`, `tests/Feature/Api/StockApiTest.php`
