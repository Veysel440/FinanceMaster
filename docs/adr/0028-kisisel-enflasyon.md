# 0028. Kişisel enflasyon, alım gücü ve enflasyonlu plan

- Durum: Kabul edildi
- Tarih: 2026-12-09

**Sonradan değişenler (2026-12-27):** Dizine `expense_class` ve `loan_id` sütunları da girdi ([ADR 0058](0058-gider-siniflari.md)).

## Bağlam

Resmî TÜFE, ortalama bir hanenin sepetini ölçer. Kullanıcının harcaması bu
sepetten farklıdır: kirada oturan, arabası olan ya da dışarıda çok yiyen biri
için fiyat artışı farklı hissedilir. Uygulama kullanıcının harcamalarını zaten
kategori bazında tutuyor; resmî grup enflasyonlarıyla birleştirilirse
"senin enflasyonun" hesaplanabilir. Kullanıcı bunu dört amaçla istedi:

1. Kişisel enflasyon: kendi harcama ağırlıklarıyla yıllık ve aylık enflasyon,
   resmî TÜFE ile karşılaştırma ve hangi grubun ne kadar etkilediği.
2. Alım gücü: gelirin ve harcamanın enflasyondan arındırılmış (reel) seyri.
3. Enflasyonlu plan: hedef tutarının vade tarihindeki karşılığı ve bütçe
   limitlerini enflasyona göre güncelleme önerisi.
4. Aylık bildirim: yeni TÜFE açıklanınca kişisel sonuç.

Uydurma rakam kullanılmaz: resmî veri dışarıdan yüklenir. Veri yoksa ekran
bunu açıkça söyler.

## Veri

### Aylık değişim oranı, endeks seviyesi değil

TÜİK, Ocak 2026 verisiyle TÜFE'yi 2003=100 bazından 2025=100 bazına ve
COICOP-2018 sınıflamasına geçirdi (ana grup sayısı 12'den 13'e). Endeks
seviyeleri değişti, aylık ve yıllık değişim oranları değişmedi. Bu yüzden
`cpi_rates` tablosu endeksi değil **aylık yüzde değişimi** saklar: iki baz
yılı kesintisiz zincirlenir, hiçbir yerde baz dönüşümü yapılmaz.

```
cpi_rates(group, period, monthly_change, source)  unique(group, period)
```

- `group`: uygulamanın sabit grup anahtarı (`general` ve 13 grup, aşağıda).
- `period`: ayın ilk günü.
- `monthly_change`: yüzde, 4 ondalık (`2.1234` = %2,1234).
- `source`: `evds` ya da `csv`.

### Gruplar

COICOP-2018'in 13 ana grubu sabit anahtarlarla tutulur:

| Anahtar | Grup | EVDS kodu (`TP.TUKFIY2025.`) |
|---|---|---|
| `general` | Genel TÜFE | GENEL |
| `food` | Gıda ve alkolsüz içecekler | 01 |
| `alcohol_tobacco` | Alkollü içecekler ve tütün | 02 |
| `clothing` | Giyim ve ayakkabı | 03 |
| `housing` | Konut, su, elektrik, gaz | 04 |
| `furnishing` | Mobilya, ev eşyası, ev bakımı | 05 |
| `health` | Sağlık | 06 |
| `transport` | Ulaştırma | 07 |
| `communication` | Bilgi ve iletişim | 08 |
| `recreation` | Eğlence, spor ve kültür | 09 |
| `education` | Eğitim | 10 |
| `restaurants` | Lokanta ve konaklama | 11 |
| `insurance_finance` | Sigorta ve finansal hizmetler | 12 |
| `personal_care` | Kişisel bakım ve çeşitli | 13 |

Bir ayın grup oranı yoksa (örneğin CSV'de eksik bırakılmışsa) o ay için genel
TÜFE kullanılır. Böylece eksik veri sonucu bozmaz, yalnızca o grubu
ortalamaya çeker.

### Kaynaklar

1. **TCMB EVDS** (`finance:fetch-cpi`): `EVDS_API_KEY` tanımlıysa her gün
   11:00'de (İstanbul) son 36 ayı çeker. Endeks düzeyleri çekilir, aylık
   değişim yalnızca aynı kodun art arda iki ayından hesaplanır; böylece baz
   değişiminde iki farklı bazın düzeyi hiçbir zaman bölünmez. Seri kodları
   `config/inflation.php`'dedir: EVDS'nin "Tüketici Fiyat Endeksi (2025=100)"
   veri grubu (`bie_tukfiy2025`), genel ve 13 ana grup. TÜİK bu serileri
   2005-01'e kadar geriye zincirlediği için tek kod yeterlidir; 2003 bazının
   grup kodları (`TP.FG.J0`…) EVDS'de artık veri döndürmez (2026-12'de
   doğrulandı). Her kod geçerli olduğu dönemle yazılır; gelecekteki bir baz
   değişiminde ikinci bir kod eklenir. EVDS anahtarı ücretsizdir. Anahtar
   tanımlı değilse komut hiçbir şey yapmadan çıkar.
2. **CSV** (`finance:import-cpi {dosya}`): TÜİK ya da EVDS'den indirilen
   veriden hazırlanan `period,group,monthly_change` dosyası. Tek bir satır
   bile geçersizse ya da aynı grup ve ay iki kez geçiyorsa hiçbir satır
   yazılmaz.

Yazma yalnızca yeni ya da değeri değişen satırlara dokunur; hiçbir satır
silinmez. Hiçbir şey değişmediyse önbellek sürümü artmaz: EVDS her gün aynı
ayları getirdiğinden hesap önbelleği boşa düşmez. Sürüm atomik artırılır;
eşzamanlı iki yazma aynı sürümü alıp yeni oranları gizleyemez.

EVDS bir grup için (ya da hiç) oran döndürmezse gelen oranlar yazılır ama
komut hata ile biter ve zamanlayıcının işletim uyarısı gider. Seri kodunun
değişmesi böylece sessizce eskiyen veriye dönüşmez.

Yükleme yalnızca komut satırındandır. Kullanıcıya açık bir yükleme ucu yok:
resmî veri herkes için ortaktır ve saldırı yüzeyi açılmaz.

Doğrulama (iki kaynak için de): dönem `YYYY-MM`, 2000-01 ile içinde
bulunulan ay arasında; grup bilinen anahtar; oran sayısal, -50 ile 100
arasında. EVDS yanıtı bu kurallara uymayan satırı atlar ve sayısını bildirir.
Anahtar günlüğe yazılmaz; istek yalnızca yapılandırılmış `https` adresine
gider, 15 saniye zaman aşımı ve 2 yeniden deneme vardır.

## Kişisel enflasyon modeli

Sabit ağırlıklı Laspeyres sepeti, TÜİK'in kendi yöntemiyle aynı mantık:

1. **Dönem**: genel TÜFE'si olan son ay `P`. Pencere `P`'de biten en fazla 12
   ay (veri daha azsa olanı, "son n ay" diye gösterilir).
2. **Ağırlıklar**: pencere içindeki giderler (kullanıcının ana para
   biriminde) kategoriye göre toplanır; her kategori bir gruba bağlıdır.
   `w_g = grup harcaması / toplam`. En az 3 ayda gider yoksa sonuç
   "yetersiz veri" olur.
3. **Grup seviyeleri**: `L_g(0) = 1`, `L_g(t) = L_g(t-1) × (1 + r_g(t)/100)`.
4. **Kişisel seviye**: `L_p(t) = Σ w_g × L_g(t)`.
   - Aylık kişisel enflasyon: `L_p(t) / L_p(t-1) − 1`
   - Dönem enflasyonu: `L_p(n) − 1`
   - Grup katkısı (puan): `w_g × (L_g(n) − 1)`; katkıların toplamı dönem
     enflasyonuna tam eşittir.
5. **Resmî karşılaştırma**: aynı pencerede `L_general(n) − 1`.

Kategori → grup eşleştirmesi kullanıcıya özeldir
(`category_cpi_groups(user_id, category_id, cpi_group)`), çünkü varsayılan
kategoriler tüm kullanıcılar arasında ortaktır. Eşleştirme yoksa kategori adı
sözlükle tahmin edilir (market → gıda, kira → konut, kafe → lokanta…);
tahmin edilemeyen kategori genel TÜFE'ye bağlanır. Kullanıcı her kategoriyi
sayfadan değiştirebilir.

## Alım gücü

- Aylık reel tutar = nominal tutar / `L_p(t)`; gelir ve gider için 12 aylık
  nominal ve reel seri.
- Gelir değişimi: pencerenin ilk 3 ayı ile son 3 ayının ortalaması. Nominal
  değişim ve aynı aradaki kişisel enflasyonla arındırılmış reel değişim.
- "Paranın değeri": dönem başındaki 1.000 birimin bugünkü alım gücü
  `1.000 / L_p(n)`.

## Enflasyonlu plan

- **Hedef**: vadesi gelmemiş her hedef için beklenen yıllık enflasyon
  `π` = kişisel dönem enflasyonunun yıllığa çevrilmiş hâli (yoksa resmî).
  `enflasyonlu hedef = hedef × (1 + π)^(kalan ay / 12)`; kalan tutarı vadeye
  yetiştirmek için gereken aylık birikim yeniden hesaplanır.
- **Bütçe**: bu ayın her bütçesi için önümüzdeki ay önerisi
  `limit × (1 + grubun son 3 ay ortalama aylık oranı)`, 10 birime yukarı
  yuvarlanır. Önümüzdeki ay için o kategoride bütçe zaten varsa öneri
  çıkmaz. "Uygula" mevcut bütçe oluşturma ucunu kullanır.

Tahminler geçmişe dayanır; ekran bunu "geçmiş 12 aya göre" diye belirtir.

## Aylık bildirim

`finance:notify-inflation` her gün 11:30'da çalışır. Genel TÜFE'nin son ayı
`P` en fazla 2 ay eskiyse, ayarı açık (`users.inflation_notifications`),
demo olmayan, silinme sırasında olmayan ve yeterli verisi olan kullanıcılara
bir kez bildirim gider:

> Kasım enflasyonu: senin sepetinle yıllık %X, resmî %Y. En çok etkileyen: Gıda.

Tekillik `inflation_notices(user_id, period)` benzersiz diziniyle sağlanır;
komut iki kez çalışsa da ikinci bildirim gitmez. Kayıtlar 400 gün saklanır.

## Sonuçlar

- Resmî veri yüklenmeden sayfa yalnızca "veri yok" durumunu gösterir.
- Hesaplama kullanıcı başına sabit sayıda sorguyla yapılır. Hesap penceresi
  (12 ay ve grup zincirleri) TÜFE sürümüyle önbellektedir; toplu bildirimde
  süreç içinde de tekrar okunmaz.
- İşlemler kapsayan dizinden okunur: `(user_id, currency, date, type,
  category_id, amount_minor)`. Sorgu güne göre gruplar (dizin sırası, geçici
  tablo yok), aylara PHP'de katlanır. 110 bin işlemli ölçümde 50 bin işlemli
  kullanıcı ~350 ms'den ~60 ms'ye, 301 kullanıcılık bildirim ~1.020 ms'den
  ~750 ms'ye indi; sonuç birebir aynı.
- Hesap silmede ve veri dışa aktarmada yeni kullanıcı tabloları dahildir.
- Bilinçli sınır: farklı para birimindeki giderler (USD/EUR hesapları)
  ağırlığa girmez; TÜFE Türk lirası fiyatlarını ölçer.
