# 0035. Finansal senaryolar

- Durum: Kabul edildi
- Tarih: 2026-12-16

**Sonradan değişenler (2026-12-27):**

- Değişiklik türlerine aylık birikim (`monthly_save`) eklendi ([ADR 0064](0064-senaryo-sablonlari.md)).
- Taksit ve kredi hesabı yapıldı ([ADR 0042](0042-taksit-denemesi.md), [ADR 0043](0043-borc-ve-krediler.md)).

## Bağlam

Kullanıcı "araba alırsam", "işten ayrılırsam", "maaşım artarsa" gibi soruların
cevabını görmek istiyor. Nakit akışı tahmini zaten var (30–90 gün), ama yalnızca
bugünkü planı gösterir.

Benzer uygulamalar (PocketSmith, Quicken Simplifi) ikinci bir bütçe çizgisi
çizer. Kullanıcı tarihi ve tutarı deneyerek bulmak zorundadır.

## Karar

### 1. Senaryo, plana eklenen değişiklik listesidir

`scenarios` ve `scenario_changes` tabloları yalnızca değişiklikleri tutar.
Sonuç saklanmaz; her açılışta güncel bakiyeden ve düzenli işlemlerden
hesaplanır. Gerçek kayıtlara hiçbir şey yazılmaz.

| Tür | Örnek |
|---|---|
| Tek seferlik gider / gelir | Peşinat, kıdem tazminatı |
| Yeni aylık gider / gelir | Kredi taksidi, kira geliri |
| Düzenli işlemin tutarı değişir | Maaş 70.000 oldu |
| Düzenli işlem yüzdeyle değişir | Kiraya %25 zam |
| Düzenli işlem durur | Altı ay maaş yok |
| Günlük harcama değişir | Harcamalar %10 azalır |

Senaryolar adres satırında taşınmaz: tutarlar tarayıcı geçmişine ve sunucu
kaydına düşerdi.

### 2. Hesap

`ScenarioSimulator`, nakit akışı tahminini bir kez alır ve farkı üstüne koyar:

    senaryo(g) = tahmin(g) + Σ nakit farkı(≤ g) − Σ günlük harcama farkı(≤ g)

- Nakit farkları günlerine yazılır, tek geçişte toplanır. Günlük harcama oranı
  yalnızca bir değişikliğin başladığı ya da bittiği gün yeniden hesaplanır.
- Aynı kurala birden çok değişiklik, başlangıç sırasıyla üst üste biner. Her
  birinin etkisi bir öncekinin sonucuna göre ölçülür; etkilerin toplamı tam
  olarak plan ile senaryo arasındaki farktır.
- Bütün tutarlar tam sayı kuruştur.

Giderler için iki soruya doğrudan cevap verilir:

- **En çok ne kadar?** Giderin kendisi çıkarılmış çizgi `L`, `g` gününe kadarki
  ödeme sayısı `n(g)` ise sınır `min ⌊L(g) / n(g)⌋`.
- **En erken ne zaman?** Tutar, bir gün ödenebilmek için o gün ve sonrasındaki
  bütün `L` değerlerine sığmalıdır. Koşul gün ilerledikçe yalnızca gevşer;
  sondan başa tek geçiş yeter.

Sonuç üç durumdan biridir: *karşılanıyor* (yüksek harcamayla bile eksiye
düşmez), *sınırda* (yalnızca yüksek harcamayla düşer), *yetmiyor* (beklenen
harcamayla düşer).

### 3. Sınırlar

- Kullanıcı başına 20 senaryo, senaryo başına 30 değişiklik. Sayım satır
  kilidiyle yapılır; eşzamanlı istekler sınırı aşamaz.
- Dönem 6, 12 ya da 24 ay. Sayfa istekleri dakikada 60, yazma istekleri 30.
- Başkasının senaryosu, değişikliği ve düzenli işlemi "yok" görünür.
- Düzenli işlem silinirse değişiklik kalır, etkisiz olduğu yazılır.
- Senaryolar denetim kaydına yazılmaz: gerçek bir para kaydı değildir.
  Veri dışa aktarmada yer alır, hesap silinince silinir.

## Sonuçlar

- Enflasyon, faiz ve kur değişimi hesaba katılmaz; sayfa bunu söyler. Beklenen
  zam ya da fiyat artışı değişiklik olarak eklenir.
- Kredi ve taksit hesabı (faiz, toplam maliyet) bu modülde yoktur; taksit yükü
  simülasyonunda ele alınacak.
- Her biri 30 değişiklikli 20 senaryoda liste, geliştirme makinesinde 2.777 ms'den
  432 ms'ye indi. 300 haftalık kuralın tekrar tarihleri 3.644 ms yerine 335 ms'de
  çıkar; takvim ve nakit akışı da bundan yararlanır.
- 300 haftalık kuralla 24 aylık senaryo yaklaşık 100 MB ek bellek kullanır. Bu,
  kural sınırının tamamını haftalık kuralla dolduran bir hesabın durumudur.
