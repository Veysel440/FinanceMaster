# 0063. Abonelik merkezi: işaretler, iptal sonrası ve fatura eşleştirme

- Durum: Kabul edildi
- Tarih: 2026-12-23

## Bağlam

Abonelikler sayfası (ADR 0055) yükü gösteriyordu ama şu soruları cevaplamıyordu: Gelirimin
ne kadarı? Kullanmadığımı kapatsam ne kalır? İptal ettiğim hâlâ çekiliyor mu?

## Karar

1. Kullanıcının işaretleri (kullanım, önem, deneme bitişi, başka fiyat) kuralda değil ayrı
   `subscription_details` tablosundadır; düzenli işlem kuralı değişmez.
2. "İptal ettim" kuralı durdurur ve günü yazar. Uygulama sağlayıcıda hiçbir şeyi iptal
   etmez; sayfa bunu söyler.
3. Beklenen tasarruf (kapatılırsa) ile gerçekleşen tasarruf (iptalden sonra gelmeyen
   ödemeler) ayrı gösterilir, toplanmaz.
4. İptalden sonraki çekim için hem ad hem yakın tutar aranır. Bulunan ödeme gerçekleşen
   tasarruftan düşülür. Yalnızca bilgi verilir.
5. Elle yazılmış gider bekleyen faturayla eşleşiyorsa önerilir; bağ yalnızca kullanıcı
   onaylayınca kurulur. İşlemin tutarı ve tarihi değişmez.
6. Para birimleri ayrı kalır. Gelir kaydı olmayan birimde oran gösterilmez.

## Sonuçlar

- İşyeri adı tümüyle değişirse iptal sonrası çekim bulunamaz.
- Deneme bitişi yalnızca bilgidir; hatırlatma `cancel_by` ile yapılır (ADR 0057).
- `down()` işaretleri siler; kurallar ve işlemler kalır.

## Kodda

`SubscriptionCenter`, `CancelSubscription`, `SettleOccurrence::link`;
`SubscriptionCenterTest`.
