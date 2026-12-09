# 0025 — Hedefe otomatik birikim

**Durum:** Kabul edildi

## Bağlam

Hedeflere katkı elle giriliyordu. Düzenli birikim yapan kullanıcı her ay aynı
katkıyı ve çoğu zaman aynı transferi (vadesiz → birikim hesabı) yeniden
giriyordu. Otomatik bir para hareketinin tuzakları:

- **Tekrar:** zamanlayıcı ya da kuyruk işi iki kez çalışırsa aynı ay iki kez ayrılmamalı.
- **Fazla ayırma:** hedefte kalandan fazlası ayrılmamalı; hedefe ulaşınca durmalı.
- **Eksi bakiye:** para taşınıyorsa kaynak hesap eksiye düşmemeli.
- **Bayat ayar:** plan kurulduktan sonra hesap arşivlenebilir, silinebilir, kullanıcı silinmeye alınabilir.

## Karar

- **Plan** (`goal_autosaves`, hedef başına bir tane):
  - Tutar türü: sabit tutar ya da önceki takvim ayının gelirinin yüzdesi (%0,01–100).
  - Ayın günü: 1–28.
  - İsteğe bağlı iki hesap: kaynak ve birikim hesabı. İkisi verilirse aynı tutar transferle de taşınır.
  - Hesaplar kullanıcının, aktif, kredi kartı olmayan ve hedefle aynı para birimindeki iki ayrı hesap olmalı.
  - Uçlar: `PUT /goals/{goal}/autosave` (kur, değiştir, `paused` ile duraklat/sürdür), `DELETE /goals/{goal}/autosave`. Geçmiş katkılar ve transferler kalır.
- **Gelir:** yüzde, çalışma ayından önceki takvim ayının hedef para birimindeki gelirinden hesaplanır. Kart hesaplarındaki "gelir" iadedir, sayılmaz.
- **Çalıştırma** (`finance:run-goal-autosaves`, her gün 06:00):
  - Komut vadesi gelmiş (`next_run_on <= bugün`), durdurulmamış, demo olmayan ve silinmeyi beklemeyen kullanıcıların planlarını kuyruğa atar.
  - Kaçırılan günler yakalanır: geç de olsa ay bir kez çalışır.
  - İş, plan satırını kilitler, sonra hedefi, sonra hesapları (kimlik sırasıyla, transferle aynı sıra).
  - Katkı, transfer, çalışma kaydı, planın sonraki günü ve uygulama içi bildirim tek DB işleminde yazılır.
- **Sonuçlar:**

  | Durum | Ne olur |
  |---|---|
  | `saved` | Tutar (hedefte kalanla sınırlı) ayrıldı; hesaplar varsa transfer edildi. |
  | `nothing` | Ayrılacak bir şey yok (gelir yok). Bildirim gitmez. |
  | `insufficient` | Kaynak bakiyesi (bugüne kadarki hareketler) yetmedi; ay atlanır, gelecek ay yeniden denenir. |
  | `account_unavailable` | Hesaplardan biri arşivlenmiş, silinmiş, kart ya da başka para biriminde; plan durur. |
  | `completed` | Hedefe ulaşılmış; plan durur. |

- **Bir ay bir kez:**
  - `goal_autosave_runs (plan, ay)` benzersizdir.
  - Plan son çalıştığı ayı (`last_period`) tutar. Gün değiştirmek ya da durdurup sürdürmek o ayı yeniden açmaz.
  - Aynı plan aynı gün iki kez çalıştırılırsa ikincisi vadesi gelmemiş planı görür.
- **Güvenlik:**
  - Çalıştırıcı, doğrulamayı atlayan (doğrudan veritabanına yazılmış) planı da reddeder: hesap sahipliği, kart, para birimi ve arşiv kilit altında yeniden denetlenir.
  - Hedef başlığı bildirime ve transfer açıklamasına girer; kontrol ve yön karakterleri atılır (ADR 0024).
- **Silme:** plan hesapla birlikte silinir (ADR 0015); çalışma kayıtları yabancı anahtarla gider.

## Ölçüm

600 plan (200 kullanıcı: transferli sabit, transfersiz sabit, yüzde):

| Tur | Sorgu | Plan başına |
|-----|------:|------------:|
| 1. sürüm | 9.402 | 15,7 |
| Kullanıcı kimliği işe verilir; kilitli hedefe katkı (ikinci kilit yok); para birimi kilitli hedeften; tek sorguluk bakiye | 7.202 | 12,0 |
| Kilitli hesaplarla transfer (ikinci kilit yok); günlük seçim kapsayan dizinden | 7.001 | 11,7 |

- **Kalan sorgular zorunlu:** kilitler, katkı/transfer/çalışma yazımı, denetim kayıtları ve bildirim.
- **Dizin:** günlük seçim `(paused_at, next_run_on, user_id)` dizininden okunur ("Using index"). Birincil anahtar taranmaz; günde planların ancak yaklaşık 1/28'i vadelidir.
- **Süre:** bu makinede 600 plan için 5,7–7,7 saniye arasında dalgalandı; turlar arasında belirgin bir fark ölçülmedi.

## Doğrulama

Korumalar tek tek bozularak testlerin düştüğü denetlendi: 43 mutasyonun 37'si yakalanıyor. Kalan altısı eşdeğer:

- **İstekte iki hesap kuralı ve hesap sahipliği:** bozulunca hedef hesaplarını denetleyen servis aynı alanda 422 verir.
- **Çalıştırıcıda eksik hesap denetimi:** kilitlenen hesap sayısı ikiden azsa plan zaten durur.
- **Transferde hesap sahibi denetimi:** hesaplar kullanıcıya göre kilitlenir.
- **"İşlem içinde çağrılmalı" koruması:** testler her zaman bir DB işleminin içinde çalışır; bu durum testte oluşturulamaz.
- **Hesap silinirken planın açıkça silinmesi:** hedef silinince yabancı anahtar zaten siler.

## Sonuçlar

- Düzenli birikim bir kez kurulur. Ay ay katkı ve transfer, denetim kaydıyla birlikte kendiliğinden yazılır.
- Otomatik transfer yalnızca kullanıcının seçtiği iki hesap arasında, bakiye yettiği kadar yapılır.
- Bildirim yalnızca uygulama içidir; e-posta gönderilmez.

## Kodda

- Servisler ve modeller:
  - `app/Services/Goals/GoalAutosaver.php`
  - `app/Services/Goals/GoalAutosavePlans.php`
  - `app/Models/GoalAutosave.php`
  - `app/Models/GoalAutosaveRun.php`
- Zamanlama ve bildirim:
  - `app/Jobs/RunGoalAutosave.php`
  - `app/Console/Commands/RunGoalAutosaves.php`
  - `app/Notifications/GoalAutosaveNotification.php`
- Kilitli varyantlar:
  - `RecordGoalContribution::addToLocked`
  - `CreateTransfer::createLockedInTransaction`
  - `AccountService::balanceOf`
- Ön yüz: Hedefler sayfası, "Otomatik birikim"
- Testler: `tests/Feature/Console/GoalAutosaveTest.php`
