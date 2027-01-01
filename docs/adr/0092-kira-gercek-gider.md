# 0092. Kira beyanında gerçek gider, hatırlatma ve özet

- Durum: Kabul edildi
- Tarih: 2026-12-31

## Bağlam

[ADR 0091](0091-kira-beyani.md) vergiyi yalnızca götürü giderle gösteriyordu. Gideri çok olan ev sahibi gerçek giderle daha az
ödeyebilir, beyan gününü kaçırabilir ve bilgileri mali müşavire elle aktarmak zorundaydı.

## Karar

1. Giderler `rental_home_expenses` tablosundadır: ev, tür, gün, tutar, not. Elle ya da bir işlemden eklenir. İşlemden gelen tutar
   kopyadır, çünkü ödemenin yalnızca bir kısmı eve ya da kullanıcının payına düşebilir. Bir işlemden yazılan giderlerin toplamı,
   işlemin iadeler düşülmüş tutarını aşamaz.
2. Gerçek giderin istisnaya düşen kısmı indirilmez. Kural
   [Gelir İdaresi'nin kira geliri sayfasındandır](https://www.gib.gov.tr/vergi-konulari/1_bireysel/9_kira_geliri/9):

   ```text
   indirilen gider = toplam gider × (kira − istisna) ÷ kira
   örnek (2025)    = 120.000 × 433.000 ÷ 480.000 = 108.250 TL
   ```

3. Alış bedelinin %5'i yılda tek ev için yazılır ve o evin kirasını aşan kısmı sayılmaz. İndirilen toplam gider vergiye tabi
   kirayı aşamaz. Konutta kredi faizi 1.1.2025'ten beri indirilemediği için gider türü değildir; sayfa bunu yazar.
4. İki yöntem yan yana durur, vergisi az çıkan öne alınır, eşitlikte götürü. Yöntem seçimi saklanmaz, iki yıl kuralı metinle
   hatırlatılır: önceki beyannameyi uygulama bilemez.
5. Takvim ve hatırlatma ([ADR 0087](0087-kira-ve-garanti-hatirlatmasi.md)) iki gün daha gösterir: beyannamenin ve ilk taksidin son
   günü (31 Mart, 30 gün önce) ile ikinci taksit (31 Temmuz, Ayarlar'daki gün kadar önce). Gün tatile gelirse sonraki iş günü alınır.
   Beyan gerekmiyorsa ya da yılın tutarı bilinmiyorsa hatırlatılmaz. Sorular yanıtlanmadıysa ve kira istisnayı aşıyorsa
   beyan günü yine hatırlatılır. API türleri: `rent_tax_filing` ve `rent_tax_second`.
6. `/rent-tax/ozet` mali müşavir için yazdırılabilir özettir; tarayıcının yazdırma penceresi PDF de üretir. Beyanname değildir.
7. API ve telefon aynı kaydı ve hesabı kullanır: `/rent-tax` yılın sonucunu verir, evler, yıllık toplam, yanıtlar ve giderler onun
   altındaki uçlardan yazılır. Telefon takviminde iki gün bu ekranı gelirin yılıyla açar.

## Sonuçlar

- Veri dışa aktarma biçimi 11 oldu: evlere `expenses` eklendi.
- İşlem sonradan değişirse gider değişmez; kullanıcı silip yeniden ekler.

## Kapsam dışı

- Amortisman hesabı, gider fazlasının sonraki yıllara devri, belge yükleme.
- Telefonda yazdırılabilir özet: web sayfasındadır.
