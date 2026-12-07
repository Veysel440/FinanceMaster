# 0018 — Kredi kartı ekstre döngüsü ve taksitli alışveriş

**Durum:** Kabul edildi

## Bağlam

Türkiye'de kartlı harcamanın büyük kısmı taksitlidir: 12 taksitli
telefon, 6 taksitli beyaz eşya. Uygulama kartı sıradan bir hesap gibi
tutuyordu; kullanıcı ya bütün tutarı alışveriş günü gider yazıyordu
(o ayın harcaması şişer, sonraki aylar boş görünür) ya da her ay elle
taksit giriyordu (unutulur, sayı kayar). Ayrıca "bu ekstre ne kadar,
son ödeme ne zaman, ne kadar limitim kaldı" sorularının cevabı yoktu.

Seçenekler:

1. **Bütün tutarı bugüne gider yaz, yalnızca notta taksit bilgisi.**
   Basit; ama aylık bütçe ve nakit akışı yanlış olur.
2. **Bütün taksitleri baştan ileri tarihli işlem olarak yaz.** Takvim
   hazır olur; ama gelecekteki işlemler bakiyeyi ve raporları bugünden
   bozar, erken kapama ve iptal geçmişi elle temizlemeyi gerektirir.
3. **Taksit planı + vadesi gelen taksidi zamanlayıcıyla yaz.** Plan
   bir kez kaydedilir; her taksit vadesi geldiğinde normal işlem yolundan
   (denetim kaydı, bütçe uyarısı) yazılır. Gelecek taksitler yalnızca
   planlanan kalem olarak görünür.

## Karar

Üçüncü seçenek; tekrarlayan işlemlerin (ADR 0008) kanıtlanmış düzeni.

**Kart ayarları.** `credit_card` türündeki hesap üç isteğe bağlı alan
taşır: kesim günü (`statement_day`, 1–28), son ödeme için kesimden sonraki
gün sayısı (`payment_due_days`, varsayılan 10) ve limit. Kesim günü 28'le
sınırlıdır; böylece her ay aynı günde kesilir, ay sonu taşması olmaz.
Kart olmayan hesapta bu alanlar boşaltılır.

**Ekstre döngüsü** (`StatementCycle`). Bir harcama, tarihine eşit ya da
sonraki ilk kesim gününün ekstresine girer. Dönem önceki kesimin ertesi
günü başlar; son ödeme kesim + `payment_due_days`.

**Taksit takvimi** (`InstallmentSchedule`). 2–36 taksit. Tutar kuruş
olarak bölünür, artan kuruşlar ilk taksite eklenir; toplam her zaman
tam tutardır. 1. taksit alışveriş günü yazılır; k. taksit alışverişin
girdiği ekstrenin kesim gününden (`anchor_on`) k−1 ay sonra. Kartın kesim
günü yoksa alışveriş gününden k−1 ay sonra.

**Yazma** (`PostDueInstallments`, her gün 00:15
`finance:post-installments`). Plan satırı `FOR UPDATE` ile kilitlenir;
vadesi gelen her taksit `CreateTransaction` ile gider olarak yazılır ve
`(installment_plan_id, installment_number)` tekil dizini aynı taksidin
iki kez yazılmasını engeller. Sunucu kapalı kaldıysa kaçan taksitler
yazılır. Arşivlenmiş kartın planı bekler.

**Geçmiş alışveriş.** Kullanıcı geçmişte başlamış bir planı girerken
`already_charged` ile kaç taksidi zaten elle kaydettiğini söyler; o
taksitler atlanır, kalanlar normal akışla yazılır.

**Yaşam döngüsü.** Erken kapama kalan bütün taksitleri bugün yazar ve
planı tamamlar. İptal gelecek taksitleri durdurur, yazılmışlara dokunmaz.
Silme planı ve yazdığı bütün işlemleri siler (bakiyeler geri döner). Her
biri denetim kaydına yazılır. Aktif planı olan kartın türü
değiştirilemez.

**Görünüm** (`GET /cards`). Kart başına borç, bekleyen taksitler,
kullanılabilir limit (limit − borç − bekleyen taksitler), son ekstre
(tutar = dönemin net hareketi, ödenen = kesimden sonra karta gelen
transferler), açık dönem ve 12 aylık taksit takvimi. Takvim son ödeme
günlerini (`card_due`) ve taksitleri gösterir; nakit akışı tahmini
taksitleri planlanan gider sayar ve değişken harcama hızından çıkarır.

## Sonuçlar

- Aylık bütçe ve rapor taksitin yalnızca o ayki payını görür.
- Gelecek taksitler bakiyeyi bugünden değiştirmez ama limitten düşülür.
- Bilinen sınırlar: asgari ödeme, faiz, gecikme cezası ve nakit avans
  modellenmez. Ekstre tutarı dönem hareketlerinden hesaplanır; bankanın
  ekstresiyle önceki dönemden devreden borç kadar farklı olabilir.
  Kesim günü hafta sonu/tatile göre kaydırılmaz.
- Kesim günü sonradan değişirse var olan planların `anchor_on` tarihi
  değişmez; yeni alışverişler yeni günü kullanır.

## Kodda

- `app/Domain/Card/StatementCycle.php`, `InstallmentSchedule.php`
- `app/Models/InstallmentPlan.php`
- `app/Actions/Installments/SaveInstallmentPlan.php`, `PostDueInstallments.php`
- `app/Services/Cards/CardOverview.php`
- `app/Http/Controllers/Api/Card/CardController.php`
- `tests/Unit/Card/*`, `tests/Feature/Api/CreditCardTest.php`
- Ön yüz: `finance-master-frontend/src/app/(app)/cards/page.tsx`
