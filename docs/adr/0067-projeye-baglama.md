# 0067. İşlemleri projeye toplu ve kuralla bağlama

- Durum: Kabul edildi
- Tarih: 2026-12-24

## Bağlam

İşlemler projeye tek tek bağlanıyordu ([ADR 0066](0066-projeler.md)). Geçmiş kayıtları olan
kullanıcı için bu uzun sürer; kira gibi düzenli giderler de her ay elle bağlanmak zorundaydı.

## Karar

1. "Geçmiş işlemleri bağla" sayfası yalnızca projesi olmayan işlemleri listeler, en çok 200.
   Tarihler projenin günleriyle dolu gelir. Hiçbir kutu işaretli gelmez, seçimi kullanıcı yapar.
2. Kategori kuralı ve düzenli ödeme bir proje taşıyabilir (`project_id`).
3. Otomatik bağlama iki sınıra uyar: işlemin projesi boştur ve tarihi projenin günlerine düşer.
   Kullanıcının seçtiği proje ezilmez; biten tatilin kuralı sonraki harcamayı tatile yazmaz.
4. Kural var olan kayıtlara uygulanırken proje de önizlemeden ve onaydan geçer. Önizlemeden sonra
   projenin günleri değişirse onay geçersizdir.
5. Ekstre ya da SMS satırında uyan kuralın projesi geçer. Kural proje vermediyse ve satır düzenli
   bir ödemeyi karşılıyorsa o ödemenin projesi geçer. API'de `project_id: null` bağlamayı kapatır.
6. Düzenli ödemenin projesi değişince yalnızca sonraki işlemler etkilenir.
7. Proje silinince kurallar durur, yalnızca bağları kalkar.

## Sonuçlar

- Bitiş gününden sonra gelen gideri kullanıcı kendisi bağlar.
- Taksit planı proje taşımaz; taksitleri toplu bağlama sayfasından bağlanır.
- Kural, taksit, kredi ve düzenli ödeme kayıtlarına dokunmaz (ADR 0019).

## Kodda

`Project::idFor`, `Projects::link`, `ProjectController::candidates`, `SaveTransactionRule`,
`GenerateRecurringTransactions`, `SettleOccurrence`; `ProjectLinkingTest`.
