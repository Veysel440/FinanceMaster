# Harcama planı

Tarih: 2026-12-23.

## Kullanıcı ihtiyacı

Kullanıcı, sonraki gelirine kadar her gün ne kadar harcayabileceğini bilmek ister. Karar: [ADR 0059](adr/0059-harcama-plani.md). Sayfa: `/spending-plan`.

## Hesaplama yöntemi

```text
serbest      = eldeki para + dönemdeki gelirler − ödemeler − birikim − güvenlik payı
günlük limit = her d günü için (o güne kadar kalan) / (d + 1) değerlerinin en küçüğü
haftalık     = günlük limit × min(7, kalan gün)
```

Limit, her gün tam harcansa bile hiçbir günün bakiyesini güvenlik payının altına indirmez.
Örnek: 10.000 lira, 10 gün, 2. günde 9.000 liralık ödeme. Ortalama 100 lira çıkar ve doğrudur;
ödeme 9. günde olsaydı da limit aynı kalırdı, çünkü para o güne kadar harcanmış olurdu.

Bugün harcanan tutar sabahki bakiyeye geri eklenir; limit gün içinde küçülmez, "bugün
harcanan" ile yan yana gösterilir.

## Veri kaynakları

Hesap bakiyeleri, düzenli kurallar, bekleyen faturalar, krediler, tarihli kişisel borçlar, kart ekstreleri, otomatik birikim planları ve ileri tarihli transferler. Hepsi mevcut servislerden okunur (`CashflowForecast`, `CardLedger`, `PlannedSavings`).

## Finansal varsayımlar

- Gelir günü döneme girmez.
- Kart borcu bugünkü parayı azaltmaz, son ödeme gününde düşer. Vadesi geçmiş ekstre ve vadesi bilinmeyen açılış borcu bugün düşer ([ADR 0069](adr/0069-kart-odeme-dagitimi.md)).
- Alışılmış günlük harcama limitten düşülmez; limit zaten onun yeridir. Yalnızca en düşük bakiye tahmininde sayılır.
- Tahmini fatura ayrı satırdadır.

## Eksik veri davranışı

Gelir günü bilinmiyorsa sayı gösterilmez, süre sorulur. Harcama geçmişi yoksa "ek tutar" boş kalır. Ana para biriminde hesap yoksa hesap eklemeye yönlendirilir.

## Yuvarlama yöntemi

Bütün tutarlar tam sayı kuruştur. Günlük limit aşağı yuvarlanır: kullanıcıya olandan fazlası söylenmez.

## Para birimi davranışı

Plan tek para birimindedir. Başka birimdeki hesaplar toplanmaz; birim seçilerek ayrı plan görülür.

## Sınır durumları

Kart fazla ödemesi nakit sayılmaz; sonraki ekstreyi karşılar. Harcama hesapları arasındaki transfer toplamı değiştirmez. Geçmişte kalmış elle girilen gelir tarihi kullanılmaz. Para yetmezse limit sıfırdır ve ilk sorunlu gün yazılır.

## Performans yaklaşımı

Kayıt sayısından bağımsız sayıda sorgu yapılır; 100 bin işlemdeki ölçüm [başarım raporundadır](performance-report.md).

## Test kanıtları

`tests/Feature/SpendingPlanTest.php`: farklı ay uzunlukları, kart, taksit, borç, birikim, güvenlik payı, gizlilik, API ve kullanıcı ayrımı.

## Bilinen sınırlamalar

Tahmin, gelecekteki plansız harcamayı bilmez. Kartın asgari ödemesi değil dönem borcunun tamamı düşülür. Yatırımlar nakit sayılmaz.
