# ADR 0039: Maaş gününe göre bütçe

- Durum: Kabul edildi
- Tarih: 2026-12-17

**Sonradan değişenler (2026-12-27):** Tek dönem API ile de kaydırılır: `PUT /api/v1/budget-periods/{month}` ([ADR 0051](0051-modullerin-apisi.md)).

## Bağlam

Maaşı ayın 15'inde yatan biri için takvim ayı iki maaşı karıştırır: ayın ilk
yarısı geçen maaşla, ikinci yarısı yeni maaşla yaşanır. Takvim ayına göre
sayılan bütçe bu yüzden yanıltır.

Araştırılan uygulamalarda iki konu öne çıkıyor. Ay başlangıcını seçtirmek
yaygındır (Finny, Wallet). Asıl şikâyet ise hafta sonuna gelen maaştır: cuma
yatan maaşla yapılan hafta sonu alışverişi eski döneme yazılır (Monzo forumu);
Emma dönemi iş gününe kaydırır. Türkiye'de erken ya da geç yatma kuruma ve
bankaya göre değişir, bu yüzden tek bir varsayım yapılamaz.

## Karar

### 1. Dönem saklanmaz, kuraldan hesaplanır

Kullanıcıda iki alan durur: `budget_start_day` (1–31, 31 ayın son günü) ve
`budget_start_shift` (hafta sonu ya da sabit tarihli resmî tatilde aynı gün,
önceki ya da sonraki iş günü). Varsayılan takvim ayıdır.

`BudgetPeriods` yalnızca başlangıçları hesaplar; her dönem sonrakinden bir gün
önce biter. Bu yüzden bir gün iki döneme giremez ya da açıkta kalamaz.

### 2. Bütçe satırları değişmez

`budgets.month` dönemin adıdır. Başlangıç günü 1–15 ise dönem başladığı ayın,
16–31 ise sonraki ayın adını taşır; günlerin çoğu o aydadır. Ad tek başına
belirsiz kalabileceği için ekranda her zaman tarih aralığı da yazar.

Kural değişince geçmiş dönemler de yeniden toplanır. Geri alınınca eski
toplamlar aynen döner; veri dönüştürülmez.

### 3. İstisna tek dönem için elle yazılır

Bayram tatilleri ve idari izinler ilanla değişir, tahmin edilmez. Kullanıcı o
dönemin başlangıcını en çok 10 gün kaydırır (`budget_period_starts`). İki kural
günü arası en az 28 gün olduğundan sıra bozulamaz. Kural değişince kaydırmalar
silinir.

### 4. Uyarılar döneme bağlıdır

Eşik denetimi giderin tarihini döneme çevirir. Kural ya da başlangıç değişince
sınırları oynayan açık dönemlerin eşik kayıtları silinir; sonraki gider yeni
toplama göre yeniden haber verebilir. Kapanmış dönemler için haber verilmez.

### 5. Maaş günü önerilir, kendiliğinden ayarlanmaz

`PaydayDetector` son sekiz ayın gelirlerinde en iyi uyan (gün, kaydırma)
kuralını arar. En az üç ödeme, dörtte üç uyum ve son ödemenin de uyması gerekir.

## Sonuçlar

- Genel Bakış'ın ay özeti, Raporlar ve eğilim grafikleri takvim ayında kalır;
  yalnızca bütçe kutusu dönemi izler ve tarih aralığını yazar.
- Haftalık ve iki haftalık ödeme döngüsü desteklenmez.
- Takvim ayı kullananlar için ek sorgu çalışmaz.
- API: bütçelerde `period`, ayarlarda `budget_start_day` ve `budget_start_shift`.
  Tek dönemi kaydırmak yalnızca web arayüzündedir.
