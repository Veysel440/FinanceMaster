# 0059. Harcama planı: sonraki gelire kadar günlük limit

- Durum: Kabul edildi
- Tarih: 2026-12-23

## Bağlam

Nakit akışı "ay sonunda ne kalır?" sorusunu cevaplar. Kullanıcının günlük sorusu başkadır:
"Maaşa kadar bugün ne kadar harcayabilirim?"

## Karar

1. Yeni bir tahmin yazılmadı. Çizgi `CashflowForecast`'tan gelir; yalnızca harcama
   hesapları sayılır, kart borcu son ödeme gününde düşer (`CashLine`).
2. Gelir günü döneme girmez: gelecek maaş bugünün parası değildir.
3. Günlük limit, her gün için "o güne kadar kalan / gün sayısı" değerlerinin en küçüğüdür.
   Ortadaki büyük ödeme böylece limiti baştan düşürür.
4. Gelir günü sırayla şuradan alınır: elle girilen tarih, düzenli gelir kuralı, geçmişten
   bulunan maaş günü. Hiçbiri yoksa sayı gösterilmez, süre sorulur.
5. Tahmini fatura, kesinleşmiş ödemeden ayrı yazılır.

## Sonuçlar

- Aynı ödeme iki kez düşülmez: kart harcaması bugünkü nakitten değil ödeme gününde çıkar.
- Rakam bir tahmindir, garanti değildir; sayfa bunu yazar.
- Ayrıntı ve sınır durumları: [Harcama planı](../spending-plan.md).

## Kodda

`SpendingPlan`, `NextIncome`, `CashLine`, `PlannedSavings`; `SpendingPlanTest`.
