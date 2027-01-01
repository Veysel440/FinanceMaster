# 0097. Hisse takip listesi, borsa hesaplayıcıları ve başlangıç sayfası

- Durum: Kabul edildi
- Tarih: 2027-01-01

## Bağlam

Kullanıcı borsa bölümünü geliştirmek, kaldıraç gibi kavramları sayılarla göstermek istedi. Fiyat gösterilemez: Borsa
İstanbul verisi, gecikmeli olsa da, Dağıtıcı ya da Alt Dağıtıcı lisansı ister; veriyi göstermeden hesapta kullanmak da ayrı
sözleşmeye bağlıdır ([Borsa İstanbul](https://borsaistanbul.com/sss/veri-dagitim-ve-endeks-lisanslama)). "Tahmindir" demek
bu koşulu kaldırmaz. Bölüm yalnızca izleme içindir ([ADR 0081](0081-hisse-yalnizca-izleme.md)).

## Karar

1. **Takip listesi** (`stock_watches`): hisse ve en çok 200 harflik not, kullanıcı başına en çok 100 hisse. Adet, fiyat ve tutar
   alanı yoktur. Borsadan çıkan hisse listede "artık listede yok" diye kalır. Takip edilen elle eklenmiş kod temizlikte silinmez.
2. **Hesaplayıcılar** (`/stocks/hesapla`): kaldıraç ve teminat çağrısı, zarar durdur, F/K – PD/DD – temettü verimi, bedelli ve
   bedelsiz. Bütün sayıları kullanıcı yazar; uygulama fiyat bilmez, tahmin etmez. Aracı kurumun özkaynak oranı değişebildiği
   için yazılmaz, sorulur.
3. Hesap tam sayıyla yapılır ve veritabanına yazılmaz. Her hesaplayıcının son denemesi oturumda durur, adreste sayı görünmez
   ([ADR 0042](0042-taksit-denemesi.md) kalıbı). Gizlilik modunda yazılan sayılar ve tutarlar gizlenir, oranlar kalır.
4. **"Başlamadan önce"** (`/stocks/baslangic`) kullanıcının TL kayıtlarından üç bilgi verir: acil durum fonunun kaç ay yettiği,
   kartlarda önceki dönemlerden kalan borç, 30 gün içindeki bilinen ödemeler. Puan ya da "al / alma" yoktur: kişiye özel yatırım
   tavsiyesi izne bağlıdır.
5. Bölüm `STOCKS_ENABLED` ile birlikte açılır ve kapanır. Kapalıyken takip kayıtları silinmez.

## Sonuçlar

- Veri dışa aktarma biçimi 16 oldu: `stock_watches`.
- Bölünmeden sonraki fiyat kuramsaldır. Komisyon, vergi ve kredi faizi hesaplara katılmaz; sayfada söylenir.
- Kavramlar sayfasındaki takas süresi (iki iş günü) bir iş gününe inince metin güncellenmelidir.
- API ve telefon ekranları sonraki aşamadadır; yeni kavramlar telefondaki kavramlar sayfasında da görünür.
- `down()` takip listelerini siler.

## Kodda

`StockWatch`, `StockWatchController`, `StockMath`, `TryStockMathForm`, `StockStart`; `tests/Unit/StockMathTest.php`,
`tests/Feature/Web/StockToolsPageTest.php`
