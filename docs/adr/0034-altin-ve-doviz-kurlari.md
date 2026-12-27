# 0034. Altın ve döviz kurları

- Durum: Kabul edildi
- Tarih: 2026-12-16

**Sonradan değişenler (2026-12-27):** Günlük fiyat geçmişi artık `market_rate_days` tablosunda tutulur ([ADR 0036](0036-net-varlik.md)).

## Bağlam

Kullanıcı altın ve dövizin son durumunu uygulamada görmek istiyor.
Kaynak ücretsiz olmalı. Amaç bilgilendirmedir: alım satım yapılmaz, saniyelik
fiyat gerekmez.

## Karar

### 1. Kaynak

| | Ana kaynak | Yedek |
|---|---|---|
| Servis | Trunçgil Finans | TCMB `today.xml` |
| İçerik | 6 altın türü, gümüş, 9 döviz | Başlıca dövizler |
| Ölçülen tazelik | Dakikada bir | İş günü 15:30 |
| Anahtar | Gerekmez | Gerekmez |
| Kaynak adı | Belgelerinde şart yok; gösterilmez | Gösterilir |

Gramhane de denendi: kaynak adını göstermek kullanım şartıdır ve fiyatı
ölçümde 15 dakikada bir değişti (2026-12-16). Bu yüzden seçilmedi.

Trunçgil ayda 100 bin ücretsiz istek verir; dakikada bir istek yaklaşık
45 bindir. Yazılı bir ticari kullanım metni bulunamadı: ücretli üyelik
satılmadan önce iki kaynaktan da yazılı izin alınmalıdır.

**Kalem seçimi.** Kaynak 86 kalem verir; hepsi ne gereklidir ne doğrudur
(manat 1000 kat büyük, yen 100 kat küçük geliyordu). İki ölçüt uygulandı:

1. İlgi: Doviz.com, Bigpara, Canlı Döviz, Uzmanpara, altin.in'in öne çıkardığı
   kalemler ve Türkçe Vikipedi'de Aralık 2025–Kasım 2026 okunma sayıları (dolar
   46.592, euro 31.285, sterlin 16.021, frank 13.692, ruble 8.781, dinar 8.393,
   riyal 8.220, Avustralya 4.168, Kanada doları 2.970). Okunma, fiyat aramasının
   dolaylı ölçüsüdür; Google'ın arama hacmi açık veri değildir. Kanada doları
   okunmada düşük, ama beş sitenin dördünün kısa listesindedir. Dirhem ve
   kronlar ikisinde de geride kaldığı için çıkarıldı.
2. 2026-12-16'da en az üç başka kaynakla %3'ten az fark. Dövizde TCMB, ECB,
   ExchangeRate-API ve Doviz.com; altında Doviz.com, Bigpara, Canlı Döviz,
   Gramhane ve Mehis.

Doviz.com'un fiyatları ana kaynakla neredeyse birebirdir, aynı yerden besleniyor
olabilir; tek başına teyit sayılmadı. Gümüş borsa fiyatıdır, kuyumcudaki
gümüş yaklaşık %7–10 pahalıdır. Yen üç sitede de öne çıkar ama kaynaktaki değeri
yanlış olduğu için yoktur. Ons altın kaynakta boş gelir. Liste
`MarketSymbol`'dadır.

### 2. Yalnızca sunucu çeker

`finance:fetch-rates` dakikada bir çalışır. Kaynak her dakikanın 1–2.
saniyesinde yenilendiği için (ölçüm, 2026-12-16) görev 5 saniye bekler; yoksa
hep bir dakika önceki fiyatı alırdı. Sayfalar `market_rates` tablosundan okur;
kullanıcı sayısı kaynağa giden istek sayısını değiştirmez.

Zamanlayıcı durur ya da seyrek çalışırsa (ör. beş dakikalık cron) açık sayfanın
yenileme isteği fiyatı kendisi aldırır: son alım 50 saniyeden eskiyse ve son 55
saniyede denenmemişse. Kilit önbellektedir; görevle birlikte en kötü durumda
dakikada iki, ayda yaklaşık 90 bin istek eder.
Sayfa açılışı kaynağı hiç beklemez. Tablo sembol
başına tek satırdır, büyümez, kişisel veri içermez. Geçmiş tutulmaz.

Fiyat TL'nin on binde biri, değişim yüzdenin yüzde biri olarak tam sayıdır.

### 3. Hatalı fiyat eskisinin üstüne yazılmaz

- Pozitif olmayan, satışı alıştan düşük, makası %15'ten geniş ya da gelecek
  tarihli fiyat reddedilir.
- Son alınan fiyattan %20'den fazla sapan değer bir gün boyunca reddedilir;
  sonra kabul edilir ki gerçek bir değişim sonsuza dek takılmasın. İki kattan
  büyük fark birim hatasıdır, hiç kabul edilmez.
- Kaynak yenilenirken 60 dakikadır gelmeyen kalem listeden düşer.
- Eldekinden eski tarihli fiyat yok sayılır: kesintide dünkü TCMB bülteni daha
  yeni fiyatın yerine geçmez.

Sınır: ilk kurulumda karşılaştırılacak fiyat yoktur, yalnızca birinci ve son
kural işler.

### 4. Kesinti

Kısa kesinti hata sayılmaz. 15 dakikadan eski fiyatın yanında uyarı görünür;
30 dakikada TCMB denenir; 60 dakikada görev hata ile biter ve işletim uyarısı
gider.

### 5. Açık sayfa kendini yeniler

`GET /rates/parca/{tür}/{dil}` sunucuda çizilmiş küçük bir HTML parçası döner;
görünür sekme dakikada bir, dakikanın 10.–18. saniyesinde ister; gecikmiş
fiyatla açılan sayfa hemen ister. Yol `web` grubunun dışındadır: oturum açmaz,
çerez yazmaz. Oturumlu olsaydı açık bırakılan sekme oturumu sonsuza dek
uzatırdı. Tür ve dil kapalı listedendir, istek IP başına sınırlıdır.

### 6. Güvenlik

- Yalnızca https, yönlendirme izlenmez, yanıt 256 KB ile sınırlıdır.
- Hata iletisine yalnızca alan adı ve hata türü yazılır.
- TCMB belgesi XML çözümleyiciye verilmez; varlık genişletme yüzeyi yoktur.
- Kaynaktan gelen metin saklanmaz ve gösterilmez; yalnızca sayı ve tarih okunur.

## Değerlendirilen seçenekler

- **Tarayıcıdan doğrudan istek:** CSP'yi gevşetir ve ziyaretçinin IP'sini
  kaynağa verir.
- **Ücretli servis:** ayda yaklaşık 1.000–9.000 TL; bu amaç için gerekmiyor.
  Yeni kaynak, `Quote` listesi döndüren bir istemciyle eklenir.

## Sonuçlar

Kurlar sayfası, genel bakış ve giriş sayfası aynı bileşeni kullanır.
`MARKET_RATES_ENABLED=false` hepsini gizler ve isteği durdurur.
