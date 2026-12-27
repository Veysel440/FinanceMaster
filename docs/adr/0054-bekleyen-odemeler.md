# 0054. Tutarı değişen fatura bekler; ekstre ve SMS sıradaki tekrarı kapatır

- Durum: Kabul edildi
- Tarih: 2026-12-22

**Sonradan değişenler (2026-12-27):** Elle girilen kayıtla bekleyen ödemenin eşleşmesi önerilir, kullanıcı onaylayınca bağlanır ([ADR 0063](0063-abonelik-merkezi.md)).

## Bağlam

Düzenli kural her dönem sabit tutar yazar. Elektrik ya da su faturasında bu tutar hep
yanlıştır. Ayrıca banka ödemeyi kuralın gününden önce çekerse ekstre satırı yeni işlem
oluyor, kural günü gelince aynı ödemeyi ikinci kez yazıyordu (ADR 0053'te açık kalan konu).

## Karar

1. Kurala `amount_varies` alanı eklendi; mevcut kurallarda kapalıdır. Açıksa günü gelen
   tekrar işlem yazmaz, `recurring_pendings` tablosunda bekler.
2. Bekleyen tekrar üç yoldan kapanır: kullanıcı gerçek tutarı girer, ekstre ya da SMS
   satırı eşleşir, kullanıcı atlar. Bekleyen satır silinir; geçmiş, kurala bağlı işlemlerdir.
3. Kapatma tek yerdedir (`SettleOccurrence`). Kural satırı kilitlenir; aynı tekrarı kapatan
   ikinci istek 409 `occurrence_settled` alır.
4. Kuralın henüz yazmadığı sıradaki tekrar da aynı yolla kapanır. Bankanın erken çektiği
   ödeme bu yüzden ikinci kez yazılmaz. Bu, sabit tutarlı kurallarda da geçerlidir.
5. Değişken kuralın tutarı tahmindir: son üç ödemenin ortalaması. Takvim, nakit akışı ve
   hatırlatma bu tahmini "tahmini" ya da "yaklaşık" diye gösterir. Bekleyen fatura nakit
   akışında bugünün ödemesi sayılır.
6. Eşleşme ADR 0053'ün kurallarını kullanır. Değişken faturada yalnızca işyeri adına
   bakılır, tutar sınırı yoktur. Önizlemede bağlantı seçili gelir, kullanıcı kaldırabilir.
7. API eklemeleri isteğe bağlıdır: `amount_varies`, önizlemede `expected`, kayıtta
   `recurring_rule_id` ile `recurring_occurrence_on`, `recurring-rules/pending` ve
   `occurrences/{gün}/pay|skip`.

## Sonuçlar

- `expected` alanını bilmeyen istemcide davranış eskisi gibidir: satır yazılır, kural günü
  gelince kendi kaydını da yazar.
- Banka faturayı gününden beş günden fazla sonra çekerse eşleşmez; kullanıcı tutarı girer
  ya da atlar.
- Faturayı elle ayrı işlem olarak giren kullanıcı bekleyeni atlamalıdır; uygulama elle
  girilen kaydı tahminle bağlamaz.
- Tutarı %10'dan fazla değişen seriyi öneriden ekleyen kullanıcı artık değişken kural alır.
- Migration geri alınırsa bekleyen tekrarlar silinir; işlemler ve kurallar kalır.
