# 0069. Kart ödemeleri en eski borçtan düşülür

- Durum: Kabul edildi
- Tarih: 2026-12-24

**Sonradan değişenler (2026-12-27):** Vadesi gelmemişse ikiden eski ekstreler de ayrı izlenir ([ADR 0073](0073-kart-dongusu.md)).

## Bağlam

Ekstrede "ödenen", yalnızca kesimden sonra karta gelen transferlerdi. Bu iki yanlış sonuç veriyordu:

- Kesimden **önce** ödenen borç, kart borcu sıfırken bile ekstrede ve hatırlatmada görünüyordu.
- Son ekstreden önceki dönemlerden kalan borç açık döneme ekleniyordu. 25 Şubat'ta ödenmesi gereken
  tutar 25 Nisan'da düşülüyor, harcama planı olduğundan iyimser çıkıyordu.

## Karar

1. Ödemeler ve iadeler en eski borçtan başlayarak düşer: devreden borç, ekstreler (eskiden yeniye),
   açık dönem. Artan tutar kartın artı bakiyesidir. Hesap `StatementSettlement` içindedir; saftır ve
   tam sayı kuruşla çalışır.
2. Değişmez eşitlik:

   ```text
   kart borcu = devreden kalan + Σ ekstre kalanı + açık dönem kalanı − artı bakiye
   ```

   Bütün terimler sıfır ya da artıdır. Borç varken artı bakiye olmaz.
3. **Devreden borç** (`openingRemaining`), okunan ilk ekstreden önceki borçtur: hesabın açılış borcu ve
   daha eski ödenmemiş ekstreler. En önce kapanır ve **bugün** ödenecek sayılır. Yalnızca açılış
   borcundan gelebilecek kısma "gecikti" denmez, çünkü vadesi bilinmez.
4. **Artı bakiye** (`creditSurplus`) ancak bütün borçlar kapanınca oluşur. Eldeki para sayılmaz.
   Ödeme hatırlatmasında yalnızca açık dönemin tahminini azaltır.
5. Bir hareket ya **borçlandırır** (`CardLedger::charged`: gider, karttan çıkan transfer) ya da
   **alacaktır** (`CardLedger::credited`: ödeme, iade). İade borçlandırılan tutarı küçültmez. Eksi
   tutarlı gider de yalnızca alacak sayılır; ters kayıt geldiğinde aynı iade iki kez düşmez.
6. Vadesi geçen ekstre bugünün, vadesi gelmemiş ekstre kendi son ödeme gününün borcudur. Son ödeme
   süresi 31 güne kadar olduğundan son iki ekstre ayrı izlenir; daha eskisinin vadesi hep geçmiştir.
   Dönem başındaki borç bugünkü bakiyeden geriye bulunur, bütün geçmiş okunmaz.
7. Kartlar sayfası önceki dönemlerden kalan tutarı ayrı satırda gösterir ve kartı gecikmiş işaretler.

## Sonuçlar

- `last_statement.paid_minor` artık bu ekstreye sayılan tutardır: `tutar = ödenen + kalan`. Fazla
  ödemede ekstre tutarını aşmaz. API alanları ve türleri değişmedi.
- Dönem harcaması (`amount_minor`, `spent_minor`) eskisi gibi harcama eksi iadedir. Dönemin iadesi
  daha eski borcu kapattıysa ekstre tutarından ayrıca düşülmez.
- Açılış borcu olan kartta günlük limit düşebilir: vade bilinmediği için temkinli davranılır.
- Banka ödemeyi başka bir sıraya göre (faiz, nakit avans, asgari tutar) dağıtabilir; uygulama bunu
  bilmez. Faiz hesaplanmaz.
- Vadesi geçmiş ekstre için yeni hatırlatma gönderilmez; bildirim son ödeme gününden öncedir.
- Nakit akışı sayfası kart harcamasını yazıldığı gün düşerdi; [ADR 0074](0074-nakit-akisinda-kart.md) ile
  değişti. Harcama planı ve taksit
  denemesi bu dağıtımı kullanır.

## Kodda

- `app/Domain/Card/StatementSettlement.php`, `StatementBalance.php`
- `app/Services/Cards/CardLedger.php`, `CardOverview.php`, `CashLine.php`
- Testler: `tests/Unit/Card/StatementSettlementTest.php`, `tests/Feature/CardSettlementTest.php`
