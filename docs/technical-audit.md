# Teknik denetim

Tarih: 2026-12-22. İncelenen sürüm: `cd11c3b`. Bulgular kaynak kodda ve yalıtılmış
veritabanında doğrulandı. İlgili belgeler: [finansal tutarlılık](financial-integrity.md),
[başarım](performance-report.md), [kalan borç](remaining-technical-debt.md),
[SaaS hazırlığı](saas-readiness.md), [tehdit modeli](tehdit-modeli.md).

## Yapı

Modüler tek parça Laravel uygulaması. `Http` (web ve API denetleyicileri) →
`Actions` ve `Services` → modeller. Para tamsayı kuruştur (`App\Domain\Money\Money`);
bakiye saklanmaz, hareketlerden hesaplanır. Yazan işlemler hesapları kimlik
sırasıyla kilitler. Yalıtım düzeyi READ COMMITTED'dir. Mikroservise ya da ayrı
bir ön yüze geçmeyi gerektiren bir sorun bulunmadı.

## Doğrulanan bulgular

P0: veri kaybı, finansal tutarsızlık ya da kritik gizlilik. P1: yanlış sonuç ya da
önemli risk. P2: sınırlı etki. P3: iyileştirme.

| # | Düzey | Bulgu | Düzeltme | Kanıt |
|---|-------|-------|----------|-------|
| 1 | P0 | Hesabı silinen otomatik transfer planı, para çekmeden hedefe katkı yazmaya devam ediyordu | Niyet saklanır, plan durur ([ADR 0045](adr/0045-otomatik-birikim-niyeti.md)) | `GoalAutosaveIntentMigrationTest`, `AccountLinksTest` |
| 2 | P0 | Kurala, plana ya da borca bağlı hesap silinince bağ sessizce kopuyordu | Bağlı hesap arşivlenir | `AccountLinksTest` |
| 3 | P0 | Ekstrede aynı günkü ikinci aynı harcama "tekrar" sayılıp atlanıyordu | Bire bir eşleşme ([ADR 0046](adr/0046-ekstre-eslesmesi.md)) | `ImportMatchingTest`, `ImportConcurrencyTest` |
| 4 | P0 | Gizlilik modunda bildirim, durum iletisi ve SMS önizlemesi tutarı sayfaya yazıyordu | Çizimde maskeleme ([ADR 0050](adr/0050-gizlilik-sinirlari.md)) | `PrivacyLeakTest` |
| 5 | P0 | Web sunucusu günlüğü şifre sıfırlama belirtecini, uygulama günlüğü tutarları ve SQL değerlerini içeriyordu | Sorgusuz erişim günlüğü, değersiz hata günlüğü | `LogPrivacyTest`, `docker/duman-testi.sh` |
| 6 | P1 | İki adımlı doğrulama ve şifre değişikliği web ile API'de farklı oturumları kapatıyordu | Tek kural ([ADR 0049](adr/0049-oturum-kurali.md)) | `SessionPolicyTest` |
| 7 | P1 | Nakit akışı kayıtsız ayı sıfır sayıyor, bazı borçları göstermiyordu | [ADR 0047](adr/0047-nakit-akisi-verisi.md) | `CashflowDataTest` |
| 8 | P1 | Yenilenemeyen fiyat güncelmiş gibi kullanılıyordu | "Yaklaşık" işareti ([ADR 0048](adr/0048-fiyat-tazeligi.md)) | `NetWorthPageTest`, `PortfolioPageTest` |
| 9 | P1 | Dışa aktarma sürerken değişen veri dosyanın bölümlerini birbirinden ayırabiliyordu; bazı tablolar dosyada yoktu | Tek okuma görüntüsü, kapsam testi, sürüm 2 | `DataExportSnapshotTest`, `DataExportTest` |
| 10 | P1 | Next.js bütçe ve genel bakışı farklı para birimlerini kayan noktayla topluyor, devri yok sayıyordu | Birim başına tamsayı toplam | `scripts/money.test.mjs` |
| 11 | P1 | Docker eski Next.js arayüzünü sunuyordu | [ADR 0044](adr/0044-docker-blade-arayuzu.md) | `docker/duman-testi.sh` |
| 12 | P1 | Testler ortam değişkeniyle gerçek veritabanına yönlenebilir, `RefreshDatabase` onu silebilirdi | Adında `test` olmayan veritabanında test başlamaz | `tests/TestCase.php` |
| 13 | P1 | `+5`, `.5`, `5.` gibi tutarlar doğrulamadan geçip 500 hatası veriyordu | `Money` aynı biçimleri okur | `MoneyTest` |
| 14 | P2 | Aylık özet, zamanlayıcı ayın 1'inde duruyorsa hiç gitmiyordu | Ayın 7'sine kadar tamamlanır | `MonthlySummaryTest` |
| 15 | P2 | Kuyruk üç denemeyi beklemeden tüketiyordu | Denemeler arasında 1 ve 10 dakika | `compose.yaml`, `routes/console.php` |
| 16 | P2 | Kredi, borç ve varlık silme yalnızca JavaScript onayına bağlıydı | Sunucuda onay sayfası | `ConfirmDeletionTest` |
| 17 | P2 | Telefonda menü kısa ekrandan taşıyor, odak arkadaki sayfaya kaçıyordu | Kaydırma, odak döngüsü | `tests/browser/flows.test.mjs` |
| 18 | P2 | İngilizce arayüzde dört metin ham çoğul biçimiyle, iş kuralı hataları Türkçe görünüyordu | `trans_choice`, `lang/*/errors.php` | `PluralTextTest` |
| 19 | P2 | Küçük harfli para birimiyle açılan senaryo, sonraki her okumada 500 hatası verdirirdi | Yalnızca tanımlı birimler | `ScenarioApiTest` |
| 20 | P2 | Ekstre içe aktarma, SMS ya da düzenli kural kaydıyla kilitlenince istek 500 ile düşebilirdi (bu denetimdeki kilit değişikliğinin yan etkisi) | Yeniden deneme | `ImportConcurrencyTest` |
| 21 | P3 | İkincil metnin karşıtlığı AA sınırının altındaydı (en düşük 3,77) | Üç renk tonu ayarlandı (en düşük 4,53) | hesaplandı |

20 numaralı bulgu ile ekstre eşleşmesindeki iki eksik, değişikliklerin bağımsız
incelemesinde bulundu ve düzeltildi.

## Doğrulanamayan ya da sorun çıkmayan başlıklar

- **Eksik dizin:** 100 bin işlemde sorgu planları incelendi; bakiye ve toplam
  sorguları kapsayan dizin kullanıyor. Yeni dizin eklenmedi.
- **Önbellekte kullanıcılar arası sızıntı:** Kişisel anahtarların hepsi kullanıcı
  kimliği taşıyor; ortak anahtarlar yalnızca TÜFE verisi.
- **Eşzamanlı transfer, bütçe uyarısı ve birikimde çift kayıt:** Mevcut yarış
  testleri MariaDB'de geçti; yeni bir açık bulunmadı.
- **Kullanıcı verisine izinsiz erişim (IDOR):** Var olan ve yeni uçlarda bulunmadı.

## Arayüz ve API kapsamı

Tablo 2026-12-22 denetimindendir. Sonradan eklenenler: harcama planı, acil durum fonu, finansal sağlık,
içgörüler, abonelik analizi, yıl özeti, gider sınıfları ve projeler Blade ile API'dedir, Next.js'te yoktur.
Hisse listesi yalnızca Blade'dedir. Mobil uygulama genel bakış, işlemler, hesaplar (salt görüntüleme),
bütçe, hedef, düzenli ödeme, takvim, nakit akışı, kart, rapor, kredi, kişi borcu, portföy, net varlık, proje, senaryo,
enflasyon, bildirim, SMS yapıştırma, ekstre aktarma, kayıt, veri indirme ve hesap silmeyi kapsar
([ADR 0082](adr/0082-mobil-uygulama.md), [0083](adr/0083-anlik-bildirim-ve-uygulama-kilidi.md)).

| Modül | Blade | Next.js | API |
|-------|-------|---------|-----|
| Kayıt, giriş, iki adımlı doğrulama, demo | Var | Var | Var |
| İşlem, bölme, transfer, kategori | Var | Var | Var |
| Hesap, kart, taksit | Var | Var | Var |
| Taksit denemesi | Var | Yok | Yeni |
| Bütçe | Var | Var | Var |
| Devir ve maaş günü ayarı | Var | Yalnızca gösterir | Yeni |
| Hedef, otomatik birikim | Var | Var | Var |
| Tekrarlayan işlem, takvim, nakit akışı | Var | Var | Var |
| Ekstre, SMS, kurallar | Var | Var | Var |
| Kredi, kişilerle borç | Var | Yok | Yeni |
| "Fazladan ödersem?" | Var | Yok | Yok |
| Portföy, kurlar | Var | Yok | Yeni |
| Net varlık, senaryo, mutabakat | Var | Yok | Yeni |
| Rapor, enflasyon, bildirim | Var | Var | Var |
| Dışa aktarma, hesap silme, gizlilik modu | Var | Var | Var (gizlilik modu istemcinindir) |
| Uygulama olarak kurma, SMS paylaşma | Var | Var | – |

Blade ana arayüzdür. Next.js'i kaldırmak ayrı bir karardır: bu denetimde yalnızca
veri hataları düzeltildi, kaynak kodu ve Docker katmanı duruyor. Kaldırılırsa
kaybedilecek tek şey ayrı kökende çalışan bir istemcidir; bütün sayfaları Blade'de vardır.
Mobil uygulama ortak dosyaları (`@shared/*`) bu klasörden alır: kaldırmadan önce onlar taşınmalıdır.
