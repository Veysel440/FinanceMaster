# 0006 — Yalnızca eklenebilir (append-only) denetim kaydı

**Durum:** Kabul edildi

## Bağlam

Bir finans uygulamasında "bu kayıt ne zaman, kimin isteğiyle, neyden neye
değişti?" sorusunun cevabı olmalıdır. Hem kullanıcının kendi geçmişini
görmesi hem de bir hata ya da kötüye kullanım sonrası inceleme için.

## Karar

- Hesap, işlem, transfer, bütçe, hedef, kural ve kullanıcı olayları
  (`user.email_changed`, `user.demo_started` …) `audit_logs` tablosuna
  yazılır. Her satırda: kullanıcı, eylem, konu türü ve kimliği, önceki ve
  sonraki değerler, istek kimliği (`X-Request-Id`) ve IP vardır.
- Kayıt, değiştirdiği veriyle **aynı DB işlemi içinde** yazılır. İşlem geri
  alınırsa denetim satırı da kalmaz; kayıt olmadan değişiklik de olmaz.
- Model düzeyinde güncelleme ve silme yasaktır: `updating` ve `deleting`
  olayları istisna fırlatır. Bu koruma **uygulama katmanındadır**;
  veritabanına doğrudan erişen biri satırları değiştirebilir. Bu yüzden
  kayıt "değiştirilemez" değil, "yalnızca eklenebilir"dir (tehdit modeli
  §5, madde 5).
- Kullanıcı yalnızca kendi kayıtlarını görür (`GET /audit-log`).

## Sonuçlar

- Her para hareketinin izi vardır; istek kimliği ile uygulama günlüğüne
  bağlanabilir.
- **Bilinen sınır:** yasak model katmanındadır. Veritabanı kullanıcısı
  doğrudan SQL ile silebilir. Kurtarılamaz bir iz gerekiyorsa ayrı bir
  yalnızca-ekleme hedefine (WORM depolama, ayrı veritabanı kullanıcısı)
  akıtılmalıdır.
- Hesabın bütün verisiyle silinmesi (`AccountEraser`: kullanıcının kendi
  silme isteği ve demo temizliği) denetim kaydını bilinçli olarak sorgu
  düzeyinde siler. Bu, model yasağının tek istisnasıdır; gerekçesi
  [ADR 0015](0015-veri-disa-aktarma-ve-hesap-silme.md)'tedir.

## Kodda

- `app/Models/AuditLog.php`, `app/Services/AuditLogger.php`
- Testler: `tests/Feature/Api/AuditLogTest.php`
