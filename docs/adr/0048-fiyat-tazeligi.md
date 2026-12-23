# 0048. Piyasa fiyatının tazeliği

- Durum: Kabul edildi
- Tarih: 2026-12-22

## Bağlam

Portföy ve net varlık, kaynağa günlerdir ulaşılamasa da son bilinen fiyatı
bugünün fiyatı gibi kullanıyordu. Hafta sonu ve tatilde ise piyasa zaten
kapalıdır: fiyatın saati eski olsa da doğrudur.

## Karar

1. Ölçü piyasa saati değil, kaynağa en son ne zaman ulaşıldığıdır
   (`fetched_at`). Kaynak yanıt veriyorsa hafta sonu fiyatı günceldir;
   vermiyorsa fiyat bugünün sayılmaz.
2. Fiyat yenilenemiyorsa değer son bilinen fiyatla hesaplanır ama "yaklaşık"
   diye gösterilir. Varlık sıfır sayılmaz, listeden de düşmez. Yeni alış ve
   satışta bayat fiyat kendiliğinden doldurulmaz; kullanıcı birim fiyatı yazar.
3. Geçmiş bir günün fiyatı o günden önceki son fiyattır. Aradaki boş günler,
   kaynağa sonradan ulaşılmışsa tatil sayılır; ulaşılmamışsa fiyat bilinmiyordur.
4. Kullanıcının alışta yazdığı fiyat hiçbir zaman piyasa fiyatıyla değiştirilmez.

## Sonuçlar

- Kaynak uzun süre kapalıysa net varlık son bilinen fiyatla ve uyarıyla görünür.
