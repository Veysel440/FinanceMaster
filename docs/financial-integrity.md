# Finansal tutarlılık

Tarih: 2026-12-22.

## Korunan kurallar

`tests/Feature/FinancialInvariantsTest.php` rastgele ama tekrarlanabilir işlem
dizileriyle aşağıdakileri her adımda denetler.

| Kural | Uygulama |
|-------|----------|
| Bakiye = açılış + gelir − gider + gelen − giden transfer | Saklanmaz, `AccountService` hesaplar |
| Transfer net varlığı değiştirmez | İki uç aynı kayıttadır |
| Bölünmüş işlemin parçaları toplamı aşmaz | Yazarken denetlenir |
| Kredi ödemesinde yalnızca faiz giderdir | Anapara transfer, faiz işlemdir |
| Borç = verilen − geri ödenen | Ödemelerden hesaplanır |
| Portföyde eldekinden çok satılamaz | Defter yeniden oynatılır |
| Geri alma ve silme önceki duruma tam döner | Aynı veritabanı işlemi |
| Ana para birimini değiştirmek kayıtları değiştirmez | Birim kayıtta saklanır |
| Aynı istek iki kez gelirse bir kez yazılır | `Idempotency-Key`, web'de `SubmitOnce` |
| Para birimleri çevrilmeden toplanmaz | Toplamlar birim başınadır; çevirme yalnızca net varlıkta ve kurla |

## Düzeltilen tutarsızlıklar

| Konu | Etki | Mevcut veriye etkisi |
|------|------|----------------------|
| Otomatik birikim niyeti | Hedefte olmayan para görünüyordu | Göç planı işaretler, geçmiş katkılara dokunmaz. Şüpheli katkılar: `php artisan finance:autosave:legacy-report` |
| Bağlı hesabı silme | Kural ve plan bağı kopuyordu | Yok |
| Ekstre eşleşmesi | Gerçek harcama atlanabiliyordu | Eski içe aktarmalar düzeltilmez; mutabakat sayfası farkı gösterir |
| Nakit akışı ortalaması | Beklenen gider düşük çıkıyordu | Yalnızca hesap; kayıt değişmez |
| Fiyat tazeliği | Eski fiyat güncel görünüyordu | Yok |
| Bütçede aşılmış devir | Kullanılabilir tutar yanlıştı | Yok |
| Next.js toplamları | Farklı birimler toplanıyordu | Yalnızca gösterim |

Hiçbir finansal kayıt sessizce dönüştürülmedi. Tek göç
`2027_01_06_090000_add_moves_money_to_goal_autosaves` bir sütun ekler ve geri alınabilir.

## Bilinen sınırlar

- Rapor API'si (`/reports`) kırılım tutarlarını sayı (kayan nokta) olarak döndürür.
  Hesap tamsayıyladır, yalnızca gösterim biçimidir; eski istemciler için korundu.
- Bütçe hızı tahmini, gelecek tarihli harcamayı bugüne kadar harcanmış sayar.
- Ekstre önizlemesi sırasında henüz tamamlanmamış bir ekleme görülmeyebilir (ADR 0046).
