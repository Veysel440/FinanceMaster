# 0074. Nakit akışında kart son ödeme gününde düşer

- Durum: Kabul edildi
- Tarih: 2026-12-24

## Bağlam

Harcama planı ve taksit denemesi kart borcunu ekstrenin son ödeme gününde düşüyordu
([ADR 0042](0042-taksit-denemesi.md)). Nakit akışı sayfası aynı borcu bugünkü bakiyeden, karttan
yapılacak ödemeyi de kendi gününde düşüyordu. İki sayfa aynı gün için farklı bakiye gösteriyordu.

## Karar

1. Nakit akışı sayfası ve `GET /cashflow/forecast` çizgiyi `CashLine`'dan alır; hesap harcama
   planınınkiyle aynıdır. Yeni bir tahmin yazılmadı.
2. **Çizgi hesaplardaki parayı gösterir.** Kart borcu başlangıçta düşülmez, son ödeme gününde çıkar.
   Vadesi geçen borç ve kesim günü girilmemiş kartın borcu bugün ödenecek sayılır.
3. **Dönemden sonraya kalan borç gizlenmez.** Tutarı ve düşülünce kalan bakiye dönem sonunun altında
   yazar; güvenli harcama payından ayrılır.
4. Karttaki fazla ödeme hesaptaki para sayılmaz; sonraki ekstreleri karşılar, hesaptan yalnızca
   aşan kısım çıkar. Harcama planı da böyle hesaplar: önceden ekstrenin tamamını düşüyor, günlük
   limiti gereğinden düşük gösteriyordu.
5. API'de eski alanlar durur. `start_balance` kart borcu düşülmüş bakiyedir ve değişmedi; `points`,
   `lowest` ve `end_balance` yeni çizgidendir.
6. Nakit açığı içgörüsü de, harcama planı hesaplanamadığında, bu çizgiye bakar: kullanıcıyı bu sayfaya
   gönderir.

## Değişmeyenler

- **Genel bakış ve senaryolar** kart borcu düşülmüş bakiyeyi kullanır. Genel bakışta "Bakiye" de
  düşülmüş tutardır, sonucu onunla aynı birimde kalmalıdır; nakit akışı sayfası bu sonucu da yazar.
- Senaryolarda karttan ödenen kuralın değişikliği hâlâ kendi gününde işlenir.
- Günlük değişken harcama hangi karttan yapılacağı bilinmediği için ertelenmez.

## Sonuçlar

Dönem sonu parası − sonraya kalan kart borcu, kart düşülmüş tahmine kuruşu kuruşuna eşittir; test bunu
rastgele kartlarla denetler.

## Kodda

`CashLine::forecasts`, `ForecastChart`, `ForecastResource`; `tests/Feature/CashflowCardTest.php`
