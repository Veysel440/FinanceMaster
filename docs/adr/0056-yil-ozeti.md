# 0056. Yıl özeti

- Durum: Kabul edildi
- Tarih: 2026-12-22

## Bağlam

Raporlar içinde bulunulan yılı gösterir, biten yıla dönülemez. Yıl sonunda en çok
harcanan ay, en büyük harcamalar ve düzenli ödemelerin payı tek yerde görünmüyordu.

## Karar

1. `/year-review` ve `GET /api/v1/year-review` seçilen yılı tek para biriminde özetler.
   Toplamlar ve kategoriler `PeriodReport`'tan gelir; raporlarla aynı sayı çıkar.
2. Süren yıl bugüne kadardır ve geçen yılın aynı günleriyle kıyaslanır. İleri tarihli kayıt
   girmez. Biten yıl önceki yılın tamamıyla kıyaslanır.
3. Modül yalnızca okur; tablo, zamanlanmış görev ve dış kaynak eklemez.

## Sonuçlar

- Başka para birimindeki kayıtlar toplanmaz, sayısı söylenir.
- "Düzenli ödemeler" yalnızca kurala bağlı işlemlerdir; taksit ve kredi faizi girmez.
- En büyük harcamalarda bölünmüş kayıt tek harcama olarak görünür.
