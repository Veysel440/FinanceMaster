# 0076. Döviz bozdurma: iki tutarlı transfer

- Durum: Kabul edildi
- Tarih: 2026-12-24

## Bağlam

Farklı para birimindeki iki hesap arasında transfer reddediliyordu ([ADR 0003](0003-transfer-ayri-varlik-ve-kilit-sirasi.md)).
Dolarını liraya çeviren ya da dolar kartını lira hesabından ödeyen kullanıcı bunu bir gider ve bir gelir
olarak yazıyordu; ikisi de raporları şişiriyordu.

## Karar

1. Bozdurma tek bir transferdir. Çıkan tutar `amount_minor` / `currency`, giren tutar `to_amount_minor` /
   `to_currency` içindedir. Aynı birimdeki transferde giren alanlar çıkanla aynıdır; eski kayıtlar böyle
   doldurulur, çıkan tutarları değişmez.
2. **Kur saklanmaz.** Bankanın uyguladığı kur iki tutarın oranıdır; üçüncü bir değer onlarla çelişebilirdi.
   Uygulama kur önermez ve tutarı kendisi hesaplamaz, kullanıcı bankanın yazdığı iki tutarı girer.
3. Giren tarafı okuyan her sorgu `to_amount_minor` okur. Üretilmiş (generated) sütun denendi ve bırakıldı:
   MariaDB'nin döküm aracı MySQL'de onu da yazıyor, yedek geri yüklenemiyordu.
4. Kurallar veritabanındadır: aynı birimde iki tutar eşittir; farklı birimde giren tutar artıdır ve iki
   hesap da doludur; giren birim her zaman alan hesabınkidir.
5. Gelir ve gider değildir. Net varlıkta, piyasa kuru ile bankanın kuru arasındaki fark "Kur farkı"
   nedenine yazılır.
6. API'de `to_amount`, para birimleri farklıysa zorunludur; yoksa eskisi gibi `to_account_id` hatası döner.
   Yanıtta `to_amount` ve `to_currency` her zaman doludur.

## Sonuçlar

- Bankanın ayrıca kestiği masraf ve vergi transfere girmez; gider olarak yazılır.
- Bozdurmadan doğan kâr ya da zarar ayrıca hesaplanmaz. Portföydeki döviz ayrı bir modüldür ([ADR 0040](0040-altin-doviz-portfoyu.md)).
- Otomatik birikim ve borç ödemeleri aynı para biriminde kalır.
- Göç `transfers` tablosunu bir kez yeniden yazar; büyük tabloda bu sürede transfer yazılamaz.
- Bozdurma kaydı varken göç geri alınamaz: giren tutar başka yerde yazmaz.

## Kodda

`CreateTransfer`, `Transfer::isExchange`, `finance:ledger:check` (`transfer.exchange`);
`tests/Feature/TransferExchangeTest.php`, `tests/Feature/TransferConstraintsTest.php`
