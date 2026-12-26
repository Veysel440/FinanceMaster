# 0081. Temettü ve toplam getiri

- Durum: Kabul edildi
- Tarih: 2026-12-26

## Bağlam

Hisse sayfası değer, maliyet ve satış kârını gösteriyordu ([ADR 0078](0078-hisse-portfoyu.md)); temettü yoktu. Temettü
dağıtılınca hissenin fiyatı düşer. Hesaba geçen para görünmezse bu düşüş zarar sanılır. Aynı para banka ekstresinden
gelir olarak zaten gelmiş de olabilir; ikinci kez yazılırsa bakiye ve gelir raporu bozulur.

## Karar

1. **Temettü, hisseye bağlı gelir işlemidir** (`transactions.stock_id`, boş olabilir). Ayrı tablo yoktur: para hesaba,
   gelir raporuna, birikim yüzdesine ve net varlığa var olan yoldan bir kez girer. Tutarı, günü ve hesabı işlemin kendi
   sayfasından düzeltilir, oradan silinir.
2. **Yazılan tutar, stopajdan sonra hesaba geçen net tutardır**, gün ödeme günüdür. Brüt tutar ve vergi tutulmaz.
   Elde hisse kalmasa da yazılır: hak gününden sonra satılan hissenin temettüsü sonradan ödenir.
3. **Kayıtlı gelir bağlanabilir.** Formda son 30 TL gelir listelenir; biri seçilirse yeni kayıt yazılmaz, gelirin tutarı,
   günü ve kategorisi değişmez. Bağ tek tıkla kalkar, gelir durur.
4. **Yalnızca TL gelir.** Kayıt gidere çevrilir, iadeye dönüşür ([ADR 0071](0071-ters-kayit.md)) ya da döviz hesabına
   taşınırsa bağ kendiliğinden kalkar. `finance:ledger:check` kuralı `dividend.income` bunu denetler.
5. **Kategori** sabit anahtarla (`dividend`) bulunur; kullanıcının "Temettü" ya da "Dividend" kategorisi varsa o kullanılır.
6. **Toplam getiri = değer − maliyet + satış kârı + temettü.** Hisse sayfasında ve Portföy'de görünür, saklanmaz. Portföy
   toplamına yalnızca kaydı duran hissenin temettüsü girer.
7. Son fiyat temettüden eskiyse sayfa güncel fiyatı ister; fiyatı kendisi düşürmez.

## Sonuçlar

- Toplam getiri yıllık oran değildir ve enflasyondan arındırılmaz.
- Ödeme günü bilinir, hak günü bilinmez; uygulama temettü hakkını hesaplamaz, yaklaşan temettüyü haber vermez.
- Göç var olan satırı değiştirmez. Geri alınırsa gelirler durur, hisseyle bağları kaybolur.
- API'de işlem yanıtına `stock_id`, dışa aktarmaya `stock` eklendi; API'den yazılamaz.

## Kodda

`StockDividends`, `StockDividendController`, `SaveDividendForm`, `Transaction::booted`, `CategoryService::dividend`;
`tests/Feature/Web/StockDividendPageTest.php`
