# 0041. Devreden bütçeler

- Durum: Kabul edildi
- Tarih: 2026-12-17

**Sonradan değişenler (2026-12-27):** Devir API ile de değiştirilir: `PUT` ve `DELETE /api/v1/budgets/{budget}/rollover` ([ADR 0051](0051-modullerin-apisi.md)).

## Bağlam

Her dönem bütçe sıfırdan başlıyordu: artan tutar kayboluyor, aşımın sonraki
döneme etkisi olmuyordu. Giyim, araba bakımı ve sağlık gibi her ay aynı olmayan
giderlerde aylık sınır bu yüzden anlamını yitiriyordu.

Benzer uygulamalar ayrışır: Monarch ve Quicken kategori başına devir sunar ve
aşımı da düşebilir; Quicken eksi bakiyeyi yok sayma seçeneği verir. YNAB artanı
kategoride bırakır, nakit aşımını ise genel bütçeden düşer.

## Karar

### 1. Yalnızca kural saklanır

`budget_rollovers` kullanıcı ve kategori başına tek satırdır: yön (yalnızca
artan ya da artan ve aşım), isteğe bağlı üst sınır, başlangıç ayı ve para birimi.
Devreden tutar saklanmaz; bütçelerden ve harcamalardan hesaplanır. Geçmiş bir
gider düzeltilince sonraki dönemlerin devri de düzelir.

Varsayılan kapalıdır. Kuralı olmayan bütçede hiçbir sonuç değişmez.

### 2. Hesap dönem dönem yürür

`RolloverRule` başlangıç ayından itibaren her dönem için
`kalan = sınır + gelen − harcanan` bulur ve kalanı kurala göre sonrakine geçirir.

- Başlangıç ayının kalanı geçer, o aya bir şey gelmez.
- Üst sınır artanı keser, aşımı kesmez.
- Bütçe konmayan ya da başka para birimindeki dönem zinciri keser; sonraki dönem
  sıfırdan başlar. Unutulan bir ay büyük bir eksi oluşturmaz.
- Üst sınır yoksa ve aşım da geçiyorsa hiçbir kuruş kaybolmaz: son kalan,
  bütün sınırların toplamı eksi bütün harcamalardır (test rastgele dizilerde
  doğrular).

Dönemler `BudgetPeriods`'tan gelir; maaş gününe göre bütçeyle (ADR 0039) ek bir
kural gerekmez.

### 3. Sınır her yerde devir dahildir

Bütçeler sayfası, Genel Bakış, API'deki `status` ve %80/%100 uyarıları aynı
hesabı (`Rollovers`) kullanır. Büyük bir aşım sınırı bütünüyle tüketebilir;
bütçe o zaman harcama olmadan da aşılmış görünür ve oran %100 sayılır.

Kullanıcının yazdığı tutar (`amount`) değişmez. Önceki ayın bütçelerini kopyalama
ve enflasyon önerisi o tutarla çalışır.

Devir bir harcama sınırıdır, para değildir: bakiyeye ve net varlığa girmez.

### 4. Uyarılar geçmiş gideri de görür

Kapanmış bir döneme gider yazılınca, devreden kategoride içinde bulunulan
dönemin bütçesi de denetlenir; çünkü onun sınırı da daralmıştır. Kural ya da
kapanmış bir dönemin bütçesi değişince açık dönemlerin eşik kayıtları silinir ki
yeni sınıra göre yeniden haber verilebilsin.

### 5. Gelecek dönem geçicidir

Önceki dönem sürerken sonraki dönemin devri o günkü kalandır; ekranda "şimdilik"
yazar ve API'de `provisional` true olur.

## Sonuçlar

- Devir kullanmayan kullanıcıya yalnızca kural sorgusu eklenir. 50.000 işlemli
  hesapta 10 kategorinin 36 aylık devri yaklaşık 0,1 saniye sürer.
- Kural değişince geçmiş dönemler de yeniden hesaplanır.
- Kural bütçe düzenleme ekranından yazılır. API devri gösterir, değiştirmez.

## Değerlendirilen seçenekler

- **Dönem kapanınca devri satır olarak yazmak:** Okuması hızlıdır, ama geçmişe
  yazılan ya da düzeltilen gider satırı yanlış bırakır; zamanlanmış görev ister.
- **Bütçe satırına devir alanı koymak:** Kural her ay yeniden yazılmak zorunda
  kalır ve aylar arasında çelişebilir.
- **Aşımı her zaman düşmek:** Bütçeyi sıkı tutar, ama bir kerelik büyük gider
  aylarca eksi gösterir. Seçim kullanıcıya bırakıldı.
