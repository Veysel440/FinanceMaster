# 0008 — Tekrarlar başlangıçtan hesaplanır, (kural, tarih) tekildir

**Durum:** Kabul edildi

## Bağlam

Kira, maaş, abonelik gibi kayıtlar kural olarak tanımlanır. İki klasik hata
vardır:

1. **Tarih kayması:** "Son tarih + 1 ay" ile ilerlemek, 31 Ocak'ta başlayan
   bir kuralı Şubat'ta 28'ine, sonra da kalıcı olarak 28'ine kaydırır.
2. **Çift yazma:** Zamanlayıcı iki kez çalışırsa ya da iki sunucuda
   çalışırsa aynı tekrar iki işlem olarak yazılır.

## Karar

- n'inci tekrarın tarihi her seferinde **başlangıç tarihinden** hesaplanır
  (`start_date + n × aralık`, taşmasız). 31 Ocak → 28 Şubat → 31 Mart.
- Üretilen işlem `(recurring_rule_id, recurring_occurrence_on)` ile
  işaretlenir ve bu ikili **tekildir**. Aynı tekrar ikinci kez yazılamaz.
- Üretici kural satırını kilitler (`lockForUpdate`) ve normal kayıt yolunu
  kullanır; denetim kaydı ve bütçe uyarısı aynı şekilde oluşur.
- Komut her gün Türkiye saatiyle 00:10'da çalışır (`withoutOverlapping`,
  `onOneServer`, ADR 0022). Sunucu kapalı kaldıysa kaçan günler bir sonraki
  çalışmada tamamlanır. `--date` yalnızca geçmiş ya da bugünkü bir günü
  kabul eder; geleceğin tekrarı erken yazılmaz, taşan tarih (2026-02-30)
  reddedilir.
- Kullanıcı başına en fazla 300 kural (takvim, tahmin ve zamanlayıcı her
  seferinde gezer); sayım kullanıcı satırı kilitliyken yapılır.
- Kuralın hesabı başka para birimindeki bir hesaba taşınırsa yeni tutar
  zorunludur: 12.500 TRY'lik kira, dolar hesabında 12.500 USD olmasın.
- Takvim alanları (sıklık, aralık, başlangıç) sonradan değişmez; tutar,
  hesap, kategori ve bitiş değişikliği yalnızca sonraki tekrarları etkiler.

## Sonuçlar

- Ay sonu kuralları kaymaz; zamanlayıcı ne kadar çalışırsa çalışsın her
  tekrar bir kez yazılır.
- Bedeli: geçmişe dönük takvim değişikliği yoktur. Kullanıcı kuralı
  durdurup yenisini açar.

## Kodda

- `app/Models/RecurringRule.php::occurrence`,
  `app/Actions/Recurring/GenerateRecurringTransactions.php`
- Testler: `tests/Feature/Api/RecurringRuleTest.php`
  (`test_month_end_does_not_drift`, `test_generator_is_idempotent` …)
