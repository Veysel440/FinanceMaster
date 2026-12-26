# 0080. Hisse seviyeleri, risk ve kaldıraç hesabı

- Durum: Yerine geçti: [ADR 0081](0081-hisse-yalnizca-izleme.md). Kavramlar sayfası kaldı, gerisi kaldırıldı.
- Tarih: 2026-12-26

## Bağlam

Kullanıcı hissesine destek, direnç, hedef ve zarar durdur fiyatı yazmak, alıştan önce ne kaybedebileceğini ve krediyle
alırsa sonucun nasıl büyüdüğünü görmek istedi. Direnci ya da göstergeleri (RSI, MACD) uygulamanın hesaplaması günlük en
yüksek ve en düşük fiyatı gerektirir; bu veri için lisansımız yoktur ([ADR 0077](0077-hisse-listesi.md)).

## Karar

1. **Seviyeyi kullanıcı yazar.** Uygulama seviye bulmaz, al ya da sat demez, emir vermez. `stock_levels` tablosunda hisse
   başına tek satır durur; boş bırakılan seviye silinir, hepsi boşsa satır silinir. Direnç destekten, hedef zarar
   durdurdan yüksek olmalıdır. Seviye yalnızca kaydı olan hisseye yazılır.
2. **Ölçü son bilinen fiyattır** ([ADR 0078](0078-hisse-portfoyu.md)): canlı fiyat değildir. Hisse sayfasında uzaklık ve
   o fiyattan satılırsa maliyete göre sonuç, portföyde geçilen seviye, fiyat yazılınca bildirim satırı görünür. Durum her
   açılışta hesaplanır, saklanmaz; arka planda uyarı gönderilmez.
3. **Sınırlar:** hedefe ve zarar durdura değmek yeter, destek ve direnç aşılmalıdır. Zarar durdur geçildiyse destek,
   hedefe varıldıysa direnç ayrıca söylenmez.
4. **Bölünme:** seviye yazıldığı günün fiyatına göredir. Sonraki bölünmeler okunurken `LastPrice::split` ile uygulanır,
   satır değişmez; bölünme silinir ya da düzeltilirse seviye kendiliğinden doğru kalır. Aynı günün bölünmesi uygulanmaz.
5. **Risk hesabı** alış, zarar durdur, isteğe bağlı hedef ve lottan olası zararı ve kazancı verir. **Kaldıraç hesabı** kendi
   para ve krediyle hissenin %10, %20 ve %30 değişiminin kendi paraya etkisini ve kendi parayı bitiren düşüşü gösterir.
   İkisi de tam sayıyla yapılır, veritabanına yazılmaz; son hesap oturumda durur, adreste tutar görünmez
   ([ADR 0042](0042-taksit-denemesi.md) kalıbı).
6. **Kavramlar sayfası** sabit metindir, tavsiye içermez.

## Sonuçlar

- Komisyon, vergi ve kredi faizi hesaplara katılmaz; ekranda söylenir. Kredili işlemin kaydı ayrı aşamadır; teminat
  oranları değiştiği için metinde oran yazılmaz.
- Fiyat yazılmazsa uyarı da güncellenmez.
- Seviye finansal kayıt değildir: denetim kaydına girmez, dışa aktarmada vardır, hesap silinince silinir.
- API uç noktası yoktur.

## Kodda

`PriceLevels`, `TradeRisk`, `StockLevels`, `StockLevelController`, `TryStockRiskForm`; `tests/Unit/StockLevelsTest.php`,
`tests/Feature/Web/StockLevelPageTest.php`
