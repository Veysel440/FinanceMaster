# 0102. Bireysel emeklilik

- Durum: Kabul edildi
- Tarih: 2027-01-02

## Bağlam

Emeklilik şirketinin ekranı birikimi devlet katkısıyla birlikte gösterir; oysa devlet katkısının bir kısmı ayrılınca geri gider ve getiriden
vergi kesilir. Kullanıcı bugün ayrılsa ne alacağını ve ne kadar beklerse payının artacağını bilmiyor.

## Karar

1. `/pension` sözleşmeleri tutar. Kullanıcı dört tutarı şirketinin ekranından yazar: ödediği katkı payı ve değeri, yatan devlet katkısı ve
   değeri. Uygulama şirkete bağlanmaz, fon fiyatı çekmez, getiri tahmini yapmaz.
2. Hesap `PensionRules`'dadır, tam sayıyla yapılır. Hak ediş, vergi ve ele geçecek tutar saklanmaz.
3. Hak ediş ve vergi süresi her sözleşmenin kendi başlangıcından sayılır. Süre dolduğu gün yeni oran geçerlidir.
4. Emeklilik günü kullanıcıya sorulur; şirketinin ekranında yazar. Doğum tarihi istenmez, böylece kişisel veri azalır.
5. Yıllık sınır kişi başınadır: bütün sözleşmelerin aylık katkısı toplanır. Sınır, `Payroll`'daki aylık brüt asgari ücretin 12 katıdır.
   Yılın ücreti girilmemişse sınır söylenmez.
6. Yalnızca TL. Dövizle ödenen katkı payının kuralları ayrıdır.

## Dayanaklar (2 Ocak 2027'de okundu)

| Kural | Kaynak |
|---|---|
| Hak ediş: 3 yıl %15, 6 yıl %35, 10 yıl %60; emeklilik, vefat ve malullükte tamamı; süre sözleşmeye göre | [4632 sayılı Kanun](https://www.mevzuat.gov.tr/MevzuatMetin/1.5.4632.pdf) Ek m. 1 |
| İşverenin ödediği katkı payına devlet katkısı verilmez; yıllık sınır brüt asgari ücret toplamıdır, aşan kısım sonraki yıllarda sayılabilir | 4632 Ek m. 1 |
| Emeklilik: sisteme girişten en az 10 yıl ve 56 yaş | 4632 m. 6 |
| Devlet katkısı TL ödemede %20 | 10811 sayılı Karar, Resmî Gazete 7.1.2026, 33130 |
| Vergi yalnızca getiriden; hak edilen devlet katkısının getirisi dâhil, anaparası hariç | [193 sayılı Kanun](https://www.mevzuat.gov.tr/MevzuatMetin/1.4.193.pdf) m. 75 |
| Vergi oranları %15, %10 ve %5 | 193 m. 94/16 üç grubu ayırır; oranlar ikincil kaynaktan alındı, kararın resmî metni okunamadı |

## Sonuçlar

- Veri dışa aktarma biçimi 20 oldu: `pension_contracts`.
- Hesaba katılmayanlar sayfada yazar: işveren katkısı, otomatik katılımın ek katkısı, döviz, kısmi ödeme, giriş aidatı.
- Aynı yılın ortasında başlayan ya da ara ödeme yapan için yıllık devlet katkısı yaklaşıktır: aylık katkının 12 katından hesaplanır.
- Devlet katkısı oranı değişirse `PensionRules::STATE_RATE` güncellenmelidir; yıllık sınır `Payroll::YEARS` ile birlikte yenilenir.
- Net varlığa, takvime ve hatırlatmalara bağlanması, API ve telefon ekranı sonraki aşamalardadır.
- `down()` emeklilik kayıtlarını siler.
