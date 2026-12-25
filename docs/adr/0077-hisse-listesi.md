# 0077. BIST hisse listesi ve arama

- Durum: Kabul edildi
- Tarih: 2026-12-25

## Bağlam

Kullanıcı Borsa İstanbul'daki bütün hisselerde arama yapmak ve ileride hisse portföyünü tutmak istiyor
([plan](../hisse-portfoyu-plani.md)). Liste ücretsiz olmalı ve yeni halka arzları kendiliğinden almalı.

## Karar

1. **Fiyat gösterilmez ve saklanmaz.** Borsa İstanbul verisinin dağıtımı yazılı izin ister; ücretsiz ve izinli
   kaynak bulunamadı. Her satırda TradingView'in sayfasına giden bir bağlantı vardır; o sayfanın verisi uygulamaya girmez.
2. **Liste OpenFIGI'den alınır:** ücretsiz, anahtarsız. KAP'ın listesi yazılı izin olmadan kopyalanamaz. Üç tür sorulur
   (hisse, GYO, kapalı uçlu fon); 2026-12-25'te 639 geçerli kod vardı.
3. **Hisseyi kodu değil `figi` numarası tanımlar.** Kod değişse de satır aynı kalır. `live_code` yalnızca etkin hissede
   doludur ve benzersizdir; borsadan çıkan hissenin satırı silinmez.
4. **Ya hep ya hiç.** Bir sayfa eksikse ya da bir türde etkin hisselerin beşte birinden çoğu (en az altı hisse)
   kaybolduysa hiçbir şey yazılmaz. Gerçek bir küçülme `finance:sync-stocks --force` ile yazılır.
5. **Önce yerinden olacak kodlar boşaltılır, sonra yenileri yazılır;** hepsi tek veritabanı işlemindedir. İki hissenin kod
   değiştirmesi ya da elle eklenen kodun başka şirkete geçmesi benzersiz dizine takılıp listeyi durdurmaz.
6. **Saatte bir bakılır, haftada bir alınır.** Başarısız alım bir hafta beklemez. Kaynağın sınırı dakikada 5 istektir;
   istekler 13 saniye arayla gider. 21 gün yenilenemeyen liste görevi hata ile bitirir, işletim uyarısı gider.
7. **Listede olmayan kod elle eklenebilir;** ad alınmaz, kimin eklediği yazılmaz. Satırı yalnızca kodu tam yazan görür.
   Kullanıcı başına günde 10 kodla sınırlıdır, kullanılmayan kod bir hafta sonra silinir. Liste kodu 60 gün içinde
   bulursa aynı satırı doldurur.
8. **Arama PHP'dedir.** Kod ve kelimeler Türkçe harfsiz karşılaştırılır. Kaynaktaki adlar 28 karakterde kesildiği için
   bilinen adıyla bulunamayan hisselerin ek kelimeleri `StockSearch` içindedir (Şişecam, Otosan, eski kod KOZAL).
9. `STOCKS_ENABLED` varsayılan olarak kapalıdır: menü ve sayfa görünmez, liste alınmaz.

## Sonuçlar

- OpenFIGI kimlik numaralarını kamu malı sayar, kod ve ad alanlarını açıkça anmaz. Yayından önce yazılı teyit istenmelidir.
- Yeni halka arz listede en geç bir hafta gecikir; OpenFIGI'nin ne zaman eklediği ölçülmedi.
- Hisse alış ve satışı bu kararın dışındadır: [ADR 0078](0078-hisse-portfoyu.md). Kaydı olan elle eklenmiş kod silinmez.

## Kodda

`StockList`, `OpenFigiClient`, `StockSearch`, `SyncStocks`, `StockController`, `PruneData`;
`tests/Feature/Console/SyncStocksTest.php`, `tests/Feature/Web/StockPageTest.php`
