# 0083. Anlık bildirim ve uygulama kilidi

- Durum: Kabul edildi
- Tarih: 2026-12-27

## Bağlam

Bildirimler yalnızca uygulama açılınca görülüyordu. Belirteç telefonun güvenli deposundadır, ama kilidi açık telefonu eline
alan uygulamayı da açabiliyordu ([tehdit modeli](../tehdit-modeli.md)). Sunucu paylaşımlı barındırmada da çalışır: Redis,
sürekli açık bağlantı ya da ek PHP paketi istenemez.

## Karar

### Anlık bildirim

1. **Expo'nun ücretsiz bildirim hizmeti kullanılır.** Sunucu tek adrese HTTPS isteği yollar; Expo iletiyi Apple'a ya da
   Google'a verir. Seçilmeyen: APNs ve FCM'e doğrudan bağlanmak (iki ayrı imza ve anahtar, paylaşımlı sunucuda HTTP/2 koşulu).
2. **İletide tutar, hesap, kategori ya da kişi adı yoktur.** Yalnızca bildirimin türü ("Bütçe aşıldı"), "Ayrıntıyı uygulamada
   gör." ve açılacak sayfa gider. Kilit ekranında ve aradaki üç şirkette finansal bilgi görünmez.
3. **Yeni bildirim türü yoktur.** Uygulama içi bildirim yazılınca telefona da haber gider; kullanıcının kapattığı tür zaten
   yazılmaz. Uygulamada okunmuşsa gönderilmez.
4. **Telefonun adresi oturuma bağlıdır** (`push_devices.personal_access_token_id`, silme zincirli). Çıkış, parola değişikliği
   ya da oturumun dışarıdan kapatılması adresi de siler: ayrı bir temizlik unutulamaz. Süresi dolmuş oturuma gönderilmez.
5. **Sessiz saatler:** Türkiye saatiyle 22.00–08.00 arasında yazılan bildirim sabah gider.
6. **Gönderim kuyruktadır.** Expo'nun "böyle bir telefon yok" yanıtında adres silinir; öteki hatalar işletmeciye bildirilir.
   Teslim makbuzu 20 dakika sonra okunur.
7. **Kapalı gelir** (`PUSH_ENABLED=false`). Sunucu kapalıysa, derlemede Expo proje numarası yoksa ya da hesap demoysa
   seçenek hiç görünmez ve dışarıya istek gitmez.

### Uygulama kilidi

8. **Doğrulamayı telefon yapar** (yüz, parmak izi, olmazsa ekran şifresi). Yüz ve parmak izi uygulamaya hiç gelmez; yalnızca
   "doğrulandı" yanıtı gelir. Ayrı bir uygulama şifresi yoktur: unutulur ve saklanması gerekir.
9. **Ne zaman sorulur:** saklı oturumla açılışta ve uygulama bir dakikadan uzun arkada kalınca. Şifreyle yeni giren
   kullanıcıya hemen ardından sorulmaz. Uygulama arkadayken ekran örtülür.
10. **Kilit ayarı telefona aittir:** çıkış yapınca kalır, sunucuya yazılmaz. Açmak ve kapatmak da doğrulama ister. Telefonda
    ekran kilidi kalmadıysa çıkış yapıp şifreyle girilir; kilit kendiliğinden açılmaz.

### Hesap

11. **Şifre sıfırlama uygulamada yalnızca istenir,** yeni şifre e-postadaki bağlantının açtığı web sayfasında belirlenir
    ([ADR 0013](0013-parola-sifirlama.md)). Uygulamaya açılan bağlantı, alan adının mağaza kaydıyla eşleşmesini ister (aşama 5).
12. **Veri dosyası uygulamada kopya bırakmaz:** bellekte tutulur, kullanıcının seçtiği klasöre yazılır.
13. **Oturumsuz ekranların dili** istekteki `locale` alanıyla gider; hata iletisi ve yeni hesap o dilde olur.

## Sonuçlar

- Expo, Apple ve Google bildirimin türünü ve saatini görür. Gizlilik bildirimi bunu yazar.
- Yayına açmak için gerekenler: Expo projesi (numarası `EAS_PROJECT_ID`), Android için Firebase projesi ve Expo'ya yüklenmiş FCM
  anahtarı, iOS için ücretli Apple hesabı ve APNs anahtarı.
- Android'in "son uygulamalar" görüntüsü örtüden önce alınabilir. Kesin çözüm ekran görüntüsünü tamamen yasaklamaktır;
  kullanıcının kendi görüntüsünü almasını da engellediği için seçilmedi.
- Uygulama kilidi, telefonu ele geçirip güvenli depoyu açabilen birine karşı koruma değildir; belirteç yine depodadır.
- Bildirim, Face ID ve klasör seçimi tarayıcıda ve Expo Go'da tam denenemez. **Gerçek telefonda henüz çalıştırılmadı.**

## Kodda

`PushDeviceController`, `PushDevice`, `SendPushNotification`, `CheckPushReceipts`, `ExpoPush`, `config/push.php`;
`mobile/src/push/`, `mobile/src/lock/`, `mobile/src/app/(uygulama)/verilerim.tsx`; `tests/Feature/Api/PushNotificationTest.php`,
`mobile/tests/hesap.test.mjs`
