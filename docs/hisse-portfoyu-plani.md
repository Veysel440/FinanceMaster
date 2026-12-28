# Hisse portföyü planı

- Durum: Vazgeçildi (2026-12-26); hisse bölümü yalnızca izleme içindir ([ADR 0081](adr/0081-hisse-yalnizca-izleme.md)).
- Tarih: 2026-12-25

> **Bu plan uygulanmıyor; aşağısı geçmiş kayıttır.** Alış, satış, temettü, elle fiyat ve seviye kayıtları
> yapıldıktan sonra kaldırıldı, tabloları silindi. Bugün kullanımda olan: hisse listesi ve arama, listede
> olmayan kodu ekleme, TradingView'a giden "Grafiği aç" bağlantısı ve borsa kavramları sayfası
> (`/stocks/kavramlar`). Uygulama içinde fiyat ya da grafik ancak Borsa İstanbul'un yazılı izniyle eklenir.

## 1. Amaç

Kullanıcı bütün BIST hisselerinde arama yapar, alış ve satışını yazar; maliyetini, bugünkü değerini, kârını
ve temettüsünü görür. Uygulama hisse alıp satmaz, öneri vermez, vergi hesaplamaz.

## 2. Fiyat: ne mümkün, ne değil

| Yol | Sonuç |
|---|---|
| [Borsa İstanbul](https://borsaistanbul.com/telif-hakki-ve-cekince-ihbari) sitesi ve bültenleri | Yazılı izin olmadan dağıtılamaz, saklanamaz |
| [KAP](https://kap.org.tr/tr/icerik/Diger/telif-hakki-ve-cekince-ihbari) şirket listesi | Yazılı izin olmadan kopyalanamaz |
| TradingView ücretsiz bileşeni | Denendi (2026-12-25): BIST sembolünü göstermiyor |
| Yahoo, Twelve Data ücretsiz | Şartları otomatik çekmeyi ya da kullanıcılara göstermeyi yasaklıyor |
| Trunçgil (bugünkü kaynak) | Tek tek hisse yok |
| [OpenFIGI](https://www.openfigi.com/docs/terms-of-service) | Fiyat yok; kod ve ad var, ücretsiz. Ölçüm: 641 hisse ve GYO, 632'si geçerli kod |

Fiyat üç kademelidir. Kademe değişince kayıtlar ve ekranlar değişmez, yalnızca kaynak eklenir.

- **Kademe 0 (ücretsiz, hemen):** kullanıcının yazdığı fiyat. Ekranda hep tarihi görünür; 7 günden eskiyse "eski" yazar.
- **Kademe 1 (yazılı izinle):** gün sonu fiyatı, günde bir.
- **Kademe 2 (yazılı izinle):** 15 dakika gecikmeli fiyat, seansta 15 dakikada bir.

Anlık fiyat kapsam dışıdır. OpenFIGI kimlik numaralarını kamu malı sayar; kod ve ad alanlarını açıkça anmaz, bunun için
yayından önce yazılı teyit istenir.

## 3. Veri modeli

Miktar ve fiyat on binde bir, oran on milyonda bir ölçekli tam sayıdır; para kuruştur. Kayan nokta yok.

- **`stocks`** (ortak): `figi` (benzersiz, boş olabilir), `code`, `live_code` (benzersiz, boş olabilir: yalnızca etkin
  hissede dolu), `name`, `kind`, `synced_at`, `created_at`. Metin sütunları `ascii_bin`. Kod değişse de satır ve işlemler aynı kalır.
- **`stock_trades`**: `user_id`, `stock_id`, `side` (`opening`, `buy`, `sell`, `rights_buy`, `rights_sell`), `traded_on`,
  `quantity`, `price`, `cost_minor`, `fee_minor`, `note`, `transfer_id` (RESTRICT). `price` hak kullanımında kullanım fiyatı, hak
  satışında hakkın satış fiyatıdır. `cost_minor` yalnızca açılışta doludur; orada `price` ve `transfer_id` boştur.
- **`stock_events`**: kullanıcı, hisse ve bölünme günü başına tek satır. `merge_ratio` (birleştirme), `bonus_ratio`
  (bedelsiz), `rights_ratio`, `rights_price`, `rights_until` (bedelli). Adet ve para tutmaz. Aynı güne ikinci olay alan
  hatası verir. Bedelli sütunları aşama 2'de boş olarak açılır.
- **`stock_prices`**: `user_id`, `stock_id`, `day`, `price`; birincil anahtar ilk üçü. Yalnızca yazan görür.
- **`transactions.stock_id`** (boş olabilir): temettü. Var olan tabloda tek değişiklik; eski satırlar değişmez.

Yeni tablo seçildi, `portfolio_trades` genişletilmedi: oradaki sembol zorunlu bir enum ve API sözleşmesidir.

## 4. Hesap kuralları

1. **Maliyet** ağırlıklı ortalamadır. "Komisyon + BSMV" alışta maliyete eklenir, satışta gelirden düşer. Ekran,
   aracı kurumun FIFO hesabıyla fark olabileceğini söyler.
2. **Gün içi sıra** sabittir: olay, açılış, alış, hak kullanımı, hak satışı, satış.
3. **Eldeki hisseyle başlama ("Elimde var"):** adet, toplam maliyet ve o günün fiyatı zorunludur; fiyat `stock_prices`'a
   yazılır, o gün zaten yazılmışsa son yazılan geçerlidir. Hesaptan para düşmez. Süren bölünme ya da bedelli varsa form,
   bölünmeden önceki günün ve adedin yazılmasını söyler. Maliyetini bilmeyen o günkü değeri kullanır, ekran "kâr bu tarihten itibaren" der.
4. **Olayda sıra:** önce birleştirme; bedelsiz ve bedelli, kalan adede birlikte uygulanır. Maliyet değişmez. Adet hep
   orandan hesaplanır, bu yüzden geçmişe eklenen alıştan sonra da doğrudur.
5. **Bedelli:** bölünme gününde hak doğar. Kullanılan hak, kullanım fiyatından alıştır. Satılan hakkın parası maliyetten
   düşer, maliyeti aşan kısmı kârdır. Bekleyen hak = doğan − kullanılan − satılan; değeri hak × (fiyat − kullanım fiyatı),
   eksiyse sıfır. `rights_until` geçince sıfırdır.
6. **Eski fiyatın düzeltilmesi:** "fiyat günü < bölünme günü ≤ değerleme günü" ise olaylar tarih sırasıyla uygulanır:
   (fiyat ÷ birleştirme oranı + bedelli oranı × kullanım fiyatı) ÷ (1 + bedelsiz + bedelli). Bedelsiz sonrası fiyat
   kullanım fiyatının altındaysa bedelli sayılmaz. Ara fiyat on milyonda bire, değer en sonda kuruşa yuvarlanır.
7. **Fiyat kaynağı** yalnızca `stock_prices`, alış ve satıştır. Aynı gün: piyasa, yazılan fiyat, işlem fiyatı.
   Açılış maliyeti, bedelli kullanım fiyatı ve hak satış fiyatı hiçbir zaman piyasa fiyatı sayılmaz.
8. **Sıçrama denetimi:** yazılan fiyat ya da alış ve satış fiyatı, düzeltilmiş son fiyattan %20'den fazla sapıyorsa
   kaydetmeden sorulur: "Bölünme ya da bedelli oldu mu?"
9. **Olay önizlemesi:** olay kaydedilmeden yeni adet, düzeltilmiş fiyat ve yeni değer gösterilir. O gün ya da sonrasında
   yazılmış fiyat varsa "bölünmeden önceki fiyat mı?" diye sorulur. Alan adı: "Bölünme günü (hesaba geçtiği gün değil)".
10. **Yeniden denetim:** işlem ya da olay eklenince, değişince, silinince kullanıcı satırı kilitlenir ve hissenin bütün
    defteri baştan oynatılır. Eldekinden fazla satış ya da doğandan fazla hak çıkarsa değişiklik reddedilir.
    Oranın, adedin ve değerin üst sınırı vardır; aşan olay da reddedilir.
11. **Temettü:** hesaba geçen net tutar, ödeme gününde, seçilen hesaba "Temettü" gelirdir. Elde hisse kalmasa da
    girilebilir; ekstreden gelmiş gelir de bağlanabilir. Son fiyat temettüden eskiyse güncellenmesi istenir.
12. **Toplam getiri** = değer − maliyet + satış kârı + temettü.

Bu kurallar bir başvuru modelinde sınandı: 8. bölümdeki sayısal satırlar tuttu; 17.239 rastgele defterin hepsinde
maliyet = yatırılan net para + kâr eşitliği korundu.

## 5. Arama ve ekranlar

- **`/stocks`**: kod ya da adla arama, JavaScript gerekmez. Sorgu ASCII'ye sadeleşir, kelimeler ayrı aranır, süzme PHP'dedir
  (yaklaşık 650 satır). Sıra: tam kod, kodun başı, adda kelime başı, içinde geçen. Adlar kaynakta kısaltılmış
  olduğundan bilinen adlar için kısa bir takma ad listesi vardır (THY, Şişecam, Ford Otosan).
- **Listede yoksa** (yeni halka arz) kod elle eklenir; ad yazılmaz. Satırı yalnızca tam kodu arayan görür. Kullanıcı
  başına günlük sınır vardır; kaydı olmayan elle satırlar haftalık silinir.
- **Hisse sayfası**: eldeki, maliyet, değer, kâr, temettü, işlemler, olaylar, fiyat alanı ve dış siteye giden "Güncel fiyatı
  aç" bağlantısı. Dış sitenin verisi uygulamaya girmez.
- **Portföy**: Hisseler ayrı bölümdür, toplam birlikte görünür. "Fiyatları güncelle" eldeki bütün hisseleri tek formda açar.
- Gizlilik modunda adet, maliyet, değer ve fiyat gizlenir. Türkçe ve İngilizce, 360 pikselden başlar.

## 6. Döngüler

**Liste döngüsü.** Saatlik, arka planda; liste boşsa ya da son tam tur 7 günden eskiyse çalışır. Bayrak kapalıysa durur.

1. Üç tür sorulur: hisse, GYO, kapalı uçlu fon (yaklaşık 9 sayfa, 2 dakika; dakikada en çok 5 istek).
2. Hepsi bellekte toplanır. Bir türde alınan sayı kaynağın bildirdiğiyle aynı değilse ya da o türün önceki turundan
   beşte birden çoğu (en az altı hisse) eksikse hiçbir şey yazılmaz; gerçek küçülme `--force` ile yazılır.
3. Geçici kodlar (`2584780D`) atılır; bilinen hisse geçici koda dönerse eski kodu kalır, pasif olur.
4. Tek veritabanı işleminde: kodu değişen, kaybolan ve kodu bu turda başka satıra yazılacak **her** satırın `live_code`
   alanı boşaltılır, sonra yeni kodlar yazılır, sonunda bütün tur damgalanır. Eşleme `figi` iledir; elle satır yalnızca
   60 günden yeniyse kodla eşlenir.
5. Hata olursa eski liste kalır, sonraki saat yeniden denenir; 21 gün yenilenmezse işletim uyarısı gider.

**Fiyat döngüsü (izin gelene kadar kurulmaz, ilkeleri sabittir).**

1. Dakikalık görev: açık mı, iş günü mü, son denemeden 15 dakika geçti mi? Değilse çıkar. Kilit alır.
2. Fiyatlar parça parça istenir; gelmeyen parça yalnızca kendi hisselerini eskitir (tazelik satır başınadır).
3. Pozitif olmayan, gelecek tarihli ya da eldekinden eski fiyat atılır.
4. %20'den fazla sapan fiyat bekletilir. Kaynağın **daha yeni saatli** fiyatı bekleyene %20 içinde yakınsa kabul edilir;
   hisseyi elinde tutana "bölünme oldu mu?" diye sorulur. Bölünme kaydı kullanıcı adına yazılmaz.
5. Fiyat kendi gününe yazılır; günün son fiyatı kapanıştır. Yarım gün ayrıca bilinmez.
6. Geçmiş, bölünmeye göre düzeltilmemiş fiyatla tutulur; düzeltmeyi kural 6 yapar.
7. Hatada aralık 15, 30, 60 dakikaya uzar; eldeki fiyat tarihiyle görünür; uzun kesintide uyarı gider.

## 7. Aşamalar

`STOCKS_ENABLED=false` yalnızca menüyü, yazmayı ve döngüleri kapatır; yazılmış kayıt net varlıkta kalır. Her aşama ayrı PR'dır.

1. **Liste ve arama.** `stocks`, liste döngüsü, `/stocks`, takma adlar, elle ekleme.
2. **Portföy.** Açılış, alış, satış, bedelsiz, birleştirme, tek tek ve toplu fiyat ve 10. bölümdeki bütün bağlar.
3. **Bedelli.** Hak, kullanım, hak satışı, son gün. **Bayrak bu aşamadan sonra açılır.**
   **Ara aşama (ADR 0080):** kullanıcının yazdığı seviyeler, risk ve kaldıraç hesabı, kavramlar sayfası.
4. **Temettü.** `transactions.stock_id`, "Temettü" kategorisi, toplam getiri. Ardından kredili işlemin kaydı ayrı aşamadır.
5. **API** (istenirse).
6. **Otomatik fiyat.** Yalnızca yazılı izin ve kaynak belli olunca.

## 8. Kabul ölçütleri (test olarak yazılır)

| Durum | Beklenen |
|---|---|
| 100 lot, fiyat 50, %100 bedelsiz, yeni fiyat yok | 200 lot, değer 5.000 |
| Aynısı, bölünmeden önceki güne bakınca | 100 lot, değer 5.000 |
| 100 lot, %900 bedelsiz, sonra önceki güne unutulan 50 lot | 1.500 lot |
| 100 lot, 2 TL, 5'e 1 birleştirme | 20 lot, değer 200 |
| 100 lot, 2 TL, %80 azaltım + %400 bedelli (1 TL), hak kullanıldı | 100 lot, değer 280 |
| 100 lot, 1,50 TL, %100 bedelsiz + %100 bedelli (1 TL) | değer 150, hak değersiz |
| 100 lot, 19,12 TL, %300 bedelli (1 TL), karar yok | değer 1.912 |
| Aynısı, süre geçti | değer 553 |
| Aynısı, 300 hak kullanıldı | 400 lot, değer 2.212, hesaptan 300 |
| Aynısı, 300 hak 1.359'a satıldı | 100 lot, değer 553, maliyet 1.359 azalır |
| Aynısı, 100 hak 453'e satıldı, 200 bekliyor | değer 1.459 |
| Aynı gün %100 bedelsiz + %100 bedelli, hak kullanıldı | 300 lot (400 değil) |
| 100 lot maliyet 5.000, %100 bedelsiz, aynı gün 100 lot 26'dan satış | kâr +100 |
| Açılış 500 lot, maliyet 21.185, fiyat 60 | değer 30.000 |
| Fiyat 50, kullanıcı 25 yazar ya da 25'ten alır, olay yok | kaydetmeden sorulur |
| 200 lot satıldıktan sonra bedelsiz silinmek istenir | reddedilir, sayfalar açılmaya devam eder |
| 100 lot, brüt 10 TL temettü, hak gününde satılmış, sonra ödenmiş | 850 gelir yazılır |
| İki hisse kod değiştirir | işlemler doğru şirkette kalır |
| Elle eklenen koda bilinen ya da yeni bir şirket geçer (satır 60 günden eski olsa da) | liste güncellenir, durmaz |
| Açılış 300.000 lot, maliyet 1.000.000 | maliyet 1.000.000 (999.990 değil) |
| Son 100 lotu aynı anda iki istek satar | yalnızca biri geçer |

Ayrıca: rastgele defterlerde maliyet eşitliği; MySQL ve MariaDB; 2.000 kayıt ve 100 hisseyle süre ölçümü; önceki
bütün testler geçer.

## 9. Kapsam dışı

- Emir, öneri, sinyal, anlık fiyat, açığa satış, VİOP, varant, yabancı hisse, TEFAS ve borsa yatırım fonu, vergi ve FIFO,
  aracı kurum bazında maliyet, aracı kurumdan yapıştırma (toplu fiyat formu aynı işi görür).
- **Takas süresi:** para hesaba işlem gününde yazılır; bankadaki gün birkaç gün sonra olabilir.
- **Şirket birleşmesi ve bölünmesi:** geçici yol, eskisini maliyetine kapatıp yenisini açılışla girmektir.
- **Küsurat:** bedelsizden doğan kesir dört haneye, en yakına yuvarlanır; son satışta form kalan adedin tamamını
  önerir.

## 10. Dokunulacak yerler

**Aşama 2**

- **Transfer:** `DeleteTransfer`, web ve API `TransferController`, `TransferResource`, `AccountController`, `accounts/index`
- **Değer:** `NetWorth`, `NetWorthTimeline`, `Position`, kaynağı ve görünümü; `EmergencyFund`, isteği (`stock:{id}`,
  20 varlık sınırı) ve görünümü
- **Denetim:** `CheckLedger` (`TABLES`, `NEEDS`, sahiplik, `stock.transfer`), `AuditLog::SUBJECTS`
- **Kullanıcı verisi:** `DataExporter`, `AccountEraser` (transferden önce), `DemoData`
- **Testler:** `AccountEraser`, `DataExport`, `CheckLedger`, `CheckLedgerOldSchema`, `FinancialInvariants`, `AuditLog`,
  `PrivacyLeak` (fiyat ve adet de taranır)
- **Belge:** ADR 0078, tehdit modeli, `docs/openapi.json`, paylaşımlı hosting, `.env.example`, CHANGELOG
- Göç geri alınırken tek uçlu hisse transferleri de silinir. Kilit sırası hesap, kullanıcı, kayıt; toplu fiyat `stock_id`
  sırasıyla yazılır, kilitlenmede 3 kez denenir.

**Aşama 3:** `stock_trades` türleri, `CheckLedger`, `DataExporter`, `DemoData`, ADR 0078 eki.

**Aşama 4:** `Transaction`, `TransactionResource`, `Category`, `CategoryService` (`loanInterest` kalıbı), `DataExporter` sütun
listesi, `ReverseTransaction` (iadeye çevrilen gelirde `stock_id` boşalır), yalnızca TL gelirler. Temettü, otomatik
birikim yüzdesinde ve gelir raporlarında gelir sayılır.

## 11. Senden beklenen

1. Bu planın onayı.
2. Otomatik fiyat istenirse Borsa İstanbul'a (vyk-marketing@borsaistanbul.com) yazmak: ücretsiz, herkese açık bir sitede
   gün sonu ya da 15 dakika gecikmeli fiyat göstermenin koşulu ve ücreti nedir?
