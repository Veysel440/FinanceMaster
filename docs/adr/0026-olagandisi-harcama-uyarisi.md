# 0026 — Olağandışı harcama uyarısı

**Durum:** Kabul edildi

## Bağlam

Kullanıcı bir kategoride alışkın olduğunun çok üstünde bir gideri (yanlış
girilmiş tutar, beklenmedik fatura, kart dolandırıcılığı) ancak ay sonunda
raporlarda fark ediyordu. Bütçe uyarısı yalnızca bütçesi olan kategoride ve
ay toplamına göre çalışır; tek bir sıra dışı gideri görmez.

Zorluklar:

- **Yollar çok:** giderler elle, SMS'ten ve içe aktarmayla yazılır. İçe aktarma
  toplu `insert` kullanır, model olayı tetiklemez.
- **Ölçü:** ortalama ve standart sapma, tek bir büyük harcamayla kayar; "normal"
  aralık hemen genişler.
- **Gürültü:** kira, abonelik ve taksit gibi planlı büyük tutarlar uyarı üretmemeli.
  Eski tarihli bir dökümü içe aktarmak da yüzlerce uyarı doğurmamalı.

## Karar

- **İmleçle tarama:**
  - `finance:scan-spending` her 15 dakikada yeni işlemleri birincil anahtar
    üzerinde ilerleyen bir imleçle (`scan_cursors`) okur. Kaynağı ne olursa
    olsun her satır bir kez görülür.
  - Son 5 dakikada yazılan satırlar okunmaz. Kimliği alınmış ama henüz commit
    edilmemiş bir satırın atlanmaması için tarama, kimlik sırasındaki ilk yeni
    satırda durur.
  - Zaman damgası yazılmamış satır oturmuş sayılır; yoksa tarama orada kalıcı
    olarak takılırdı.
  - İlk çalışmada imleç en son işleme konur: geçmiş, uyarı üretmez.
- **Adaylar:** son 7 günün (iş günü, ADR 0022) tarihli, kategorili giderleri.
  Kaynağı elle, SMS ya da içe aktarma olmalı. Tekrarlayan işlem ve taksit
  planlıdır: ne aday ne de geçmiş olarak kullanılır.
- **Ölçü:**
  - Aynı kullanıcı, kategori ve para birimindeki son 180 günün giderlerinden
    ortanca ve ortanca mutlak sapma (MAD) hesaplanır.
  - Gider şu üç koşulun hepsini sağlarsa olağandışı sayılır:
    1. en az 8 geçmiş gider vardır;
    2. tutar ortancanın en az 2 katıdır;
    3. değiştirilmiş z puanı `0,6745 × (x − ortanca) / MAD` 3,5'i aşar
       (Iglewicz–Hoaglin).
  - Hep aynı tutar harcanan kategoride MAD sıfırdır; taban olarak ortancanın
    %10'u alınır.
  - Varsayılan kategoriler kullanıcılar arasında ortaktır; geçmiş her zaman
    kullanıcıya göre ayrılır.
- **Bir kez:** `spending_alerts.transaction_id` benzersizdir. İşlem silinince
  uyarı kaydı da silinir.
- **Bildirim:** kullanıcı başına tarama başına tek uygulama içi bildirim (e-posta
  yok). Bildirimde kategori adı, tutar ve kategorinin ortanca tutarı bulunur.
  Kategori adındaki kontrol ve yön karakterleri atılır (ADR 0024).
- **Kimler:** ayarı açık (varsayılan açık), demo olmayan ve silinmeyi
  beklemeyen kullanıcılar. Ayar: `PUT /settings` → `spending_alerts`.
- **Saklama:** uyarı kaydı 180 gün tutulur (`finance:prune`). İmleç geri
  gitmediği için silinen kayıt yeniden uyarı üretmez. Hesap silinince hemen
  silinir (ADR 0015).

## Ölçüm

300 kullanıcı, kullanıcı başına 60 geçmiş gider; 1.500 yeni gider, 100 uyarı:

| Tur | Sorgu | Süre |
|-----|------:|-----:|
| 1. sürüm (kullanıcı başına geçmiş sorgusu, uyarı başına yazım) | 604 | 1,0–1,5 sn |
| Parti için tek geçmiş sorgusu; kategori adları ve önceki uyarılar tek sorguda; kullanıcı başına toplu yazım | 207 | 0,57 sn |
| Partinin bütün uyarıları ve bildirimleri iki toplu yazımla, tek işlemde | 9 | 0,36 sn |

- **Boş tarama:** 2 sorgu.
- **Toplu bildirim satırı:** Laravel'in veritabanı kanalının yazdığıyla
  birebir aynıdır; bu, testte karşılaştırılır. Bildirim olaylarını dinleyen kod
  yoktur.
- **Çakışma:** toplu yazım beklenenden az satır eklerse (eşzamanlı bir tarama
  bir uyarıyı almışsa) işlem geri alınır. Ardından kullanıcı kullanıcı, satır
  satır sahiplenilir; yalnızca alınabilenler bildirilir.

## Doğrulama

Korumalar tek tek bozularak testlerin düştüğü denetlendi: 32 mutasyonun 27'si yakalanıyor. Kalan beşi eşdeğer:

- **MAD tabanı:** "en az 2 kat" koşulu varken sonucu değiştiremez. Tutar ortancanın 2 katıysa tabanla bile z ≥ 0,6745 / 0,1 ≈ 6,7 > 3,5 olur. Taban yalnızca oran gevşetilirse işe yarar.
- **Parti sonu koşulu:** kaldırılınca döngü bir tur fazla döner; sonraki okumada oturmamış satır önde olduğu için hemen durur.
- **Geçmişte para birimi ve kullanıcı süzgeci:** gruplama anahtarı kullanıcıyı ve para birimini içerir. Süzgeç kalkınca yalnızca fazladan satır okunur; hiçbiri yanlış gruba karışmaz.
- **"Önceden uyarılan" ön elemesi:** kalkınca toplu yazım çakışır ve satır satır sahiplenme aynı sonucu verir. Eleme yalnızca hızlı yolu korur.
- **Hesap silinirken açık silme:** kullanıcı ve işlem yabancı anahtarları zaten siler.

## Sonuçlar

- Sıra dışı gider, kaynağı ne olursa olsun en geç yaklaşık 20 dakika içinde
  bildirilir.
- Yeni kategoride (8 giderden az geçmiş) uyarı yoktur. Bu, yanlış alarmı
  azaltmak için bilinçli bir tercihtir.
- Uyarı, sonradan değiştirilen tutarı yeniden değerlendirmez; yalnızca yeni
  işlemler taranır.

## Kodda

- Tarama ve ölçü:
  - `app/Services/Insights/SpendingAnomalies.php`
  - `app/Services/Insights/ClaimConflict.php`
- Komut ve bildirim:
  - `app/Console/Commands/ScanSpendingAnomalies.php`
  - `app/Notifications/SpendingAlertNotification.php`
- Ön yüz: Ayarlar sayfası, "Olağandışı harcama uyarısı"
- Testler: `tests/Feature/Console/SpendingAlertsTest.php`
