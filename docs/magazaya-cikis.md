# Mağazaya çıkış rehberi

Telefon uygulamasını App Store ve Google Play'e koymanın adımları. Kurallar resmî sayfalardan 27 Aralık 2026'da okundu;
göndermeden önce bağlantılardan yeniden bakılmalıdır. Bu belge hukuki görüş değildir.

- Yapıştırılacak metinler: [magaza-metinleri.md](magaza-metinleri.md)
- Kararların nedeni: [ADR 0082](adr/0082-mobil-uygulama.md), [ADR 0083](adr/0083-anlik-bildirim-ve-uygulama-kilidi.md)

## 1. Depoda hazır olanlar

| Ne | Nerede |
|---|---|
| Uygulama kimliği `io.github.veysel440.financemaster` (iki mağazada aynı) | `mobile/app.json` |
| Derleme ayarları: `preview` (telefona doğrudan kurulan deneme), `production` (mağaza) | `mobile/eas.json` |
| Ad, açıklama, anahtar kelime, inceleme notu; Türkçe ve İngilizce | `docs/magaza-metinleri.md` |
| Play simgesi ve tanıtım görseli | `mobile/magaza/` |
| Ekran görüntüleri: gerçek uygulama benzeticide gezilir, 8 ekran, iki dil. Numarası 9 ve üstü olanlar denemedir, mağazaya konmaz | GitHub Actions → "Mobil cihaz" → `ekranlar-android`, `ekranlar-iphone` |
| Herkese açık gizlilik ve hesap silme sayfaları | `/gizlilik`, `/hesap-silme` (İngilizcesi: sonuna `?dil=en`) |

**Uygulama kimliği** mağazaya ilk yüklemeden sonra değişmez ve Play'de uygulamanın adresinde görünür. Başka bir kimlik
istenirse (ör. kendi alan adınla) ilk yüklemeden önce `mobile/app.json`, `mobile/cihaz/*.yaml` ve testteki değer birlikte değiştirilir.

## 2. Senin yapacakların, sırayla

### 2.1 Hesaplar

1. [Expo](https://expo.dev/signup) (ücretsiz): derlemeyi yapar, imza anahtarlarını saklar. Mac gerekmez.
2. [Google Play Console](https://play.google.com/console/signup) (bir kez 25 USD). Bireysel hesapta yasal adın, ülken ve
   geliştirici e-postan mağazada [herkese görünür](https://support.google.com/googleplay/android-developer/answer/13628312).
3. [Apple Developer Program](https://developer.apple.com/programs/enroll/) (yılda 99 USD). Ödemeden önce 3.2.1 (viii) riskini
   bil: para yönetimi uygulamasını finans kurumunun göndermesi beklenir. Hesap açılınca göndermeden önce
   [hazır soruyu](magaza-metinleri.md#applea-göndermeden-önce-sorulacak-soru) App Review'a yaz.

Google ile başlamak daha ucuzdur ve kapalı test 14 gün sürer; Apple'ın yanıtı bu arada beklenir.

### 2.2 Sunucu

Uygulama yalnızca `https://` adresle derlenir. Yayından önce sunucuda:

- [ ] Son sürüm kurulu ve göçler çalıştırılmış ([güncelleme](canliya-alma.md#9-güncelleme)): `/hesap-silme` ve bildirim uçları yenidir.
- [ ] `PRIVACY_CONTACT` dolu. Boşsa gizlilik ve silme sayfası iletişim adresi göstermez; iki mağaza da ister.
- [ ] E-posta gönderimi çalışıyor (şifre sıfırlama ve silme bildirimi).
- [ ] `REGISTRATION_ENABLED=true`. Kapalıysa mağazadan indiren kimse hesap açamaz.
- [ ] İnceleme için örnek kayıtlı, iki adımlı doğrulaması kapalı ayrı bir hesap. Demo hesabı yetmez: orada hesap silme kapalıdır.

### 2.3 Expo projesi

```powershell
cd mobile
npx eas-cli@latest login
npx eas-cli@latest init
```

`init` bir proje numarası verir. Gizli değildir; `mobile/app.json` içine `"extra": { "eas": { "projectId": "…" } }` olarak yazılıp
commit'lenir. Numara yazılınca Ayarlar'da anlık bildirim seçeneği de açılabilir hâle gelir (sunucuda `PUSH_ENABLED`).

Sunucu adresi iki ortama da yazılır; komut bir kez `production`, bir kez `preview` ile çalıştırılır:

```powershell
npx eas-cli@latest env:set --name EXPO_PUBLIC_API_URL --value https://SUNUCUN --environment production --visibility plaintext
```

EAS, `mobile/.env` dosyasını okumaz. Anlık bildirim için Firebase'in `google-services.json` dosyası expo.dev'de
`GOOGLE_SERVICES_JSON` adıyla **dosya** türünde değişken olarak yüklenir; kalan adımlar ADR 0083'tedir.

### 2.4 Kendi telefonunda deneme

```powershell
npx eas-cli@latest build --profile preview --platform android
```

Bitince çıkan bağlantı telefonda açılıp APK kurulur. İmza anahtarını EAS üretir ve saklar. Bağlantıyı bilen herkes APK'yı
indirebilir; paylaşma. Benzeticinin gösteremediği şunlara telefonda bak:

- [ ] Klavye açıkken alanlar ve düğmeler görünüyor, geri tuşu bir önceki ekrana dönüyor.
- [ ] Uygulama kapanıp açılınca oturum duruyor; çıkış yapınca giriş ekranı geliyor.
- [ ] Uygulama kilidi: yüz ya da parmak izi, vazgeçme, bir dakikadan uzun arkada kalma.
- [ ] Verimi indir ve işlemleri dışa aktar: klasör seçiliyor, dosya açılıyor. Ekstre aktarma: dosya seçiliyor.
- [ ] Profil fotoğrafı: dosya seçici açılıyor, JPG ve PNG yükleniyor, 2 MB'tan büyüğü uyarı veriyor.
- [ ] İki adımlı doğrulama: "Doğrulayıcı uygulamada aç" uygulamayı açıyor, kod kabul ediliyor, kurtarma kodları dosyaya yazılıyor.
- [ ] Hisseler: "Grafiği aç" tarayıcıda TradingView'i açıyor.
- [ ] Anlık bildirim: izin isteniyor, bildirim geliyor, dokununca doğru sayfa açılıyor.
- [ ] İnternet kapalıyken eski bakiye değil, bağlantı uyarısı görünüyor.

### 2.5 Google Play

1. Play Console'da uygulamayı aç: ad, varsayılan dil Türkçe, uygulama, ücretsiz.
2. Mağaza kaydı: metinler, `mobile/magaza/play-simge-512.png`, `mobile/magaza/play-one-cikan.png`, `ekranlar-android` görüntüleri
   (2–8 adet). İngilizce için ikinci kayıt eklenir.
3. "App content" beyanları: [3. bölüm](#3-beyanlar).
4. Mağaza paketi ve yükleme (Play hizmet hesabı anahtarını ilk seferde EAS sorar):

   ```powershell
   npx eas-cli@latest build --profile production --platform android
   ```

   ```powershell
   npx eas-cli@latest submit --profile production --platform android
   ```

   Yükleme iç test kanalına taslak olarak düşer; hiçbir şey kendiliğinden yayımlanmaz.
5. **Kapalı test:** 13 Kasım 2023'ten sonra açılan bireysel hesapta [en az 12 kişi, 14 gün kesintisiz](https://support.google.com/googleplay/android-developer/answer/14151465)
   testte kalmalıdır. Ayrılan kişinin günleri baştan sayılır: 12 değil 15–20 kişi çağır. Test edenler kendi hesabını açar.
6. Süre dolunca "Production access" istenir; inceleme çoğu kez yedi gün ya da daha kısadır.

### 2.6 App Store

1. App Review'ın yanıtını bekle.
2. Mağaza paketi ve yükleme:

   ```powershell
   npx eas-cli@latest build --profile production --platform ios
   ```

   ```powershell
   npx eas-cli@latest submit --profile production --platform ios
   ```

   Sertifika, profil ve bildirim anahtarını EAS üretir; Apple hesabınla giriş ister.
3. App Store Connect: metinler, `ekranlar-iphone` görüntüleri (büyük ekran 1320×2868, orta ekran 1206×2622; en çok 10'ar),
   gizlilik adresi `/gizlilik`, destek adresi `/gizlilik#contact`, inceleme hesabı ve notu.
4. [TestFlight](https://developer.apple.com/testflight/) ile birkaç kişiyle dene, sonra incelemeye gönder.
5. AB'de dağıtım için [satıcı (trader) durumu](https://developer.apple.com/help/app-store-connect/manage-compliance-information/manage-european-union-digital-services-act-trader-requirements/)
   beyan edilir. Seçim sana aittir; emin değilsen danış.

### 2.7 Sonraki sürümler

`mobile/app.json` içindeki `version` artırılır (ör. `1.0.1`); derleme numarasını EAS artırır. Mağaza metnine "yenilikler" yazılır.
Sunucu eski uygulamayla da çalışmalıdır: telefonlar hemen güncellenmez, API'den alan kaldırılmaz.

**İmza anahtarı** Expo hesabındadır. Hesaba erişim kaybolursa Android güncellemesi gecikir: Expo'da iki adımlı doğrulamayı aç,
`npx eas-cli@latest credentials` ile anahtarın bir kopyasını indirip parola yöneticinde sakla. Depoya koyma (`.gitignore` engeller).

## 3. Beyanlar

Aşağıdakiler kodun bugün yaptığına göredir. Yeni bir veri toplanır, izin istenir ya da dış hizmet eklenirse bu bölüm, mağazadaki
beyan ve gizlilik bildirimi birlikte güncellenir. "Mobil cihaz" iş akışı, Android paketinde SMS, rehber, konum, kamera, mikrofon,
depolama ya da reklam kimliği izni varsa durur.

### 3.1 Toplanan veriler

Hepsi hesaba bağlıdır. **İzleme (tracking) yoktur, reklam yoktur, veri satılmaz.** Barındırma, e-posta ve bildirim hizmetleri
veriyi bizim adımıza işler; [Google bunu paylaşım saymaz](https://support.google.com/googleplay/android-developer/answer/10787469).

| Veri | Google: Data safety | Apple: App Privacy | Zorunlu mu |
|---|---|---|---|
| Ad, e-posta | Name, Email address | Name, Email Address | Evet |
| Kullanıcı numarası | User IDs | User ID | Evet |
| İşlem, bakiye, borç, varlık, bütçe | Other financial info | Other Financial Info | Evet |
| Açıklama, kategori ve kişi adı, proje notu | Other user-generated content | Other User Content | Kullanıcı yazarsa |
| Profil fotoğrafı | Photos | Photos or Videos | Kullanıcı yüklerse |
| Banka ekstresi dosyası | Files and docs | Other User Content | Kullanıcı seçerse |
| Yapıştırılan SMS | SMS or MMS (ephemeral: evet) | Beyan edilmez: istek bitince kalmaz | Kullanıcı yapıştırırsa |
| Bildirim adresi | Device or other IDs | Device ID | Bildirim açılırsa |
| Değişiklik geçmişi, IP adresi, cihaz türü | Other actions | Other Data Types | Evet (güvenlik) |

- **Amaç:** Google'da App functionality ve Account management; son satırda Fraud prevention, security, and compliance. Apple'da App Functionality.
- **Aktarımda şifreli mi:** evet; şifresiz sunucuyla derleme durur.
- **Silinebilir mi:** evet. Uygulamada Menü → Ayarlar → Verilerin ve hesabın; web'de `https://SUNUCUN/hesap-silme`.
- **SMS:** Google anlık işlenen verinin yazılmasını zorunlu tutmaz; açıkça yazmak daha güvenlidir. Sunucuda metin değil, geri
  çevrilemeyen özeti kalır. Ekstre "ephemeral" değildir: dosya okunurken geçici olarak diske yazılır, satırlar 30 dakikaya kadar bekler.
- **Toplanmaz:** konum, rehber, reklam kimliği, kullanım istatistiği, çökme kaydı. Yüz ya da parmak izi telefondan çıkmaz.

### 3.2 Finansal özellikler (Google)

[Form herkes için zorunludur](https://support.google.com/googleplay/android-developer/answer/13849271) ve bütçe uygulaması için
ayrı bir seçenek yoktur. Önerilen: **Support services → Other**, açıklama olarak "Personal record keeping. No accounts, payments, loans,
trading or advice." Kredi, ödeme, yatırım ve "Financial advice" seçenekleri **işaretlenmez**: uygulama bunları sunmaz. Uygulamadaki
altın ve döviz portföyü kullanıcının elle yazdığı kayıttır, alım satım yapmaz.
Hisseler bölümü yalnızca kod ve ad arar, fiyat göstermez ([ADR 0081](adr/0081-hisse-yalnizca-izleme.md)). Google başka bir seçenek isterse
onun dediği geçerlidir; hisse bölümü sunucuda `STOCKS_ENABLED=false` ile kapanır.

### 3.3 Diğer sorular

| Soru | Yanıt |
|---|---|
| Reklam var mı | Hayır |
| Giriş gerekli mi (App access) | Evet; inceleme hesabı ve notu |
| Hedef yaş (Google) | 18 ve üzeri |
| İçerik derecelendirme, yaş derecesi | Şiddet, kumar, kullanıcılar arası iletişim yok; sorular tek tek yanıtlanır |
| Şifreleme (Apple) | Yalnızca işletim sisteminin HTTPS'i ve güvenli deposu: `usesNonExemptEncryption: false`. [Apple](https://developer.apple.com/documentation/security/complying-with-encryption-export-regulations) bunu genelde muaf sayar |
| Üçüncü tarafla giriş (Apple 4.8) | Yok; yalnızca kendi hesabı |
| Kategori | Finans / Finance |

## 4. Bilinen sınırlar

- iPad için ayrı düzen ve ekran görüntüsü yoktur; uygulama iPad'de telefon boyutunda açılır. Destek sonradan eklenebilir.
- Örnek kayıtların adları Türkçedir; İngilizce ekran görüntülerinde de öyle görünür.
- Şifre sıfırlama bağlantısı telefonun tarayıcısında açılır.
