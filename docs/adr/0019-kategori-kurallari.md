# 0019 — Kategori kuralları ve dizinli eşleştirme

**Durum:** Kabul edildi

**Sonradan değişenler (2026-12-27):**

- Kural proje de atayabilir ([ADR 0067](0067-projeye-baglama.md)).
- Geçmişe uygularken kredi kayıtları ve ters kayıtlar da atlanır ([ADR 0043](0043-borc-ve-krediler.md), [ADR 0071](0071-ters-kayit.md)).

## Bağlam

Kategori önerisi (geçmiş kayıtlardan öğrenme) kullanıcının daha önce ne
yaptığını tekrar eder; ama "MIGROS SANAL 1234" gibi bir metni ilk kez
gördüğünde susar, yanlış öğrenilmiş bir kategoriyi de düzeltemez.
Kullanıcı kendi kuralını yazabilmeli: "açıklamasında migros geçen
giderler Market'e, adı da Migros olsun". Kurallar ekstre içe aktarmada her
satırda çalışır; 2000 satırlık bir ekstre ve 200 kuralla bile önizleme
beklememeli. Var olan yüzlerce kayda uygulanabilmeli, ama bunu sessizce ve
geri alınamaz biçimde yapmamalı.

## Karar

**Kural.** Açıklama koşulu (içerir / ile başlar / aynısı) zorunludur; tür,
hesap ve tutar aralığı isteğe bağlı daraltır. Eylem: kategori ve isteğe
bağlı temiz açıklama. Kurallar öncelik sırasıyla denenir, ilk uyan kazanır.
Kullanıcı başına en çok 200 kural.

**Karşılaştırma.** Açıklama ve kalıp aynı yoldan normalleştirilir
(`CategorySuggester::normalize`): küçük harf, i/ı/İ birleşir, ç ğ ö ş ü
sadeleşir, rakam ve noktalama atılır. Bankalar aynı yeri "MİGROS ŞUBE",
"MIGROS SUBE" diye yazar. Kelimeler bütün olarak eşleşir: "bim" kuralı
"IBIMAKS"ı yakalamaz. Düzenli ifade kullanılmaz; kullanıcı girdisiyle
ReDoS riski yoktur.

**Algoritma: dizinli eşleştirme** (`RuleSet`). İlk sürüm her satırda
bütün kuralları tek tek deniyor ve her denemede kalıbı yeniden
normalleştiriyordu: O(satır × kural). Yeni yapı:

1. Kurallar bir kez derlenir; kalıplar bir kez normalleştirilir.
2. "Aynısı" kuralları tam metne, "ile başlar" ve "içerir" kuralları
   kalıbın ilk kelimesine göre karma tablolara konur.
3. Bir açıklama için aday kurallar yalnızca o açıklamanın kelimelerinden
   bulunur; adaylar öncelik sırasıyla tam koşullarla denenir.
4. Aynı açıklamanın aday listesi bellekte tutulur (en çok 4096 metin).

Satır başına maliyet kural sayısıyla değil, açıklamanın kelime sayısıyla
büyür. Ölçüm (2000 satır, 201 kural): 3971 ms → 11 ms.

**Nerede çalışır.**
- İçe aktarma önizlemesi: kural geçmişten önce gelir; satır `rule_id` ve
  açıklama temizlendiyse `original_description` taşır.
- Kayıt fişindeki öneri (`GET /categories/suggest`): hesap ve tutar
  verilirse onlara bağlı kurallar da denenir; başkasının hesabı yok sayılır.
- İşlem oluşturma kuralları kendiliğinden uygulamaz: istekteki kategori
  her zaman geçerlidir.

**Var olan kayıtlara uygulama** (`POST /transaction-rules/{id}/apply`).
`dry_run` önce kaç kaydın değişeceğini ve örneklerini döner. Gerçek
uygulama toplu yoldan yapılır; ilk sürüm her kaydı tek tek güncelleme
eylemine veriyordu (500 kayıt: 2510 sorgu, 2,3 sn):

1. Kural satırı kilitlenir; kuralın en güncel hâli kullanılır.
2. Kayıtlar model kurulmadan, yalnızca gereken sütunlarla taranır.
3. Değişecek kayıtlar (en çok 500, en yeniden) kilitlenir ve kilit
   altında yeniden denetlenir; arada değişen kayıt atlanır.
4. Kategori ve açıklama tek sorguyla güncellenir; denetim kaydı her işlem
   için ayrı satır olarak tek sorguda yazılır.
5. Bütçe eşikleri (kategori, ay, birim) başına bir kez hesaplanır,
   uyarılar işlem tamamlandıktan sonra gönderilir.

Ölçüm (500 kayıt): 2272 ms ve 2510 sorgu → 156 ms ve 9 sorgu. Hepsi tek
veritabanı işlemidir. Taksit ve düzenli işlem kayıtları atlanır: onların
kategorisi planlarından gelir.

## Sonuçlar

- İçe aktarmada kategori seçimi büyük ölçüde kendiliğinden olur; kullanıcı
  kuralı sayfadaki deneme kutusunda yazarken dener.
- Kural silinince değiştirdiği kayıtlar olduğu gibi kalır. Kullanılan
  kategori silinemez (409). Hesaba bağlı kural hesapla birlikte silinir;
  koşulsuz kalıp daha geniş bir kapsamla çalışmaya devam etmez.
- Rakamlar normalleştirmede atıldığı için kart numarası ya da şube
  numarasına göre kural yazılamaz.
- "Kilit altında yeniden denetim" yalnızca eşzamanlı isteklerde devreye
  girer; tek iş parçacıklı testlerle doğrulanamaz, savunma katmanı olarak
  durur.

## Kodda

- `app/Models/TransactionRule.php`, `app/Services/Rules/RuleSet.php`, `TransactionRules.php`
- `app/Actions/Rules/SaveTransactionRule.php`
- `app/Http/Controllers/Api/Rule/TransactionRuleController.php`
- `app/Services/Import/ImportPreview.php`, `app/Http/Controllers/Api/Category/CategoryController.php`
- `tests/Unit/Rules/RuleMatchingTest.php`, `tests/Feature/Api/TransactionRuleTest.php`
- Ön yüz: `finance-master-frontend/src/app/(app)/rules/page.tsx`
