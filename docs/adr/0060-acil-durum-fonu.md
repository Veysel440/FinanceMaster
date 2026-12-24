# 0060. Acil durum fonu

- Durum: Kabul edildi
- Tarih: 2026-12-23

## Bağlam

"Gelirim kesilirse kaç ay dayanırım?" sorusunun cevabı birikimle zorunlu giderin oranıdır.
Uygulama ikisini de biliyordu ama yan yana getirmiyordu.

## Karar

1. Aylık ihtiyaç = zorunlu giderin son altı kayıtlı ay ortalaması + açık kredilerin taksidi.
   Kullanıcı gideri elle de yazabilir.
2. Fon, kullanıcının seçtiği hesapların artı bakiyesi, seçtiği portföy varlıkları ve elle
   yazdığı birikimdir. Eksi bakiye ve kart limiti fon değildir.
3. Hedef katkısı ayrıca eklenmez: para zaten hesaptadır.
4. Zorunlu gider bilinmiyorsa süre ve hedef gösterilmez.
5. Hedefe varış tarihi yalnızca aylık katkı varsa hesaplanır.

## Sonuçlar

- Altın ve dövizle gelen kısım "yaklaşık" diye işaretlenir.
- Hangi hesabın fon olduğuna uygulama karar vermez.
- Ayrıntı: [Acil durum fonu](../emergency-fund.md).

## Kodda

`EmergencyFund`, `PlanningAccounts`; `EmergencyFundTest`.
