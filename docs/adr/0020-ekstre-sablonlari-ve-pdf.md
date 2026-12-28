# 0020 — Ekstre şablonları ve PDF ekstre

**Durum:** Kabul edildi

**Sonradan değişenler (2026-12-27):**

- Ayrıştırma ayrı bir süreçte yapılır; ham dosya bunun için kısa süreliğine diske yazılır ve silinir ([ADR 0031](0031-ayristirma-yalitimi.md)).
- Excel (`.xlsx`) ekstre de okunur ([ADR 0030](0030-excel-ekstre-ice-aktarma.md)).

## Bağlam

İçe aktarma (ADR 0009) yalnızca CSV okuyordu ve sütunları her dosyada
başlık adlarından yeniden tahmin ediyordu. Kullanıcı yanlış tahmini
düzeltse bile bu düzeltme unutuluyordu: aynı bankanın her ayki dosyasında
aynı ayarı yeniden yapmak gerekiyordu. Ayrıca Türkiye'de kredi kartı
ekstresinin en yaygın biçimi PDF'tir; PDF hiç okunmuyordu.

PDF iki ayrı zorluk taşır:

- **Tablo yoktur.** PDF'te yalnızca sayfadaki konumlarıyla metin
  parçaları vardır; satır ve sütun yeniden kurulmalıdır.
- **Güvenilmeyen, karmaşık bir biçimdir.** Küçük bir dosya sıkıştırılmış
  akışlarla yüzlerce MB'a açılabilir; şifreli, bozuk ya da taranmış
  (metinsiz) olabilir.

Seçenekler (PDF okuma):

1. **`pdftotext` (poppler) programı.** Hızlı ve dayanıklı; ama Docker
   imajına program eklemek, Windows'ta ayrıca kurmak ve bir alt süreç
   çalıştırmak gerekir.
2. **`smalot/pdfparser` (saf PHP).** Her ortamda kurulumsuz çalışır ve
   her metin parçasının konumunu verir. Kaynak sınırlarını bizim koymamız
   gerekir.

## Karar

İkinci seçenek. Kütüphanenin kaynağında `eval`, komut çalıştırma ya da ağ
erişimi olmadığı denetlendi. Bir haftadan yeni sürüm alınmadı (v2.14.0).
Lisansı LGPL-3.0'dır; değiştirilmeden bağımlılık olarak kullanılır.

### Algoritma 1: başlık parmak izi ile şablon (`TemplateBook`)

- **Parmak izi.** Başlık adları sadeleştirilir ("İşlem Tarihi" →
  "islem tarihi"); boşlar atılır, tekrarlar teklenir, sıralanır, SHA-256
  alınır. Sütun sırası değişse de aynı bankanın her dosyası aynı izi verir.
- **Eşleme sütun adıyla saklanır.** Sıra numarası yalnızca aynı ad birden
  çok kez geçerse yedektir. Banka sütun ekler ya da yerini değiştirirse
  şablon yine doğru sütunu bulur.
- **Arama sırası:**
  1. İstekte açıkça verilen eşleme.
  2. Kullanıcının öğrenilmiş şablonu (aynı iz).
  3. Hazır banka şablonu (aynı iz; `config/statement_templates.php`).
  4. Benzer şablon (yalnızca kullanıcının kendi şablonları):
     - ters dizinden yalnızca ortak başlık adı olan şablonlar aday olur;
     - Jaccard benzerliği ≥ 0,6 olan ve tarih/tutar sütunu bu dosyada
       bulunan en yüksek puanlı şablon seçilir.
  5. Başlık adlarından tahmin.
- **Öğrenme.** `POST /imports` kullanılan eşlemeyi (başlıklar + eşleme)
  alır. İçe aktarmayla aynı DB işleminde şablon olarak saklanır;
  içe aktarma geri alınırsa şablon da yazılmaz. Kullanıcı başına en çok
  50 şablon tutulur; dolunca en uzun süredir kullanılmayan çıkar.
- **Hazır şablonlar yalnızca birebir eşleşir.** Hazır liste bankaların
  yaygın başlıklarından derlendi, gerçek dosyalarla doğrulanmadı. Bulanık
  eşleşmeye açık olsaydı "Tarih, Açıklama, Tutar" gibi genel bir başlık
  bir bankanın adıyla etiketlenirdi. İlk sürümün testinde bu oldu; bu
  yüzden kaldırıldı.

- **Hesap türü.** Şablon öğrenildiği hesabın kart olup olmadığını
  (`learned_on_card`) saklar. Kartta öğrenilen "harcama artı yazılır"
  yönü (`invert`) aynı başlıklı banka dosyasına, bankada öğrenilen karta
  uygulanmaz; tür farklıysa varsayılan yön kullanılır. Eskiden aynı
  bankanın kart ve vadesiz hesap dosyası aynı başlığı taşıyınca banka
  ekstresindeki bütün giderler gelir oluyordu. Eski şablonlarda tür
  bilinmez (null) ve yönleri olduğu gibi uygulanır.
- **Saklanmayan başlık.** Başlıksız dosyanın uydurma başlıkları ("Sütun
  1"…) ya da tarih veya tutar gibi görünen başlıklar şablon olmaz: ekstre
  satırı, yani kişisel veri, şablon adı ve parmak izi olurdu.

### Algoritma 2: PDF'ten tablo (`PdfStatementExtractor`)

1. **Parçalar.** Her metin parçası (sayfa, x, y, yazı boyu, metin).
2. **Satırlar.** Parçalar sayfa ve y'ye göre sıralanır; y farkı yazı
   boyunun %30'undan az olanlar aynı satırdır. Satır içinde arası bir
   harften dar olan parçalar tek hücre olur. Genişlik, harf başına yarım
   yazı boyu olarak tahmin edilir.
3. **Başlık.** Tarih ve tutar sütunu içeren ilk satır. Her başlık hücresi
   bir sütun çapasıdır. Sonraki sayfalarda tekrarlanan başlık atlanır.
4. **Kalemler.** Tarihle başlayan satır yeni kalem açar.
   - Tutar biçimli hücre, ortası en yakın sayısal sütuna (tutar, borç,
     alacak, puan…) gider. Böylece sağa, sola ya da ortaya hizalı rakamlar
     aynı sütunu bulur ve puan sütunu tutar sanılmaz.
   - Metin hücresi açıklamaya gider.
5. **Devam satırları.** Tarihsiz ve tutarsız, açıklama sütununda başlayan,
   önceki kalemin hemen altındaki satır, o kalemin açıklamasına eklenir
   (iki satıra taşan işyeri adı).
6. **Başlıksız PDF.** Her tarihli satır [tarih, açıklama, tutar,
   tutar 2…] olur; kullanıcı doğru tutar sütununu seçebilir.

Çıkan tablo CSV ile aynı yoldan (`StatementParser::parseTable`) okunur.
Tarih biçimi, tutar çözme, şablonlar ve satır hataları tek yerde kalır.
Biçim dosyanın içeriğinden anlaşılır; uzantıya ve tarayıcının bildirdiği
türe güvenilmez.

**Kart PDF'i.** Kart hesabına yüklenen PDF'te harcamalar artı yazılır;
işaretler varsayılan olarak çevrilir.

### Mutabakat

PDF'teki "dönem borcu" ve "önceki dönem borcu" satırları okunur
("asgari ödeme" satırı atlanır). Bunlardan bir fark hesaplanır:

> fark = dönem borcu − önceki dönem borcu − (harcamalar − ödemeler)

Fark sıfır değilse önizleme bir satırın okunamamış ya da fazla okunmuş
olabileceğini söyler. Satırlar kesildiyse karşılaştırma yapılmaz.

### Taksitlerle bağ (ADR 0018)

Açıklamadaki "3/12" taksit olarak okunur. Taksit sayısı 2–36 arasında
ve taksit no ≤ taksit sayısı olmalıdır; "12/03" gibi tarih parçaları
elenir.

- **Tekrar sayılan satır.** Kartta aynı taksit sayılı, o taksidin tutarı
  aynı olan bir plan varsa satır tekrar sayılır
  (`duplicate_reason: installment`). O taksit plandan yazıldı ya da
  yazılacak.
- **İptal edilmiş plan.** Yalnızca yazdığı taksitleri kapsar.
- **Plan başına tek eşleşme.** Bir planın bir taksidi yalnızca bir satırı
  eler.
- **Tarihe bakılmaz.** Banka taksidi kesim gününde, uygulama vadesinde
  yazabilir.

### Güvenlik

- **Boyut:**
  - PDF en fazla 4 MB (sunucunun `upload_max_filesize` sınırı).
  - CSV en fazla 2 MB.
  - PDF en fazla 50 sayfa, 100 000 metin parçası.
- **Şifreli PDF:** reddedilir.
- **Taranmış PDF:** metin olmadığı söylenir.
- **Sıkıştırma bombası** (`PdfGuard`, kütüphaneden önce):
  - Bütün zlib akışları belleğe yazılmadan, 4 KB'lık girdilerle açılarak
    sayılır.
  - Toplam açılmış boyut 48 MB'ı geçemez; akış sayısı en çok 3000.
  - Kütüphanenin akış başına sınırı (8 MB) tek başına yetmez, akış
    sayısıyla çarpılır.
  - Bütçenin ölçemediği filtreler (LZW, RunLength) ve zincirler (ASCII85
    + Flate: zlib verisi önce metne kodlanır) reddedilir.
- **Derinlik ve hücre boyu:**
  - İç içe nesne derinliği en çok 64.
  - Hücre metni en çok 1024 bayt birikir. Sınırsız eklemede binlerce
    devam satırı her seferinde metni baştan kopyalar; iş, satır sayısının
    karesi kadar büyür.
  - PDF başlığı da 50 sütun sınırına tabidir.
- **Saklama:** dosya diske yazılmaz (ADR 0009). Şablonda yalnızca sütun
  adları ve eşleme saklanır.
- **Şablon girdisi:** başlıklarda kontrol karakteri reddedilir; eşleme
  yalnızca bilinen anahtarları alır. Tarih ya da tutar sütunu olmayan
  eşleme öğrenilmez.

### Turlar

Her turda testler yeniden çalıştırıldı.

1. **Doğruluk.** İlk sürüm ve 30 test. Hazır şablonun genel başlığa banka
   adı vermesi bulundu; benzerlik araması kullanıcı şablonlarıyla
   sınırlandı.
2. **Hız.**
   - Tarih biçimi artık yalnızca farklı değerlerde aranıyor. Önce ucuz
     bir şekil denetimi yapılıyor, sonra PHP'nin yerel çözücüsü
     kullanılıyor; satırdaki tarih biçim aramasında çözülen sonuçtan
     okunuyor.
   - 2000 satırlık CSV: 277 ms → 9–30 ms.
3. **Güvenlik.** Dört açık bulundu ve kapatıldı:
   - zincir filtreyle bomba bütçesini atlatma;
   - `endstream`'in akış sayılması;
   - devam satırlarında karesel kopyalama;
   - PDF'te sütun sınırı olmaması.
   Ayrıca derinlik sınırı kondu ve PDF sınırı sunucunun yükleme sınırına
   (4 MB) çekildi. Bu dört düzeltme ile önceki turların altı korumasına
   mutasyon denetimi yapıldı: her biri bilerek bozuldu ve 10/10'u testlerce
   yakalandı.

### Ölçümler

20 sayfa ve 880 satır PDF, 50 şablonlu kullanıcı, yerel makinede:

| Ölçüm | Süre |
|---|---|
| PDF okuma (toplam) | ~125 ms |
| Kütüphanenin metin çözmesi (toplamın içinde) | ~110 ms |
| Satır ve sütun kurma | ~6 ms |
| Şablon arama | ~2 ms |
| Önizleme işaretleme (tekrar, taksit, kural) | ~10 ms, 3 sorgu |

## Sonuçlar

- Aynı bankanın ikinci dosyası ayarsız açılır. Banka sütun ekler ya da
  yer değiştirirse şablon yine uyar.
- Kart ekstresi PDF olarak yüklenebilir. Özet tutarı satırlarla
  karşılaştırılır; taksit planındaki taksitler ikinci kez girmez.
- **Bilinen sınırlar:**
  - Taranmış PDF (OCR) okunmaz.
  - Sütun genişliği tahminidir. Çok sıkışık yerleşimlerde iki sütun tek
    hücreye birleşebilir; kullanıcı önizlemede sütun eşlemesini düzeltir.
  - Hazır banka şablonları gerçek dosyalarla doğrulanmadı.
  - Excel (XLSX) okunmaz.

## Kodda

- `app/Services/Import/StatementReader.php`, `StatementParser.php`,
  `ImportPreview.php`
- `app/Services/Import/Pdf/PdfGuard.php`, `PdfStatementExtractor.php`
- `app/Services/Import/Templates/TemplateBook.php`,
  `config/statement_templates.php`
- `app/Actions/Import/RememberImportTemplate.php`, `ImportTransactions.php`
- `app/Http/Controllers/Api/Import/ImportTemplateController.php`
- `tests/Feature/Api/PdfImportTest.php`, `StatementTemplateTest.php`;
  `tests/Support/PdfFactory.php`. Örnek PDF'ler sahte verilerle üretilir;
  gerçek ekstre depoya girmez.
- Ön yüz: `finance-master-frontend/src/app/(app)/import/page.tsx`
