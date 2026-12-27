# 0021 — SMS ile kayıt

**Durum:** Kabul edildi. İptal harcamayı artık silmez, ters kayıt yazar ([ADR 0071](0071-ters-kayit.md)).

**Sonradan değişenler (2026-12-27):**

- "Olası tekrar" düzenli kayıt ve beklenen ödemeyle eşleşmeyi de kapsar; SMS, düzenli kaydın tutarını düzeltebilir (`correct`) ([ADR 0053](0053-duzenli-kayit-eslesmesi.md), [ADR 0054](0054-bekleyen-odemeler.md)).
- Paylaşım adresi Blade arayüzünde `sms?paylasim=1`'dir; `shared=1` yalnızca Next.js istemcisindedir ([ADR 0044](0044-docker-blade-arayuzu.md)).

## Bağlam

Türkiye'de bankalar her kart harcaması, gelen/giden havale ve iade için
SMS gönderir. Harcamayı elle girmek en çok unutulan adımdır; ekstre
içe aktarma (ADR 0009, 0020) ise ay sonunu bekler. Kullanıcı banka
SMS'ini yapıştırıp (ya da Android'de "Paylaş" menüsünden gönderip)
saniyeler içinde kayıt açabilmelidir.

Zorluklar:

- **Biçim serbesttir.** Her banka, hatta aynı bankanın her ürünü farklı
  cümle kurar. Tutar "1.234,56 TL", "TL 1.234,56", "1234.56TL" olabilir.
  SMS'te birden çok tutar vardır (harcama, kalan limit, bakiye, puan).
- **SMS kişisel veridir.** Kart numarasının parçası, ad soyad, bakiye
  içerir. Doğrulama kodu (OTP) SMS'i ise bir saldırganın en çok istediği
  şeydir; yanlışlıkla yapıştırılırsa hiçbir yere yazılmamalıdır.
- **Tekrar.** Aynı SMS iki kez yapıştırılabilir; SMS'le girilen harcama
  ay sonunda ekstreden bir daha gelir.
- **Platform.** iPhone'da bir web uygulaması SMS okuyamaz, Android'de
  yalnızca kullanıcının paylaştığı metni alabilir.

Seçenekler (çözümleme):

1. **Banka başına düzenli ifade.** Bilinen biçimlerde kesin; ama her
   yeni biçimde kırılır, bakımı bankaların elindedir ve ReDoS riski taşır.
2. **Dil modeli (LLM).** Esnek; ama SMS'i üçüncü tarafa gönderir, yavaş,
   ücretli ve deterministik değildir.
3. **Kelime düzeyinde sözlük + puanlama + kullanıcıdan öğrenme.** Bankadan
   bağımsız, tek geçişli, deterministik; yanlış okunanı kullanıcı düzeltir
   ve düzeltme o bankanın sonraki SMS'leri için kalıp olur.

## Karar

Üçüncü seçenek. SMS sunucuda çözümlenir, önizlemede gösterilir ve yalnızca
kullanıcının onayladığı kalemler yazılır. SMS metni saklanmaz.

Kapsam dışı (bilerek): kart borcu ödemesi ve ATM nakit çekimi SMS'leri
hesaplar arası para hareketidir; tanınır ama kaydedilmez ("işlem değil").

### Algoritma (`app/Services/Sms`)

1. **Sadeleştirme (`SmsText`).**
   - Geçersiz UTF-8, 1000 karakterden uzun, kontrol karakterli ya da boş
     SMS reddedilir.
   - Sabit bir eşleme tablosu: bölünmez boşluk, sıfır genişlikli
     karakterler, tam genişlikli rakamlar, tırnak ve tire çeşitleri, satır
     sonları tek biçime iner. (`intl` uzantısına bağlı değildir; her
     ortamda aynı sonucu verir, bu da izlerin kararlı kalması için
     gereklidir.)
   - Karşılaştırma için Türkçe harf katlama: "İŞYERİ" → "isyeri".
2. **Tek geçişli sözcükleyici (`SmsLexer`).** Karakter dizisi bir kez
   okunur; çıktı: kelime, sayı, para, tarih, saat, kart maskesi, sembol.
   - Ayraç (nokta, virgül) yalnızca ardından rakam gelirse sayının
     parçasıdır.
   - "14:35'te" saat ve ek; ek yutulur, işyeri adına sızmaz.
   - "XXXX-XXXX-1234", "****1234", "5528 **** **** 1234" kart olur; son
     dört hane alınır.
   - 32 karakterden uzun rakam dizisi tek simgeye iner (sayı patlaması yok).
3. **Sözlük (`SmsVocabulary`).** `config/sms.php`'deki ifadeler kelime
   düzeyinde bir ağaca (trie) dizilir; her konumda en uzun eşleşme alınır.
   Sınıf ipuçları ("harcama", "iade", "hesabiniza ... gelmistir", "iptal",
   "dogrulama kodu"), tutar bağlamı ("bakiye", "limit", "puan"), taksit,
   kart ve ad öncülleri, işyeri ipuçları ve durak kelimeleri (banka adları,
   "sayin", "isyerinde"…) buradadır.
4. **Sınıf.**
   - Kesin sınıflar öncelik sırasıyla: OTP > reddedilen > iptal >
     kart ödemesi > nakit çekim. Biri bulunursa puanlamaya bakılmaz.
   - Diğerleri ağırlıklı puanla: harcama, iade, gelen, giden, bilgi. Beraberlik
     "bilgi" ya da "tanınmadı" olur; tahmin edilmez.
5. **Tutar.** Her para simgesinin bağlamına bakılır (3 simge geri, 1 ileri).
   Bakiye/limit/puan bağlamındaki tutarlar dışlanır; kalanlardan sınıf
   ipucuna en yakın olan seçilir. Bütün tutarlar önizlemede listelenir,
   kullanıcı başka birini seçebilir.
6. **İşyeri.** Durak kelimelerle bölünen kelime grupları puanlanır:
   - kelime sayısı;
   - büyük harf (+2);
   - kesme işaretli ek ("MIGROS'TAN", +3);
   - "isyerinde" ipucuna komşuluk (+3).
   "&", "-", "/", "+" ve kısa maske ("IYZICO*TRENDYOL") grubu birleştirir;
   nokta birleştirmez. Ad öncülünden ("Sayin") sonraki ad grubu atlanır.
7. **Tarih, taksit, kart.** "19.03.2026", "19/03/26", "19.03" okunur;
   geçersiz tarih (30.02) yok sayılır, tarih yoksa bugün varsayılır ve
   işaretlenir. Gelecek tarih bir günden ileri olamaz. "3 taksit"
   okunur (2–36), taksit sayısı işyeri adına girmez.
8. **Kalıp ve öğrenme.** SMS'in biçimi bir şekil dizisine indirilir
   (kelime sınıfları, sayılar ve adlar yerine yer tutucular); bu dizinin
   kullanıcıya özel HMAC'i kalıbın izidir. Kayıtta kullanıcının seçtiği
   işyeri grubu, tutar sırası ve sınıf bu ize bağlanır. Aynı biçimdeki
   sonraki SMS bu rollerle okunur ("Bu bankanın SMS biçimini tanıdık").
   Kalıpta SMS'in hiçbir parçası saklanmaz.

### Önizleme (`POST /sms/preview`)

- En fazla 50 SMS. Hiçbir şey yazılmaz.
- Hesap: SMS'teki son dört hane `accounts.card_last_four` ile eşlenir;
  tek eşleşme yoksa tek hesap ya da son kullanılan hesap önerilir ve
  nedeni gösterilir.
- Kategori: kategori kuralı (ADR 0019) > geçmiş kayıtlar > varsayılan.
- Tekrar: aynı SMS daha önce kaydedildiyse ya da listede iki kez varsa
  "zaten kayıtlı"; aynı hesapta aynı tür ve tutarda ±1 gün içinde kayıt
  varsa "olası tekrar" (kendiliğinden seçilmez).
- İptal: son 7 günde aynı hesapta aynı tutarlı harcama aranır; bulunursa
  ters kayıt önerilir (ADR 0071). Bulunmazsa ve aynı kartta toplamı aynı, süre
  içinde başlamış etkin bir taksit planı varsa iptal o plana aittir:
  taksitler tek tek silinmez, önizleme `reason: reversal_installment` ve
  `installment_plan_id` ile planı gösterir.
- Sorgu sayısı SMS sayısından bağımsızdır (en çok 8; test bunu ölçer).

### Kayıt (`POST /sms/commit`)

- `Idempotency-Key` zorunludur (yoksa 428).
- Her SMS sunucuda **yeniden** çözümlenir; istemcinin gönderdiği sınıfa
  güvenilmez. OTP ve işlem olmayan SMS 422 ile reddedilir. İptal SMS'i
  yalnızca `reverse`, diğerleri yalnızca `record`/`installment` olabilir.
- Hepsi tek veritabanı işleminde yazılır; biri hatalıysa hiçbiri yazılmaz.
  Kullanıcı satırı kilitlenir (eşzamanlı iki kayıt ve kalıp sınırı için).
- Önizleme `as_of` (son işlem kimliği) döndürür, kayıt onu geri gönderir. Arada aynı
  hesaba "olası tekrar" ölçüsündeki bir kayıt eklendiyse (ekstre, elle giriş) hiçbir şey
  yazılmaz: 422, `items.k.as_of`. Kullanıcı yeni önizlemede karar verir. Hesap satırı
  denetimden önce kilitlenir: sürmekte olan içe aktarma beklenir ve yazdıkları görülür.
  `as_of` göndermeyen eski istemcide bu denetim yapılmaz. Taksitli alışveriş (plan) da
  denetlenmez: ekstrede toplam değil, tek taksit görünür.
- Hesap istekte (`ownActiveAccount`) ve eylemde (kullanıcının etkin
  hesapları) iki kez denetlenir.
- Tutar hesabın biriminde olmalıdır; SMS'teki tutar başka birimdeyse
  kullanıcı hesabın biriminde tutar girer.
- Taksit yalnızca kredi kartında ve harcamada; plan ADR 0018 ile açılır.
- İşlemler `source = sms` ile yazılır. Kaynak alanı API'den yazılamaz;
  model kancası tekrarlayan/taksit kayıtları için kendisi doldurur.
- Aynı listede bir harcama ve onun iptali birlikte gelirse ikisi de
  yazılır ve toplamları sıfırdır; iki SMS'in izi de kalır (ADR 0071).
- İptal kalemi önizlemede gösterilen harcamanın kimliğini taşır
  (`reversal_of`). Sunucu o kaydı geri alır, ama yine aynı kurallardan geçirir:
  kullanıcının, aynı hesabın, aynı tutarlı, taksitsiz, süre içindeki gideri
  olmalı; değilse 422. Eskiden sunucu yeniden arıyordu: arada aynı tutarda
  yeni bir harcama girilmişse kullanıcının onayladığı değil, o geri alınıyordu.

### Gizlilik

- **SMS metni saklanmaz.** Veritabanına yalnızca:
  - **iz** (`sms_receipts.digest`): sadeleştirilmiş metnin
    kullanıcıya özel HMAC-SHA256'sı. Anahtar `APP_KEY`'den kullanıcı
    kimliğiyle türetilir (`SmsKeys`). Aynı SMS iki kullanıcıda farklı iz
    verir; veritabanı sızsa bile iz sözlük saldırısıyla açılamaz
    (`APP_KEY` gerekir).
  - **kalıp** (`sms_patterns`): şekil dizisinin HMAC'i, sınıf ve iki
    sıra numarası.
- **Günlük.** `/sms*` istek gövdeleri API günlüğüne yazılmaz
  (`[REDACTED]`). Idempotency kaydında gövdenin yalnızca SHA-256 özeti
  süreli olarak tutulur.
- **OTP.** Önizleme OTP SMS'inden hiçbir şey döndürmez (yalnızca "reddedildi,
  doğrulama kodu"); kayıt 422 verir.
- Dışa aktarmada kalıpların ve izlerin yalnızca kimlik ve sayaçları vardır;
  hesap silindiğinde ikisi de silinir.

### Paylaş menüsü (Android, `share_target`)

- Web uygulaması bildirimi (`/manifest.webmanifest`) `POST /paylas`
  paylaşım hedefini tanımlar; uygulama ana ekrana eklenince SMS
  uygulamasının "Paylaş" menüsünde görünür.
- Service worker (`/sw.js`) yalnızca aynı kökenden `POST /paylas`
  isteğini karşılar: metni IndexedDB'ye yazar ve `/sms?shared=1`'e
  yönlendirir (303). Metin adres çubuğuna, geçmişe ya da sunucuya gitmez.
  Sayfa kaydı bir kez okur ve siler; 10 dakikadan eskisi kullanılmaz.
- Service worker önbellek tutmaz ve başka hiçbir isteğe dokunmaz. Finans
  verisi tarayıcıda saklanmaz, eski sürüm takılı kalmaz.
- Başka bir site bu adrese form gönderse bile en fazla önizleme kutusu
  dolar; kayıt oturum ve kullanıcının onayını ister.
- iPhone (Safari) paylaşım hedefini desteklemez; SMS kopyalanıp
  yapıştırılır.

### İçe aktarma ile bağ

SMS'le yazılan bir işlem ay sonunda ekstreden de gelir. İçe aktarma
önizlemesi `source = sms` kayıtları ±1 gün içinde (banka işlem ve
kayıt günü farklı olabilir) aynı tür ve tutarla eşleştirir ve satırı
"SMS ile kayıtlı" diye tekrar sayar (`duplicate_reason: sms`).

### Turlar

Her turda bütün SMS testleri yeniden çalıştırıldı.

1. **Doğruluk.** Sahte külliyat: 21 şablon × 6 değer kümesi = 126 SMS ve
   18 elle yazılmış uç durum. Bulunan ve düzeltilenler:
   - "14:35'te" ekinin işyeri adına sızması;
   - taksit sayısının işyeri adına girmesi;
   - noktanın grubu birleştirmesi ("yaptiniz. B002");
   - "XXXX-XXXX-1234"ün tek kelime sayılması;
   - "adli kisiye", "faturaniz", "isyerindeki" gibi kelimelerin işyeri
     sanılması;
   - kalıp testinin kalıbın etkisini sınamaması (güçlendirildi).
2. **Hız.** Ölçüm iki gerçek hata buldu:
   - aynı bankadan aynı biçimde iki SMS tek listede kaydedilince kalıp
     iki kez eklenmeye çalışılıyor, kayıt "zaten kaydedildi" diye
     düşüyordu;
   - aynı listede harcama ve iptali birlikte gelince iz, silinmiş işleme
     bağlanmaya çalışılıyordu.
   İzler artık tek toplu sorguyla, kalıplar listenin sonunda birer kez
   yazılıyor; aynı listede öğrenilen kalıp, kullanıcının önizlemede
   gördüğü okumayı değiştirmiyor. 10 SMS'lik kayıt 64 → 46 sorgu.
3. **Güvenlik.** SMS gövdelerinin API günlüğüne yazıldığı bulundu ve
   kapatıldı. Ardından 19 koruma tek tek bilerek bozuldu (mutasyon):
   - OTP reddi (önizleme ve kayıt), yok sayılan sınıflar, iptal ⇔ eylem;
   - kullanıcıya özel HMAC anahtarı, tekrar SMS denetimi;
   - para birimi uyuşmazlığı, hesap ve kategori sahipliği, kalıp silmede
     sahiplik;
   - kalıp sınırı, aynı biçimde çoklu SMS, aynı listede iptal;
   - bakiye/limit bağlamı, günlükte SMS gövdesi;
   - service worker'ın köken ve yöntem denetimi, paylaşım kaydının tazeliği.
   18'i testlerce yakalandı. Yakalanmayan tek mutasyon istek katmanındaki
   hesap kuralıdır: eylem aynı denetimi yaptığı için kayıt yine reddedilir.
   Eylem katmanı ayrıca sınanır.

### Ölçümler

Yerel makinede, 5 tekrarın en iyisi:

| Ölçüm | Süre |
|---|---|
| Çözümleme (SMS başına) | ~0,15 ms |
| En kötü durum (1000 karakterlik düşmanca girdi) | ~3 ms |
| Önizleme, 50 SMS | ~12–25 ms, en çok 8 sorgu |
| Kayıt, 50 SMS | 407 ms → ~216 ms |

Kaydın kalan maliyeti her işlemde ortak olan yoldur (hesap birimi
denetimi, işlem, denetim kaydı, bütçe uyarısı: SMS başına 4 sorgu). Bu
modülün kendi sorguları SMS sayısından bağımsızdır.

## Sonuçlar

- Harcama SMS'i saniyeler içinde, kontrol edilerek kaydedilir. Aynı
  bankanın sonraki SMS'leri öğrenilen kalıpla okunur.
- SMS metni sunucuda, günlükte ve tarayıcıda kalıcı olarak saklanmaz.
- Ekstre içe aktarıldığında SMS'le girilen kayıt ikinci kez girmez.
- **Bilinen sınırlar:**
  - Doğruluk ölçümü sahte külliyatladır; külliyatı ve çözümleyiciyi aynı
    kişi yazdığı için oran (%100) gerçek SMS'lerdeki başarıyı göstermez.
    Gerçek SMS'ler kişisel veri olduğundan depoya girmez.
  - Yalnızca Türkçe SMS ve TRY/USD/EUR/GBP.
  - iPhone'da paylaşım menüsü yok; yapıştırma gerekir.
  - Kart ödemesi ve nakit çekim kaydedilmez (transfer olarak ayrıca
    girilir).

## Kodda

- `app/Services/Sms/` (`SmsText`, `SmsLexer`, `SmsVocabulary`,
  `SmsParser`, `SmsKeys`, `SmsPreview`), `config/sms.php`
- `app/Actions/Sms/CommitSms.php`,
  `app/Http/Controllers/Api/Sms/SmsController.php`,
  `app/Http/Middleware/RequireIdempotencyKey.php`
- `app/Services/Import/ImportPreview.php` (SMS ile tekrar)
- `finance-master-frontend/src/app/(app)/sms/page.tsx`,
  `src/pwa/serviceWorker.ts`, `src/utils/shareInbox.ts`,
  `src/app/manifest.ts`
- Testler: `tests/Unit/Sms/SmsParserTest.php`,
  `tests/Feature/Api/SmsCaptureTest.php`,
  `tests/Fixtures/Sms/SmsCorpus.php`,
  `finance-master-frontend/scripts/sms-share.test.mjs`
