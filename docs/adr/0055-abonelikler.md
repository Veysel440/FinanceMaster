# 0055. Abonelikler sayfası: yıllık yük, fiyat geçmişi ve zam uyarısı

- Durum: Kabul edildi
- Tarih: 2026-12-22

## Bağlam

Düzenli kurallar yalnızca sıradaki günü ve tutarı gösteriyordu. Kullanıcı bir aboneliğin
yılda ne tuttuğunu ve fiyatının ne zaman arttığını göremiyordu. Yılda bir gelen ödemeler
de önerilmiyordu; öneri son 200 güne bakar.

## Karar

1. `/subscriptions` ve `GET /api/v1/subscriptions` süren gider kurallarını yıllık yüke göre
   sıralar. Toplam, para birimi başına ayrıdır; durdurulan kural toplama girmez.
2. Fiyat geçmişi kurala bağlı işlemlerden okunur, yeni tablo yoktur. İki yılı biraz aşan
   süreye bakılır, en çok altı fiyat gösterilir.
3. Zam uyarısı yalnızca sabit tutarlı kuralda ve son ödeme kuraldaki tutardan yüksekse
   çıkar. Kural o ödemeden sonra düzenlendiyse çıkmaz.
4. Yeni fiyat kurala kullanıcının tıklamasıyla yazılır; uygulama kuralı kendisi
   değiştirmez. Tutar sayfadan değil, kayıttan okunur.
5. Yıllık ödeme önerisi: aynı hesapta aynı açıklamayla, aralarında 350–380 gün olan iki ya
   da üç gider. Zam için üç kata kadar artış kabul edilir. Yalnızca sayfa açılınca aranır,
   bildirim gönderilmez.

## Sonuçlar

- Fiyat düşüşü uyarı vermez, geçmişte görünür.
- Kural oluşturulmadan önceki ödemeler geçmişte yoktur.
- Her yıl farklı numarayla yazılan açıklamalar yıllık seri olarak tanınmaz.
- Uygulama aboneliği kullanıcı adına iptal etmez.
