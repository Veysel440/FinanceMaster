# 0085. Kira artışı

- Durum: Kabul edildi
- Tarih: 2026-12-31

## Bağlam

Kiranın yılda bir ne kadar artabileceğini kanun sınırlar, ama oran her ay değişir. Uygulama kirayı zaten düzenli ödeme olarak
bilir, TÜFE'yi de kişisel enflasyon için indirir ([ADR 0028](0028-kisisel-enflasyon.md)).

## Karar

1. `/rent` düzenli bir ödemeyi kira sözleşmesi olarak işaretler (`rents`): kural ve sözleşmenin başlangıç günü. Tutar kuraldan
   okunur, tavan saklanmaz. Kural giderse kullanıcı kiracıdır, gelirse ev sahibi. Yalnızca her ay aynı tutarda ödenen TL
   kurallar seçilebilir.
2. Tavan, TÜFE'nin on iki aylık ortalamalara göre değişimidir
   ([Türk Borçlar Kanunu](https://www.mevzuat.gov.tr/mevzuat?MevzuatNo=6098&MevzuatTur=1&MevzuatTertip=5) m. 344). Bu oranın
   resmî serisi ayrıca indirilmez, saklanan aylık değişimlerden tam sayıyla bulunur (`RentCap`):

   ```text
   oran  = son 12 ayın ortalama endeksi / önceki 12 ayın ortalama endeksi − 1     (iki ondalığa yuvarlanır)
   tavan = kira + kira × oran                                                     (kuruşun altı atılır)
   ```

   Aylık değişimler iki ondalıkla yayımlandığından sonuç açıklanan orandan 0,01 puan sapabilir. Kasım 2025 – Kasım 2026
   arasındaki 13 oranla karşılaştırıldı: 12'si aynı, biri 0,01 puan içinde.
3. Kanun hangi ayın oranının alınacağını yazmaz. Uygulamadaki yol izlenir: yenilemeden önceki ayın verisi.
4. Oranın kaynağı ekranda yazar: resmî; henüz açıklanmadıysa son açıklanan oranla tahmin; veri hiç yüklü değilse
   kullanıcının elle yazdığı oran. Resmî veri gelince elle yazılanın yerine geçer.
5. Oran yenilemeden birkaç gün sonra açıklanabildiği için sayfa, sıradaki yenilemeye 90 gün kalana dek son yenilemeyi
   gösterir. O sırada artıştan önceki kira yenilemeden önceki son ödemeden okunur, kuralın bugünkü tutarı tavanla karşılaştırılır.
6. İstenen kira denenir: tavanı aşan tutar, yüzde artış ve yıllık fark. Deneme veritabanına yazılmaz, düzenli ödeme değişmez.
7. Metinlerde duran kurallar: beş yıldan sonra hâkim emsal kiralara da bakabilir (m. 344), artış maddesi yoksa bildirim yeni
   dönemden en az 30 gün önce yapılır (m. 345), depozito üç aylık kirayı aşamaz (m. 342).
8. Resmî veri 14 yerine 36 ay geriye çekilir: oran 24 ay ister, sayfa en çok dokuz ay önceki yenilemeyi gösterir.
9. API ve telefon aynı hesabı kullanır (`/rents`). Telefonda elle yazılan oran ve deneme saklanmaz, ekran kapanınca unutulur.

## Kapsam dışı

- Hukuki tavsiye, dilekçe, tahliye, emsal kira tahmini, işyeri stopajı ve dövizli kira.
- Yenileme hatırlatması: [ADR 0087](0087-kira-ve-garanti-hatirlatmasi.md).
- Onayla yeni tutara geçme: [ADR 0088](0088-yeni-kiraya-gecis.md).
