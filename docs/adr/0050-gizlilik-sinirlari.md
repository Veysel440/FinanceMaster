# 0050. Tutarların ekrandan, günlükten ve dosyadan çıkışı

- Durum: Kabul edildi
- Tarih: 2026-12-22

## Bağlam

Gizlilik modu tutarları maskeliyordu ama bildirim, durum iletisi ve SMS
önizlemesi gibi hazır cümlelerde tutar sayfaya yazılıyordu. Uygulama günlüğü
tutar ve açıklama içeriyor, veritabanı hatası SQL'i değerleriyle yazıyordu. Dışa
aktarma ise dakikalar sürerken değişen veriyi okuyor, dosyanın bölümleri
birbirini tutmayabiliyordu.

## Karar

1. **Ekran:** Gizlilik modunda tutar HTML'e hiç yazılmaz. Hazır cümleler çizimde
   `PrivateText` ile maskelenir; kayıt biçimi, API ve e-posta değişmez.
   Kaçırmaktansa fazla gizlenir. Ayrık tutulanlar: düzeltme formunun kendi
   alanları, kullanıcının yazdığı metinler, oranlar (tasarruf oranı hariç) ve
   piyasa fiyatları. `PrivacyLeakTest` oturum isteyen bütün sayfaları tarar.
2. **Günlük:** Finans günlüğü yalnızca kimlik ve değişen alanın adını yazar.
   Veritabanı hatası SQLSTATE kodu ve değersiz SQL ile, adres sorgusuz yazılır.
   İstisna izlerinde bağımsız değişkenler kapalıdır.
3. **Dışa aktarma:** Bütün bölümler tek bir REPEATABLE READ okuma görüntüsünden
   okunur. Yalıtım düzeyi yalnızca bu işlem için değişir; genel ayar READ
   COMMITTED kalır. Dosya `version` taşır (şimdi 2). Kullanıcı verisi tutan yeni
   bir tablo dosyaya eklenmez ya da gerekçesiyle dışarıda bırakılmazsa test kırılır.
   Parola, belirteç, iki adımlı doğrulama anahtarı ve oturum içeriği yazılmaz.

## Sonuçlar

- Uzun dışa aktarma, bittiği ana kadar InnoDB'de eski satır sürümlerini tutar.
- Günlükten tutar okunamaz; bir kaydı incelemek için kimliğiyle veritabanına bakılır.
