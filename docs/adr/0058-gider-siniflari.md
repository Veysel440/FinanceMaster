# 0058. Gider sınıfları: zorunlu ve isteğe bağlı

- Durum: Kabul edildi
- Tarih: 2026-12-23

## Bağlam

Harcama planı, acil durum fonu ve finansal sağlık "zorunlu giderim ne kadar?" sorusunun
cevabına dayanır. Kategori bunu söylemez: market zorunlu, restoran değildir.

## Karar

1. Dört sınıf vardır: zorunlu/isteğe bağlı × sabit/değişken. Seçim kategoriye yazılır;
   tek işlemde değiştirilebilir. Sıra: işlemdeki seçim, kategorinin seçimi, yoksa
   "sınıflandırılmamış".
2. Uygulama kategori adından öneri gösterir, kendiliğinden kaydetmez.
3. Sınıflandırılmamış gider ayrı gösterilir. Sıfır ya da "isteğe bağlı" sayılmaz.
4. Hazır kategoriler ortaktır; seçim bu yüzden kategoride değil, kullanıcıya bağlı
   `category_expense_classes` tablosunda durur.
5. Transfer, yatırım alımı ve kredi anaparası tüketim değildir. Anapara nakit
   yükümlülüğü olarak ayrı alandadır (`SpendingProfile`).

## Sonuçlar

- Dört modül aynı sayıları tek yerden alır.
- Sınıf seçmeyen kullanıcıda fon ve sağlık puanı eksik kalır; sayfa neyin gerektiğini söyler.
- Aylık özet tabloya gitmeden okunsun diye kapsayan dizin `expense_class` ve `loan_id` ile genişler.
- `down()` seçimleri siler, eski dizini geri kurar; işlem ve kategoriler etkilenmez.

## Kodda

`ExpenseClass`, `ExpenseClasses`, `SpendingProfile`; `ExpenseClassesTest`.
