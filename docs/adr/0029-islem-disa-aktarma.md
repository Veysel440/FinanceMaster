# 0029. İşlem listesini CSV ve Excel olarak dışa aktarma

- Durum: Kabul edildi
- Tarih: 2026-12-10

## Bağlam

Kullanıcı verisini uygulamaya ekstre (CSV, PDF) ve SMS ile alabiliyor, ama
işlemlerini tablo programına çıkaramıyordu. Tek çıkış, kişisel veri hakkı için
bütün hesabın JSON kopyası (ADR 0008); o da şifre ister, saatte üç kez ve
günlük iş için uygun değil. Kullanıcı istedi: işlem listesini, ekranda
süzdüğü hâliyle, Excel'de açılıp hesaplanabilir bir dosya olarak indirmek.

## Karar

`GET /api/v1/transactions/export?format=csv|xlsx`, işlem listesinin
filtreleriyle (`q`, `type`, `category_id`, `account_id`, `from`, `to`).

### Filtreler listeyle tek kaynaktan

Liste ile dışa aktarma aynı sınıfı kullanır (`App\Queries\TransactionFilters`):
ekranda görünenle dosyadaki satırlar ayrışamaz. Sütunlar tablo adıyla
yazılır; dışa aktarma kategori ve hesap tablolarını birleştirdiğinde
`accounts.type` ile `transactions.type` karışmaz. Sorgu her zaman kullanıcı
koşuluyla başlar; kategori ya da hesap kimliği yalnızca daraltır, başka
kullanıcının kimliği boş dosya verir. Tarih filtresi `whereDate` yerine düz
karşılaştırmadır (`date` DATE türünde, sonuç aynı, dizin kullanılabilir).

### Dosya içeriği

Sütunlar: Tarih, Tür, Açıklama, Kategori, Hesap, Tutar, Para birimi, Kaynak.
Satırlar eskiden yeniye (defter sırası; liste ekranı tersi). Tutar
işaretlidir: gider eksi, gelir artı; sütun toplanınca net akış çıkar. Başlıklar
ve değer adları kullanıcının dilinde (tr/en).

**CSV** (RFC 4180, CRLF, UTF-8 ve BOM):

- Türkçe kullanıcıda ayraç noktalı virgül, ondalık virgül (`-349,99`);
  İngilizcede virgül ve nokta. Excel, sistemin liste ayracıyla açar: dosya
  çift tıklamayla doğru sütunlara bölünür.
- Uygulamanın içe aktarıcısı iki biçimi de okur; dışa aktarılan dosya geri
  yüklenebilir (testle sabit).
- **Formül enjeksiyonu (CSV injection):** kullanıcının yazdığı metin (açıklama,
  kategori ve hesap adı) `=`, `+`, `-`, `@`, sekme ya da satır başıyla
  başlıyorsa önüne `'` konur. Tablo programı `=HYPERLINK(…)` gibi bir
  açıklamayı formül olarak çalıştırmaz. Tutar ve tarih uygulamanın ürettiği
  değerlerdir, korunmaz.

**Excel (.xlsx)**, dış kütüphane olmadan (Office Open XML, ZIP):

- Tarih gerçek tarih hücresi (Excel seri günü, tam sayı aritmetiği, saat dilimi
  yok), tutar gerçek sayı hücresi (`#,##0.00`). Dosya hangi dilde açılırsa
  açılsın sıralanır, süzülür, toplanır.
- Metin hücreleri dize türündedir; Excel dize hücresini hiçbir zaman formül
  olarak çalıştırmaz. Bu yüzden Excel'de metne dokunulmaz, olduğu gibi kalır.
  XML 1.0'da yasak denetim karakterleri atılır (aksi hâlde dosya açılmaz).
- Başlık kalın ve dondurulmuş, süzgeç açık, sütun genişlikleri ayarlı.

### Sınırlar ve güvenlik

- **Satır sınırı** (varsayılan 100.000, `EXPORT_TRANSACTIONS_MAX_ROWS`):
  önce sayılır, aşılırsa 422 ve "tarih aralığını daraltın". Dosya hiçbir
  zaman sessizce kesilmez. Okuma sorgusu da aynı sınırla biter; sayım ile
  okuma arasında eklenen satırlar sınırı aşamaz.
- **Hız sınırı:** kullanıcı başına dakikada 6 indirme
  (`EXPORT_TRANSACTIONS_PER_MINUTE`).
- **Denetim kaydı:** her indirme `transactions.exported` olarak biçim ve satır
  sayısıyla yazılır. Aranan metin kişisel veri içerebilir, kayda girmez.
- Yanıt `Cache-Control: no-store, private`; ara bellekte kalmaz.
- Şifre istenmez: dosyadaki her satır kullanıcının zaten ekranda gördüğü
  veridir. Bütün hesabın kopyası (JSON) şifreli kalır.

### Hız: beş tur

50 bin işlemli kullanıcı, 110 bin işlemli deneme veritabanı:

| Tur | Değişiklik | Excel | CSV |
|---|---|---|---|
| 1 | XMLWriter ile hücre hücre, tamponlu sorgu | ~4,5 sn | ~1,3 sn |
| 2 | Satır başına tek dize (hücre başına ~8 çağrı yerine) | ~1,6 sn | — |
| 3 | Az değerli sütunlar paylaşılan dize tablosunda: sayfa XML'i 22 → 12 MB | ~1,5 sn | — |
| 4 | Sayfa için sıkıştırma düzeyi 1 (libzip varsayılanı en yüksek düzey: ~750 ms) | ~0,65 sn | ~0,5 sn |
| 5 | MySQL'de tamponsuz okuma | ~0,6 sn | ~0,4 sn |

Ek bellek ~3,5 MB'tan ~0,2 MB'a indi ve satır sayısıyla büyümüyor. Kalan
sürenin çoğu 50 bin satırı diskten okumaktır; birleştirmeler ve sıralama
ihmal edilebilir.

**Tamponsuz okuma:** okuma sürerken o bağlantıda başka sorgu çalışamaz.
Sayım ve denetim kaydı okumadan önce yapılır, yazıcılar sorgu atmaz. Ayar
`finally` ile geri gelir: hata ya da yarıda kopan indirmede de (üreteç yok
edilirken) bağlantı tamponlu kalır (testle sabit).

**Excel dosyası** geçici dizinde kurulur (ZIP sonradan yazılamaz),
gönderildikten sonra silinir; yazım hata verirse hemen silinir.

## Seçilmeyenler

- **Kütüphane (PhpSpreadsheet, OpenSpout):** PhpSpreadsheet bütün sayfayı
  bellekte tutar; 100 bin satırda yüzlerce MB. OpenSpout akışlıdır ama yalnızca
  tek sayfalık, biçimi sabit bir tablo için bir bağımlılık daha eklemek
  gerekmedi; yazıcı ~250 satır ve testlerle kapsanıyor.
- **CSV'de her yerde virgül:** Türkçe Excel'de bütün satır tek sütuna düşer.
- **Excel'de de formül koruması (`'`):** dize hücresi zaten çalışmaz;
  koruma yalnızca veriyi bozardı.
- **Arka planda dosya hazırlama ve e-posta:** sınır içindeki en büyük dosya
  bir saniyenin altında hazırlanıyor; kuyruk ve saklama gereksiz karmaşa.

## Sonuçlar

- İşlemler sayfasında "Dışa aktar" menüsü: Excel ya da CSV, ekrandaki
  filtrelerle; menü kaç işlemin ineceğini söyler. Klavyeyle kullanılabilir
  (oklar, Escape), dar ekranda taşmaz.
- 20 test: iki dilde CSV düzeni, Excel yapısı (gerçek tarih, sayı, donmuş
  başlık, süzgeç), seri gün ve ondalık dönüşümü, listeyle aynı filtreler,
  başka kullanıcının kimliğiyle sızıntı olmaması, formül enjeksiyonu, özel
  karakterler, satır sınırı, hız sınırı, denetim kaydı, geçici dosyanın
  silinmesi, tamponun geri gelmesi, içe aktarıcıyla gidiş-dönüş.
- Mutasyon denemesi: 16 mutasyonun 16'sı yakalandı.
