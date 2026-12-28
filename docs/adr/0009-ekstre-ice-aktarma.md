# 0009 — Ekstre önizlemesi saklanmaz; kaynak sınırları ayrıştırıcıda

**Durum:** Kabul edildi

**Sonradan değişenler (2026-12-27):**

- Tekrar nedenlerine düzenli kayıt, kredi ödemesi ve beklenen ödeme eklendi ([ADR 0046](0046-ekstre-eslesmesi.md), [ADR 0053](0053-duzenli-kayit-eslesmesi.md), [ADR 0054](0054-bekleyen-odemeler.md)).
- Hesap özel kilitle (`lockForUpdate`) kilitlenir; satırlar 500'lük toplu ekleme ile yazılır ([ADR 0046](0046-ekstre-eslesmesi.md)).
- İşlem listesi CSV ve Excel olarak indirilir ([ADR 0029](0029-islem-disa-aktarma.md)).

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
- **Ayraç.** Noktalı virgül ya da sekme, ilk 20 satırın en az %80'inde
  geçiyorsa ayraçtır; virgül (açıklamada da, ondalıkta da geçer) ancak
  ikisi yoksa seçilir. Eskiden ölçü dosyanın satır sayısıydı: 20 satırdan
  uzun `;` dosyası, açıklamasında virgül varsa yanlış bölünüyordu.
- **Eksi tutar.** Rakamlardan önce ya da sonra gelen eksi (araya para
  birimi girse de: "TL -45,90", "45,90- TL"), matematik eksisi (U+2212),
  kısa çizgi (U+2013) ve parantez eksidir.
- **Başlıksız dosya.** İlk 15 satırda başlık yoksa ve ilk satır veri
  gibiyse (tarih ve tutar içeriyor) başlık yoktur: sütunlar "Sütun 1",
  "Sütun 2"… adını alır, türleri içerikten tahmin edilir (çoğunlukla tarih
  olan ilk sütun tarih, çoğunlukla tutar olan son sütun tutar, en uzun
  metinli sütun açıklama). Eskiden ilk satır başlık sayılıp kayboluyordu.
- **Tekrar sayılan satır** (`duplicate_reason`): aynı gün ve tutarda kayıt
  (`same_day`), hesaplar arası transfer (`transfer`; giden gider, gelen
  gelir sayılır), karttaki taksit planı (`installment`, ADR 0020) ya da ±1
  gün içinde SMS ile girilmiş kayıt (`sms`, ADR 0021). Eşleştirme iki
  geçişlidir: önce bütün satırlar aynı gün eşleşmelerini alır, sonra
  kalanlar ±1 gün ve taksit eşleşmesini. Tek geçişte önceki günün satırı
  ertesi günün kendi kaydını kapıyor, asıl satır yeni sanılıyordu.
- **Toplu yazma.** `ImportTransactions` istek doğrulamasından bağımsız
  olarak hesabın kullanıcıya ait ve etkin olduğunu (paylaşımlı kilitle:
  yazma sürerken hesap arşivlenemez) ve kategorilerin kullanıcının ya da
  varsayılan olduğunu tek sorguyla denetler. Satırlar model olayı
  olmadan eklenir (para birimi hesaptan, kaynak `import`); denetim
  kayıtları toplu yazılır; etkilenen her bütçe bir kez, kimlik sırasıyla
  kilitlenerek eşik kararından geçer. Tek içe aktarma bütçe başına tek
  bildirim üretir; eşzamanlı iki içe aktarma kilitleri aynı sırada aldığı
  için birbirini kilitlemez. Finans günlüğüne satır başına değil içe
  aktarma başına bir satır (`TRANSACTIONS_IMPORTED`) yazılır.
- Satırlar tek tek eklenir (her biri kendi kimliğini alır). Çok satırlı
  INSERT daha hızlı olurdu, ama üretimdeki `innodb_autoinc_lock_mode=2`
  ardışık kimlik garantisi vermez; denetim kaydı her satırın kimliğini
  ister.

## Sonuçlar

- Dosya diskte kalmaz; sızma ya da temizlik sorunu yoktur.
- Kötü niyetli dosyalar milisaniyeler içinde 422 ile döner.
- Bedeli: 2000 satırdan uzun ekstreler parça parça yüklenmelidir.
- 2000 satırlık içe aktarma (5 bütçe, 3 ay): 10,5 s ve 9.090 sorgudan
  ~1,2 s ve 2.068 sorguya indi. Aynı boyda önizleme ~550 ms, 7 sorgu.
- Otomatik giriş denetiminin güvenlik turunda (ADR 0009, 0020, 0021) 30
  koruma tek tek bilerek bozuldu. İlk çalıştırmada 12'si testlerden kaçtı;
  8'i için test yazıldı. Kalan 4'ü eşdeğerdir: kaldırıldığında sonuç
  değişmez, çünkü başka bir denetim aynı şeyi garanti eder:
  - bütçe ay süzgeci ve "yalnızca giderler bütçeye": ilgisiz bütçe yine
    gerçek harcamayla hesaplanır, yalnızca gereksiz iş önlenir;
  - SMS iptalinde ve taksitli iptalde kullanıcı koşulu: hesap zaten
    kullanıcıya ait olmak zorunda, başkasının kaydı hesap denetiminde
    elenir.
  Bunlar savunma derinliği için kodda kalır. Sonuç: 26/30 yakalandı.
- Dışa aktarma (CSV) yoktur. Eklenirse açıklama alanları `=`, `+`, `-`, `@`
  ile başlıyorsa hücre başına `'` eklenmelidir (formül enjeksiyonu).

## Kodda

- `app/Services/Import/StatementParser.php`,
  `app/Services/Import/InvalidStatementFile.php`,
  `app/Actions/Import/ImportTransactions.php`
- Testler: `tests/Feature/Api/ImportTest.php` (ikili dosya, 2 MB, sütun
  sınırı, kapanmamış tırnak, satır sınırı, hız sınırı),
  `tests/Feature/Api/AutoEntryTest.php` (transfer, ayraç, eksi biçimleri,
  başlıksız dosya, iki geçiş, toplu yazma, Action düzeyinde sahiplik)
