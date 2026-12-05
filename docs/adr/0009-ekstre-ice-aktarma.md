# 0009 — Ekstre önizlemesi saklanmaz; kaynak sınırları ayrıştırıcıda

**Durum:** Kabul edildi

## Bağlam

Kullanıcılar bankalarının CSV ekstresini yükler. Dosyalar bankadan bankaya
çok farklıdır: kodlama (UTF-8, Windows-1254), ayraç (`;`, `,`, sekme),
başlıktan önce banka bilgisi satırları, `1.234,56` ve `1,234.56` gibi sayı
biçimleri. Ayrıca dosya, kullanıcının kontrol ettiği güvenilmeyen bir
girdidir. Bozuk ya da kötü niyetli bir dosya sunucunun belleğini ve
işlemcisini tüketmemelidir.

## Karar

- İki adım:
  1. `POST /imports/preview` dosyayı **saklamadan** çözer.
  2. `POST /imports` yalnızca kullanıcının onayladığı satırları tek DB
     işleminde yazar; bir satır geçersizse hiçbiri yazılmaz.
- Biçim kendiliğinden bulunur; kullanıcı önizlemede sütun eşlemesini
  düzeltebilir.
- Kaynak sınırları:
  - dosya en fazla 2 MB (istek doğrulaması);
  - metin olmayan (NUL bayt içeren) dosya reddedilir;
  - tek kayıt (tırnak içi satır sonları dâhil) en fazla 4096 bayt;
  - satır başına en fazla 50 sütun;
  - yalnızca ilk 2000 veri satırı okunur, kalanı hiç ayrıştırılmaz
    (`truncated`).
- Tırnak dengesi her yeni satırda yalnızca o satır için sayılır.
  Eskiden tampon her satırda baştan sayılıyordu: kapanmamış tek bir tırnak
  ayrıştırma süresini dosya boyutunun karesine çıkarıyordu.
- Önizleme `throttle:30,1`, yazma `throttle:10,1` ile sınırlıdır; yazma
  `Idempotency-Key` destekler.

## Sonuçlar

- Dosya diskte kalmaz; sızma ya da temizlik sorunu yoktur.
- Kötü niyetli dosyalar milisaniyeler içinde 422 ile döner.
- Bedeli: 2000 satırdan uzun ekstreler parça parça yüklenmelidir.
- Dışa aktarma (CSV) yoktur. Eklenirse açıklama alanları `=`, `+`, `-`, `@`
  ile başlıyorsa hücre başına `'` eklenmelidir (formül enjeksiyonu).

## Kodda

- `app/Services/Import/StatementParser.php`,
  `app/Services/Import/InvalidStatementFile.php`,
  `app/Actions/Import/ImportTransactions.php`
- Testler: `tests/Feature/Api/ImportTest.php` (ikili dosya, 2 MB, sütun
  sınırı, kapanmamış tırnak, satır sınırı, hız sınırı)
