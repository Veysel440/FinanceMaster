# 0096. Vadeli hesabın hesaba ve net varlığa bağlanması

- Durum: Kabul edildi
- Tarih: 2027-01-01

## Bağlam

Vadeli hesap ([ADR 0095](0095-vadeli-hesap.md)) yalnızca kayıttı. Yatan para hesaptan elle düşülüyor, vadedeyken net varlıkta
görünmüyor, vadesi hatırlatılmıyordu.

## Karar

1. Eklerken, düzeltirken, kapatırken ve yenilerken hesap seçilebilir. Seçilmezse hiçbir bakiye değişmez.

   | Ne oldu? | Hesaptaki karşılığı |
   |---|---|
   | Para vadeye yattı | anapara kadar çıkan transfer |
   | Vade doldu ya da erken bozuldu | dönen anapara kadar giren transfer, üstü **gelir** işlemi |
   | Anaparadan azı döndü | dönen kadar transfer; gelir ya da gider yazılmaz |
   | Yenilendi | aynı hesaba dönüş ve aynı hesaptan yeni yatırma, aynı günde |

   Transfer, borçlardaki gibi karşı ucu boştur ([ADR 0043](0043-borc-ve-krediler.md)). Getiri "Vadeli hesap getirisi"
   kategorisine yazılır (`deposit_interest`); vergi kesilmiş, ele geçen tutardır.
2. Bağlar tekildir: `term_deposits.open_transfer_id`, `close_transfer_id` (`RESTRICT`) ve `transactions.term_deposit_id`.
   Transfer (409 `deposit_linked`) ve getiri işleminin tutarı, günü, hesabı (409 `deposit_managed`) tek başına değişmez ya da
   silinmez; kategorisi ve açıklaması değişebilir.
3. "Yeniden aç" dönüş transferini ve getiriyi, silmek bütün bağlı kayıtları da siler. Anaparayı, günü, bankayı ya da hesabı
   düzeltmek transferi yeniler. Hesap arşivdeyse bakiyesi sessizce değişmez, işlem reddedilir.
4. Kilit sırası hesaplar, kullanıcı, vadeli hesaptır; hepsi tek DB işlemindedir.
5. Vadedeki **anapara** net varlığa girer, geçmişi de açılış ve kapanış gününden hesaplanır. Getiri eline geçene kadar
   sayılmaz: erken bozulursa azalır. Hesaptan çıkan para kalemle birbirini tam götürür.
6. Vade günü takvimde ve ödeme hatırlatmasındadır (`deposit`), ele geçecek toplamla. Dolduğu hâlde kapatılmamış hesap
   takvimde bugünde durur.
7. Nakit akışı ve harcama planı vadeden dönecek parayı saymaz: çoğu hesap yenilenir, para ele geçmez.
8. Getiri işlemi tekrarlayan işlem önerisine ve kurallara girmez. Veri dosyasının biçimi 15'tir.
   `finance:ledger:check` bağların tutarını denetler (`deposit.links`).
9. API ve telefon web'in servisini ve doğrulama kurallarını kullanır. Düzeltirken `account_id` gönderilmelidir: alanı bilmeyen
   istemci hesaptaki karşılığı sessizce silmesin. Yenileme de `Idempotency-Key` ile yinelenmez.

## Sonuçlar

- Hesap seçilmeden eklenen, 0095 zamanından kalan kayıtlar da net varlığa girer. Aynı para ayrıca hesap ya da varlık olarak
  tutuluyorsa iki kez sayılır; sayfa bunu söyler.
- Göçün geri alınması bağlı transferleri siler, getiriyi sıradan gelir olarak bırakır.

## Kapsam dışı

- Vade dolunca kendiliğinden kapatmak ya da yenilemek: ne olduğunu kullanıcı söyler.
