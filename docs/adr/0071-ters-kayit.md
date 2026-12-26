# 0071. Banka iptali ve iade ters kayıttır

- Durum: Kabul edildi
- Tarih: 2026-12-24

## Bağlam

İptal SMS'i eşleşen harcamayı siliyordu. Onaylanmış geçmiş değişiyordu: harcama günündeki bakiye,
o günü kapsayan mutabakat ve kapanmış ayın raporu sonradan başka çıkıyordu. Harcamanın SMS izi de
kaydıyla düşüyor, aynı SMS yeniden kaydedilebiliyordu.

## Karar

1. **İptal, asıl harcamaya bağlı eksi tutarlı bir giderdir** (`transactions.reverses_transaction_id`).
   Asıl kayıt değişmez. Tarih iptal günüdür; bütçe ve rapor o günün döneminde azalır. Gelir olarak
   yazılmaz: gelir ve tasarruf oranı şişerdi. Ayrı tablo ya da `voided_at` yoktur (ADR 0070).
2. **`ReverseTransaction` tek yazma yoludur.** Asıl işlemi kilitler, kalan tutarı kilit altında
   hesaplar. Ters kayıtların toplamı asıl tutarı aşamaz. Kısmi tutar desteklenir.
   Gelir, ters kayıt, taksit planı ve kredi kaydı bu yolla geri alınamaz.
   Bir harcamaya en çok 50 ters kayıt bağlanır (409, `too_many_reversals`): harcama değişince hepsi yeniden
   yazıldığından sınırsız sayı tek isteği binlerce sorguya çıkarıyordu. Sınırdan önce yazılmış fazlası durur.
   - **İade:** kullanıcı harcamanın tümünü ya da bir bölümünü işlem listesinden ya da
     `POST /transactions/{id}/refunds` ile iade eder.
   - **İade zaten gelir olarak kayıtlıysa** (SMS, ekstre) kullanıcı o geliri seçer; yeni kayıt yazılmaz,
     gelir ters kayda çevrilir. Tutarı, tarihi, hesabı ve SMS izi aynı kalır, bakiye değişmez. Eşleştirme
     kendiliğinden yapılmaz. Aynı hesapta ve düzenli olmayan bir gelir olmalıdır.
3. **Kategori, gider sınıfı, proje, açıklama ve bölme payları asıl işlemi izler** (`SyncReversals`).
   Kategori elle ya da kuralla değişince ters kayıt da değişir; eski kategoride eksi kalmaz. Paylar
   kalan paylar oranında dağıtılır, tutarın tamamı geri alınınca kuruşuna kapanır.
4. **Ters kaydı olan işlemin** tutarı, tarihi, türü ve hesabı değişmez, işlem silinemez (409,
   `transaction_reversed`). Ters kayıt düzenlenemez (`reversal_managed`), yanlışsa silinir. Elle silme
   kalır; denetim kaydına nedeni yazılır (`deletion_reason`).
5. **İki SMS'in de izi saklanır.** İptal SMS'inin izi ters kayda, harcamanınki asıl işleme bağlıdır.
   Aynı SMS ikinci kez işlenmez; metni farklı ikinci iptal de tamamı geri alınmış harcamayla eşleşmez.
6. **Kurallar veritabanındadır.** `CHECK`: normal işlem artı; ters kayıt eksi ve gider; pay sıfır değil.
   Bileşik yabancı anahtar: işlemin para birimi hesabınkidir. Kirli veride göç durur, veri düzeltmez.
   Ters kayıt varken göç geri alınamaz. Satırlar arası kuralları `finance:ledger:check` denetler.
7. **API'de tutar eksi görünür**; `is_reversal` ve `reverses_transaction_id` alanları ayırt eder.
   Harcamada `refunded_amount` geri alınmış tutardır. Arayüz "+" ve "iade/iptal" yazar; dışa aktarmada
   tür "İade/iptal"dir.

## Eksi gideri okuyan yerler

| Yer | Davranış |
|-----|----------|
| Bakiye, mutabakat, net varlık, kart borcu | Doğrudan toplar; eksi gider hesaba giriştir |
| Bütçe ve proje yüzdesi, dönem sonu tahmini | Alt sınır 0 |
| Kategori payı, çubuk ve grafik | Eksi toplamlı kategori paya girmez; genişlik ve yükseklik en az 0 |
| Tasarruf oranı | Üst sınır %100 |
| Önceki döneme göre değişim | Önceki toplam eksiyse hesaplanmaz |
| Kişisel enflasyon | Eksi toplamlı kategori sepetten düşer |
| Acil durum fonu | Ortalama iadeleri sayar, 0'ın altına inmez |
| Nakit akışı tahmini, harcama planında bugünkü harcama | Alt sınır 0 |
| Olağandışı harcama, düzenli ödeme ve abonelik bulma | Tümüyle geri alınan harcama ve ters kayıt sayılmaz; kısmen iade edilen sayılır |
| Yılın en büyük harcamaları | Kalan tutara göre sıralanır |
| İptal SMS'i | Kısmen iade edilmiş harcamayla eşleşmez; elle bakılır |
| İade SMS'i | Elle yazılmış aynı iade varsa "olası tekrar" der |
| Ekstre | Ters kayıt para girişi satırını karşılar; ikinci kez içe aktarılmaz |

## Sonuçlar

- Eskiden silinmiş harcamalar geri üretilmez.
- API kullanan bir istemci her giderin artı olduğunu varsayıyorsa `is_reversal` alanına bakmalıdır.
- Başka bir hesaba yapılan iade bağlanamaz; gelir olarak kalır.
- Gelirden çevrilen iade silinirse gelire dönmez, kayıt silinir; eski hâli denetim kaydındadır.
- Bakiye, harcama ile iptal arasındaki günlerde bankadaki gibi harcamayı içerir.
- Yerel ölçüm: 155 bin işlemde göç MySQL 8.4'te 5,1 sn, MariaDB 10.6'da 3,2–3,5 sn sürdü. Kısıtların toplu eklemeye etkisi ölçüm oynaklığının içinde kaldı.
- Geri alınan tutarı satır satır toplayan sorgu dizini zorlar (`Transaction::remaining`, `withReversed`): hiç iade
  yokken MySQL dizini bırakıp her satırda bütün tabloyu okuyordu ([ölçüm](../performance-report.md)).

## Kodda

- `app/Actions/Transactions/ReverseTransaction.php`, `SyncReversals.php`, `app/Actions/Sms/CommitSms.php`
- `database/migrations/2027_01_21_090000_add_reversals_to_transactions.php`
- Testler: `tests/Feature/Api/TransactionReversalTest.php`, `tests/Feature/ReversalConstraintsTest.php`,
  `tests/Feature/RefundTest.php`, `tests/Feature/TransactionIndexTest.php`,
  `tests/Feature/Api/SmsCaptureTest.php`
