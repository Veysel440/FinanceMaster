# 0042. Taksit denemesi ("Almadan önce dene")

- Durum: Kabul edildi
- Tarih: 2026-12-17

**Sonradan değişenler (2026-12-27):** Kredi modülü yapıldı ([ADR 0043](0043-borc-ve-krediler.md)).

## Bağlam

Kartlar sayfası süren taksitleri gösteriyordu ama "bunu 12 taksitle alırsam ne
olur?" sorusuna cevap yoktu. Senaryolar (ADR 0035) aylık gider ekleyebilir; kart
limitini, ekstre gününü ve vade farkını bilmez.

## Karar

### 1. Hiçbir kayıt oluşmaz

Deneme veritabanına yazılmaz. Son deneme oturumda durur: tutarlar adreste ve
erişim günlüğünde görünmez, sayfa yenilenebilir. "Aldım, kaydet" mevcut taksit
formunu dolu açar; kaydı kullanıcı onaylar ve deneme silinir. Oturumdaki kart
her açılışta kullanıcının etkin kartları içinde aranır.

### 2. Taksitler gerçek planla aynı koddan gelir

Gün ve kuruşlar `InstallmentSchedule`'dandır. Denenen ile kaydedilen plan aynı
olur (test ikisini karşılaştırır).

### 3. Para son ödeme gününde çıkar

Nakit akışı tahmini kart harcamasını yazıldığı gün düşer. Burada soru "o gün
param yeter mi?" olduğu için `CashTiming` kart kalemlerini ekstrenin son ödeme
gününe taşır: son ekstreden kalan borç, açık dönemin borcu, süren taksitler ve
karttan ödenen düzenli kalemler. Son ödeme gününden sonra iki çizgi aynıdır.

- Kesim günü bilinmeyen kartta erteleme yoktur; sonuç temkinli kalır.
- Günlük değişken harcama hangi karttan yapılacağı bilinmediği için ertelenmez.
- Nakit akışı sayfası ve API değişmez. ([ADR 0074](0074-nakit-akisinda-kart.md) ile onlar da
  son ödeme gününü kullanır.)

### 4. Tek tahmin, bütün seçenekler

Tahmin bir kez çıkarılır; tek çekim, 3, 6, 9, 12 ve seçilen taksit sayısı aynı
çizginin üstünde denenir. Sonuç senaryolarla aynı tanımı kullanır: karşılanıyor,
sınırda, yetmiyor. Alışverişin tamamı limitten düşer; limit yetmiyorsa sonuç
odur. En yüksek tutar, her gün için `bakiye / o güne kadar ödenen taksit`
değerlerinin en küçüğünden bulunur.

Bakiye 12 ay ileri bakar. Sonraki taksitler yalnızca aylık yükte görünür.

### 5. Vade farkı aylık orana çevrilir

Peşin fiyat girilirse `peşin = Σ taksit(k) / (1+i)^(k−1)` denklemindeki aylık
bileşik oran bcmath ile, on binde bir duyarlıkla bulunur. Peşin alışveriş de ilk
taksitle aynı ekstrede ödeneceği için ilk taksit iskonto edilmez.

### 6. Yasal taksit sınırları gömülmez

Ürüne göre değişen sınırlar sık güncelleniyor ve kaynaklar çelişiyor. Yanlış bir
"olur" yerine satıcıya sorulması söylenir.

## Sonuçlar

- 10 taksit planı ve 50.000 işlemde hesap yaklaşık 250 ms sürer; bunun 200 ms'si
  mevcut tahmindir. Sorgu sayısı kart ve plan sayısıyla artmaz. Üst sınır olan 300
  planda yaklaşık 760 ms'dir.
- Kapsam dışı: asgari ödeme, kart faizi ve kredi (ADR gerektiren ayrı konu).
- Tahmin değişirse sonuç da değişir; kesin bir taahhüt değildir.
