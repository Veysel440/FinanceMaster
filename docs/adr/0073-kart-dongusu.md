# 0073. Kart döngüsü geçerlilik tarihlidir

- Durum: Kabul edildi
- Tarih: 2026-12-24

## Bağlam

Kartın kesim günü hesapta tek bir sayıydı ve bütün ekstreler her istekte ondan hesaplanıyordu
([ADR 0018](0018-kredi-karti-ve-taksit.md)). Üç eksiği vardı:

- Kesim günü değişince **geçmiş ekstreler de yeniden bölünüyordu**: 1.000 ₺'lik kesilmiş ekstre 0 ₺ oldu.
- Kesim günü 28 ile sınırlıydı; ayın 29–31'inde kesilen kart girilemiyordu.
- Son ödeme günü hafta sonuna ya da tatile gelince bankanınkinden farklı görünüyordu.

## Karar

1. **Ayarın geçmişi `card_cycles` tablosundadır**: geçerli olduğu ilk gün, kesim günü, son ödeme süresi,
   tatil kaydırması; kart ve gün başına tek satır. `accounts` sütunları bugünkü ayardır. Geçmişi
   `Account` modeli yazar; ayar hangi yoldan değişirse değişsin satır oluşur. İki kaydın aynı olduğunu
   `finance:ledger:check` denetler (`card.cycle`).
2. **Değişiklik bugünden itibaren geçerlidir.** Kesilmiş ekstrenin günleri, tutarı ve son ödeme günü
   değişmez; açık dönem yeni günün ilk gelişinde kesilir. Geçiş dönemi bu yüzden kısa ya da uzun olabilir.
   Aynı gün yapılan ikinci değişiklik yeni satır açmaz, ilkini düzeltir. İlk ayar geçmişin tamamında
   geçerlidir.
3. **Kesim günü 1–31'dir.** Kısa ayda ayın son günüdür. Taksit planı kesim gününü (`anchor_day`) saklar:
   31 Ocak, 28 Şubat, 31 Mart.
4. **Tatil kaydırması isteğe bağlıdır** (`due_shift`): `none` günü değiştirmez, `after` sonraki iş gününe
   taşır. Var olan ve yeni kartlarda varsayılan `none`'dır. Kesim günü hiç kaymaz.
5. **Tatiller sabit, sürümlü bir tablodandır** (`TurkishHolidays`): yedi ulusal gün ve Diyanet İşleri
   Başkanlığı'nın yayımladığı 2024–2030 bayram günleri. Dinî bayram hesaplanmaz. Arife, 28 Ekim ve
   idari izinler iş günü sayılır.
6. Kısa geçiş dönemleri yüzünden vadesi gelmemiş ikiden çok ekstre olabilir. En az son iki ekstre ve
   vadesi gelmemiş bütün ekstreler ayrı izlenir ([ADR 0069](0069-kart-odeme-dagitimi.md), 6. madde).

## Göç

Her karta bugünkü ayarıyla tek satır yazılır; hiçbir ekstre ya da son ödeme günü değişmez. Geri alma,
eski şemada karşılığı olmayan ayar varsa (geçmiş, 29–31, kaydırma) durur.

## Sonuçlar

- Kesim gününü baştan yanlış giren kullanıcı ertesi günden sonra düzeltirse eski ekstreler yanlış günle
  kalır; doğru gün bir sonraki kesimde görünür.
- Süren taksit planlarının takvimi eskisi gibi değişmez.
- **2030'dan sonrası için tablo güncellenmelidir.** O zamana kadar 2031'in dinî bayramlarında gün kaymaz.
  Yeni yıl eklenince `VERSION` ve `RELIGIOUS_UNTIL` de değişir.
- Banka idari izinde ya da arifede farklı davranabilir; uygulama bunu bilmez.
- `finance:ops:check` ve `finance:hosting:check`, tablo bir yıl sonrasını kapsamayınca (bugünkü tabloyla
  2030-01-01'den itibaren) uyarır. Çıkış kodu değişmez, e-posta ayda bir gider: bir yıl süren uyarı
  gerçek arızaları gölgelemesin.

## Kodda

- `app/Domain/Card/StatementCycle.php`, `CycleRule.php`, `DueShift.php`
- `app/Domain/Calendar/BusinessDays.php`, `TurkishHolidays.php`
- `app/Models/CardCycle.php`, `Account.php`
- `database/migrations/2027_01_22_090000_create_card_cycles_table.php`
- Testler: `tests/Unit/Card/StatementCycleTest.php`, `tests/Unit/Calendar/BusinessDaysTest.php`,
  `tests/Feature/CardCycleTest.php`, `tests/Feature/CardCycleMigrationTest.php`

Kaynak: Diyanet İşleri Başkanlığı, [Dini Günler](https://vakithesaplama.diyanet.gov.tr/dinigunler.php)
(2024–2030, okuma tarihi 2026-12-24).
