# Mimari Karar Kayıtları (ADR)

Bu klasör FinanceMaster'daki önemli tasarım kararlarını, neden alındıklarını
ve bedellerini kaydeder. Her kayıt aynı yapıdadır:

- **Durum:** Kabul edildi / Yerine geçti / Önerildi
- **Bağlam:** Hangi sorun ve kısıtlar vardı?
- **Karar:** Ne yapıldı?
- **Sonuçlar:** Kazanılanlar ve ödenen bedel
- **Değerlendirilen alternatifler:** Neden seçilmedikleri
- **Kodda:** Kararın uygulandığı dosyalar ve onu koruyan testler

Bir karar değişirse eski kayıt silinmez; durumu "Yerine geçti" yapılır ve
yeni kayda bağlantı verilir. Karar geçerliyken bir ayrıntı değişirse metin
yeniden yazılmaz; durumun altına tarihli bir "Sonradan değişenler" notu eklenir.

| No | Karar | Durum |
|----|-------|-------|
| [0001](0001-para-alt-birim-ve-money.md) | Tutarlar tamsayı alt birim + `Money` değer nesnesi | Kabul edildi |
| [0002](0002-bakiye-turetilir.md) | Hesap bakiyesi saklanmaz, hareketlerden türetilir | Kabul edildi |
| [0003](0003-transfer-ayri-varlik-ve-kilit-sirasi.md) | Transfer ayrı varlık; hesaplar kimlik sırasıyla kilitlenir | Kabul edildi |
| [0004](0004-idempotency-key.md) | Para yazan isteklerde `Idempotency-Key` | Kabul edildi |
| [0005](0005-butce-uyarisi-outbox.md) | Bütçe uyarıları için outbox, en az bir kez teslim | Kabul edildi |
| [0006](0006-degistirilemez-denetim-kaydi.md) | Yalnızca eklenebilir (append-only) denetim kaydı | Kabul edildi |
| [0007](0007-sanctum-cerez-ve-token.md) | SPA için çerezli oturum, diğer istemciler için Bearer token | Kabul edildi |
| [0008](0008-tekrarlayan-islemler.md) | Tekrarlar başlangıçtan hesaplanır, (kural, tarih) tekildir | Kabul edildi |
| [0009](0009-ekstre-ice-aktarma.md) | Ekstre önizlemesi saklanmaz; kaynak sınırları ayrıştırıcıda | Kabul edildi |
| [0010](0010-openapi-ve-uretilen-tipler.md) | OpenAPI koddan üretilir, ön yüz tipleri ondan türetilir | Kabul edildi |
| [0011](0011-e-posta-degisikligi-dogrulama.md) | E-posta değişikliği yeni adres doğrulanınca tamamlanır | Kabul edildi |
| [0012](0012-demo-modu.md) | Demo modu: ziyaretçi başına geçici, yalıtılmış hesap | Kabul edildi |
| [0013](0013-parola-sifirlama.md) | Parola sıfırlama: hesabın varlığını söylemeyen, tek kullanımlık bağlantı | Kabul edildi |
| [0014](0014-iki-adimli-dogrulama.md) | İki adımlı doğrulama: TOTP, şifreli anahtar, tek kullanımlık kodlar | Kabul edildi |
| [0015](0015-veri-disa-aktarma-ve-hesap-silme.md) | Veri dışa aktarma ve bekleme süreli hesap silme | Kabul edildi |
| [0016](0016-docker-ve-sifreli-yedekleme.md) | Docker ile tek kaynaklı dağıtım ve şifreli otomatik yedekleme | Kabul edildi |
| [0017](0017-on-yuz-csp.md) | Ön yüzde istek başına nonce'lu içerik güvenlik politikası | Kabul edildi |
| [0018](0018-kredi-karti-ve-taksit.md) | Kredi kartı ekstre döngüsü ve taksitli alışveriş | Kabul edildi |
| [0019](0019-kategori-kurallari.md) | Kategori kuralları ve dizinli eşleştirme | Kabul edildi |
| [0020](0020-ekstre-sablonlari-ve-pdf.md) | Ekstre şablonları ve PDF ekstre | Kabul edildi |
| [0021](0021-sms-ile-kayit.md) | SMS ile kayıt: sözlük, öğrenen kalıp, saklanmayan metin | Kabul edildi |
| [0022](0022-is-takvimi-ve-saat-dilimi.md) | Zaman damgası UTC, "bugün" Türkiye takvimine göre | Kabul edildi |
| [0023](0023-isletim-izleme-ve-saklama.md) | İşletim izleme, saklama süreleri ve tedarik zinciri | Kabul edildi |
| [0024](0024-odeme-hatirlatici.md) | Ödeme hatırlatıcı: kart, tekrarlayan gider, kredi, kişi borcu ve iptal günü; her ödeme bir kez | Kabul edildi |
| [0025](0025-hedefe-otomatik-birikim.md) | Hedefe otomatik birikim: sabit ya da gelir yüzdesi, ayda bir kez | Kabul edildi |
| [0026](0026-olagandisi-harcama-uyarisi.md) | Olağandışı harcama uyarısı: imleçle tarama, ortanca ve MAD | Kabul edildi |
| [0027](0027-duzenli-odemeden-kural-onerisi.md) | Düzenli ödemeden kural önerisi: dokunulan seriler, tek tıkla kural | Kabul edildi |
| [0028](0028-kisisel-enflasyon.md) | Kişisel enflasyon: harcama ağırlıklı Laspeyres, TÜFE grupları, alım gücü ve enflasyonlu plan | Kabul edildi |
| [0029](0029-islem-disa-aktarma.md) | İşlem listesini CSV ve Excel olarak dışa aktarma: ortak filtre, formül enjeksiyonu koruması, akışlı yazım | Kabul edildi |
| [0030](0030-excel-ekstre-ice-aktarma.md) | Excel (.xlsx) ekstreyi içe aktarma: akışlı, bayt sınırlı okuma, XXE ve yol aşımı koruması | Kabul edildi |
| [0031](0031-ayristirma-yalitimi.md) | Ayrıştırma yalıtımı: PDF alt süreci, tüm kullanıcılar için eşzamanlılık kotası, geçici dosya temizliği | Kabul edildi |
| [0032](0032-otomatik-birikim-geri-alma-ve-hedef-arsivi.md) | Otomatik birikim bütünlüğü: bağlı kayıtlar tek başına silinmez, atomik geri alma, hedef arşivi | Kabul edildi |
| [0033](0033-paylasimli-barindirma.md) | Paylaşımlı barındırma: alt süreçsiz zamanlayıcı, kuyruğu cron'la boşaltma, alt dizin, denetimli paket | Kabul edildi |
| [0034](0034-altin-ve-doviz-kurlari.md) | Altın ve döviz kurları: ücretsiz kaynak, sunucuda çekme, hatalı fiyat denetimi, oturumsuz yenileme | Kabul edildi |
| [0035](0035-finansal-senaryolar.md) | Finansal senaryolar: plana eklenen değişiklikler, en çok ne kadar ve en erken ne zaman hesabı | Kabul edildi |
| [0036](0036-net-varlik.md) | Net varlık: hareketlerden çıkan geçmiş, değişimin nedenleri, günlük kur geçmişi | Kabul edildi |
| [0037](0037-banka-mutabakati.md) | Banka hesap mutabakatı: harekete işaret yazmadan kapsam, sapma uyarısı, farkın nedenini arama | Kabul edildi |
| [0038](0038-islem-bolme.md) | İşlem bölme: banka hareketi tek kayıt kalır, yalnızca ayrılan paylar saklanır | Kabul edildi |
| [0039](0039-maas-gunune-gore-butce.md) | Maaş gününe göre bütçe: dönem saklanmaz, kuraldan hesaplanır; bütçe satırları değişmez | Kabul edildi |
| [0040](0040-altin-doviz-portfoyu.md) | Altın ve döviz portföyü: yalnızca alış/satış saklanır, hesaba bağlı alış karşı ucu boş transferdir | Kabul edildi |
| [0041](0041-devreden-butceler.md) | Devreden bütçeler: yalnızca kural saklanır, devir her seferinde hesaplanır; boş dönem zinciri keser | Kabul edildi |
| [0042](0042-taksit-denemesi.md) | Taksit denemesi: kayıt oluşmaz, para son ödeme gününde çıkar, vade farkı aylık orana çevrilir | Kabul edildi |
| [0043](0043-borc-ve-krediler.md) | Borç, alacak ve krediler: oran taksitten bulunur, yalnızca faiz giderdir, kalan taksitler plana kendiliğinden girer | Kabul edildi |
| [0044](0044-docker-blade-arayuzu.md) | Docker'da Blade arayüzü: tek kapsayıcı, yalnızca `index.php` çalışır, günlükte sorgu yok; Next.js ayrı katman | Kabul edildi |
| [0045](0045-otomatik-birikim-niyeti.md) | Otomatik birikimin para taşıma niyeti açıkça saklanır; bağı olan hesap silinmez, arşivlenir | Kabul edildi |
| [0046](0046-ekstre-eslesmesi.md) | Ekstre eşleşmesi bire birdir; belirsiz satırı kullanıcı seçer, eskimiş önizleme yazılmaz | Kabul edildi |
| [0047](0047-nakit-akisi-verisi.md) | Nakit akışı: kayıtsız ay ortalamaya girmez, hesabı olmayan birimin borcu ayrı görünür | Kabul edildi |
| [0048](0048-fiyat-tazeligi.md) | Fiyatın tazeliği kaynağa son ulaşma anıdır; yenilenemeyen fiyatla hesap "yaklaşık" gösterilir | Kabul edildi |
| [0049](0049-oturum-kurali.md) | Güvenlik değişikliğinde oturum kuralı: web ve API'de aynı, öteki cihazlar kapanır | Kabul edildi |
| [0050](0050-gizlilik-sinirlari.md) | Tutarlar gizlilik modunda HTML'e, hiçbir zaman günlüğe yazılmaz; dışa aktarma tek okuma görüntüsünden | Kabul edildi |
| [0051](0051-modullerin-apisi.md) | Borç, portföy, net varlık, senaryo, mutabakat ve bütçe kurallarının API'si; kural tek yerde | Kabul edildi |
| [0052](0052-hesap-modeli.md) | Hesap modeli bireysel kalır; ortak defter ve kiracı yok | Kabul edildi |
| [0053](0053-duzenli-kayit-eslesmesi.md) | Düzenli kuralın yazdığı kayıt ekstre ve SMS satırıyla eşleşir; tutar farklıysa kullanıcı karar verir | Kabul edildi |
| [0054](0054-bekleyen-odemeler.md) | Tutarı değişen fatura gerçek tutarını bekler; ekstre ve SMS bekleyeni ya da sıradaki tekrarı kapatır | Kabul edildi |
| [0055](0055-abonelikler.md) | Abonelikler sayfası: yıllık yük, fiyat geçmişi, zam uyarısı ve yıllık öneri | Kabul edildi |
| [0056](0056-yil-ozeti.md) | Yıl özeti: yalnız okuyan, raporlarla aynı sayıları kullanan yıllık görünüm | Kabul edildi |
| [0057](0057-iptal-gunu.md) | İptal için son gün: deneme ve yenileme öncesi hatırlatma | Kabul edildi |
| [0058](0058-gider-siniflari.md) | Gider sınıfları: zorunlu ve isteğe bağlı; öneri kullanıcı kaydetmeden kullanılmaz | Kabul edildi |
| [0059](0059-harcama-plani.md) | Harcama planı: sonraki gelire kadar günlük limit | Kabul edildi |
| [0060](0060-acil-durum-fonu.md) | Acil durum fonu: zorunlu gider kaç ay karşılanır | Kabul edildi |
| [0061](0061-finansal-saglik.md) | Finansal sağlık puanı: eksik veri sıfır sayılmaz, kurallar sürümlüdür | Kabul edildi |
| [0062](0062-icgoruler.md) | Kural tabanlı finansal içgörüler | Kabul edildi |
| [0063](0063-abonelik-merkezi.md) | Abonelik merkezi: işaretler, iptal sonrası ve fatura eşleştirme | Kabul edildi |
| [0064](0064-senaryo-sablonlari.md) | Senaryo şablonları, hedeflere ve fona etkisi | Kabul edildi |
| [0065](0065-genel-bakis-ve-menu.md) | Genel bakışın üst bölümü ve gruplu menü | Kabul edildi |
| [0066](0066-projeler.md) | Projeler: kategorilere dağılan giderin toplam maliyeti | Kabul edildi |
| [0067](0067-projeye-baglama.md) | İşlemleri projeye toplu ve kuralla bağlama | Kabul edildi |
| [0068](0068-proje-butcesi.md) | Proje bütçesi | Kabul edildi |
| [0069](0069-kart-odeme-dagitimi.md) | Kart ödemeleri en eski borçtan düşülür | Kabul edildi |
| [0070](0070-muhasebe-degismezleri.md) | Muhasebe değişmezleri: veritabanı kısıtı ve denetim komutu | Kabul edildi |
| [0071](0071-ters-kayit.md) | Banka iptali ve iade ters kayıttır | Kabul edildi |
| [0072](0072-kurus-dagitimi.md) | Kuruş dağıtımı tek yerdedir | Kabul edildi |
| [0073](0073-kart-dongusu.md) | Kart döngüsü geçerlilik tarihlidir | Kabul edildi |
| [0074](0074-nakit-akisinda-kart.md) | Nakit akışında kart son ödeme gününde düşer | Kabul edildi |
| [0075](0075-net-varlikta-borc-azalmasi.md) | Net varlıkta ödenen borç anaparası ayrı bilgidir | Kabul edildi |
| [0076](0076-doviz-bozdurma.md) | Döviz bozdurma: iki tutarlı transfer | Kabul edildi |
| [0077](0077-hisse-listesi.md) | BIST hisse listesi ve arama | Kabul edildi |
| [0078](0078-hisse-portfoyu.md) | Hisse portföyü: açılış, alış, satış, bölünme ve elle fiyat | Yerine geçti: [0081](0081-hisse-yalnizca-izleme.md) |
| [0079](0079-grafik-ve-hareket.md) | Ortak grafik alanı ve sayfa hareketi | Kabul edildi |
| [0080](0080-hisse-seviyeleri.md) | Hisse seviyeleri, risk ve kaldıraç hesabı | Yerine geçti: [0081](0081-hisse-yalnizca-izleme.md) |
| [0081](0081-hisse-yalnizca-izleme.md) | Hisse bölümü yalnızca izleme içindir | Kabul edildi |
| [0082](0082-mobil-uygulama.md) | Mobil uygulama Expo (React Native) ile yazılır | Kabul edildi |
| [0083](0083-anlik-bildirim-ve-uygulama-kilidi.md) | Anlık bildirim ve uygulama kilidi | Kabul edildi |
| [0084](0084-kart-borcu-plani.md) | Kart borcundan çıkış planı | Kabul edildi |
| [0085](0085-kira-artisi.md) | Kira artışı | Kabul edildi |
| [0086](0086-garanti-ve-iade-takibi.md) | Garanti ve iade takibi | Kabul edildi |
| [0087](0087-kira-ve-garanti-hatirlatmasi.md) | Kira ve garanti hatırlatması | Kabul edildi |
| [0088](0088-yeni-kiraya-gecis.md) | Yeni kiraya onayla geçiş | Kabul edildi |
| [0089](0089-araclar-ve-son-gunleri.md) | Araçlar ve son günleri | Kabul edildi |
| [0090](0090-yakit-ve-kilometre.md) | Yakıt ve kilometre | Kabul edildi |
| [0091](0091-kira-beyani.md) | Kira beyanı hazırlığı | Kabul edildi |
| [0092](0092-kira-gercek-gider.md) | Kira beyanında gerçek gider, hatırlatma ve özet | Kabul edildi |
| [0093](0093-gun-takibi.md) | Gün takibi | Kabul edildi |
| [0094](0094-gun-takibi-hesap-ve-net-varlik.md) | Gün takibinin hesaba, portföye ve net varlığa bağlanması | Kabul edildi |
| [0095](0095-vadeli-hesap.md) | Vadeli hesap | Kabul edildi |
| [0096](0096-vadeli-hesap-baglantilari.md) | Vadeli hesabın hesaba ve net varlığa bağlanması | Kabul edildi |
| [0097](0097-borsa-takip-ve-hesaplayicilar.md) | Hisse takip listesi, borsa hesaplayıcıları ve başlangıç sayfası | Kabul edildi |
| [0098](0098-borsa-gunleri-ve-rehber.md) | Borsa günleri, halka arz ve vergi rehberi | Kabul edildi |
| [0099](0099-borsa-telefon.md) | Borsa bölümünün API'si ve telefon ekranları | Kabul edildi |
| [0100](0100-maas-ve-vergi-dilimi.md) | Maaş ve vergi dilimi | Kabul edildi |
| [0101](0101-maasin-duzenli-gelire-baglanmasi.md) | Maaşın düzenli gelire bağlanması | Kabul edildi |
| [0102](0102-zekat-takibi.md) | Zekât takibi | Kabul edildi |
| [0103](0103-zekat-baglantilari.md) | Zekâtın takvime, hatırlatmaya ve hesaba bağlanması | Kabul edildi |

Güvenlik açısından bütün resim için: [Tehdit modeli](../tehdit-modeli.md).
