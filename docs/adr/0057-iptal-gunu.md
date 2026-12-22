# 0057. İptal için son gün hatırlatması

- Durum: Kabul edildi
- Tarih: 2026-12-22

## Bağlam

Ücretsiz deneme bitince ya da yıllık üyelik yenilenince kullanıcı istemediği bir ödeme
yapabiliyordu. Ödeme hatırlatması (ADR 0024) bunun için geç kalır: iptalin son günü
ödeme gününden önce olabilir. Karttan ödenen abonelik ayrıca hiç hatırlatılmaz.

## Karar

1. Düzenli kurala isteğe bağlı `cancel_by` (iptal için son gün) eklenir. Deneme süresi
   ayrı bir kavram değildir: ilk tarih ilk ödeme günüdür, `cancel_by` ondan öncedir.
2. Hatırlatma, ödeme hatırlatmasının aynı günlük özetiyle ve kullanıcının seçtiği gün
   kadar önce gider. Her tarih bir kez hatırlatılır; tarih değişirse yeniden. Karttan
   ödenen abonelik de girer.
3. "İptal ettim" kuralı durdurur, silmez; geçmişi ve kayıtları kalır.
4. Yalnızca iptal günü değişince kuralın düzenlenme anı değişmez; böylece zam uyarısı
   (ADR 0055) kaybolmaz.
5. Takvimde tutarıyla görünür ama planlanan gidere eklenmez; ödeme ayrı olaydır.

## Sonuçlar

- Uygulama aboneliği kullanıcı adına iptal etmez, sağlayıcıya bağlanmaz.
- Ödeme hatırlatmasını kapatan kullanıcıya iptal günü de hatırlatılmaz; sayfada görünür.
- Tarih kendiliğinden bir sonraki yıla taşınmaz; yenilenen üyelikte yeniden girilir.
- `down()` sütunu siler; girilmiş iptal günleri kaybolur.
