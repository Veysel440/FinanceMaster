# 0027 — Düzenli ödemeden kural önerisi

**Durum:** Kabul edildi

## Bağlam

`RecurringDetector`, elle girilmiş kayıtlarda düzenli tekrar eden ödemeleri ve
gelirleri (abonelik, fatura, kira, maaş) zaten buluyordu. Ama öneriler yalnızca
kullanıcı `/recurring` sayfasını açınca görünüyordu ve kural ancak form
doldurulup kaydedilerek kuruluyordu. Gizlenen öneriler tarayıcıda tutuluyordu;
başka cihazda yeniden çıkıyordu.

Zorluklar:

- **Ölçek:** tespitçi kullanıcı başına 200 günlük kaydı okur. Bunu her gün
  her kullanıcı için çalıştırmak pahalı ve gereksiz: çoğu kullanıcının serisi
  değişmez.
- **Gürültü:** bir seri bir kez bildirilmeli. Gizlenen seri bir daha
  önerilmemeli; özellik ilk açıldığında geçmiş seriler toplu bildirim
  üretmemeli.
- **Güven:** tek tıkla kural kurulurken tutar, hesap ve kategori istemciden
  alınmamalı.

## Karar

- **İmleçle tarama:**
  - `finance:suggest-recurring` her gün 09:00'da (İstanbul) yeni işlemleri
    birincil anahtar üzerinde ilerleyen bir imleçle (`scan_cursors`) okur.
    Elle, SMS ve toplu içe aktarma aynı yoldan görülür.
  - Son 5 dakikada yazılmış ilk satırda durulur: kimliği alınmış ama henüz
    commit edilmemiş bir satır atlanmaz.
  - İlk çalışmada imleç en son işleme konur: var olan seriler bildirim
    üretmez, sayfada öneri olarak görünmeye devam eder.
- **Yalnızca dokunulan seriler:**
  - Yeni kayıtların (planlı olmayan, açıklamalı) seri anahtarları çıkarılır:
    hesap, tür ve normalleştirilmiş açıklama.
  - Tespitçi yalnızca bu kayıtların hesaplarında çalışır; bildirim yalnızca
    yeni bir kayıtla düzenli hâle gelen ya da süren seriler için gider.
  - Kurala bağlı tekrarlar ve taksitler seri sayılmaz.
- **Bir kez:** `recurring_suggestion_notices` tablosunda (kullanıcı, seri
  anahtarı) benzersizdir. Satır hem "bildirildi" hem "gizlendi" bilgisini taşır.
  Bildirilmiş ya da gizlenmiş seri bir daha bildirilmez.
- **Bildirim:** kullanıcı başına parti başına tek uygulama içi bildirim
  (e-posta yok).
  - Tek seri: "“Netflix” için her ay 199,99 TRY ödüyorsun. Tekrarlayan işlem
    olarak ekleyelim mi?"
  - Değişen tutar "yaklaşık" diye yazılır, gelir "geliyor" diye.
  - Açıklamadaki kontrol ve yön karakterleri atılır (ADR 0024).
  - Bağlantı: `/recurring#oneriler`.
- **Tek tıkla kural:** `POST /recurring-rules/suggestions/{key}/accept`.
  - İstemciden yalnızca 16 haneli seri anahtarı alınır.
  - Öneri sunucuda, kullanıcı satırı kilitliyken yeniden hesaplanır. Tutar
    (son üç kaydın ortancası), hesap, kategori ve ilk tarih (bir sonraki
    beklenen gün) kayıtlardan gelir.
  - Eşzamanlı iki tık iki kural açmaz: ikincisi seriyi kuralca kapsanmış
    bulur ve 404 döner.
  - Kural sınırı (300) ve denetim kaydı, normal kural oluşturmayla aynıdır.
- **Gizleme:** `POST /recurring-rules/suggestions/{key}/dismiss` gizlemeyi
  sunucuya yazar; artık her cihazda geçerlidir. Yalnızca kullanıcının o an
  görebildiği bir öneri gizlenebilir; rastgele anahtarlarla tablo
  şişirilemez.
- **Hız sınırları:** iki uç da 200 günlük kaydı tarar. Her birinin kendi
  sayacı var: dakikada 20 istek.
- **Kimler:** ayarı açık (varsayılan açık), demo olmayan ve silinmeyi
  beklemeyen kullanıcılar. Ayar: `PUT /settings` → `recurring_suggestions`.
  Sayfadaki öneri listesi ve tek tıkla ekleme ayardan bağımsız çalışır.
- **Saklama:** bildirilmiş ama gizlenmemiş seri kaydı 365 gün tutulur
  (`finance:prune`). Süre dolduğunda seri hâlâ kuralsızsa, yeni bir kayıtla bir
  kez daha önerilebilir. Gizlenen seri, hesap silinene kadar saklanır
  (ADR 0015).

## Ölçüm

300 kullanıcı; kullanıcı başına 3 seri ve 60 başka gider. 2.400 yeni kayıt,
900 öneri:

| Tur | Sorgu | Süre |
|-----|------:|-----:|
| 1. sürüm (kullanıcı başına tespit, model nesneleri, satır satır yazım) | 2.406 | 3,9 sn |
| Parti için tek tespit (dört sorgu, ham satırlar), yalnızca dokunulan hesaplar, toplu kayıt ve bildirim yazımı | 21 | 1,0 sn |
| Hesaplar birincil anahtarla okunur (iki IN listesinde MySQL yanlış dizini seçiyordu: 250 ms → 5 ms) | 21 | 0,54 sn |

- **Boş tarama:** 3 sorgu.
- **Bellek:** tespit en çok 200 kullanıcı için tek seferde yapılır.
- **Çakışma:** toplu yazım beklenenden az satır eklerse (eşzamanlı bir tarama
  araya girmişse) işlem geri alınır. Ardından kullanıcı kullanıcı, satır satır
  sahiplenilir.
- **Tespitçi:** satırları modele çevirmeden çalışır. Sayfadaki öneri listesi
  aynı kodu kullanır; davranışı değişmedi (mevcut testler geçiyor).

## Doğrulama

Korumalar tek tek bozularak testlerin düştüğü denetlendi: 33 mutasyonun 30'u
yakalanıyor. Kalan üçü eşdeğer:

- **Taramada "kurala bağlı kayıt" süzgeci:** kalkınca kuralın yazdığı tekrarlar
  da seriye "dokunmuş" sayılır. Ama tespitçi kurala bağlı kayıtları zaten
  dışarıda bırakır ve aynı açıklamalı seriyi kuralca kapsanmış bulur. Süzgeç
  yalnızca gereksiz tespiti önler.
- **"Önceden bildirilen" ön elemesi:** kalkınca toplu yazım çakışır ve satır
  satır sahiplenme aynı sonucu verir. Eleme yalnızca hızlı yolu korur.
- **Tespitte hesap sahibi süzgeci:** taramanın verdiği hesaplar zaten o
  kullanıcılara aittir. İşlem ve kural sorguları kullanıcıyla da süzülür; bu
  süzgeç ikinci bir savunma katmanıdır.

## Sonuçlar

- Düzenli ödeme, ilk düzenli tekrarından sonraki sabah bildirilir. Kural tek
  tıkla, tutarı ve günü kayıtlardan alınarak kurulur.
- Yeni kayıt gelmeyen seri bildirilmez. Sayfada görünmeye devam eder; bu,
  bilinçli bir tercihtir.
- Tarayıcıda gizlenmiş eski öneriler o tarayıcıda gizli kalır; yeni gizlemeler
  sunucuya yazılır.

## Kodda

- Tarama ve tespit:
  - `app/Services/Planning/RecurringSuggestionScanner.php`
  - `app/Services/Planning/RecurringDetector.php` (`detectMany`)
- Komut ve bildirim:
  - `app/Console/Commands/SuggestRecurringRules.php`
  - `app/Notifications/RecurringSuggestionNotification.php`
- Uçlar: `RecurringRuleController::accept`, `RecurringRuleController::dismiss`
- Ön yüz:
  - Düzenli işlemler sayfası: "Ekle", "Düzenleyerek ekle" ve "Gizle"
  - Ayarlar sayfası: "Düzenli işlem önerisi"
- Testler: `tests/Feature/Console/RecurringSuggestionsTest.php`
