# 0024 — Ödeme hatırlatıcı

**Durum:** Kabul edildi

**Sonradan değişenler (2026-12-27):** Kredi taksiti, kişi borcu, alacak ve abonelik iptal günü de hatırlatılır ([ADR 0043](0043-borc-ve-krediler.md), [ADR 0057](0057-iptal-gunu.md)).

## Bağlam

Uygulama kart son ödeme günlerini ve tekrarlayan giderleri biliyor (takvim,
nakit akışı tahmini), ama kullanıcıya önceden haber vermiyordu. Kaçan kart
ödemesi faiz ve gecikme ücreti demektir. Hatırlatmanın üç tuzağı var:

- **Çift sayım:** taksitler ve kartla ödenen abonelikler zaten kart
  ekstresinin içindedir; ayrıca hatırlatılırsa kullanıcı aynı parayı iki
  kez görür.
- **Yanlış alarm:** ekstre kesimden sonra ödenmişse hatırlatma gürültüdür.
- **Tekrar:** pencere birkaç gün sürer; her gün aynı ödeme için e-posta
  gelmemelidir.

## Karar

- **Ayar:** `users.payment_reminder_days` — son ödemeden kaç gün önce
  (0 kapalı, 1, 2, 3, 5, 7; varsayılan 3). `PUT /settings` alanı isteğe
  bağlıdır; verilmezse değişmez.
- **Kaynaklar** (`App\Services\Planning\PaymentReminders`):
  - Kart ekstresi: son ödeme günü `[bugün, bugün + gün]` içinde olanlar
    (`CardOverview::dueDates`). Karta yapılan ödemeler en eski borçtan
    başlayarak düşülür ([ADR 0069](0069-kart-odeme-dagitimi.md)): tamamı ödenmişse hatırlatılmaz, kısmen
    ödenmişse kalan bildirilir. Açık dönemin tutarı tahmindir ve öyle
    yazılır.
  - Tekrarlayan gider: yalnızca kart dışındaki aktif hesaplardan, durdurulmamış
    kurallar; bugünden önceki (henüz yazılmamış) tekrarlar hatırlatılmaz.
  - Taksitler ve gelirler hatırlatılmaz.
- **Bir kez:** `payment_reminders (user_id, kind, ref_id, due_on)` benzersizdir.
  İş, gönderimden önce her kalemi `INSERT IGNORE` ile alır; alamadığını
  göndermez. Gönderim hata verirse alınan satırlar silinir, iş yeniden
  denenir. Bildirim kuyruğa ayrıca atılmaz: hata işin içinde görünür.
- **Günde bir özet:** kullanıcı başına tek bildirim (e-posta ve uygulama içi),
  yalnızca yeni kalemlerle. `finance:send-payment-reminders` her gün 08:30'da
  (Türkiye) çalışır.
- **Kimler:** hatırlatmayı açmış, demo olmayan, silinmeyi beklemeyen ve kesim
  günlü kartı ya da 7 gün içinde tekrarı gelen tekrarlayan gideri olan
  kullanıcılar. Komut her kullanıcının hangi kaynağı olduğunu seçerken öğrenir;
  iş olmayan kaynağı sorgulamaz.
- **Başlıklar:** hesap adı ve kural açıklaması kullanıcı girdisidir ve e-posta
  konusuna girer. Kontrol ve yön karakterleri (ör. U+202E) atılır, satır
  sonları birleşir, 60 karakterle sınırlanır.
- **Saklama:** defter 90 gün tutulur (`finance:prune`); hesap silinince hemen
  silinir (ADR 0015).

## Ölçüm

900 kullanıcı (600'ü uygun), sorgu sayısı:

| Tur | İlk gün | Sonraki gün |
|-----|---------|-------------|
| 1. sürüm | 4.202 | 4.202 |
| Tek defter, önceden hatırlatılanları tek okumayla eleme | 3.902 | 3.302 |
| Kaynak bayrakları, kategori adı yalnızca gerekince | 3.002 | 2.402 |

Kart ekstresinden düşülen ödemeler, tutarı hesaplayan aynı defterden okunur;
taksit planları yalnızca açık dönem varsa yüklenir.

## Doğrulama

Korumalar tek tek bozularak testlerin düştüğü denetlendi (27 mutasyon, 24'ü
yakalanıyor). Komut ve iş aynı kullanıcıları ayrı ayrı süzer; ikisi ayrı test
edilir (kuyruğa atılan işler ve işin kendisi). Eşzamanlı iki işin aynı kalemi
alamadığı, okuma ile yazma arasına satır sokularak denenir. Kalan üçü
eşdeğerdir:

- İşteki "ayar kapalı" denetimi: servis de 0 gün için boş liste döner (test edilir).
- Kategori adının toplu yüklenmesi: kaldırılırsa ad tek tek yüklenir; sonuç aynı,
  yalnızca sorgu sayısı artar.
- Hesap silinince defterin açıkça silinmesi: yabancı anahtar `cascadeOnDelete`
  ile zaten siler (ADR 0023'teki gibi).

## Sonuçlar

- Kart ödemesi en geç seçilen gün kadar önce, bir kez hatırlatılır.
- Hatırlatma geçmiş kayıt değildir: tutar sonradan değişse de aynı ödeme için
  ikinci bildirim gitmez.
- Bildirim metni Türkçedir (diğer bildirimler gibi).

## Kodda

- `app/Services/Planning/PaymentReminders.php`, `app/Jobs/SendPaymentReminders.php`,
  `app/Console/Commands/SendPaymentReminders.php`,
  `app/Notifications/PaymentReminderNotification.php`,
  `app/Services/Cards/CardOverview.php::dueDates` (`remaining_minor`, [ADR 0069](0069-kart-odeme-dagitimi.md))
- Ön yüz: Ayarlar sayfası, "Ödeme hatırlatması"
- Testler: `tests/Feature/Console/PaymentRemindersTest.php`
