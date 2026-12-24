# 0003 — Transfer ayrı varlık; hesaplar kimlik sırasıyla kilitlenir

**Durum:** Kabul edildi

## Bağlam

Kullanıcı kendi hesapları arasında para taşır (maaş hesabından birikime,
kart borcu ödemesi). Bunu bir gider + bir gelir olarak kaydetmek raporları
şişirir: para harcanmamış ya da kazanılmamıştır. Ayrıca A→B ve B→A
transferleri aynı anda gelirse iki işlem hesapları ters sırada kilitleyip
birbirini bekleyebilir (deadlock).

## Karar

- Transfer `transfers` tablosunda ayrı bir varlıktır; gelir ya da gider
  sayılmaz, raporlara ve bütçelere girmez, yalnızca bakiyeleri etkiler.
- İki **aktif** hesap arasında yapılır. Para birimleri farklıysa hesaba giren tutar da yazılır
  ([ADR 0076](0076-doviz-bozdurma.md); önceden yalnızca aynı birimde yapılıyordu).
- İki hesap tek sorguda, **kimlik sırasıyla** (`ORDER BY id ... FOR UPDATE`)
  kilitlenir. Böylece hangi yönde gelirse gelsin kilit sırası aynıdır.
- Sahiplik ve arşiv durumu kilit altında yeniden denetlenir (istekten bu
  yana değişmiş olabilir).
- Transfer düzenlenmez; yanlışsa silinip yeniden girilir. Bu, denetim
  kaydını basit tutar.

## Sonuçlar

- Raporlar gerçek gelir/gideri gösterir.
- Eşzamanlı ters yönlü transferler kilitlenmez.
- Hata olursa (ör. denetim kaydı yazılamazsa) işlem bütünüyle geri alınır.

## Kodda

- `app/Actions/Transfers/CreateTransfer.php`, `DeleteTransfer.php`
- Testler: `tests/Feature/Api/TransferApiTest.php`,
  `tests/Feature/Api/RecoveryTest.php::test_transfer_locks_both_accounts_in_id_order`,
  `RecoveryTest::test_failed_transfer_rolls_back_completely`

## Test sınırı

PHPUnit tek veritabanı bağlantısı ve testi saran bir işlem içinde çalışır;
iki gerçek eşzamanlı istek üretilemez. Kilit sırası bu yüzden üretilen SQL
üzerinden doğrulanır.
