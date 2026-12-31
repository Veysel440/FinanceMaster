# 0082. Mobil uygulama Expo (React Native) ile yazılır

- Durum: Kabul edildi
- Tarih: 2026-12-26

**Sonradan değişenler (2026-12-27):** Aşama 2 yazıldı. Oturum isteyen ekranlar `src/app/(uygulama)/` klasöründedir: tek
koruma bütün klasörü kapsar, yeni sayfa eklenirken listeye yazmak gerekmez. Ortak dosyalara takvim, taksit ve otomatik birikim
hesapları eklendi. `POST /goals` da tekrar korumasına alındı.
Aşama 3 ikiye bölündü; ikisi de yazıldı. Kredi, borç, portföy, net varlık, proje ve senaryo metinleri ile SMS ekranının
bir bölümü yalnızca `resources/lang` altında vardı: `mobile:texts` komutu onları telefon için üretir (madde 3).
Seçilen ekstre telefonda saklanmaz: bellekten gönderilir, iOS'un açtığı geçici kopya okunur okunmaz silinir. Dosya seçimi,
Expo'nun zaten kurduğu `expo-file-system` ile yapılır.
Aşama 4 yazıldı; bildirim ve kilidin kararları [ADR 0083](0083-anlik-bildirim-ve-uygulama-kilidi.md)'tedir. Oturumsuz ekranlar
artık üçtür: giriş, kayıt ve şifre isteme.
Aşama 5'in depodaki bölümü yazıldı (madde 9–12); hesaplar, kapalı test ve gönderim [rehberdedir](../magazaya-cikis.md).
Hiçbir aşamada yazılı olmayan hesap ve kart açma, düzeltme, kapatma ile hesaplar arası transfer de eklendi; yeni uç
gerekmedi. Kapatma mı silme mi olacağına sunucu karar verir. Farklı para birimleri arasında geçen tutar kullanıcıdan istenir
([ADR 0076](0076-doviz-bozdurma.md)). Hedef, portföy, kredi ve borç kaydına bağlı transfer listeden
silinmez, kendi kaydını açar.
Web'de olup telefonda olmayan dört bölüm eklendi (2026-12-29): harcama planı, acil durum fonu, finansal sağlık, içgörüler.
İçgörünün metnini sunucu yazar; tutar ve yüzdeyi gizlilik modunda telefon gizler. Telefonda henüz olmayan sayfaya (abonelikler,
gider sınıfları) giden içgörüde bağlantı gösterilmez; `notificationScreen` listesine ekran eklenince görünür.
İşlem araçları eklendi (2026-12-30): iade, kategorilere bölme, filtreler, dışa aktarma, mutabakat ve "Almadan önce dene".
Dışa aktarılan dosya bayt olarak alınır ve kullanıcının seçtiği klasöre yazılır; uygulamada kopyası kalmaz. Mutabakatta
farkı telefon yalnızca gösterir, tamamlamadan önce sunucu yeniden hesaplar.
Profil ve güvenlik, tercihler, yıl özeti, kurlar, hisseler ve borsa kavramları da eklendi (2026-12-30). Fotoğraf için ayrı paket
kurulmadı, ekstre için kullanılan dosya seçici açılır; iPhone'da bu yüzden Fotoğraflar değil Dosyalar gelir ve 2 MB'tan büyük
fotoğraf küçültülmez, reddedilir. İki adımlı doğrulamada karekod yerine anahtar ve doğrulayıcı uygulamayı açan bağlantı
gösterilir: telefon kendi ekranındaki karekodu okuyamaz.

## Bağlam

Uygulama App Store ve Google Play'de yayımlanacak. Web arayüzü telefonda çalışıyor, ama siteyi çerçeveye koyan bir uygulama
Apple'ın 4.2 maddesine ("yeniden paketlenmiş web sitesi") takılabilir ve telefonun güvenli deposunu, bildirimini,
biyometrik kilidini kullanamaz. API hazırdır: bütün modüller `/api/v1` altındadır ([ADR 0051](0051-modullerin-apisi.md)), telefon
için Bearer belirteci ([ADR 0007](0007-sanctum-cerez-ve-token.md)) ve tekrar koruması ([ADR 0004](0004-idempotency-key.md)) vardır.

## Karar

1. **Expo SDK 58, tek kod, iki platform:** `mobile/`. Seçilmeyenler: web görünümü kabuğu (yukarıdaki risk), Flutter (dil
   dosyaları, para hesabı ve API tipleri baştan yazılırdı), iki ayrı yerel uygulama (iki kat bakım).
2. **İş kuralı telefonda yazılmaz.** Bakiye, bütçe, rapor sunucudan gelir. Tutar metin olarak taşınır, ekranda tam sayı
   kuruşla işlenir.
3. **Ortak dosyaların kopyası yoktur.** Dil dosyaları, API tipleri ve hesap dosyaları (`money.ts`, `amountInput.ts`, `budget.ts`,
   `calendar.ts`, `installments.ts`, `autosave.ts`) Next.js istemcisinden `@shared/*` ile okunur. O dosyalar paket içe aktarmaz; aktarırsa mobil CI işi durur.
   Next.js istemcisinde olmayan bölümlerin metnini `php artisan mobile:texts`, `resources/lang` dosyalarından
   `mobile/src/messages/server.{tr,en}.json` dosyalarına yazar. Web metni değişip bu dosyalar yenilenmezse `MobileTextsTest` durur.
4. **Oturum:** belirteç iOS Anahtar Zinciri ya da Android Keystore'dadır, yedeğe ve başka cihaza taşınmaz. Android yedeği
   kapalıdır. 401 gelince bellek temizlenir ve giriş ekranı açılır.
5. **Finansal veri telefona yazılmaz.** Bağlantı yoksa ekran bunu söyler; eski bakiye güncelmiş gibi gösterilmez.
6. **Kayıt iki kez yazılmaz.** Form açılırken bir anahtar üretilir; yanıt kaybolur ve kullanıcı yeniden basarsa aynı anahtar gider.
7. **Mağaza sürümü şifresiz sunucuyla derlenmez** (`app.config.js`). SMS okuma izni istenmez: Google
   Play'de kısıtlı izindir, iOS'ta hiç yoktur; SMS yapıştırılarak eklenir.
8. **İşlem listesi `per_page` alır** (1–50, varsayılan 10). 10'luk sayfayla 121 kaydın sonuna inmek 13 istek
   sürüyordu; istek sınırı dakikada 120'dir.
9. **Uygulama kimliği `io.github.veysel440.financemaster`** iki mağazada aynıdır. Depo zaten herkese açık olduğu için yeni bir
   bilgi vermez; canlı sitenin alan adını kullanmak onu depoya yazmak olurdu. İlk yüklemeye kadar değiştirilebilir, sonra değişmez.
10. **İmza ve derleme EAS'tedir** (`mobile/eas.json`): iPhone paketi Mac olmadan derlenir, anahtarlar depoya ve bilgisayara inmez.
    Mağaza yüklemesi taslak olarak düşer, kendiliğinden yayımlanmaz.
11. **Gerçek derleme CI'da denenir** (`mobil-cihaz.yml`): Android ve iPhone uygulaması derlenir, benzeticide örnek hesapla gezilir;
    mağaza ekran görüntüleri buradan çıkar. Uzun sürdüğü için yalnızca derlemeyi etkileyen dosyalarda çalışır. Aynı iş, pakette
    beyanda olmayan bir izin (SMS, konum, rehber, depolama, reklam kimliği) varsa durur.
12. **İlk sürüm yalnızca telefon içindir** (`supportsTablet: false`). iPad desteği ayrı ekran görüntüsü ve deneme ister; sonradan
    eklenebilir.

## Aşamalar

| # | Kapsam |
|---|---|
| 1 | Giriş, iki adımlı doğrulama, demo, özet, işlemler, hesaplar, ayarlar (yazıldı) |
| 2 | Bütçe, hedef, düzenli ödeme, takvim, nakit akışı, kart ve taksit, rapor (yazıldı) |
| 3a | Kredi, kişiyle borç, portföy, net varlık (yazıldı) |
| 3b | Senaryo, proje, bildirimler, SMS yapıştırma, içe aktarma, enflasyon (yazıldı) |
| 4 | Kayıt, parola sıfırlama, hesap silme ve veri indirme, biyometrik kilit, anlık bildirim (yazıldı; bildirim, mağaza hesapları açılınca denenecek) |
| 5 | Mağaza: uygulama kimliği, imza, ekran görüntüleri, beyanlar (yazıldı); kapalı test (mağaza hesapları açılınca) |

## Mağaza koşulları (resmî sayfalar, 2026-12-26)

- Apple: yıllık 99 USD. Para yönetimi uygulamasını hizmeti sunan kurumun göndermesi beklenir (3.2.1 viii); bireysel hesap
  reddedilebilir, göndermeden önce App Review'a sorulmalıdır. Hesap açılabiliyorsa uygulama içinden silinebilmelidir (5.1.1 v).
- Google Play: bir kez 25 USD. Yeni bireysel hesap, yayından önce en az 12 kişiyle 14 gün kesintisiz kapalı test yapar. Finansal
  özellik ve veri güvenliği beyanı zorunludur.
- Google, hesap silmenin web'den de istenebildiği herkese açık bir adres ister: `/hesap-silme`.
- Ayrıntı, kaynaklar ve doldurulacak formlar: [mağazaya çıkış rehberi](../magazaya-cikis.md).

## Sonuçlar

- Next.js istemcisi artık yalnızca eski arayüz değildir: ortak dosyaları mobil de kullanır, silinmeden önce taşınmalıdır.
- Paket sürümlerini Expo SDK belirler; Dependabot `mobile/` için yalnızca güvenlik güncellemesi açar.
- Hesap sunucudadır: telefon rapor kıyasını, bütçe gidişini, "Fazladan ödersem?" sonucunu ve hedef tahminini hesaplamaz, API'den
  hazır alır. Web ile aynı servisler çalışır, sayılar ayrışamaz.
- Yalnızca web'de kalan küçük farklar: işlem satırında bölünen payların dökümü, takvimin en yoğun haftası, başka bir ayın bütçe
  dönemini taşımak, kategorinin kullanımda olduğu bilgisi. Telefon önceki bütçeleri yalnızca süren döneme kopyalar. Günün neti
  telefonda yüklenen kayıtlardan tam sayıyla toplanır; gün sonraki sayfada sürüyorsa yazılmaz.
- Yazılan aşamalar tarayıcı önizlemesinde denendi ve iki platformun JavaScript paketi derlendi. **Gerçek telefonda ya da
  benzeticide henüz çalıştırılmadı**; ilk benzetici denemesi `mobil-cihaz.yml` ilk kez çalışınca yapılır.

## Kodda

`mobile/src/api/client.ts`, `mobile/src/auth/`, `mobile/src/app/`, `mobile/tests/`; `ExportMobileTexts`, `MobileTextsTest`; `IndexTransactionRequest`; CI: `mobile` işi, `mobil-cihaz.yml`; `mobile/cihaz/`
