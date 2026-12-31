# 0091. Kira beyanı hazırlığı

- Durum: Kabul edildi
- Tarih: 2026-12-31

## Bağlam

Ev sahibi her mart ayında bir önceki yılın kirasını beyan eder. Uygulama kira gelirini zaten kaydeder, ama yıllık toplamı,
beyanın gerekip gerekmediğini ve yaklaşık vergiyi göstermiyordu.

## Karar

1. `/rent-tax` yıl başına bir tahmin verir. Beyanname hazırlamaz, hiçbir yere bir şey göndermez.
2. Ev (`rental_homes`) kirayı saklamaz; seçilen düzenli gelirin ya da kategorinin TL kayıtlarından okur. Bir kayıt tek eve
   sayılır: önce kuralı seçilen ev, sonra kategorisi seçilen. Bölünmüş işlemin payları kendi kategorisindedir (ADR 0038).
3. Yıllık toplam elle yazılabilir (`rental_home_totals`) ve kayıtların yerine geçer. Gerekçe: peşin alınan kira ait olduğu
   yılın geliridir, dövizli kira tahsil günündeki kurla çevrilir, hiç kaydedilmemiş kira olabilir. Uygulama bunları bilemez.
4. Hesap tam sayıyladır, yarım kuruş yukarı yuvarlanır (`RentTax`):

   ```text
   kalan   = kira payı − konut istisnası          (istisna bütün evler için bir kez)
   matrah  = kalan − kalan × %15                  (götürü gider)
   vergi   = matrah, ücret dışı gelir tarifesiyle (iki eşit taksit: mart ve temmuz)
   ```

5. İstisna hakkını uygulama bilemez, yıl başına üç soru sorar (`rent_tax_answers`). Yanıt yoksa sonuç gösterilmez.
   Ticari, zirai ya da mesleki kazancı veya beyan edilecek başka geliri olanda vergi toplam gelirden çıktığı için rakam
   verilmez, nedeni yazılır. Kira tek başına gelir sınırını aşarsa yanıta bakılmadan istisna uygulanmaz.
6. Yasal tutarlar gelirin yılına göre koddadır ve Resmî Gazete'den alınmıştır. Tutarı girilmemiş yılda vergi hesaplanmaz.

   | Yıl | İstisna | Gelir sınırı | Damga vergisi | Kaynak |
   |---|---|---|---|---|
   | 2026 | 58.000 TL | 1.500.000 TL | 1.520,50 TL (2027'de verilen beyanname) | Gelir Vergisi Tebliği 332, Damga Vergisi Tebliği 72 |
   | 2027 | 74.000 TL | 1.900.000 TL | 2028 tutarı açıklanmadı | Gelir Vergisi Tebliği 337 |

   Diğer kurallar [Gelir İdaresi'nin kira geliri sayfasındandır](https://www.gib.gov.tr/vergi-konulari/1_bireysel/9_kira_geliri/9).
7. Mart sonuna kadar önceki yıl açılır, sonra içinde bulunulan yıl.

## Sonuçlar

- Her yılın sonunda yayımlanan tebliğle `RentTax::YEARS` tablosuna yeni satır ve damga vergisi eklenmelidir.
- 2027 gelir sınırı, 2026'daki gibi tarifenin ücretlilere uygulanan üçüncü diliminden alındı.

## Kapsam dışı

- Gerçek gider, beyan ve taksit günlerinin hatırlatılması: [ADR 0092](0092-kira-gercek-gider.md). API ve telefon: sonraki aşama.
- İşyeri, arsa ve araç kirası, stopaj, dar mükellef, emsal kira bedeli, engellilik indirimi, bağış ve diğer indirimler.
