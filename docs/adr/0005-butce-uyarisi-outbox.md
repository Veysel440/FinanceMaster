# 0005 — Bütçe uyarıları için outbox, en az bir kez teslim

**Durum:** Kabul edildi (2026-12: "en fazla bir kez" yerine "en az bir kez";
gönderim kuyruğa taşındı, okuma yalıtımı READ COMMITTED)

**Sonradan değişenler (2026-12-27):** Bütçenin tutarı, ayı ya da kategorisi değişince eşik kayıtları silinir; aynı eşik yeniden bildirilebilir.

## Bağlam

Bir gider bütçenin %80 ya da %100 eşiğini geçince kullanıcıya bildirim
gider. İki tuzak var:

1. Bildirimi işlem içinde göndermek: işlem sonra geri alınırsa kullanıcı
   hiç olmamış bir harcama için uyarı almış olur.
2. Bildirimi işlemden sonra doğrudan göndermek: e-posta sunucusu o an
   kapalıysa uyarı kaybolur.

## Karar

- Eşik geçildiğinde `budget_alerts` tablosuna, gideri yazan **aynı DB
  işlemi içinde** `pending` bir satır yazılır (outbox). İşlem geri alınırsa
  satır da yoktur.
- İşlem commit edildikten sonra kuyruğa `DeliverBudgetAlerts` işi atılır
  (`afterCommit`); iş `BudgetAlertRelay` ile gönderir. Her dakika çalışan
  `finance:deliver-budget-alerts` komutu gönderilemeyenlerin yedeğidir.
- Bildirim `notifyNow` ile **eşzamanlı** gönderilir. Bildirim sınıfı
  `ShouldQueue` olduğu için `notify()` onu yalnızca kuyruğa atıyordu: satır
  `sent` oluyor, e-posta işçide başarısız olsa bile outbox bunu hiç
  görmüyordu. Gönderim zaten kuyruk işinde ya da zamanlayıcıda çalıştığı
  için isteği bekletmez.
- Eşik kararı bütçe satırı kilitlendikten sonra verilir. MySQL bağlantıları
  **READ COMMITTED** çalışır (`config/database.php`): REPEATABLE READ'de
  kilidi bekleyen ikinci gider, ilk okumasının eski görüntüsüyle toplamı
  hesaplıyor; iki eşzamanlı gider eşiği birlikte geçtiğinde uyarı hiç
  yazılmıyordu.
- Her eşik bir bütçe için bir kez kaydedilir. Tek işlemle birden çok eşik
  geçilirse yalnızca en yükseği bildirilir, diğerleri `skipped` olur.
- Teslim adımları:
  1. Koşullu UPDATE ile `pending → sending` sahiplenme ve `claimed_at`
     yazılır. Yalnızca güncellemeyi kazanan süreç gönderir.
  2. Başarıda `sending → sent`. Hatada `sending → pending`; deneme hakkı
     (5) bittiyse `failed` olur ve hata günlüğe yazılır.
  3. Süreç 1 ile 2 arasında çökerse satır `sending`'de kalır. 10 dakika
     sonra yeniden sahiplenilir.
  4. Sonucu yazarken `claimed_at` eşleştirilir. Çok yavaş bir gönderici,
     satırı bu arada sahiplenmiş yeni süreci ezemez.
  5. Son denemesinde çöken satır `sending`'de kalır ve hakkı bittiği için
     bir daha sahiplenilmez. Zamanlayıcı böyle satırları `failed` yapar ve
     günlüğe hata yazar; sessizce takılı kalmazlar.

## Sonuçlar

- Geri alınan gider uyarı üretmez; uyarı sunucu çökse bile kaybolmaz.
- **Bilinen bedel:** gönderim başarılı olduktan hemen sonra, `sent`
  yazılmadan çökme olursa uyarı iki kez gidebilir. Finansal bir uyarıda
  kaçırmak, tekrardan daha kötüdür; bu yüzden "en az bir kez" seçildi.
- İlk sürüm satırı gönderimden önce `sent` yapıyordu ("en fazla bir kez").
  Çökmede uyarı sessizce kayboluyordu; 2026-12'de değiştirildi.

## Değerlendirilen alternatifler

- **Yalnızca kuyruğa iş atmak (outbox olmadan):** Kuyruk sürücüsü
  veritabanı değilse iş ile veri arasında yine pencere kalır. Burada iş
  yalnızca hızlandırıcıdır; doğruluk kaynağı outbox satırıdır, iş kaybolsa
  da zamanlayıcı satırı bulur.
- **Eşik toplamını kilitli okumayla (`FOR SHARE`) almak:** Yalnızca bu
  sorguyu düzeltir, gider satırlarında aralık kilitleri ve kilitlenme
  (deadlock) riski getirir. READ COMMITTED bütün uygulama için daha
  öngörülebilir; uygulamada REPEATABLE READ'e dayanan bir okuma yok.
- **Olay akışı (Kafka vb.):** Tek uygulamalı bir proje için fazla altyapı.

## Kodda

- `app/Services/BudgetService.php::recordCrossedThresholds`,
  `app/Services/BudgetAlertRelay.php`, `app/Jobs/DeliverBudgetAlerts.php`,
  `app/Console/Commands/DeliverBudgetAlerts.php`, `config/database.php`
  (`isolation_level`)
- Testler: `tests/Feature/Api/BudgetOutboxTest.php`,
  `tests/Feature/Api/RecoveryTest.php` (çöken süreç, yavaş gönderici,
  deneme hakkının bitmesi), `tests/Feature/Api/FinancialIntegrityTest.php`
  (yalıtım düzeyi, kuyruk işi, e-posta hatası, son denemede takılan satır)
