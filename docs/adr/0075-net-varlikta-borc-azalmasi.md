# 0075. Net varlıkta ödenen borç anaparası ayrı bilgidir

- Durum: Kabul edildi
- Tarih: 2026-12-24

## Bağlam

Kredi taksiti ödeyen kullanıcı borcunun ne kadar azaldığını net varlık sayfasında göremiyordu. Anapara
"Ne değişti?" tablosuna neden olarak eklenemez: hesaptaki para ve borç aynı tutarda azalır, net varlık
değişmez ([ADR 0043](0043-borc-ve-krediler.md)). Eklenseydi nedenlerin toplamı değişimi aşardı.

## Karar

1. Ödenen anapara `NetWorthTimeline::REASONS` içinde değildir. Tablonun altında, toplamın dışında bu ay ve
   dönem için yazar; açıklaması toplama girmediğini söyler.
2. **Sayılanlar:** kredi taksitinin anapara payı, ara ödeme, erken kapama ve kişilere geri ödenen borç.
   Yalnızca bir hesaptan çıkmış ödeme sayılır.
3. **Sayılmayanlar:**
   - Kredi eklenmeden önce ödenmiş taksit ve hesap seçilmeden yazılan geri ödeme. Borç azalır ama para
     izlenen bir hesaptan çıkmaz; bu değişim zaten "Eklenen ve kapanan kalemler" nedenindedir.
   - Kart ödemesi: harcama gider olarak yazılmıştır, ödeme yalnızca transferdir.
   - Taksitli alışveriş: "Kalan taksitler" nedenindedir.
   - Net varlıkta elle izlenen borç: ne kadarının ödeme olduğu bilinmez.
4. Yabancı para, değişim nedenleri gibi kendi ölçüm gününün kuruyla çevrilir. Kuru olmayan birim girmez.
5. API'de `GET /net-worth` ölçümlerine `debt_repaid` eklendi; `change` alanı değişmedi.

## Sonuçlar

- Yeni borç alınınca toplam borç artabilir; bu satır yalnızca ödeneni gösterir.
- Saklanan bir değer yoktur: ödeme geri alınınca ya da silinince satır da düzelir. Göç gerekmez.

## Kodda

`NetWorth::loans`, `NetWorth::people`, `NetWorthTimeline`; `tests/Feature/NetWorthRepaidTest.php`
