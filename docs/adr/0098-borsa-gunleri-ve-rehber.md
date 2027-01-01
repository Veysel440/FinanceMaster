# 0098. Borsa günleri, halka arz ve vergi rehberi

- Durum: Kabul edildi
- Tarih: 2027-01-01

## Bağlam

Halka arzda talep toplamanın son günü, temettü ve bilanço günü kaçırılabiliyor. Bu günleri kendiliğinden vermek veri kaynağı ve
izin ister; bölüm fiyat ve lisanslı veri kullanmaz ([ADR 0097](0097-borsa-takip-ve-hesaplayicilar.md)).

## Karar

1. **Borsa günleri** (`stock_days`, `/stocks/gunler`): tür, şirket adı ya da kod, gün. Kullanıcı yazar, kişi başına en çok 100
   kayıt. Ad serbest metindir: halka arz olan şirketin kodu henüz listede olmayabilir. Lot, fiyat ve tutar alanı yoktur.
2. Günler `Deadlines` üzerinden takvime ve hatırlatmaya gider ([ADR 0087](0087-kira-ve-garanti-hatirlatmasi.md) kalıbı); kullanıcının
   Ayarlar'da seçtiği kadar gün önce hatırlatılır. Takvim türleri `stock_ipo`, `stock_dividend`, `stock_report`; `amount` null'dır.
3. `STOCKS_ENABLED` kapalıyken günler takvimde ve hatırlatmada görünmez, silinmez.
4. **Rehber** (`/stocks/rehber`) sabit metindir; öneri, puan ve yaklaşan arz listesi yoktur.

## Rehberin dayanakları (1 Ocak 2027'de okundu)

| Kural | Kaynak |
|---|---|
| İzahname onayı kefillik ya da tavsiye değildir; değişiklikte iki iş günü içinde talep geri alınır | [6362 sayılı Kanun](https://www.mevzuat.gov.tr/mevzuat?MevzuatNo=6362&MevzuatTur=1&MevzuatTertip=5) m. 6, 8 |
| Fiyat istikrarı en çok 30 gün, garanti yok, halka arz fiyatının üstünde alım yok | [Pay Tebliği VII-128.1](https://www.mevzuat.gov.tr/mevzuat?MevzuatNo=18510&MevzuatTur=9&MevzuatTertip=5) m. 11 |
| Borsa İstanbul hissesinde kesinti %0, beyanname yok; temettüde %15 kesinti, yarısı istisna, kesinti mahsup edilir | [GİB rehberi, 2026](https://cdn.gib.gov.tr/api/gibportal-file/file/getFile?objectKey=DUYURU%2FUNIVERSAL%2F2026%2F2026_Gecici67.pdf) bölüm 12 |
| Beyan sınırı tarifenin ikinci dilimidir | [193 sayılı Kanun](https://www.mevzuat.gov.tr/MevzuatMetin/1.4.193.pdf) m. 86/1-c |

- Sınırın tutarı `RentTax` tarifesinden okunur; yeni yılın tarifesi orada eklenince rehber de güncellenir.
- Bireysel yatırımcıya eşit dağıtım kuralı (SPK ilke kararı i-SPK.128.23) resmî metinden okunamadığı için yazılmadı; rehber
  izahnameye yönlendirir.

## Sonuçlar

- Veri dışa aktarma biçimi 17 oldu: `stock_days`.
- Kayıt düzeltilmez; silinip yeniden eklenir.
- Günler telefonda takvimde görünür ve hisseler sayfasını açar. Ekleme ekranı ve API sonraki aşamadadır.
- Vergi oranları elle güncellenir. `down()` borsa günlerini siler.

## Kodda

`StockDay`, `StockDayController`, `SaveStockDayForm`, `Deadlines`; `tests/Feature/Web/StockDaysPageTest.php`,
`tests/Feature/Console/PaymentRemindersTest.php`
