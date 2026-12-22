# 0047. Nakit akışında veri yeterliliği ve hesabı olmayan borçlar

- Durum: Kabul edildi
- Tarih: 2026-12-22

## Bağlam

Tahmin (ADR 0024) son üç ayın harcamasına bakar. Kayıt olmayan ay sıfır harcama
sayılıyordu; yeni kullanıcının beklenen gideri üçte bire düşüyor, bakiye olduğundan
iyi görünüyordu. Ayrıca yalnızca hesabı olan para birimleri gösteriliyordu:
dolar hesabı olmayan birinin dolar borcu ve arşivlenmiş hesaba bağlı kredinin
kalan taksitleri tahminden düşüyordu.

## Karar

1. Kullanıcının hiçbir şey yazmadığı ay "veri yok"tur ve ortalamaya girmez. Kaç
   ayın kullanıldığı `history_months` ile söylenir; sıfırsa harcama tahmini
   yapılmaz ve bu açıkça yazılır.
2. Düzenli işlem, taksit ve kredi faizi planlı kalemdir; değişken harcamaya
   ikinci kez sayılmaz.
3. Hesabı olmayan birimdeki borç, sıfırdan başlayan ayrı bir tahminde görünür
   (`has_account: false`). Para birimleri hiçbir yerde toplanmaz.
4. Hesabı arşivde olan kredi borç olmayı sürdürür: taksiti kendiliğinden
   yazılmaz ama plandan düşmez. Vadesi geçmiş taksitleri tahmine girmez: o gün
   yazılmayacakları için toplamları bugünün gideri gibi görünürdü.

## Sonuçlar

- Az kaydı olan kullanıcıda beklenen gider yükselir. Bu bir hata düzeltmesidir;
  kayıtlar değişmez.
