# 0036. Net varlık

- Durum: Kabul edildi
- Tarih: 2026-12-16

**Sonradan değişenler (2026-12-27):**

- Neden tablosuna altın ve döviz fiyatı değişimi eklendi; portföy net varlığa kendiliğinden girer ([ADR 0040](0040-altin-doviz-portfoyu.md)).
- Kredi ve kişi borcu modülleri yapıldı. Anapara gider değildir, transferdir; gider yalnızca faizdir ([ADR 0043](0043-borc-ve-krediler.md)).

## Bağlam

Kullanıcı "toplam ne kadar param var, ne kadar borcum var ve bu zamanla nasıl
değişti?" sorusunun cevabını istiyor. Hesap bakiyeleri vardı; ama ev, araç, kredi
gibi kalemler, aylık geçmiş ve değişimin nedeni yoktu.

Benzer uygulamalar (YNAB ve benzerleri) ay ay varlık ve borç çubuğu çizer.
Çoğu değişimin nedenini söylemez: net varlık artışı tasarruftan mı, kurdan mı
geldi, kullanıcı kendisi bulmak zorundadır.

## Karar

### 1. Hesapların geçmişi saklanmaz, hareketlerden çıkar

Günlük bakiye görüntüsü tutulmaz. Ay sonu bakiyeleri, aylık toplamlardan tek
geçişte birikerek hesaplanır. Eski bir kayıt düzeltilince geçmiş de düzelir ve
bakiye ile geçmiş hiçbir zaman ayrışmaz. Okunan satır sayısı hareket sayısına
değil, hesap × ay sayısına bağlıdır.

Hesap, açıldığı ya da ilk hareketinin olduğu aydan itibaren sayılır. Arşivlenen
hesap kapandığı aydan sonra sayılmaz.

### 2. Elle izlenen kalemin tarihli değerleri vardır

`net_worth_items` kalemi (ev, araç, yatırım, kredi…), `net_worth_values` bir
günün değerini tutar. Bir günün değeri, o güne kadar yazılmış son değerdir.
Borç da artı yazılır; işareti tür belirler. Satılan ya da biten kaleme kapanış
tarihi yazılır: o günden sonra sayılmaz, geçmişte kalır.

Sınırlar: kullanıcı başına 50 kalem, kalem başına 240 değer. Değişiklikler
denetim kaydına girer.

### 3. Kalan taksitler borçtur

Henüz karta yazılmamış taksitler, alışveriş gününden itibaren borç sayılır.
Geçmişteki kalan borç, bugünkü kalana sonradan yazılmış taksitler geri eklenerek
bulunur. İptal edilen planın yazılmamış taksitleri geçmişten de çıkar.

Hedefler eklenmez: o para zaten hesaplardadır.

### 4. Değişimin her kuruşunun bir nedeni vardır

| Neden | Anlamı |
|---|---|
| Gelir − gider | Dönemdeki işlemler |
| Kalan taksitler | Taksitli alışveriş ve karta yazılan taksitler |
| Değer güncellemeleri | Elle izlenen kalemin yeni değeri |
| Kur farkı | Dönem başındaki yabancı paranın kur değişimi; bozdururken bankanın kuruyla piyasa kuru arasındaki fark ([ADR 0076](0076-doviz-bozdurma.md)) |
| Eklenen ve kapanan kalemler | Yeni ya da kapanan hesap ve kalemler |

Ödenen borç anaparası neden değildir, toplamın dışında yazar ([ADR 0075](0075-net-varlikta-borc-azalmasi.md)).

İlk üçü ve sonuncusu kalemin kendi biriminde hesaplanıp dönem sonu kuruyla
çevrilir. Kur farkı kalandır. Nedenlerin toplamı bu yüzden her zaman değişimin
kendisidir; tek para biriminde kur farkı tam sıfırdır. Testler bunu 200 rastgele
veri kümesinde doğrular.

Kredi ödemesi gider olarak düşer, kalan borç güncellenince anapara kısmı değer
güncellemesi olarak geri gelir.

### 5. Geçmiş bir günün tutarı o günün kuruyla çevrilir

`market_rate_days` her sembolün günlük son alış fiyatını tutar; dakikalık görev
(ADR 0034) yazar. Geçmiş ay sonlarını `finance:backfill-rates` TCMB arşivinden
tamamlar: saatte bir bakar, eksik yoksa istek göndermez, bir çalışmada en çok
40 saniye sürer. Tatilde önceki iş gününün bülteni alınır.

Kuru 12 günden eski olan ay için en yakın kur kullanılır ve sayfada söylenir. Hiç
kuru olmayan birim toplama girmez; bu da söylenir. Çeviri tam sayı
aritmetiğidir.

TCMB'nin bağlantı kurması 3–9 saniye sürebildiği için bu kaynağa 20 saniye
tanınır. Kaynağı yalnızca zamanlanmış görevler çağırır; sayfa hiç beklemez.

## Sonuçlar

- 50.000 işlem, 300 taksit planı ve 50 kalemde 24 aylık geçmiş yaklaşık
  0,25 saniyede hesaplanır.
- Altın ve döviz miktarı izleme (portföy) bu modülde yoktur; günlük fiyat
  tablosu ona hazırdır.
- Kişilere olan borç ve alacaklar ayrı bir modülün konusudur; şimdilik "Diğer
  borç" ve "Diğer varlık" kullanılabilir.

## Değerlendirilen seçenekler

- **Günlük bakiye görüntüsü saklamak:** Okuması hızlıdır, ama geriye dönük
  düzeltmede yanlış kalır ve her hesap için her gün satır üretir.
- **Geçmişi bugünkü kurla çevirmek:** Ek veri istemez, ama kur artışını gizler.
- **Net varlık artışını tasarruf saymak:** Yanıltıcıdır; kur ve değer artışı
  tasarruf değildir.
