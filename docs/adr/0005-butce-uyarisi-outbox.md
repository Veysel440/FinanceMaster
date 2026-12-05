# 0005 — Bütçe uyarıları için outbox, en az bir kez teslim

**Durum:** Kabul edildi (2026-12: "en fazla bir kez" yerine "en az bir kez")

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
- İşlem commit edildikten sonra `BudgetAlertRelay` gönderir. Her dakika
  çalışan `finance:deliver-budget-alerts` komutu gönderilemeyenlerin
  yedeğidir.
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

## Sonuçlar

- Geri alınan gider uyarı üretmez; uyarı sunucu çökse bile kaybolmaz.
- **Bilinen bedel:** gönderim başarılı olduktan hemen sonra, `sent`
  yazılmadan çökme olursa uyarı iki kez gidebilir. Finansal bir uyarıda
  kaçırmak, tekrardan daha kötüdür; bu yüzden "en az bir kez" seçildi.
- İlk sürüm satırı gönderimden önce `sent` yapıyordu ("en fazla bir kez").
  Çökmede uyarı sessizce kayboluyordu; 2026-12'de değiştirildi.

## Değerlendirilen alternatifler

- **Kuyruğa doğrudan iş atmak (`afterCommit` işi):** Kuyruk sürücüsü
  veritabanı değilse iş ile veri arasında yine pencere kalır.
- **Olay akışı (Kafka vb.):** Tek uygulamalı bir proje için fazla altyapı.

## Kodda

- `app/Services/BudgetService.php::recordCrossedThresholds`,
  `app/Services/BudgetAlertRelay.php`,
  `app/Console/Commands/DeliverBudgetAlerts.php`
- Testler: `tests/Feature/Api/BudgetOutboxTest.php`,
  `tests/Feature/Api/RecoveryTest.php` (çöken süreç, yavaş gönderici,
  deneme hakkının bitmesi)
