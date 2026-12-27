# 0004 — Para yazan isteklerde `Idempotency-Key`

**Durum:** Kabul edildi

**Sonradan değişenler (2026-12-27):** Başlığı kabul eden uçlar arttı: hedef, iade, düzenli ödeme, öneri kabulü, otomatik birikim geri alma, taksit planı, kredi, kişi borcu, proje, portföy, net varlık, senaryo ve mutabakat. `POST /sms/commit`te başlık zorunludur. Güncel liste: [README §7](../../README.md#7-api-yüzeyi).

## Bağlam

Mobil ağda istek sunucuya ulaşıp yanıtı kaybolabilir; kullanıcı düğmeye iki
kez basabilir; istemci zaman aşımında yeniden deneyebilir. Para yazan bir
istek tekrarlanırsa aynı harcama iki kez kaydedilir.

## Karar

`POST /transactions`, `/transfers`, `/accounts`, `/recurring-rules`,
`/imports` ve `/goals/{id}/contributions` isteğe bağlı `Idempotency-Key`
başlığını kabul eder (`EnsureIdempotency` ara katmanı):

1. Anahtar **kullanıcıya özeldir**; başka kullanıcının anahtarıyla çakışmaz.
2. İlk istek anahtarı ve istek gövdesinin SHA-256 özetini kaydeder.
   `(user_id, key)` tekil dizini yarışta ikinci kaydı engeller.
3. Başarılı (2xx) yanıt saklanır. Aynı anahtar + aynı gövde: işlenmez,
   saklı yanıt `Idempotent-Replayed: true` ile döner.
4. Aynı anahtar + farklı gövde: `422 idempotency_key_reused`.
5. İlk istek sürüyorsa: `409 idempotency_in_progress`. İlk istek 10
   dakikada tamamlanmadıysa (süreç çöktü, yanıt yazılamadı) anahtar aynı
   gövdeli **tek** bir yeni isteğe devredilir: koşullu bir UPDATE
   `created_at`'i yeniler, yarışı yalnızca biri kazanır. Süre PHP istek
   zaman aşımından çok uzundur; bu yüzden hâlâ süren bir isteğin anahtarı
   devredilmez. Bedeli: çöken istek veriyi yazıp yanıtı yazamadan
   çöktüyse yeniden deneme ikinci kayıt açabilir (bütün işlem tek DB
   işleminde olduğu için bu yalnızca commit ile yanıt kaydı arasındaki
   çok dar pencerede olur).
6. Başarısız yanıt ya da istisna: kayıt silinir, düzeltilmiş istek aynı
   anahtarla yeniden gönderilebilir.
7. Anahtarlar 24 saat tutulur; `model:prune` saatlik temizler.

Ön yüz her kayıt fişi için bir anahtar üretir ve başarıdan sonra yeniler.

## Sonuçlar

- Çift tıklama ve ağ yeniden denemesi çift kayıt üretmez.
- Bedeli: her yazma isteğinde bir ek satır; 24 saatlik saklama.
- Başlık isteğe bağlıdır; göndermeyen istemci korunmaz. Bu, API'yi
  kullanan betikleri bozmamak için bilinçli bir tercihtir.

## Değerlendirilen alternatifler

- **İstek gövdesinden doğal anahtar (tarih+tutar+açıklama):** Aynı gün aynı
  tutarda iki gerçek harcamayı (iki kahve) yanlışlıkla birleştirir.
- **Yalnızca istemci tarafında düğme kilitleme:** Ağ yeniden denemesini
  çözmez.

## Kodda

- `app/Http/Middleware/EnsureIdempotency.php`, `app/Models/IdempotencyKey.php`
- Testler: `tests/Feature/Api/IdempotencyTest.php`,
  `tests/Feature/Api/RecoveryTest.php::test_exception_in_handler_releases_the_key_and_writes_nothing`
