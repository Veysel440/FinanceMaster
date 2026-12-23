# 0045. Otomatik birikimin para taşıma niyeti ve hesap bağları

- Durum: Kabul edildi
- Tarih: 2026-12-22

## Bağlam

Otomatik birikim (ADR 0025) iki türlü çalışır: yalnızca hedefe katkı yazar ya da
iki hesap arasında gerçekten transfer yapar. Hangisi olduğu hesap kimliklerinin
dolu olmasından çıkarılıyordu. Hesap silinince yabancı anahtar kimliği `NULL`
yapıyor, transfer planı sessizce "yalnız katkı" planına dönüşüyordu: hedefte
para birikiyor görünürken hiçbir hesaptan para çıkmıyordu.

Aynı sorun hesabın öteki bağlarında da vardı: silme yalnızca hareketlere
bakıyor, düzenli kural, plan ya da borç bağı sessizce kopuyordu.

## Karar

1. `goal_autosaves.moves_money` niyeti açıkça saklar. Transfer planının hesabı
   yoksa çalıştırıcı katkı yazmaz; planı durdurur ve kullanıcıya bildirir.
2. API'de `moves_money` gönderilmezse eski istemcinin davranışı korunur: hesap
   gönderen istek transfer ister, hesapsız istek planı katkıya çevirir. Hesabı
   eksilmiş transfer planını katkıya çevirmek ise açık `moves_money: false`
   ister. Yanıtta `needs_accounts` alanı vardır.
3. Bağı olan hesap silinmez, arşivlenir (`Account::isInUse()`). Süren
   kredisi ya da taksiti olan hesabın türü değişmez. Birikim hesabı kart yapılırsa
   plan ilk vadesinde durur ve kullanıcıya bildirilir.
4. Göç tahmin yürütmez. Hesabı kalmamış eski planda denetim kaydındaki son hesap
   bilgisi, o yoksa transfer yazmış bir çalışma kanıt sayılır. Kanıt yoksa plan
   olduğu gibi kalır. Geçmiş katkılar değiştirilmez.

## Sonuçlar

- Daha önce sessizce dönüşmüş bir plan güncellemeden sonraki ilk vadesinde durur
  ve sahibine hesap seçmesi söylenir. Aradaki transfersiz katkılar
  `finance:autosave:legacy-report` ile listelenir; kendiliğinden düzeltilmez.
- `down()` sütunu siler; veri kaybı yalnızca niyet bilgisidir.
