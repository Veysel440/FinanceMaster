# 0051. Yalnızca web'de olan modüllerin API'si

- Durum: Kabul edildi
- Tarih: 2026-12-22

## Bağlam

Krediler, kişilerle borç, portföy, net varlık, senaryolar, mutabakat, bütçe devri
ve bütçe dönemi yalnızca Blade'de vardı (ADR 0033). Mobil ya da üçüncü taraf bir
istemci bu verileri göremiyor, ama transfer ve işlem yanıtlarında bunlara ait
kimliklerle karşılaşıyordu.

## Karar

1. Uçlar `/api/v1` altındadır ve web ile aynı servisleri çağırır. Doğrulama
   kuralları API isteğindedir; web formu ondan türer ve yalnızca yerel sayı
   biçimini çözer. Kural iki yerde yazılmaz.
2. Para yazan her POST `Idempotency-Key` destekler. Kredide "son ödemeyi geri al"
   da buna dahildir: tekrarı bir önceki ödemeyi geri alırdı.
3. PUT kısmidir: gönderilmeyen alan değişmez. Portföyde eksik `price` ya da
   `account_id` parayı kendiliğinden oynatmaz.
4. Tutar taşıyan denemeler (taksit denemesi) hesap yapsa da POST'tur; tutar
   adreste ve sunucu günlüğünde görünmez.
5. Para birimleri toplanmaz; toplamlar birim başına ayrı satırdır.
6. Servisin iş kuralı reddi 422 `validation_failed` döner. Eskimiş ya da bağlı
   kayıt gibi durum çakışmaları 409 ve sabit `code` ile döner (değişmedi).
7. Başkasının kaydı 404'tür.

## Sonuçlar

- API silmeleri web'deki onay sayfasını kullanmaz; onay istemcinin işidir.
- "Fazladan ödersem?" denemesi, portföyün 12 aylık grafiği ve maaş günü önerisi
  API'de yoktur. İstemci ihtiyacı doğunca eklenir.
