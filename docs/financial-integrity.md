# Finansal tutarlılık

Tarih: 2026-12-23.

## Korunan kurallar

`tests/Feature/FinancialInvariantsTest.php` rastgele ama tekrarlanabilir işlem
dizileriyle aşağıdakileri her adımda denetler.

| Kural | Uygulama |
|-------|----------|
| Bakiye = açılış + gelir − gider + gelen − giden transfer | Saklanmaz, `AccountService` hesaplar |
| Transfer net varlığı değiştirmez | İki uç aynı kayıttadır |
| Transfer tutarı artı, uçları farklı, birimi hesabınki | Veritabanı kısıtı ([ADR 0070](adr/0070-muhasebe-degismezleri.md)) |
| İşlem tutarı artı, yalnızca ters kayıtta eksi; birimi hesabınki | Veritabanı kısıtı ([ADR 0071](adr/0071-ters-kayit.md)) |
| Banka iptali harcamayı silmez; ters kayıtlar asıl tutarı aşmaz | `ReverseTransaction`, asıl işlem kilitliyken |
| İade kendi gününün giderini ve bütçesini azaltır; gelir olarak kayıtlıysa ikinci kez yazılmaz | `ReverseTransaction::fromIncome` |
| Bölünmüş işlemin parçaları toplamı aşmaz | Yazarken denetlenir |
| Kredi ödemesinde yalnızca faiz giderdir | Anapara transfer, faiz işlemdir |
| Ödenen anapara net varlık değişimine katılmaz | Toplamın dışında ayrı yazılır ([ADR 0075](adr/0075-net-varlikta-borc-azalmasi.md)) |
| Borç = verilen − geri ödenen | Ödemelerden hesaplanır |
| Portföyde eldekinden çok satılamaz | Defter yeniden oynatılır |
| Geri alma ve silme önceki duruma tam döner | Aynı veritabanı işlemi |
| Ana para birimini değiştirmek kayıtları değiştirmez | Birim kayıtta saklanır |
| Aynı istek iki kez gelirse bir kez yazılır | `Idempotency-Key`, web'de `SubmitOnce` |
| Oranla dağıtılan tutar kuruş kaybetmez | `MoneyAllocator`, en büyük kalan ([ADR 0072](adr/0072-kurus-dagitimi.md)) |
| Döviz bozdurma iki hesabı kendi biriminde değiştirir; gelir ya da gider değildir | İki tutar tek transferdedir ([ADR 0076](adr/0076-doviz-bozdurma.md)) |
| Para birimleri çevrilmeden toplanmaz | Toplamlar birim başınadır; çevirme yalnızca net varlıkta ve kurla |

Üretim verisinde aynı eşitlikleri `php artisan finance:ledger:check` denetler: salt okunurdur,
hiçbir kaydı düzeltmez, bozuk kayıt varsa 1 ile çıkar.

## Tahmin ve gerçek ayrımı

Planlama modülleri hiçbir finansal kaydı değiştirmez; yalnızca kendi ayarlarını, aylık sağlık
özetini ve içgörü kaydını yazar. Acil durum fonu, kullanıcı isterse bir hedef oluşturur.

| Kural | Uygulama |
|-------|----------|
| Gelecek maaş bugünün parası değildir | Harcama planı gelir gününden bir gün önce biter |
| Kart borcu bir kez düşülür | Harcama gününde değil son ödeme gününde, vadesi geçen bugün (`CashLine`) |
| Kart ayarı değişince kesilmiş ekstre değişmez | Ayar geçerlilik tarihlidir, `card_cycles` ([ADR 0073](adr/0073-kart-dongusu.md)) |
| Nakit akışında dönem sonu parası − sonraya kalan kart borcu = kart düşülmüş bakiye | Aynı kart harcaması iki kez düşülmez, kaybolmaz ([ADR 0074](adr/0074-nakit-akisinda-kart.md)) |
| Kart borcu = devreden + ekstre kalanları + açık dönem − artı bakiye | Ödemeler en eski borçtan düşer (`StatementSettlement`) |
| Kredi anaparası tüketim değildir | `SpendingProfile` ayrı alanda tutar |
| Hesaplanamayan değer sıfır değildir | `null` ve nedeni döner |
| Zamanlayıcının kaydı ödeme kanıtı değildir | `PaymentRegularity` saymaz |
| Beklenen ve gerçekleşen tasarruf toplanmaz | `SubscriptionCenter` iki ayrı alan |
| Eşleştirme kullanıcı onayı ister | `SettleOccurrence::link`, işlem tutarı değişmez |
| Modüller aynı sayıyı gösterir | Genel bakış aynı servisleri çağırır (`DashboardTodayTest`) |

## Düzeltilen tutarsızlıklar

| Konu | Etki | Mevcut veriye etkisi |
|------|------|----------------------|
| Otomatik birikim niyeti | Hedefte olmayan para görünüyordu | Göç planı işaretler, geçmiş katkılara dokunmaz. Şüpheli katkılar: `php artisan finance:autosave:legacy-report` |
| Bağlı hesabı silme | Kural ve plan bağı kopuyordu | Yok |
| Ekstre eşleşmesi | Gerçek harcama atlanabiliyordu | Eski içe aktarmalar düzeltilmez; mutabakat sayfası farkı gösterir |
| Nakit akışı ortalaması | Beklenen gider düşük çıkıyordu | Yalnızca hesap; kayıt değişmez |
| Fiyat tazeliği | Eski fiyat güncel görünüyordu | Yok |
| Bütçede aşılmış devir | Kullanılabilir tutar yanlıştı | Yok |
| Bütçe hızı | İleri tarihli harcama bugün harcanmış sayılıyordu | Yalnızca hesap |
| "Kredi faizi" kategorisi | Dil değişince ikincisi oluşuyordu | Göç bir anahtar sütunu ekler; var olan kategoriler birleştirilmez |
| Next.js toplamları | Farklı birimler toplanıyordu | Yalnızca gösterim |

Hiçbir finansal kayıt sessizce dönüştürülmedi. Göçler sütun, tablo ya da kısıt ekler. Transfer
kısıtları (`2027_01_20`) ve ters kayıt (`2027_01_21`) göçleri kurala uymayan kayıt varsa hiçbir şeyi
değiştirmeden durur. Ters kayıt, kart döngüsü (`2027_01_22`) ve döviz bozdurma (`2027_01_23`) göçleri,
eski şemada gösterilemeyen kayıt varsa geri alınmayı reddeder.

## Bilinen sınırlar

- Rapor API'sinin eski kırılım alanları sayıdır (kayan nokta). Kesin değer için metin
  alanları kullanılmalıdır.
- Harcama planı ve nakit akışı tahmindir; plansız gelecek harcamayı bilemez.
- Ekstre önizlemesi sırasında henüz tamamlanmamış bir ekleme görülmeyebilir (ADR 0046).
