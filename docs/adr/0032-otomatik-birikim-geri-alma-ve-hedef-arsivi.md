# 0032. Otomatik birikim bütünlüğü, geri alma ve hedef arşivi

- Durum: Kabul edildi
- Tarih: 2026-12-12

**Sonradan değişenler (2026-12-27):** Hedef toplamının katkılarla eşitliğini `finance:ledger:check` denetler ([ADR 0070](0070-muhasebe-degismezleri.md)).

## Bağlam

Otomatik birikim (ADR 0025) her ay tek DB işleminde üç kayıt yazar: hesaplar
arası transfer (hesaplar seçildiyse), hedef katkısı ve (hedef, ay) başına bir
çalışma kaydı. Sistem denetimi üç bulgu bıraktı:

- **A-2.** Transfer ve katkı bağımsız silinebiliyordu. Transfer silinince
  hedef parayı "ayrılmış" gösteriyor ama hesaplarda yoktu; katkı silinince
  para hesaplar arasında taşınmış ama hedefte görünmüyordu. Çalışma kaydının
  yabancı anahtarları `SET NULL` olduğundan veritabanı da buna izin veriyordu.
  `GoalAutosaveIntegrityTest`'in ilk üç testi eski kodda başarısız olur
  (200 alır, ayrışmayı gösterir).
- **Ş-1.** Hedef silinince katkılar ve çalışma geçmişi basamaklı siliniyordu.
- Yanlış bir ayı düzeltmenin tek yolu iki kaydı elle silmekti; bu da A-2'yi
  tetikliyordu.

## Karar

### 1. Bağlı kayıtlar tek başına silinemez

- `RecordGoalContribution::remove` hedefi, sonra katkıyı tutan çalışmayı
  kilitler; `DeleteTransfer` bağı kilitsiz okur (aşağıda). Bağ varsa
  **409 `autosave_linked`** ve açıklayıcı mesaj.
- Çalışmanın `transfer_id` ve `goal_contribution_id` yabancı anahtarları
  `RESTRICT` oldu. Doğrudan model ya da SQL silmesi de veritabanında
  reddedilir (SQLSTATE 23000). Bağ yalnızca geri alma ile çözülür.
- Elle girilen transfer ve katkılar eskisi gibi silinir.
- Liste yanıtları bağı gösterir: katkıda `autosave_run_id`, transferde
  `autosave_goal_id`. Arayüz bu kayıtlar için sil düğmesi yerine geri al sunar.
- Kullanıcının tüm verisinin silinmesi (`AccountEraser`, ADR 0015) çalışma
  kayıtlarını transferlerden önce siler.

### 2. Geri alma: atomik silme, ters kayıt değil

`POST /goals/{goal}/autosave/runs/{run}/reverse` (`ReverseGoalAutosave`)
tek DB işleminde:

1. Hedefi kilitler; arşivdeyse 409 `goal_archived`.
2. Çalışmayı kilitler; zaten geri alındıysa 409 `autosave_already_reversed`,
   o ay para ayrılmadıysa 409 `autosave_not_reversible`.
3. Transferin iki hesabını kimlik sırasıyla kilitler; biri arşivdeyse 409
   `account_archived`.
4. Çalışmanın bağını çözer ve `reversed_at` yazar.
5. Katkıyı siler, hedefin biriken tutarını aynı kilit altında düşürür.
6. Transferi siler.
7. Her adım için denetim kaydı yazar (`goal_autosave_run.reversed`,
   `goal_contribution.deleted`, `goal.autosave_reversed`, `transfer.deleted`).

Herhangi bir adımdaki hata işlemin tamamını geri alır. Kilitlenme (deadlock)
olursa işlem en çok 3 kez denenir. İstek `Idempotency-Key` destekler: aynı
anahtar kaydedilmiş yanıtı döner, yeni istek 409 alır.

**Neden ters kayıt değil?** Ters kayıt (karşı yönde transfer ve eksi katkı)
şu sorunları getirir:

- Transferler gelir ya da gider değildir ve raporlara girmez. Ters transfer
  kullanıcının transfer listesinde iki "hayalet" satır bırakır.
- Eksi katkı zaten "hedeften geri alma" anlamında kullanılıyor. İkisi
  karışır.
- Kaynak hesap arada boşalmışsa ters transfer yeni bir bakiye kuralıyla
  çatışabilir.

Silme bunların hiçbirini yapmaz. İz kaybolmaz: çalışma kaydı tutar, ay ve
`reversed_at` ile kalır; silinen satırların tam görüntüsü denetim kaydındadır.

**Aynı ay yeniden işlenmez.** (hedef, ay) benzersiz anahtarı durduğu için
çalıştırıcı geri alınan ayı atlar. Kullanıcı o ay için para ayırmak isterse
elle katkı ya da transfer girer.

### 3. Hedef arşivi (hesaplardaki gibi)

- `DELETE /goals/{id}`: katkı ya da çalışma geçmişi olan hedefi arşivler ve
  otomatik birikimini duraklatır (`result: "archived"`). Geçmişi olmayan
  hedef silinir (`result: "deleted"`). Başlangıç birikimi, hesabın açılış
  bakiyesi gibi geçmiş sayılmaz.
- Arşivdeki hedef takvimde son tarih olarak görünmez ve enflasyon
  planına girmez. Veri dışa aktarımı (ADR 0015) arşivdekileri de içerir.
- `GET /goals?archived=1` arşivdekileri de (sonda) döner. Hedefte
  `archived: true|false` alanı vardır.
- `POST /goals/{id}/restore` arşivden çıkarır. Otomatik birikim duraklatılmış
  kalır; sürdürmek kullanıcının açık işlemidir.
- Arşivdeki hedefe katkı eklemek ya da silmek, otomatik birikim kurmak ya da
  geri almak 409 `goal_archived` döner.
- Çalıştırıcı arşivdeki hedefe hiçbir şey yazmaz ve planı durdurur. Bu, plan
  doğrudan veritabanında yeniden açılmış olsa da geçerlidir.
- Gerçek silme yalnızca hesabın ve verinin silinmesiyle olur (ADR 0015).

## Kilit sırası

Bütün yollar aynı sırayla kilitler: **plan → hedef → çalışma → hesaplar
(kimlik sırasıyla)**. Hiçbir yol sırayı tersine almaz; kilit altında dış
servis çağrılmaz (finansal günlük commit'ten sonra yazılır).

| Yol | Plan | Hedef | Çalışma | Hesaplar |
|---|---|---|---|---|
| Otomatik birikim çalışması (`GoalAutosaver`) | 1 | 2 | (yazar) | 3 |
| Geri alma (`ReverseGoalAutosave`) | — | 1 | 2 | 3 |
| Katkı ekleme (`RecordGoalContribution::add`) | — | 1 | — | — |
| Katkı silme (`RecordGoalContribution::remove`) | — | 1 | 2 | — |
| Transfer silme (`DeleteTransfer`) | — | — | (kilitsiz) | transfer |
| Transfer oluşturma (`CreateTransfer`) | — | — | — | 1 |
| Plan kaydetme (`GoalAutosavePlans::save`) | 1 | 2 | — | — |
| Hedef arşivleme (`GoalService::removeGoal`) | 1 | 2 | — | — |
| Hedef geri açma (`GoalService::restoreGoal`) | — | 1 | — | — |
| Hesap arşivleme (`AccountService::remove`) | — | — | — | 1 |

Transfer silme ilk sürümde çalışmayı `transfer_id` indeksiyle kilitliyordu.
Geri alma ise aynı satırı birincil anahtarla kilitleyip `transfer_id`'yi
boşaltır. İki yol aynı satırın iki indeks kaydını ters sırayla aldı ve
`GoalAutosaveConcurrencyTest` gerçek bir kilitlenme (1213) yakaladı. Şimdi
transfer silme bağı kilitsiz okur, ardından yalnızca transferi kilitler:

- Bağ yalnızca dolu → boş yönünde değişir (geri alma). Geri alma sürerken
  commit edilmiş bağ görünür ve istek 409 alır.
- Geri alma bitmişse transfer de silinmiştir: 404, ikinci silme ya da
  ikinci denetim kaydı olmaz.
- Veritabanının `RESTRICT` kısıtı son güvenlik ağıdır. Bir yol bağ
  denetimini atlarsa silme 1451 ile reddedilir; istek başarısız olur ama
  veri değişmez.

## Eski kayıtlar

Bu değişiklikten önce ayrışmış kayıtlar kendiliğinden düzeltilmez ve
silinmez. `php artisan finance:autosave:legacy-report` salt okunur bir
liste verir:

- `contribution_lost`: para ayrılmış, geri alınmamış çalışmanın katkısı
  yok. Denetim kaydında aynı katkının silinmesi varsa `deleted_later`,
  yoksa `unknown`.
- `transfer_lost`: çalışmanın transferi yok. Denetim kaydı transferin
  oluşturulup silindiğini gösteriyorsa `deleted_later`. Silinme izi yoksa
  ya da iz hiç yok ama plan bugün hesap seçiliyse `unknown`. Hiçbiri
  yoksa çalışma transfersiz bir plandandır (normal) ve yalnızca sayılır.
- `orphan_transfer`: otomatik birikim açıklamalı ama hiçbir çalışmanın
  tutmadığı transfer (eski kodda hedef silinince kalan).
- `orphan_contribution`: "Otomatik birikim" notlu ama hiçbir çalışmanın
  tutmadığı katkı. Notu kullanıcı da yazmış olabilir.

Eşleştirme tutar, gün, açıklama ve hedef başlığına bakan bir kanıttır,
kesinlik değildir. Her denetim kaydı en çok bir çalışmaya eşlenir. Komut
salt okunur bir DB işleminde çalışır; bulgu varsa çıkış kodu 1 döner.

Göç veriyi değiştirmez ve öncesinde bir veri denetimi gerektirmez. Mevcut
satırlar `RESTRICT` ile uyumludur: bağ ya boştur ya da var olan kayda
işaret eder (eski `SET NULL` kısıtı bunu zaten garanti ediyordu). Raporun
göçten önce ve sonra aynı sonucu verdiği provada doğrulandı.

## Sonuçlar

- A-2 kapandı. Ayrışma uygulama, veritabanı ve arayüz düzeyinde engellenir.
- Ş-1 kapandı: geçmişi olan hedef kaybolmaz.
- Geri alınan aylar kayıtta görünür; yeniden işlenmez.
- Yeni 409 kodları istemcilere açıktır: `autosave_linked`, `goal_archived`,
  `autosave_already_reversed`, `autosave_not_reversible`, `account_archived`.
- Göçün geri alınması kayıplıdır: arşiv ve geri alma işaretleri silinir.
  Geri alınmış bir çalışma, işareti gidince "transfersiz, katkısız saved"
  görünür. Canlıda geri alma yerine yedekten dönülmelidir.
- Ş-4 (hedef toplamının iki kaynağı) bu kararda çözülmez. Toplam yalnızca
  katkı ile aynı kilit altında değişmeye devam eder; tutarlılık denetimi
  Paket 2B'dedir.
