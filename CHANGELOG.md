# Değişiklik günlüğü

Biçim [Keep a Changelog](https://keepachangelog.com/tr-TR/1.1.0/)'a,
sürümleme [Semantic Versioning](https://semver.org/lang/tr/)'e dayanır.
Her maddenin ayrıntısı ilgili PR'da ve [ADR'lerde](docs/adr/README.md).

## [Yayımlanmadı]

### Mobil uygulama
- Yeni: Android ve iOS uygulamasının ilk aşaması (`mobile/`). Giriş, iki adımlı doğrulama, demo, aylık özet, işlem
  ekleme, düzeltme, silme ve arama, hesaplar, dil ve tutar gizleme. Henüz mağazada değildir
  ([ADR 0082](docs/adr/0082-mobil-uygulama.md)).
- Yeni: uygulamanın ikinci aşaması. Bütçeler, hedefler ve otomatik birikim, düzenli ödemeler ve bekleyen faturalar, takvim,
  nakit akışı, kartlar ve taksitler, raporlar.
- Yeni: üçüncü aşamanın ilk yarısı. Krediler (ödeme planı, ara ödeme, erken kapama, geri alma), kişilerle borç ve geri
  ödemeler, altın ve döviz portföyü, net varlık ve aylık geçmişi. Takvimdeki kredi ve borç günleri kendi sayfasını açar.
- Yeni: üçüncü aşamanın ikinci yarısı. Projeler ve geçmiş işlemleri bağlama, senaryolar ve değişiklikleri, kişisel enflasyon,
  bildirimler, SMS yapıştırarak kayıt, CSV, Excel ve PDF ekstre aktarma. Uygulama telefonun SMS'lerini okumaz, dosyayı saklamaz.
- Yeni: dördüncü aşama. Kayıt olma, şifre sıfırlama bağlantısı isteme, bütün veriyi indirme, hesabı silme ve silmeyi iptal
  etme; yüz, parmak izi ya da ekran şifresiyle uygulama kilidi; anlık bildirim. Bildirimde tutar ve ad yazmaz, 22.00–08.00 arası
  gönderilmez. Anlık bildirim kapalı gelir: `PUSH_ENABLED`
  ([ADR 0083](docs/adr/0083-anlik-bildirim-ve-uygulama-kilidi.md)).
- Yeni: mağaza hazırlığı. Uygulama kimliği, derleme ve imza ayarları (EAS), iki dilde mağaza metinleri, beyan tablosu ve
  [mağazaya çıkış rehberi](docs/magazaya-cikis.md). İlk sürüm yalnızca telefon içindir, sürüm numarası 1.0.0.
- Yeni: mobil uygulamada hesap ve kart açma, düzeltme, kapatma ve geri açma; hesaplar arası transfer ve geri alma. Hesabı
  olmayan kullanıcı ilk hesabını özet sayfasından açar.
- Yeni: herkese açık hesap silme sayfası (`/hesap-silme`); mağazalar bu adresi ister. Gizlilik ve silme sayfaları `?dil=en` ile
  İngilizce açılır, telefon uygulaması gizlilik bildirimini kendi dilinde açar.
- Güvenlik: Android uygulaması artık kullanmadığı "diğer uygulamaların üzerinde göster" ve depolama izinlerini istemez.
- Düzeltme: mobil uygulamanın dolaylı gelen üç paketi Expo'nun denediği sürüme sabitlendi; Android derlemesi bu yüzden duruyordu.
- CI: "Mobil cihaz" iş akışı Android ve iPhone uygulamasını derler, benzeticide gezer ve mağaza ekran görüntülerini çeker.
- API: `GET/PUT/DELETE /profile/push-device`. Giriş, iki adımlı doğrulama, kayıt ve şifre isteme uçları isteğe bağlı `locale` alır
  (`tr` ya da `en`): hata iletisi ve yeni hesap o dilde olur. Veri dosyasının sürümü 3: bildirim alan telefonlar eklendi.
- Yeni: mobil uygulamada harcama planı, acil durum fonu, finansal sağlık ve içgörüler. Tercihler telefondan değişir, içgörü
  okunur, ertelenir ya da gizlenir. Özet sayfasına dördünü gösteren "Bugün" bölümü eklendi.
- Yeni: mobil uygulamada abonelikler ve faturalar (iptal günü, zam, ücretsiz deneme, fiyat karşılaştırma), kategori kuralları
  (deneme ve var olan kayıtlara uygulama), kategoriler, gider sınıfları, bütçe dönemi ve bütçe devri. Uygulama aboneliği
  sağlayıcıda iptal etmez; yalnızca kaydı durdurur.
- API: `PUT /expense-classifications` bütün sınıfları tek seferde kaydeder, `GET /budget-periods/suggestion` maaş gününe göre
  dönem önerir. `GET /transaction-rules` hiç çalışmayacak kuralları `meta.shadowed` ile, `GET /expense-classifications` son on
  iki ayı `period=last_year` ile verir.
- Yeni: mobil uygulamada iade (tam, kısmi ya da gelir olarak kayıtlı iadeyi bağlama), işlemi kategorilere bölme, işlem
  filtreleri, Excel ve CSV olarak dışa aktarma, banka mutabakatı ve taksitli alışverişi "Almadan önce dene". Dışa aktarılan
  dosya seçilen klasöre yazılır, uygulamada kopyası kalmaz.
- API: `GET /transactions/{id}/refund-incomes` harcamanın iadesi olabilecek gelirleri verir.
- Yeni: mobil uygulamada profil ve güvenlik (ad, e-posta, şifre, fotoğraf, iki adımlı doğrulama ve kurtarma kodları), para
  birimi ve bildirim tercihleri, yıl özeti, altın ve döviz kurları, BIST hisselerinde arama ve borsa kavramları. Hissede fiyat
  yazılmaz, alış satış yoktur; grafik TradingView'in sayfasında açılır.
- API: `GET/POST /stocks` hisselerde arar ve listede olmayan kodu ekler. `/me` ve `/profile` sıradaki güvenlik adımını
  (`security`) ve hisse bölümünün açık olup olmadığını (`stocks_enabled`), `/year-review` gelir ile giderin önceki yıla göre
  değişimini de verir.
- Yeni: mobil uygulama web'deki küçük farkları kapattı. Krediye "Fazladan ödersem?" ve aynı düzenli ödeme uyarısı; bütçede
  önceki dönemi kopyalama, gidiş hızı, dönem toplamı ve devrin dökümü; portföyde değer ve maliyet grafiği; 24 aylık net varlık;
  raporda özel aralık, önceki dönemle kıyas ve para birimi seçimi; nakit akışında güvenli harcama payı; hedefte bitiş tahmini ve
  otomatik birikim geçmişi; kartta devreden borç, takvimde ödenen ekstre; gider sınıflarında önizleme; düzenli işlemde proje,
  kayıt fişinde gider sınıfı ve "Yaz ve yenisini aç".
- API: `POST /loans/payoff`, `POST /budgets/copy`, `POST /expense-classifications/preview` ve `GET /reports/period` eklendi.
  `/loans/{id}` aynı düzenli gideri (`meta.duplicate_rule`), `/budgets` gidişi (`pace`) ve devrin adımlarını, `/budget-periods`
  dönem toplamını, `/portfolio` geçmişi, `/cards` devreden borcu, `/calendar` ekstreden kalanı, `/cashflow/forecast` güvenli
  payı ve eksiye inilen ilk günü, `/goals` bitiş tahminini de verir.
- Yeni: mobil özet sayfasında bugünkü hesap bakiyesi, 30 gün sonraki tahmin ve günlük harcama haritası; işlem listesinde günün
  neti; düzenli işlemlerde bu ay kalan, gelecek ay ve aylık yük; enflasyonda gelir eşiği ve kategori grubunu tahmine döndürme.
- Yeni: mobil uygulamada bölünmüş işlemin payları satırda, takvimde en yoğun ödeme haftası, kategorilerde "Kullanımda; silinemez"
  bilgisi; bütçe döneminde geçmiş ya da gelecek bir ayın başlangıcı da değiştirilebilir.
- Yeni: mobil uygulamada defteri boş olan kullanıcı için dört adımlık kurulum (para birimi, ilk hesap, ilk kayıt, ilk bütçe).
  Her adım atlanabilir. Önceki dönemin bütçeleri artık seçilen her döneme kopyalanabilir.
- API: `GET /categories/usage` kayıtlarca kullanılan kategorileri verir.
- API: `GET /recurring-rules` önümüzdeki günleri (`meta.outlook`), `GET /inflation` gelir eşiğini (`threshold`) de verir.
- Düzeltildi: mobil uygulamada iadesi olan, taksitten ya da krediden gelen işlemin tutarı düzenlenebilir görünüyor, kaydedince
  hata veriyordu. Artık bu alanlar kilitli gösterilir ve nedeni yazar.
- Düzeltildi: mobil uygulamada sayfa kaydırılınca yazılar saat ve pil simgelerinin altına giriyordu; iPhone'da formdaki tarih
  diğer alanlardan içeride duruyordu.
- Düzeltildi: kart alanlarının ve transferde geçen tutarın Türkçe doğrulama iletileri alanın İngilizce adını yazıyordu.
- Düzeltildi: bütçe dönemi maaş gününde başlayan kullanıcıda mobil uygulamanın yeni bütçe formu süren dönem yerine takvim ayını
  seçili getiriyordu.
- Düzeltildi: iadesi giderinden çok olan bütçede harcanan tutar mobil uygulamada eksi işaretsiz görünüyordu.
- Düzeltildi: SMS'ten kayıt sonrasındaki ileti iptalleri "silindi" diye anlatıyordu. İptal kaydı silmez, ters kayıt yazar.
- Düzeltildi: mobil uygulamada tutarlar gizliyken takvim ve nakit akışı, borçlu kişinin adını gösteriyordu.
- Düzeltildi: İngilizce yazılan tutar (`4,250.00`) mobil uygulamada reddediliyordu, web formları da binlik ayraçlı yazımı iki dilde
  almıyordu. Artık `4,250.00` ve `4.250,00` aynı okunur. Grupları tutmayan yazım (`1.23,45`) düzeltilmez, reddedilir.
- Geliştirici: `php artisan mobile:texts`, telefonun metinlerini `resources/lang` dosyalarından üretir.
- API: `POST /emergency-fund/goal` fon için bağlı hedef açar, `POST /insights/refresh` içgörüleri yeniden hesaplar.
  `GET /emergency-fund` zorunlu giderin aylık seyrini (`expense.history`, `expense.change`) ve katkının etkisini
  (`figures.projection`) de döner.
- API: `POST /goals` isteğe bağlı `Idempotency-Key` alır: yanıtı kaybolan istek yinelenince ikinci hedef açılmaz.
- API: `GET /transactions` isteğe bağlı `per_page` alır (1–50, varsayılan 10).
- API: `GET /transactions` isteğe bağlı `without_project` alır: yalnızca bir projeye bağlanabilecek işlemler döner.

### Belgeler
- README, kurulum rehberleri, tehdit modeli ve mimari kararlar koda göre güncellendi: bütün API uçları, komutlar,
  zamanlanmış görevler ve ortam değişkenleri; yeni ekran görüntüleri.
- Düzeltildi: README, SQLite ile kurulabileceğini söylüyordu. Göçler SQLite'ta çalışmaz; MySQL 8 ya da
  MariaDB 10.6 gerekir.
- Düzeltildi: canlıya alma rehberindeki saatlik denetim satırı yanlış klasörü kullanıyor ve bulduğu sorunu
  yazmıyordu. Eski rehberle kurduysanız [cron satırını](docs/canliya-alma.md#9-güncelleme) değiştirin.

### Planlama ve finansal durum
- Yeni sayfa: Projelerim. Tatil, araba, ev gibi bir amacın kategorilere dağılan giderleri tek
  toplamda; günlük ya da aylık ortalama. Kategori, bütçe ve raporlar değişmez
  ([ADR 0066](docs/adr/0066-projeler.md)).
- Projeye geçmiş işlemleri topluca bağlama. Kategori kuralı ve düzenli ödeme de işlemi projeye
  bağlayabilir; seçilmiş proje ezilmez, proje günlerinin dışındaki işlem bağlanmaz
  ([ADR 0067](docs/adr/0067-projeye-baglama.md)).
- Proje bütçesi: süreli projede toplam, sürekli projede aylık. Kalan tutar, yaklaşan düzenli ödemeler
  ve günlük harcama payı görünür; %80'de ve aşımda uygulama içi bildirim gelir
  ([ADR 0068](docs/adr/0068-proje-butcesi.md)).
- Düzeltildi: enflasyona göre bütçe önerisi, kayan nokta yuvarlaması yüzünden bazı oranlarda 10 birim
  fazla çıkıyordu ([ADR 0072](docs/adr/0072-kurus-dagitimi.md)).
- Transfer kuralları artık veritabanında da korunur. `php artisan finance:ledger:check` muhasebe
  değişmezlerini salt okunur denetler ([ADR 0070](docs/adr/0070-muhasebe-degismezleri.md)).
  **Göçten önce çalıştırın:** kurala uymayan transfer ya da işlem varsa göç durur ve veriyi değiştirmez.
- **Değişti:** iptal SMS'i harcamayı artık silmez, iptal gününe eksi tutarlı bir ters kayıt yazar;
  geçmiş bakiye ve mutabakat bozulmaz. API'de bu kaydın tutarı eksidir, `is_reversal` ve
  `reverses_transaction_id` alanları eklendi ([ADR 0071](docs/adr/0071-ters-kayit.md)).
- Tam ya da kısmi iade harcamaya bağlanır: harcama değişmez, iade kendi gününün giderini ve bütçesini
  azaltır. Gelir olarak kaydedilmiş iade de çevrilebilir, para iki kez sayılmaz. API:
  `POST /transactions/{id}/refunds` ve `refunded_amount`.
- Düzeltildi: kartın kesim günü değişince geçmiş ekstreler yeniden bölünüyordu. Ayar artık değiştiği
  günden itibaren geçerlidir. Kesim günü 29–31 olabilir (kısa ayda son gün). Son ödeme günü istenirse
  hafta sonu ve resmî tatilden sonraki iş gününe kayar; varsayılan kapalıdır. API: `due_shift`
  ([ADR 0073](docs/adr/0073-kart-dongusu.md)).
- **Değişti:** Nakit akışı kart harcamasını yapıldığı gün değil, ekstrenin son ödeme gününde düşer; kart
  ödemeleri ayrı listelenir, dönemden sonraya kalan borç yazılır ve güvenli harcama payından ayrılır.
  API'de `points`, `lowest` ve `end_balance` artık hesaplardaki parayı gösterir; `start_cash`, `card_debt`,
  `card_debt_after`, `card_payments`, `end_balance.after_cards` ve kalemlerde `on_card` eklendi
  ([ADR 0074](docs/adr/0074-nakit-akisinda-kart.md)).
- Döviz bozdurma: farklı para birimindeki hesaplar arasında transfer yapılır. Çıkan ve giren tutar birlikte
  yazılır, kur ikisinden hesaplanır; gelir ya da gider sayılmaz. API: `POST /transfers` `to_amount` alır,
  yanıta `to_amount` ve `to_currency` eklendi ([ADR 0076](docs/adr/0076-doviz-bozdurma.md)).
- Yeni sayfa: Hisseler. Borsa İstanbul'daki bütün hisselerde kod ya da adla arama; liste haftada bir
  kendiliğinden yenilenir, listede olmayan kod elle eklenir. Fiyat grafiği TradingView'in sayfasında açılır; borsa
  kavramları örnekle anlatılır. Yalnızca izleme içindir, alış ve satış kaydı tutulmaz. Varsayılan olarak kapalıdır:
  `STOCKS_ENABLED` ([ADR 0077](docs/adr/0077-hisse-listesi.md), [ADR 0081](docs/adr/0081-hisse-yalnizca-izleme.md)).
- Düzeltildi: işlem ve bütçede kategori alanına dizi gönderilince, içindeki numara geçerli bir kategoriyse doğrulama
  onu kabul ediyordu.
- Net varlık sayfası, hesaplarından ödediğin borç anaparasını bu ay ve dönem için ayrıca yazar. Net varlık
  toplamına girmez. API: `debt_repaid` ([ADR 0075](docs/adr/0075-net-varlikta-borc-azalmasi.md)).
- Düzeltildi: harcama planı karttaki fazla ödemeyi sonraki ekstreden düşmüyor, günlük limiti gereğinden
  düşük gösteriyordu.
- Düzeltildi: kesimden önce ödenen kart borcu ekstrede ve hatırlatmada ödenmemiş görünüyordu.
- Düzeltildi: takvim, ödenmiş kart ekstresini borç gibi gösteriyordu; artık kalan tutar ya da "Ödendi" yazar.
- Düzeltildi: `CategorySeeder` ikinci kez çalışınca hazır kategoriler çiftleniyordu; telefonda transferin hesap
  adları kesiliyordu; yüzde işareti bazı sayfalarda seçilen dile uymuyordu.
- Düzeltildi: vadesi geçmiş kart ekstresi harcama planında ileri bir tarihe yazılıyor, günlük limit
  olduğundan yüksek çıkıyordu. Artık bugün düşülür ([ADR 0069](docs/adr/0069-kart-odeme-dagitimi.md)).
- Düzeltildi: uzun süreli projede bir düzenli ödemenin 400'den sonraki tekrarları yaklaşan toplama
  girmiyor, günlük pay olduğundan yüksek görünüyordu.
- Hızlandı: Projelerim, Hedefler ve kural önizlemesi ([ölçüm](docs/performance-report.md)).
- Düzeltildi: MySQL'de hiç iade kaydı yokken Düzenli işlemler, Yıl özeti, İşlemler ve gece içgörü işi her satır için
  bütün işlem tablosunu okuyordu; 10 bin işlemde sayfa 6 saniye sürüyordu ([ölçüm](docs/performance-report.md)).
- **Değişti:** bir harcamaya en çok 50 iade ya da iptal bağlanır (API: 409, `too_many_reversals`).
- Düzeltildi: `POST /sms/commit` küçük bir `as_of` ile çağrılınca hesabın bütün geçmişini belleğe alıyordu.
- Düzeltildi: rapor API'si boş gönderilen `period` için 500 döndürüyordu; artık aylık sayar.
- Düzeltildi: `finance:ops:check` bir kez sorun bulunca kendini de gecikmiş görev sayıyor, sorun çözülse
  de her saat hata vermeyi sürdürüyordu ([ADR 0023](docs/adr/0023-isletim-izleme-ve-saklama.md)).
- Yeni sayfa: Harcama planım. Sonraki gelire kadar günlük limit, ödemelerin dökümü ve paranın
  yetmeyebileceği ilk gün ([ADR 0059](docs/adr/0059-harcama-plani.md)).
- Yeni sayfa: Acil durum fonum. Zorunlu giderleri kaç ay karşıladığınız, hedef ve varış tarihi
  ([ADR 0060](docs/adr/0060-acil-durum-fonu.md)).
- Yeni sayfa: Finansal sağlığım. Altı bileşenli, nedenleri açık 0–100 puan; kredi notu değildir.
  Eksik bilgi sıfır sayılmaz ([ADR 0061](docs/adr/0061-finansal-saglik.md)).
- Yeni sayfa: İçgörüler. On altı kural tabanlı bulgu; okundu, gizle, ertele ve tercihler
  ([ADR 0062](docs/adr/0062-icgoruler.md)).
- Giderler zorunlu ve isteğe bağlı diye sınıflanabilir. Uygulama öneri gösterir, kendiliğinden
  kaydetmez ([ADR 0058](docs/adr/0058-gider-siniflari.md)).
- Abonelikler: gelire oranı, kullanım ve önem işareti, deneme bitişi, fiyat karşılaştırma, iptal
  sonrası çekim ve tasarruf, elle yazılmış giderle bekleyen faturayı onayla eşleştirme
  ([ADR 0063](docs/adr/0063-abonelik-merkezi.md)).
- Senaryolar: on iki şablon, ayarlanabilir tutar, yüzde ve süre; hedeflere ve acil durum fonuna
  etkisi ([ADR 0064](docs/adr/0064-senaryo-sablonlari.md)).
- Değişti: "Gelirsiz kalma" senaryosu altı yerine üç ay, "zam" yüzde 20 ile başlar. Kayıtlı
  senaryolar değişmez.
- Genel bakış "Bugün" bölümüyle başlar; menü sekiz gruba ayrıldı
  ([ADR 0065](docs/adr/0065-genel-bakis-ve-menu.md)).
- API: `spending-plan`, `emergency-fund`, `financial-health`, `insights`,
  `expense-classifications`, `categories/{id}/classification`, `subscriptions/summary` ve
  `subscriptions/{id}/details|cancel|restart|link`. Mevcut uçlar değişmedi.
- Yükseltme: göçler var olan finansal kaydı değiştirmez; kurala uymayan kayıtta durur. Sıra, ön denetim ve
  geri dönüş koşulları: [Docker](docs/canliya-alma.md), [paylaşımlı sunucu](docs/paylasimli-hosting.md).
  Yalnızca kodu eski sürüme almak yetmez: eski sürüm yeni şemaya transfer yazamaz.
- `finance:ledger:check` göçten önce kart göçünü durduracak kesim gününü de gösterir.
- Düzeltildi: `finance:ledger:check`, borç ve kredi tabloları gelmeden önceki bir sürümden yükseltirken
  hata verip duruyordu. Artık olmayan tablonun kuralını atlar ve bunu yazar.
- Resmî tatil tablosu bitmeden bir yıl önce `finance:ops:check` ve `finance:hosting:check` uyarır
  ([ADR 0073](docs/adr/0073-kart-dongusu.md)).
- Düzeltildi: kur sayfası İngilizcede ve eski Next.js arayüzünün Hesaplar ile Nakit akışı sayfaları dar
  ekranda yana taşıyordu.

### Kapatılan teknik borçlar
- Rapor API'si kırılım tutarlarını metin olarak da döndürür (`amounts`, `income_amounts`, `expense_amounts`); eski sayı
  alanları durur.
- Düzeltildi: Bütçe hızı, ileri tarihli harcamayı bugün harcanmış sayıyordu.
- Düzeltildi: "Kredi faizi" kategorisi dil değişince ikinci kez oluşuyordu; reddedilen kredi boş
  kategori bırakabiliyordu.
- API durum iletileri kullanıcının dilindedir; `code` alanları değişmedi.
- Bütçesi silinmiş kategorideki devir kuralı silinebilir. Denetim kaydı süzgeci bütün kayıt
  türlerini kabul eder. OpenAPI, senaryo değişikliğinin koşullu alanlarını doğru gösterir.

### Finansal doğruluk
- Düzeltildi: SMS önizlemesi açıkken aynı harcama ekstreyle ya da elle eklenince SMS onu ikinci kez
  yazıyordu. Artık hiçbir şey yazılmaz ve kullanıcıya yeniden sorulur. API: önizleme `as_of` döndürür,
  `POST /sms/commit` onu alır ([ADR 0021](docs/adr/0021-sms-ile-kayit.md)).
- Düzeltildi: kart taksiti, aynı anda süren içe aktarmayla kilitlenince o gün yazılmıyor, ertesi güne
  kalıyordu. Artık hemen yeniden denenir.
- Düzeltildi: Hesabı silinen otomatik birikim planı sessizce yalnız katkı yazan plana
  dönüşüyordu. Artık durur ve bildirir. Bağı olan hesap silinmez, arşivlenir
  ([ADR 0045](docs/adr/0045-otomatik-birikim-niyeti.md)).
- Düzeltildi: Ekstrede aynı gün iki aynı harcama varsa ve biri kayıtlıysa ikincisi de
  tekrar sayılıyordu; kredi ödemesi satırları yanlış eşleşebiliyordu. Kesin olmayan
  satır artık kullanıcıya sorulur ([ADR 0046](docs/adr/0046-ekstre-eslesmesi.md)).
- Düzeltildi: Düzenli kuralın yazdığı ödeme bankadan başka gün ya da zamlı tutarla gelince
  gider iki kez yazılıyordu. Ekstre ve SMS artık bu kaydı tanır; tutar farklıysa kaydı
  düzeltmek, ayrı eklemek ya da atlamak sorulur ([ADR 0053](docs/adr/0053-duzenli-kayit-eslesmesi.md)).
- Düzeltildi: Banka ödemeyi kuralın gününden önce çekince kural aynı ödemeyi ikinci kez
  yazıyordu. Ekstre ve SMS satırı artık sıradaki tekrarı kapatır
  ([ADR 0054](docs/adr/0054-bekleyen-odemeler.md)).
- Düzeltildi: Nakit akışı kayıtsız ayı sıfır harcama sayıyordu; hesabı olmayan para
  birimindeki borçları ve arşivli hesaptaki krediyi göstermiyordu
  ([ADR 0047](docs/adr/0047-nakit-akisi-verisi.md)).
- Düzeltildi: Yenilenemeyen altın ve döviz fiyatı bugünün fiyatı gibi kullanılıyordu.
  Değer artık "yaklaşık" diye işaretlenir ([ADR 0048](docs/adr/0048-fiyat-tazeligi.md)).
- Düzeltildi: Limiti aşılan devreden bütçede kullanılabilir tutar yanlış görünüyordu;
  genel bakış ile bütçeler sayfası aynı limiti kullanır.
- API: `moves_money`, `needs_accounts` (birikim); `as_of`, `uncertain`, 409
  `import_stale` (ekstre); `has_account`, `history_months`, `expected_expense`
  (tahmin); `recurring`, `recurring_updates` (ekstre), `action: correct` (SMS). Yeni istek
  alanları isteğe bağlıdır.

### Abonelikler ve faturalar
- Tutarı her ay değişen faturalar gerçek tutarını bekler; tutarı kullanıcı girer ya da
  ekstre ve SMS tamamlar ([ADR 0054](docs/adr/0054-bekleyen-odemeler.md)).
- Yeni sayfa: düzenli giderlerin aylık ve yıllık yükü, fiyat geçmişi, zam uyarısı ve yeni
  fiyatı kurala tek tıkla yazma. Yılda bir gelen ödemeler de önerilir
  ([ADR 0055](docs/adr/0055-abonelikler.md)).
- Aboneliğe iptal için son gün yazılabilir (ücretsiz deneme, yenileme). Ödeme
  hatırlatmasıyla önceden haber verilir, takvimde görünür; "İptal ettim" kuralı durdurur
  ([ADR 0057](docs/adr/0057-iptal-gunu.md)).
- API: `cancel_by`, takvimde `cancel_by` olayı, `amount_varies`, `expected`, `recurring_rule_id`, `recurring_occurrence_on`,
  `recurring-rules/pending`, `occurrences/{gün}/pay|skip`, `subscriptions`. Öneride
  `frequency` artık `yearly` da olabilir.

### Yıl özeti
- Yeni sayfa ve API: seçilen yılın geliri, gideri, öne çıkan ayları, kategorileri ve en
  büyük harcamaları, önceki yılla kıyaslı ([ADR 0056](docs/adr/0056-yil-ozeti.md)).

### Güvenlik ve gizlilik
- Değişti: Şifre değişince ve iki adımlı doğrulama açılıp kapanınca web'de de API'de de
  öteki cihazların oturumu kapanır, işlemi yapan cihaz açık kalır
  ([ADR 0049](docs/adr/0049-oturum-kurali.md)).
- Gizlilik modu: bildirimlerdeki (eskiden kaydedilenler dahil), durum iletilerindeki ve
  SMS önizlemesindeki tutarlar sayfaya yazılmaz; düzenli işlem önerisi tutarı önceden
  doldurmaz ([ADR 0050](docs/adr/0050-gizlilik-sinirlari.md)).
- Uygulama günlüğüne tutar, açıklama, SQL değeri ve adres sorgusu yazılmaz.
- Dışa aktarma tek okuma görüntüsünden yapılır; dosya sürümü 2'dir, birikim planlarını ve
  kredi planını da içerir.
- Kredi, borç ve varlık silmede JavaScript çalışmıyorsa ayrı bir onay sayfası açılır.
- Gizlilik bildirimi uygulamanın gerçekten yaptığıyla eşleştirildi.

### API: yalnızca web'de olan modüller
- Eklendi: krediler, kişilerle borç, portföy, piyasa fiyatları, taksit denemesi, net
  varlık, senaryolar, mutabakat, bütçe dönemi ve devir kuralları
  ([ADR 0051](docs/adr/0051-modullerin-apisi.md)). Mevcut uçlar değişmedi.
- Düzeltildi: `+5`, `.5` ve `5.` biçimindeki tutar 500 hatası veriyordu; senaryo küçük
  harfli para birimini (`try`) kabul edip sonra okunamıyordu.

### Arayüz ve erişilebilirlik
- Düzeltme: yatay tablette ve dar pencerede yan sütun içeriği sıkıştırıyordu; kredi tablosu formun üstüne biniyor, tutarlar
  satır ortasında bölünüyordu. Yan sütun artık 1280 pikselden başlar, tablette içeriğin altında iki sütun olur.
- Değişiklik: dar ekranda özet kutuları tek satır; hesap, işlem, transfer, düzenli ödeme ve kural satırlarında ad kesilmez.
  Telefon uygulamasında işlem ayrıntısı iki satıra sığar.
- Düzeltme: API'de rakam olmayan kayıt numarası 500 yerine 404 döner.
- Düzeltildi: demo hesabında kredi kartına harcanandan fazla ödeme yazılıyor, kart borcu ₺0,00 görünüyordu. Kart borcu artık
  ekstre tutarı kadar ödenir.
- Düzeltildi: profildeki güvenlik listesi, iki adımlı doğrulama kapalıyken uyarı simgesinin yanında "açık" yazıyordu.
- Düzeltildi: takvimde beş haneli tutarlar 1280 piksel genişlikte kesiliyordu; hedefte uzun katkı notu kesiliyordu;
  tamamlanmış hedefte boş "Otomatik birikim" başlığı, telefonda klavye kısayolu ipucu görünüyordu.
- Bütün grafikler yenilendi: kılavuz çizgileri, eksende kısa tutarlar, fareyle, dokunarak ya da ok tuşlarıyla açılan
  değer kutusu. Nakit akışında o günün planlı kalemleri de görünür. Gelir ve gider her sayfada aynı renktedir
  ([ADR 0079](docs/adr/0079-grafik-ve-hareket.md)).
- Sayfa bölümleri, sütunlar ve doluluk çubukları kısa bir hareketle yerine oturur. Cihazda hareketi azalt açıksa hareket yoktur.
- Genel bakışta "Son 12 ay" grafiği gizlilik modunda artık hiç çizilmez; değerleri ekran okuyucu okur.
- Düzeltildi: koyu temada tarih alanının takvim simgesi görünmüyordu.
- Düzeltildi: Nakit akışı özet kartlarında uzun tutarlar İngilizcede kartın kenarına taşıyordu.
- Düzeltildi: Telefonda menü kısa ekrandan taşıyordu; odak artık menüde kalır ve
  kapanınca düğmeye döner. İşlem açıklaması telefonda iki satıra kadar görünür.
- Düzeltildi: İngilizce arayüzde dört metin ham çoğul biçimiyle görünüyordu.
- İkincil metin ve vurgu renginin tonu, karşıtlık AA sınırını geçecek kadar koyulaştı.
- Next.js: bütçe ve genel bakış para birimlerini toplamaz, devri ve gerçek dönemi
  gösterir; gizlilik modunda bildirim tutarları gizlenir.
- Testler: kritik akışlar ve bütün sayfalar gerçek tarayıcıda denenir; testler adında
  `test` olmayan veritabanında başlamaz.

### Docker'da Blade arayüzü
- Değişti: Docker kurulumu güncel Blade arayüzünü sunar; ayrı `web` kapsayıcısı yoktur.
  Next.js arayüzü `compose.next.yaml` ile eklenir
  ([ADR 0044](docs/adr/0044-docker-blade-arayuzu.md)).
- Yükseltme: bir kez `docker compose up -d --build --wait --remove-orphans`. Adresler ve
  veriler değişmez. Gizlilik adresi artık `.env.docker`'daki `PRIVACY_CONTACT` ile verilir.
- Güvenlik: Web sunucusu günlüğüne sorgu değerleri ve istek başlıkları yazılmaz; yalnızca
  `index.php` çalışır.
- Düzeltildi: `APP_KEY` üretmek için belgelenen Docker komutu çalışmıyordu.
- CI: arayüz varlıkları ayrı işte derlenir ve denetlenir; Docker işi iki arayüzü de dener.

### İşletim ve başarım
- Aylık özet ayın 1'inde gönderilemezse ayın 7'sine kadar tamamlanır; aynı özet iki kez
  gitmez. O ay kaydolan kullanıcıya önceki ayın özeti gönderilmez.
- Kuyruk işçisi denemeler arasında bekler (`--backoff=60,600`): e-posta sunucusu kısa süre
  kapalıyken bildirim kaybolmaz. İşçiyi kendi başlatanlar komutu güncellemelidir.
- `finance:ops:check`, üretimde e-postanın günlüğe yazıldığı kurulumu bildirir.
- Ekstre kaydı ve dışa aktarma belirgin biçimde hızlandı; genel bakış, eklenen bakiye ve
  tahmin için daha çok sorgu yapar ([ölçümler](docs/performance-report.md)).
- İş kuralı hataları İngilizce arayüzde İngilizce görünür (`resources/lang/*/errors.php`).
- `.env.example`: `FRONTEND_URL` Blade arayüzünün adresidir (`localhost:8000`).

### Borçlar
- Eklendi: Borçlar sayfası. Kredinin kalan borcu, bitişi, taksitlerin anapara ve
  faiz payı; kişilere verilen ve alınan borçlar, parça parça geri ödemeler
  ([ADR 0043](docs/adr/0043-borc-ve-krediler.md)).
- Kredi taksiti günü gelince hesaptan düşer; yalnızca faiz ve vergi gider sayılır.
- Ara ödeme ve erken kapama yazılır, son ödeme geri alınabilir.
- "Fazladan ödersem?" kaç ay ve ne kadar faiz kazanıldığını kayıt oluşturmadan gösterir.
- Kalan taksitler nakit akışına, takvime, hatırlatmalara ve net varlığa girer.
- API: işlemlerde `loan_id`; transferlerde `loan_id` ve `personal_debt_id`; takvim ve
  tahminde `loan`, `debt`, `receivable` türleri.

### Zekât
- Yeni: `/zakat` nisabı altının güncel fiyatıyla bulur, zekâta giren varlıklardan bir yıl içinde ödenecek borçları düşer ve zekâtı hesaplar.
  Kalemler tek tek katılır ya da çıkarılır. Günü gelen yıl kesinleşir; verilen zekât, fitre ve sadaka yazılır, kalan görünür.
  Veri dosyasının sürümü 20 ([ADR 0102](docs/adr/0102-zekat-takibi.md)).
- Yeni: zekât günü takvimde görünür; 15 gün önce ve o gün hatırlatılır. Verilen zekât, fitre ya da sadaka için hesap seçilirse aynı tutar
  o hesaptan gider de yazılır; kayıt silinince gideri de silinir. Veri dosyasının sürümü 21
  ([ADR 0103](docs/adr/0103-zekat-baglantilari.md)).
- API: işlemlerde `zakat_payment_id`, 409 `zakat_managed`, takvimde `zakat_due` türü.

### Maaş ve vergi dilimi
- Yeni: telefon uygulamasında aynı ekran (Menü, Maaş ve vergi dilimi): kayıt, düzenli gelire bağlama ve yeni neti onaylama.
  API: `GET /salary`, `PUT /salary/entries`, `PUT /salary/link`, `POST /salary/link/apply`. Ayarlar'daki hatırlatma açıklaması maaşı da sayar.
- Yeni: maaş düzenli gelire bağlanabilir. Nakit akışı, takvim ve harcama planı her ay hesaplanan neti tahmini olarak kullanır;
  düzenli gelirin tutarı yalnızca onayla değişir. Net değişince ödeme hatırlatmasıyla haber verilir. Veri dışa aktarma biçimi
  19 oldu ([ADR 0101](docs/adr/0101-maasin-duzenli-gelire-baglanmasi.md)).
- Yeni: `/salary` brüt maaştan yılın aylık netini, kesintileri ve üst vergi dilimine geçilen ayı gösterir. Zam, ikramiye ve iş
  değişikliği yazılabilir; iş değiştirene martta çıkabilecek fark vergiyi söyler. Yalnızca hesaptır, gelir kaydı açmaz. Veri dışa
  aktarma biçimi 18 oldu ([ADR 0100](docs/adr/0100-maas-ve-vergi-dilimi.md)).

### Borsa
- Yeni: telefonda takip listesi ve notu, borsa günleri, hesaplayıcılar, "Borsaya başlamadan önce" ve halka arz ile vergi
  rehberi. Takvimdeki borsa günü artık "Borsa günleri"ni açar ([ADR 0099](docs/adr/0099-borsa-telefon.md)).
- API: `GET/PUT /stocks/watches`, `GET/POST /stocks/days`, `GET /stocks/start`, `POST /stocks/calc`, `GET /stocks/dividend-limits`.
- Yeni: `/stocks/gunler` halka arzda talep toplamanın son gününü, temettü ve bilanço gününü senin yazdığın tarihle izler; takvimde
  görünür, hatırlatma açıksa önceden haber verilir.
- Yeni: `/stocks/rehber` halka arzın adımlarını, hisse kazancı ve temettüdeki vergiyi kaynaklarıyla anlatır.
- API: takvim olaylarına `stock_ipo`, `stock_dividend` ve `stock_report` türleri eklendi, tutarları null'dır. Veri dışa aktarma
  biçimi 17 oldu ([ADR 0098](docs/adr/0098-borsa-gunleri-ve-rehber.md)).
- Yeni: hisse takip listesi. Hisseler sayfasında "Takip et" ile eklenir, yanına not yazılır. Adet ve fiyat tutulmaz.
- Yeni: `/stocks/hesapla` kaldıraç ve teminat çağrısını, zarar durdurdaki kaybı, F/K, PD/DD ve temettü verimini, bedelli ve bedelsizin
  sonucunu senin yazdığın sayılarla hesaplar; hiçbir şey kaydetmez.
- Yeni: `/stocks/baslangic` borsaya başlamadan önce acil durum fonunu, geciken kart borcunu ve yakındaki ödemeleri gösterir.
- Yeni: lot, temettü, bedelsiz, bedelli, halka arz, taban ve tavan, takas günü kavramları; telefonda da görünür.
  Veri dışa aktarma biçimi 16 oldu ([ADR 0097](docs/adr/0097-borsa-takip-ve-hesaplayicilar.md)).

### Vadeli hesap
- Yeni: `/term-deposits` vadeli hesapları izler. Kalan gün, brüt getiri, vergi kesintisi ve eline geçecek net tutar görünür; vadesi
  dolan hesap yenilenir ya da kapatılır, erken bozulan hesapta bankanın ödediği tutar yazılır. Aynı bankadaki TL hesapların toplamı
  devlet güvencesi sınırını aşarsa uyarır. Veri dışa aktarma biçimi 14
  oldu ([ADR 0095](docs/adr/0095-vadeli-hesap.md)).
- Yeni: hesap seçilirse anapara o hesaptan çıkar, vade dolunca getirisiyle döner; yalnızca getiri gelir sayılır. Yenilerken para aynı
  hesaptan geçer, yeniden açınca ya da silince bu kayıtlar da geri alınır. Vadedeki anapara net varlığa, vade günü takvime ve
  hatırlatmalara girer. **Önceden eklenen vadeli hesaplar da net varlığa girer;** aynı parayı ayrıca varlık olarak tutuyorsan birini sil.
  Veri dışa aktarma biçimi 15 oldu ([ADR 0096](docs/adr/0096-vadeli-hesap-baglantilari.md)).
- Yeni: telefonda Vadeli hesap sayfası; hesap eklenir, düzeltilir, yenilenir, kapatılır, yeniden açılır ve silinir. Takvim, net varlık
  ve transferlerdeki satırlar bu sayfayı açar.
- API: `/term-deposits` ile `renew`, `close` ve `reopen` uçları.
- API: işlemlerde ve transferlerde `term_deposit_id`; 409 `deposit_managed` ve `deposit_linked`; takvimde ve net varlıkta `deposit` türü.

### Gün takibi
- Yeni: telefonda Menü > Gün takibi. Gün eklenir, düzeltilir ve silinir; dönemler web'deki gibi hesaba ya da portföye işaretlenir.
  Takvimden, net varlıktan ve transferlerden o sayfaya gidilir.
- API: `/savings-circles` uçları (liste, ekleme, düzeltme, silme, dönem, işaret, geçmişi işaretleme); `Idempotency-Key` eklemede desteklenir.
- Yeni: "Verdim" ve "Aldım" günü sorar ve istenirse parayı hesaba, altını portföye aynı anda yazar; gelir ve gider sayılmaz,
  geri alınca o kayıt da silinir. Kalan alacak ya da borç net varlığa, toplanma günleri takvime ve hatırlatmalara, TL ve dövizde
  verilecekler nakit akışına girer. Veri dışa aktarma biçimi 13 oldu ([ADR 0094](docs/adr/0094-gun-takibi-hesap-ve-net-varlik.md)).
- API: transferlerde `savings_circle_id` ve 409 `circle_linked`; takvimde `circle`, `circle_turn`, tahminde ve net varlıkta `circle` türü.
- Yeni: `/savings-circles` altın günü ve para gününü izler. Sıran, sıradaki toplanmada ne vereceğin, işaretlediğin dönemlere göre
  alacağın ya da borcun ve bugünkü TL karşılığı görünür. Yalnızca kayıttır; hesap bakiyesi değişmez, kimseye ileti gitmez. Veri
  dışa aktarma biçimi 12 oldu ([ADR 0093](docs/adr/0093-gun-takibi.md)).

### Kira beyanı hazırlığı
- Yeni: telefon uygulamasında kira beyanı. Evler, yıllık toplam, üç soru, iki yöntemle tahmin ve giderler; gider işlem ekranından da
  eklenir. Takvimdeki beyan ve taksit günleri bu sayfayı açar. Yazdırılabilir özet web'dedir.
- API: `/rent-tax` uçları.
- Düzeltme: API belgesindeki `/year-review` yıl sınırı her yılbaşı eskiyip CI'ı durduruyordu; sınır artık belgede sabit yazmaz.
- Yeni: evin gerçek giderleri elle ya da işlemden eklenir, götürü ve gerçek gider yan yana karşılaştırılır. Beyannamenin ve ikinci
  taksidin son günü takvimde ve hatırlatmada görünür. `/rent-tax/ozet` mali müşavir için yazdırılabilir özettir. Veri dışa
  aktarma biçimi 11 oldu ([ADR 0092](docs/adr/0092-kira-gercek-gider.md)).
- Yeni: `/rent-tax` sayfası konut kirasının yıllık toplamını, beyanname gerekip gerekmediğini ve götürü giderle tahmini gelir
  vergisini gösterir. Kira düzenli gelirden ya da kategoriden okunur, istenirse yıllık toplam elle yazılır; ortak evde pay
  uygulanır. 2026 ve 2027 tutarları vardır. Beyanname gönderilmez. Veri dışa aktarma biçimi 10 oldu
  ([ADR 0091](docs/adr/0091-kira-beyani.md)).

### Telefonda araç takibi
- Yeni: telefon uygulamasında araç takibi. Son günler, MTV taksitinin ödendi işareti, maliyet, tüketim ve son yakıt kayıtları;
  gider formunda litre ve kilometre. Takvimdeki araç günleri bu sayfayı açar.
- API: `/vehicles` uçları; `/transactions` `fuel_*` alanlarını alır ve `fuel` döndürür.

### Yakıt ve kilometre
- Yeni: gider formunda "Yakıt aldım" bölümü. Araç, kilometre ve litre yazılınca `/vehicles` sayfası 100 km'deki tüketimi,
  kilometre başına yakıtı ve projedeki bütün giderlerle kilometre başına maliyeti gösterir. Daha önceki kayıttan düşük
  kilometre kabul edilmez. Veri dışa aktarma biçimi 9 oldu ([ADR 0090](docs/adr/0090-yakit-ve-kilometre.md)).

### Araçlar ve son günleri
- Yeni: `/vehicles` sayfası aracın MTV, muayene, egzoz ölçümü, trafik sigortası ve kasko gününe kaç gün kaldığını gösterir.
  Bu günler takvimde görünür; MTV Ayarlar'da seçilen gün kadar, öbürleri 30 gün önce hatırlatılır. Araç bir sürekli projeye
  bağlanırsa aylık maliyeti oradan okunur; gider ikinci kez yazılmaz. Takvimin açıklaması yalnızca o ayda görünen türleri
  yazar. Veri dışa aktarma biçimi 8 oldu
  ([ADR 0089](docs/adr/0089-araclar-ve-son-gunleri.md)).

### Telefonda kira ve garanti
- Yeni: telefon uygulamasında kira artışı (tavan, istenen kirayı deneme, onayla yeni kiraya geçme) ve garanti ve iade takibi.
  Harcamadaki "Garantisini izle" ürünü ekler, takvimdeki kira, iade ve garanti günleri kendi sayfasını açar.
- API: `/rents` ve `/warranties` uçları.
- Düzeltme: telefon takviminde kira yenilemesi, iade, garanti ve abonelik iptal günleri de işaretlenir.

### Yeni kiraya geçiş
- Yeni: Kira artışı sayfasında denenen tutar tek onayla düzenli ödemeye geçer. Eski dönemin son ödemesi kaydedilmeden
  geçilmez, kaydedilmiş ödemeler değişmez. Geçiş yapılabilir olunca ayrıca hatırlatılır.
- Veri dosyası sürümü 7: kira sözleşmesine onaylanan son artış eklendi
  ([ADR 0088](docs/adr/0088-yeni-kiraya-gecis.md)).

### Kira ve garanti hatırlatması
- Yeni: kira yenilemesi, iadenin son günü ve garantinin bitişi takvimde görünür, e-posta ve bildirimle hatırlatılır. İade
  Ayarlar'da seçilen gün kadar, garanti 30, kira 35 gün önce; her gün için bir kez. Bildirim takvimi o günde açar.
- API: takvim olaylarına `rent_renewal`, `return_by` ve `warranty_end` türleri eklendi, tutarları null'dır
  ([ADR 0087](docs/adr/0087-kira-ve-garanti-hatirlatmasi.md)).

### Garanti ve iade takibi
- Yeni: `/warranties` izlenen ürünlerin iade ve garanti sürelerinde kalan günü gösterir. İnternetten alışta 14 günlük yasal süre
  kendiliğinden sayılır, tamirde geçen gün garantiye eklenir. Harcama sayfasındaki "Garantisini izle" formu dolu getirir
  ([ADR 0086](docs/adr/0086-garanti-ve-iade-takibi.md)).
- Veri dosyasının sürümü 6: garantisi izlenen ürünler eklendi.

### Kira artışı
- Yeni: `/rent` düzenli bir ödemeyi kira olarak işaretler; yenileme gününü, yasal tavanı ve en yüksek yeni kirayı gösterir.
  İstenen kira tavanla karşılaştırılır. Kiracı ve ev sahibi için çalışır. Oran saklanan TÜFE verisinden hesaplanır, veri yoksa
  elle yazılır; düzenli ödeme değişmez ([ADR 0085](docs/adr/0085-kira-artisi.md)).
- Resmî enflasyon verisi 14 yerine son 36 ay için çekilir. Veri dosyasının sürümü 5: kira sözleşmeleri eklendi.

### Kart borcundan çıkış planı
- Yeni: Kartlar'daki "Borçtan çıkış planı" kart borcunun hangi ay biteceğini ve ne kadar faiz ve vergi tutacağını gösterir:
  yalnızca asgari ödenirse ve ayda belli bir tutar ödenirse. Birden çok kartta iki ödeme sırası karşılaştırılır, tutar
  asgarilere yetmiyorsa en az gereken yazılır ([ADR 0084](docs/adr/0084-kart-borcu-plani.md)).
- Yeni: aynı sayfada borcun 12, 24, 36 ve 48 aya yapılandırılmış hâli. Aylık taksit ve borcun üstüne ödenen tutar
  gösterilir; başvuru süresi 17 Mart 2027'de bitince bölüm kendiliğinden kalkar.
- Yeni: telefon uygulamasında aynı ekran (Kartlar) ve `POST /cards/payoff` ucu.
- Yeni: "Bu planı izle" seçilen planı kaydeder. Her ay gerçek borç planla karşılaştırılır (plandasın, geridesin, borç bitti),
  sıradaki ödeme ve bugünkü borçla bitiş ayı yazılır. Harcama Planım kart için bütün ekstreyi değil, planın o ayki ödemesini
  ayırır. Web, telefon ve `GET`, `PUT`, `DELETE /cards/payoff-plan`. Veri indirme dosyasının sürümü 4 oldu.
- Düzeltme: kesimden sonra karta yapılan ödeme planda ikinci kez istenmez.

### Almadan önce dene
- Eklendi: Taksitli alışveriş yapılmadan denenebilir. Aylara göre yük, kart limiti,
  en düşük bakiye ve tek çekim/3/6/9/12 taksit karşılaştırması görünür; hiçbir
  kayıt oluşmaz ([ADR 0042](docs/adr/0042-taksit-denemesi.md)).
- Peşin fiyat yazılırsa vade farkı ve aylık faiz karşılığı gösterilir.
- "Aldım, kaydet" taksit formunu dolu açar.

### Devreden bütçeler
- Eklendi: Bir kategorinin bütçesinden kalan sonraki döneme geçebilir. Yalnızca
  artan ya da artan ve aşım seçilir; biriken tutara üst sınır konabilir
  ([ADR 0041](docs/adr/0041-devreden-butceler.md)).
- Bütçe satırında devrin hangi aydan ne kadar geldiği görünür.
- %80 ve %100 uyarıları devir dahil sınıra göre gelir.
- API: bütçelerde `rollover`.

### Altın ve döviz portföyü
- Eklendi: Portföy sayfası. Altın, gümüş ve döviz alış/satışları yazılır; eldeki
  miktar, ortalama maliyet, bugünkü değer, kâr ve zaman içindeki grafik görünür
  ([ADR 0040](docs/adr/0040-altin-doviz-portfoyu.md)).
- Tutar istenirse bir hesaptan düşer ya da hesaba girer; gider ve gelir sayılmaz.
- Portföy net varlığa kendiliğinden eklenir; değişim nedenlerinde "Altın ve döviz
  fiyatı" satırı var.
- API: transferlerde `portfolio_trade_id`; portföye bağlı transferin bir ucu boştur.

### Maaş gününe göre bütçe
- Eklendi: Bütçeler takvim ayı yerine maaş gününden maaş gününe sayılabilir.
  Hafta sonu ve resmî tatilde önceki ya da sonraki iş günü seçilebilir; maaşın
  erken yattığı tek dönem elle kaydırılabilir
  ([ADR 0039](docs/adr/0039-maas-gunune-gore-butce.md)).
- Gelir kayıtlarından maaş günü bulunup önerilir; kendiliğinden değişmez.
- API: bütçelerde `period`, ayarlarda `budget_start_day` ve `budget_start_shift`.
- Düzeltildi: Seçim alanına bozuk veri gönderilince form sayfası 500 veriyordu.
- Hızlandı: Bütçe toplamları para birimine göre süzülür; uyarı denetimi dönem kuralını
  bir kez okur.

### İşlem bölme
- Eklendi: Bir işlem kategorilere bölünebilir. Market fişindeki temizlik ya da
  ilaç kendi kategorisine ayrılır; kalan ana kategoride durur
  ([ADR 0038](docs/adr/0038-islem-bolme.md)).
- Genel Bakış, Raporlar, Bütçeler ve Enflasyon payları kendi kategorisinde sayar.
- API: işlemlere isteğe bağlı `splits` alanı.
- Hızlandı: İşlemlerde kategori süzgeci ve arama.

### Banka hesap mutabakatı
- Eklendi: Hesaplar sayfasından mutabakat. Bankadaki bakiye yazılır; kayıtlarla
  tutmuyorsa farkı kuruşu kuruşuna açıklayan olasılıklar (yansımamış, iki kez
  yazılmış, yanlış yazılmış) gösterilir
  ([ADR 0037](docs/adr/0037-banka-mutabakati.md)).
- Onaylanan bir kayıt sonradan değişirse ya da silinirse hangisi olduğu görünür.
- Hesaplar sayfasında yazılı "Mutabakat yap" bağlantısı var; "bankada yok"
  işaretlenenlerin toplamı karşılaştırmanın altında görünür.

### Hız ve sağlamlık
- Hızlandı: Genel Bakış, İşlemler ve Düzenli sayfaları çok kayıtlı hesapta
  3–7 kat daha hızlı. Düzenli ödeme araması başka kullanıcıların kayıtlarını
  taramıyor.
- Hızlandı: Senaryolar, ileri tarihli çok sayıda işlemde bellek sınırını
  aşmıyor.
- Düzeltildi: Merkez Bankası arşivi yanıt vermezse geçmiş kur görevi süre
  sınırını aşıyordu; tek bozuk bülten eski ayları durduruyordu.
- Düzeltildi: Adresteki çok büyük numara 500 yerine 404 verir.

### Net varlık
- Eklendi: Net varlık sayfası. Hesaplar, kartlar ve kalan taksitler kendiliğinden
  gelir; ev, araç, kredi gibi kalemler elle izlenir. 6, 12 ya da 24 aylık geçmiş
  ve değişimin nedenleri (tasarruf, değer, kur, yeni kalem) görünür
  ([ADR 0036](docs/adr/0036-net-varlik.md)).
- Eklendi: Günlük kur geçmişi. Geçmiş aylar o günün kuruyla çevrilir; eksik ay
  sonları Merkez Bankası arşivinden tamamlanır.
- Düzeltildi: Merkez Bankası'nın bağlantısı yavaşken yedek kur alınamıyordu.

### Finansal senaryolar
- Eklendi: Senaryolar sayfası. Büyük bir alışveriş, yeni bir aylık ödeme, işten
  ayrılma ya da maaş artışı gerçek kayıtlara dokunmadan denenir; sonuç mevcut
  planla yan yana görünür
  ([ADR 0035](docs/adr/0035-finansal-senaryolar.md)).
- Her gider için "en çok ne kadar" ve "en erken ne zaman" cevabı verilir.
- Hızlandı: Düzenli işlemlerin ileri tarihleri; takvim ve nakit akışı da
  yararlanır.

### Altın ve döviz kurları
- Düzeltildi: Hesaplar, Raporlar, Enflasyon, Nakit akışı ve Genel Bakış dar
  telefonlarda yana taşıyordu; yan menüde gereksiz yatay kaydırma çubuğu vardı.
- Düzeltildi: Zamanlayıcı durunca fiyatlar eskiyordu; açık sayfa artık fiyatı
  kendisi yenilettirir, görev de o dakikanın fiyatını alır.
- Güvenlik: Symfony 7.4.27 (16 Aralık 2026 duyurularındaki 25 açık).
- Eklendi: Kurlar sayfası; 6 altın türü, gümüş ve 9 dövizin alış, satış ve
  günlük değişimi. Genel bakışta ve giriş sayfasında kısa şerit. Açık sayfa
  dakikada bir kendiliğinden yenilenir
  ([ADR 0034](docs/adr/0034-altin-ve-doviz-kurlari.md)).
- Ücretsiz ve anahtarsız kaynak kullanılır; kesintide başlıca dövizler Merkez
  Bankası'ndan gelir. Hatalı görünen fiyat yazılmaz, eskiyen fiyatın yanında
  uyarı çıkar.

### Blade arayüzü ve paylaşımlı barındırma
- Eklendi: Arayüzün tamamı Laravel Blade ile de çalışır; sunucuda Node.js
  gerekmez. Next.js arayüzü şimdilik depoda duruyor.
- Eklendi: cPanel'e kurulum paketi (`scripts/paket.php`) ve kurulum denetimi
  (`finance:hosting:check`)
  ([ADR 0033](docs/adr/0033-paylasimli-barindirma.md),
  [rehber](docs/paylasimli-hosting.md)).
- Eklendi: Blade arayüzü ana ekrana kurulabilir; Android'in paylaş menüsünden
  gelen SMS tarayıcıda kalır, kullanıcı onaylamadan sunucuya gitmez.
- Paket PHP sürümünü yalnızca kendi klasöründe seçebilir (`--alt-php=83`);
  hesaptaki öteki siteler etkilenmez.
- PHP 8.3 desteği: uygulama 8.3 ve 8.4'te çalışır. Symfony paketleri 7.4'e
  (uzun süreli destek) alındı.
- Düzeltme: paylaşımlı sunucu paketi `http` adresini `https`'e yönlendirir.
- Düzeltme: alt klasörde (site.com/finans) yazı tipleri yükleniyor; kök adres
  içeren CSS paketlenmez.
- Düzeltme: tablolar sunucunun varsayılanına bakılmadan InnoDB olur; MyISAM
  varsayılanlı sunucuda kurulum yarıda kalıyordu.
- MariaDB 10.6 desteği testlerle doğrulandı. Düzeltme: `DB_CONNECTION=mariadb`
  seçilince `READ COMMITTED` yalıtımı uygulanmıyordu.
- `proc_open` kapalı sunucuda zamanlanmış görevler ve kuyruk çalışır; PDF ekstre
  yerine CSV ya da Excel istenir (PDF yalıtımsız okunmaz).
- Güvenlik: kullanılmayan imzalı dosya okuma/yazma rotaları kapatıldı; alt
  dizindeki kurulumda HSTS öteki alt alanları bağlamaz.

### Excel ekstresini içe aktarma
- Eklendi: İçe aktarma artık bankanın Excel (.xlsx) dosyasını doğrudan okur;
  önce CSV'ye çevirmek gerekmiyor
  ([ADR 0030](docs/adr/0030-excel-ekstre-ice-aktarma.md)).
- Tarih hücreleri (1900 ve 1904 sistemi), sayı hücreleri, gizli sayfalar ve
  zengin metin doğru okunur; dışa aktarılan Excel dosyası geri yüklenebilir.
- Güvenlik: sıkıştırma bombası, XXE, varlık genişletme ve yol aşımına karşı
  koruma; bozuk dosyadan yarım tablo alınmaz, dosya reddedilir.
- Eski .xls ve parolalı dosyalar için ne yapılacağını söyleyen mesaj.

### İşlemleri CSV ve Excel olarak dışa aktarma
- Eklendi: İşlemler sayfasında "Dışa aktar" menüsü; ekrandaki filtrelerle
  Excel (.xlsx) ya da CSV, satırlar eskiden yeniye, gider eksi tutarla
  ([ADR 0029](docs/adr/0029-islem-disa-aktarma.md)).
- Excel'de tarih ve tutar gerçek tarih ve sayı hücresi; başlık sabit, süzgeç
  açık. CSV Türkçe Excel'e göre noktalı virgüllü ve uygulamaya geri yüklenebilir.
- Güvenlik: CSV'de formül enjeksiyonuna karşı koruma, kullanıcı başına
  dakikada 6 indirme, 100.000 satır sınırı (aşılırsa dosya kesilmez, istek
  reddedilir), her indirme denetim kaydında.
- Hız: 50 bin işlem Excel'e ~0,6 sn, CSV'ye ~0,4 sn; bellek satır sayısıyla
  büyümez.
- İşlem listesinin tarih filtresi dizini kullanabilir hâle geldi.

### Düzenli ödeme önerisi kartı
- Düzeltme: dar ekranda kartın alt satırında yıl tek başına alt satıra düşüyordu;
  satır artık yalnızca bilgi parçalarının arasından kırılır.

### Enflasyon modülü: hız ve veri güvenliği
- İşlemlerin kullanıcı dizini kapsayan dizine genişledi; kişisel enflasyon
  sorgusu tablo yerine dizini okur. 50 bin işlemli kullanıcıda ~350 ms → ~60 ms,
  toplu bildirim ~1.020 ms → ~750 ms.
- Hesap penceresi TÜFE sürümüyle önbellekte; toplu bildirim yalnızca gideri okur.
- Değişmeyen TÜFE oranları yeniden yazılmaz, önbellek boşa düşmez; önbellek
  sürümü atomik artar.
- EVDS bir grup için oran döndürmezse görev hata verir (işletim uyarısı);
  gelen veri yine yazılır, eski veri silinmez.
- CSV'de aynı grup ve ay iki kez geçerse dosya reddedilir.

### EVDS TÜFE seri kodları
- Düzeltme: 2003 bazının grup kodları (`TP.FG.J0`…) EVDS'de artık veri
  döndürmüyordu; 2005'ten zincirlenmiş 2025=100 kodlarına (`TP.TUKFIY2025.*`)
  geçildi. Kodlar EVDS'nin seri listesinden doğrulandı; ortam değişkeniyle kod
  girme gereği kalktı.

### Kişisel enflasyon ([ADR 0028](docs/adr/0028-kisisel-enflasyon.md))
- Resmî TÜFE'nin grup bazında aylık değişimi TCMB EVDS'den otomatik çekilir
  ya da CSV ile yüklenir; TÜİK'in 2025 baz değişimine göre kod dönemi ayrılır.
- Enflasyon sayfası: harcama ağırlıklı kişisel enflasyon, resmî TÜFE ile
  karşılaştırma, aylık seyir, grup katkıları ve kategorinin TÜFE grubunu seçme.
- Alım gücü: dönem başı fiyatlarıyla gelir ve gider, gelirin reel değişimi.
- Hedeflerin vadedeki enflasyonlu karşılığı, gelecek ay için tek tıkla bütçe önerisi.
- Aylık enflasyon bildirimi (Ayarlar'dan kapatılabilir); hesap silmede ve
  veri dışa aktarmada yeni tablolar kapsanır.

### Görsel doğrulamada bulunanlar
- Düzeltme: ödeme hatırlatma penceresinin son günündeki ödeme atlanıyordu.
  Gün İstanbul gece yarısı olarak geliyor, kural tarihleri ise UTC gece
  yarısı olarak saklanıyordu; 3 gün sonraki ödeme pencereye girmiyordu.
- Bildirimler tıklanabilir: harcama uyarısı, kural önerisi, otomatik birikim,
  ödeme hatırlatması, bütçe uyarısı ve aylık özet ilgili sayfaya "Git" bağlantısı taşır; açılan bildirim
  okundu sayılır. API yalnızca uygulama içi yolları döndürür (`//`, `/\`,
  dış adres ve `javascript:` elenir).
- Bildirimler sayfasının açıklaması yeni bildirim türlerini de anıyor.

### Düzenli ödemeden kural önerisi ([ADR 0027](docs/adr/0027-duzenli-odemeden-kural-onerisi.md))
- Yeni kayıtla düzenli hâle gelen ödeme ve gelirler her sabah bulunur;
  "Tekrarlayan işlem olarak ekleyelim mi?" bildirimi, her seri için bir kez.
- Düzenli işlemler sayfasında "Ekle": kural tek tıkla, tutar ve ilk tarih
  kayıtlardan hesaplanarak kurulur.
- Gizlenen öneri artık sunucuda saklanır, her cihazda geçerlidir.
- Düzenli ödeme tespiti kullanıcı başına değil parti başına çalışır (300
  kullanıcıda 2.406 sorgudan 21'e).
- Ayarlar sayfasında "Düzenli işlem önerisi" (varsayılan açık).

### Olağandışı harcama uyarısı ([ADR 0026](docs/adr/0026-olagandisi-harcama-uyarisi.md))
- Yeni giderler 15 dakikada bir imleçle taranır (toplu içe aktarma dahil);
  kategorinin son 180 gününe göre ortanca ve MAD ile sıra dışı olanlar
  uygulama içi bildirimle uyarılır.
- Tekrarlayan işlem ve taksit sayılmaz; 7 günden eski tarihli gider uyarı
  üretmez; her işlem bir kez uyarılır.
- Ayarlar sayfasında "Olağandışı harcama uyarısı" (varsayılan açık).

### Hedefe otomatik birikim ([ADR 0025](docs/adr/0025-hedefe-otomatik-birikim.md))
- Her hedefe aylık plan: sabit tutar ya da önceki ayın gelirinin yüzdesi,
  seçilen günde ayrılır; istenirse kaynak hesaptan birikim hesabına transfer edilir.
- Tutar hedefte kalanı aşmaz, hedefe ulaşınca plan durur; bakiye yetmezse ay
  atlanır; hesap kullanılamaz olursa plan durur ve bildirim gelir.
- Bir ay bir kez: plan kilidi ve benzersiz çalışma kaydı; kaçırılan günler yakalanır.
- Hedefler sayfasında "Otomatik birikim" paneli, özet satırı, duraklat/sürdür.
- Denetim kaydı `immutable_date` tarihlerini de tek biçime getirir.

### Ödeme hatırlatıcı ([ADR 0024](docs/adr/0024-odeme-hatirlatici.md))
- Kart son ödemeleri ve kart dışı hesaplardan tekrarlayan giderler, seçilen
  gün kadar önce (kapalı, 1–7 gün; varsayılan 3) günlük tek özetle hatırlatılır.
- Taksitler ve kartla ödenen abonelikler ekstrenin içinde sayılır, ayrıca
  hatırlatılmaz; ödenmiş ekstre atlanır, kısmen ödenmişte kalan yazılır.
- Her ödeme bir kez: benzersiz kayıt, hata olursa iş yeniden dener.
- Ayarlar sayfasında "Ödeme hatırlatması" seçimi.

### İşletim ve otomasyon ([ADR 0023](docs/adr/0023-isletim-izleme-ve-saklama.md))
- Zamanlanmış görev ve kuyruk işi hataları sessiz kalıyordu: günlüğe
  yazılır ve yöneticiye (`OPS_ALERT_EMAIL`) saatte en çok bir e-posta
  gider. Kuyruk hatasının iletisi (adres taşıyabilir) yazılmaz.
- `finance:ops:check`: gecikmiş görev (zamanlayıcının durması dâhil),
  başarısız iş, takılmış bütçe uyarısı ve eski yedek; dış izleme için
  çıkış kodu. Yeni kurulumda yanlış alarm vermez.
- `finance:backup:check`: son tam yedek 26 saatten eskiyse uyarı.
- Görev kilitleri 24 saat yerine bir sonraki çalıştırmaya kadar sürer:
  çöken bir çalıştırma taksit ya da tekrarlayan işlem görevini bir gün
  durdurmaz.
- Aylık özet (kullanıcı, ay) başına bir kez gider; komut yeniden çalışsa
  ya da iş yeniden denense de.
- Saklama süreleri: okunmuş bildirim 180, okunmamış 365 gün; süresi
  dolmuş sıfırlama belirteçleri her gece silinir (`finance:prune`).
- CI: eylemler SHA'ya, imajlar özete sabitlendi; Dependabot (composer,
  npm, actions, docker); MySQL üretimle aynı 8.4; `master` çalıştırması
  iptal edilmez; süre sınırları ve haftalık çalıştırma.
- Yerel denetim: `composer check`, `npm run check`, commit öncesi kanca
  (`composer hooks`).

### Güvenlik (kimlik ve KVKK denetimi)
- Tek hesap binlerce IP'den denenebiliyordu: hesap başına saatte 30
  başarısız giriş, 10.'da sahibine e-posta; şifre sıfırlama kilidi
  kaldırır. Kayıtlı olmayan adres de aynı sayılır ve yine bir şifre
  özeti denetlenir: ne 429 ne yanıt süresi hesabın varlığını ele verir
  ([ADR 0014](docs/adr/0014-iki-adimli-dogrulama.md)).
- İki adımlı doğrulama kodu yeni belirteçlerle sınırsız taranabiliyordu:
  hesap başına 15 dakikada 10 yanlış kod, sonra 429 ve e-posta.
- "Mevcut şifre" isteyen uçlar ayrı sayılıyordu; ele geçirilmiş oturum
  uçları dolaşarak şifreyi tahmin edebiliyordu. Ortak sayaç: 15 dakikada
  5 yanlış şifrede bütün oturumlar kapanır.
- İki adımlı doğrulama açılınca diğer cihazlardaki oturumlar kapanır.
- E-posta değiştirme postası kullanıcının adını içeriyordu (başkasına
  oltalama metni gönderilebiliyordu); selamlama sabit, bir adrese 24
  saatte en çok 3 bağlantı
  ([ADR 0011](docs/adr/0011-e-posta-degisikligi-dogrulama.md)).
- API günlüğü tam adresi (`?search=…`) ve bütün gövdeyi (ad, e-posta,
  kural deseni) yazıyordu; yavaş sorgu günlüğü bağlı değerleri
  yazıyordu. Artık alan adları kalır, kişisel değerler yazılmaz
  ([ADR 0007](docs/adr/0007-sanctum-cerez-ve-token.md)).
- Profil fotoğrafındaki EXIF konum ve cihaz bilgisi yüklemede atılır;
  yön bilgisi korunur, bozuk dosya reddedilir.
- Hesap silme ve demo temizliği ekstre şablonlarını, SMS kalıplarını ve
  izlerini bırakıyordu; adresi taşıyan `failed_jobs` satırları da
  silinir. Başarısız işler 7 günde, süresi dolmuş belirteçler her gece
  temizlenir ([ADR 0015](docs/adr/0015-veri-disa-aktarma-ve-hesap-silme.md)).
- Dışa aktarma profil fotoğrafını, oturum ve API belirteci bilgisini de
  içerir (KVKK md. 11).
- Tehdit modelinde adı geçen her testin var olduğu bir testle denetlenir
  (`ThreatModelEvidenceTest`).

### Düzeltilenler (finansal bütünlük denetimi)
- Bütçe eşiği yarışı: aynı bütçeye eşzamanlı iki gider eşiği birlikte
  geçtiğinde uyarı yazılmıyordu. MySQL bağlantıları READ COMMITTED
  çalışır; iki bağlantılı deterministik testle kanıtlandı
  ([ADR 0005](docs/adr/0005-butce-uyarisi-outbox.md), `BudgetConcurrencyTest`).
- Bütçe uyarısı e-postası kuyruğa atılınca "gönderildi" sayılıyordu; hata
  outbox'a hiç dönmüyordu. Gönderim kuyruktaki işte eşzamanlı yapılır,
  hata yeniden denenir; son denemede takılan satır `failed` olur.
- "Bugün" UTC'ye göre hesaplanıyordu: Türkiye'de gece 00:00–03:00 arası
  bugün başlayan kural yazılmıyor, bugünkü alışveriş reddediliyor, ayın
  ilk gecesi rapor geçen ayı gösteriyordu. Tarih mantığı `BusinessDate`
  üzerinden Türkiye takvimine göre; günlük görevler Türkiye saatinde
  ([ADR 0022](docs/adr/0022-is-takvimi-ve-saat-dilimi.md)).
- İleri tarihli işlem bugünkü bakiyeye giriyordu. Bakiye bugüne kadardır;
  ileri tarihliler hesapta "Yaklaşan" olarak ve nakit akışı tahmininde
  kendi günlerinde görünür.
- Taksit işlemi elle silinip tutarı değiştirilebiliyordu (plan toplamı
  bozuluyordu): artık `409 installment_managed`.
- İşlem güncellemesi kilitten önceki eski kopyayla denetim kaydı
  yazıyordu; kilitli taze satır kullanılır.
- Yarıda kalan `Idempotency-Key` 24 saat boyunca 409 veriyordu; 10
  dakika sonra aynı gövdeli tek isteğe devredilir.
- Tekrar kuralı başka para birimli hesaba tutarsız taşınabiliyordu;
  kullanıcı başına kural sayısı ve takvim ayı sınırsızdı.
- Bütçesi olan kategori silinince 500 dönüyordu; artık 409.
- Varsayılan hesap arşivlenmiş "Ana hesap"a düşebiliyordu ve denetim
  kaydı yazılmıyordu.
- `finance:generate-recurring --date` geleceği ve taşan tarihi kabul
  ediyordu; aylık özetin `--month` seçeneği ayın 29–31'inde taşıyordu.

### Düzeltilenler (otomatik giriş denetimi)
- Hesaplar arası transfer ekstreden ikinci kez gider/gelir olarak
  giriyordu; önizleme artık onu tekrar sayar (`duplicate_reason: transfer`).
- Kartta öğrenilen şablonun yönü aynı başlıklı banka ekstresini ters
  çeviriyordu (bütün giderler gelir oluyordu); yön yalnızca aynı hesap
  türünde uygulanır ([ADR 0020](docs/adr/0020-ekstre-sablonlari-ve-pdf.md)).
- Taksitler düzenli ödeme önerisi olarak sunuluyordu.
- 20 satırdan uzun `;` ayraçlı dosya, açıklamasında virgül varsa yanlış
  bölünüyordu; "TL -45,90", "45,90- TL", "−45,90" gibi eksi yazımları
  artı okunuyordu ([ADR 0009](docs/adr/0009-ekstre-ice-aktarma.md)).
- Başlıksız dosyanın ilk satırı kayboluyor ve şablon adı olarak (kişisel
  veriyle) saklanıyordu.
- Tekrar eşleştirmesi tek geçişliydi: önceki günün satırı ertesi günün
  kaydını ±1 günle kapıyor, asıl satır yeni sanılıyordu. Önce aynı gün,
  sonra ±1 gün eşleşir.
- SMS iptali sunucuda yeniden aranıyordu: arada aynı tutarda başka bir
  harcama girilmişse kullanıcının onayladığı değil, o siliniyordu. İptal
  artık onaylanan harcamanın kimliğini taşır ve aynı kurallarla denetlenir.
  Taksitli alışverişin iptali "eşleşmedi" yerine planı gösterir
  ([ADR 0021](docs/adr/0021-sms-ile-kayit.md)).
- İçe aktarma satır başına model olayı, denetim sorgusu, bütçe kilidi ve
  günlük satırı yazıyordu; tek içe aktarma bütçe başına birden çok
  bildirim üretebiliyordu. Toplu yolda 2000 satır 10,5 s / 9.090 sorgudan
  ~1,2 s / 2.068 sorguya indi; bütçe başına tek bildirim; hesap ve
  kategori sahipliği Action'da da denetlenir.
- Formlarda "1.234,56" gibi Türkçe tutar "1.234.56" olarak gidip
  reddediliyordu; bütün tutar alanları aynı çözücüyü kullanır.
- İçe aktarma sayfasında hesap hızlıca değişince geç gelen eski önizleme
  yenisinin yerine geçebiliyordu.

### Eklenenler
- Arşivlenen hesap geri açılabilir (`POST /accounts/{id}/restore`,
  denetim kaydı `account.restored`); hesaplar sayfasında "Arşivdeki
  hesaplar" bölümü.
- SMS ile kayıt: banka SMS'i yapıştırılır ya da Android'de "Paylaş"
  menüsünden gönderilir; sınıf, tutar, kart, tarih, taksit ve işyeri
  okunur, önizlemede düzeltilip kaydedilir. Aynı bankanın sonraki SMS'leri
  öğrenilen kalıpla okunur. İptal SMS'i ilgili harcamayı siler; taksitli
  harcama kartta plan açar. Doğrulama kodu SMS'i reddedilir; SMS metni
  saklanmaz (kullanıcıya özel HMAC izi) ve günlüğe yazılmaz. Hesaba kartın
  son dört hanesi eklenebilir; işlemler kaynağını (`source`) taşır.
  Ekstre içe aktarma SMS'le girilen kaydı ±1 gün içinde tekrar sayar
  ([ADR 0021](docs/adr/0021-sms-ile-kayit.md), `SmsParserTest`,
  `SmsCaptureTest`, `scripts/sms-share.test.mjs`).
- Ekstre şablonları ve PDF ekstre: içe aktarma kart ekstresini PDF olarak
  da okur (metin parçaları konumlarından satır/sütuna dizilir, taşan
  açıklama birleşir, dönem borcu satırlarla karşılaştırılır). İçe
  aktarmada kullanılan sütun eşlemesi başlık parmak iziyle öğrenilir;
  aynı bankanın sonraki dosyası ayarsız açılır. Açıklamadaki "3/12"
  taksiti karttaki planla eşleşirse tekrar sayılır. `/import` sayfasında
  kayıtlı şablonlar listelenir. 2000 satırlık CSV önizlemesi 277 ms'den
  ~10–30 ms'ye indi (tarih biçimi yalnızca farklı değerlerde aranır)
  ([ADR 0020](docs/adr/0020-ekstre-sablonlari-ve-pdf.md), `PdfImportTest`,
  `StatementTemplateTest`).
- Kategori kuralları: açıklama (içerir / ile başlar / aynısı), tür, hesap
  ve tutar aralığına göre kategori ve temiz ad veren kurallar. İçe aktarma
  önizlemesinde ve kayıt fişindeki öneride geçmişten önce gelir; var olan
  kayıtlara önizlemeli ve toplu uygulanır. Yeni `/rules` sayfasında canlı
  deneme kutusu var. Eşleştirme kelime dizinlidir (2000 satır × 201 kural:
  3971 ms → 11 ms); toplu uygulama 500 kayıtta 2510 sorgu yerine 9 sorgu
  atar ([ADR 0019](docs/adr/0019-kategori-kurallari.md), `TransactionRuleTest`,
  `RuleMatchingTest`).
- Kredi kartı ve taksit takvimi: kart hesabına kesim günü, son ödeme günü
  ve limit; 2–36 taksitli alışveriş planı. Taksitler her gün
  `finance:post-installments` ile vadesinde yazılır (önceden borç
  yazılmaz), erken kapama, iptal ve silme desteklenir. Yeni `/cards`
  sayfası son/açık ekstreyi, kullanılabilir limiti ve 12 aylık taksit
  yükünü gösterir; takvim ve nakit akışı taksitleri ve kart son ödeme
  günlerini içerir. Demo verisine iki kart ve üç taksitli alışveriş
  eklendi ([ADR 0018](docs/adr/0018-kredi-karti-ve-taksit.md),
  `CreditCardTest`, `StatementCycleTest`, `InstallmentScheduleTest`).

### Değişenler
- Kart modülü hızlandı ve sağlamlaştı (ADR 0018, "Performans"):
  `transactions (account_id, date)` ve `transfers (to_account_id, date)`
  dizinleri; kart özeti ve son ödeme günleri tek "kart × gün" sorgusu ve
  önek toplamlarıyla hesaplanır (`CardLedger`). 5 kart, 60 plan, 20 bin
  işlemde kart özeti 135 ms / 21 sorgu → 56 ms / 8 sorgu, takvim 68 ms →
  34 ms; zamanlayıcı 108 taksitte 757 → 577 sorgu. Kalan taksit tutarı
  kapalı formülle hesaplanır. Kullanıcı başına en çok 300 aktif plan;
  `finance:post-installments --date` ileri tarih almaz; kategori sahipliği
  eylemde de denetlenir (`CardLedgerTest`).
- "Demoyu dene" artık beklemez: zamanlayıcı birkaç demo hesabını önceden
  hazırlar (`finance:demo-pool`, `DEMO_POOL_SIZE`), ziyaretçiye hazır hesap
  verilir. Küçük sunucuda bu 30–60 saniyelik bekleyişi kaldırır. Demo
  süresi hesabın ziyaretçiye verildiği andan sayılır (`DemoPoolTest`).
- 1 GB RAM'li sunucu için bellek katmanı (`compose.small.yaml`): MySQL
  ~470 MB yerine ~140 MB kullanır.

### Düzeltilenler
- Kategori önerisi Türkçe harf farklarını (ş/s, ç/c, ğ/g, ö/o, ü/u) ayırıyordu;
  "MİGROS ŞUBE" ile "MIGROS SUBE" artık aynı sayılıyor.
- Yalnızca taksit planının kullandığı kategori silinmeye çalışılınca 409
  yerine veritabanı hatası (500) dönüyordu.
- Uygulama ve ön yüz kapsayıcılarında sağlık denetiminin `wget` süreçleri
  zombi olarak birikiyordu; kapsayıcılar artık `init: true` ile çalışıyor.

### Düzeltilenler
- Sayısal hız sınırları tek sayacı paylaşıyordu: giriş sayfasındaki durum
  sorguları demo açma hakkını tüketiyor, ziyaretçi ilk denemede 429
  alıyordu; oturumlu kullanıcıda da sık uçlar parola/2FA sınırlarını
  yiyordu. Her sınır artık kendi önekiyle ayrı sayılıyor
  (`RateLimitIsolationTest`).

### Eklenenler
- Herkese açık sunucu için HTTPS ön kapısı (`compose.public.yaml`, Let's
  Encrypt) ve adım adım ücretsiz yayın rehberi ([docs/canliya-alma.md](docs/canliya-alma.md)).
- Yeni hesap açmayı kapatma (`REGISTRATION_ENABLED`): tanıtım sunucusu
  yalnızca demo hesabıyla çalışır.
- Ön yüzde istek başına nonce'lu içerik güvenlik politikası (CSP) ve CI
  denetimi (ADR 0017).
- `LICENSE`, `SECURITY.md`, bu değişiklik günlüğü.

## 2026-12-05

### Eklenenler
- Sızmış parola denetimi (Have I Been Pwned, k-anonimlik) ve KVKK
  gizlilik bildirimi (#27).
- Docker ile tek kaynaklı dağıtım, şifreli otomatik yedek ve geri yükleme
  provası (#26, ADR 0016).
- Veri dışa aktarma ve bekleme süreli hesap silme (#25, ADR 0015).
- Parola sıfırlama ve iki adımlı doğrulama (TOTP) (#24, ADR 0013–0014).
- Demo modu, güvenlik başlıkları, ADR'ler ve tehdit modeli (#23).
- Sağlamlaştırma: e-posta değişikliği doğrulaması, CSV sınırları, bütçe
  N+1, outbox kurtarma (#22).

## 2026-12-04

### Eklenenler
- Akıllı öneriler: kategori önerisi ve düzenli ödeme tespiti (#21).
- Takvim ve nakit akışı tahmini (#20).
- Hedef katkıları ve birikim hızı (#19).
- Tekrarlayan işlemler ve banka ekstresi (CSV) içe aktarma (#18).
- FinanceMaster 2.0 arayüzü: App Router, TanStack Query, Türkçe/İngilizce (#17).
- Finansal alan modeli: kuruş cinsinden tutar, hesaplar, transfer,
  idempotency, outbox, denetim kaydı (#16).
- `/api/v1`, tek tip yanıt zarfı, OpenAPI'den üretilen TS tipleri ve CI (#14).
- "Finans Defteri" arayüz tasarımı (#13).

### Değişenler
- Laravel 13'e yükseltme (#15).
- Güvenlik ve doğruluk düzeltmeleri (#12), uçtan uca çalışır hâle getirme (#11).

## 2026-06

### Eklenenler
- Sanctum ile SPA/token kimlik doğrulaması, yapılandırılmış günlük,
  alan test paketi, kategori sahipliği (IDOR) denetimi (#1–#10).
