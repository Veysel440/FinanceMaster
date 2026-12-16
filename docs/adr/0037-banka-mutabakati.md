# 0037. Banka hesap mutabakatı

- Durum: Kabul edildi
- Tarih: 2026-12-16

## Bağlam

Bakiye, hareketlerden hesaplanır. Unutulan, iki kez yazılan ya da yanlış
girilen tek bir kayıt, bakiyeyi bankadakinden sessizce ayırır. Kullanıcının
bunu fark edip nedenini bulması için bir yol yoktu.

Benzer uygulamalar (YNAB ve benzerleri) her harekete "bankada göründü" işareti
koydurur, sonra bakiyeleri karşılaştırıp işaretlileri kilitler. Bu, her harekete
elle dokunmayı ister; fark çıkınca nedenini aramak da kullanıcıya kalır.

## Karar

### 1. İstisna işaretlenir, kural değil

Kullanıcı bankadaki bakiyeyi ve günü yazar. Kayıtlarla aynıysa mutabakat hemen
tamamlanır. Değilse yalnızca bankada **görünmeyen** hareketler işaretlenir.

### 2. Harekete durum sütunu eklenmez

Tamamlanan mutabakat, günü ve o andaki en büyük işlem ve transfer numarasını
tutar. Kapsadığı hareketler bunlarla bulunur; beklemede bırakılanlar
`reconciliation_pending` tablosundadır. Transferin iki ucu kendiliğinden ayrı
değerlendirilir. İçe aktarma, SMS, düzenli işlem ve taksit yazan kodun hiçbiri
değişmez.

### 3. Onaylı kayıt kilitlenmez, sapma gösterilir

Kapsamın bugünkü toplamı, onaylanan bakiyeyle her açılışta karşılaştırılır.
Onaylı bir işlem değişir ya da silinirse, transfer silinirse, açılış bakiyesi
değişirse sayfa farkı ve denetim kaydından hangi kaydın değiştiğini gösterir.
Not ya da kategori değişikliği sapma sayılmaz. Sonradan eklenen geçmiş tarihli
kayıt sapma değil, onaylanmamış harekettir.

### 4. Fark aranır

`DiscrepancyFinder` yalnızca farkı kuruşu kuruşuna kapatan olasılıkları önerir:

| Olasılık | Nasıl bulunur |
|---|---|
| Geçen sefer bekleyenler hâlâ bekliyor | Beklemedekilerin toplamı |
| Bir günden sonrası yansımamış | En yeniden eskiye birikimli toplam |
| İki kez yazılmış | Aynı tutar, en çok 3 gün arayla |
| Bir, iki ya da üç hareket yansımamış | Tablo aramasıyla, en küçük küme |
| Gelir ile gider karışmış | Fark, tutarın iki katı |
| Rakam ya da basamak hatası | Komşu iki rakam ya da 10 ve 100 kat |

Arama sınırlıdır: tekliler 300, ikililer en yeni 100, üçlüler en yeni 30
harekette. Beklemede bırakılanlar bu sınıra takılmaz, hep listelenir. En çok
dört öneri çıkar. Hiçbir öneri kendiliğinden uygulanmaz.
Nakit hesapta "yansımamış" önerisi ve işareti yoktur.

### 5. Bulunamayan fark açıkça kapatılır

Kalan fark için gelir ya da gider kaydı yazılır. Hesabın ilk mutabakatında
bunun yerine açılış bakiyesi düzeltilebilir; sonrakilerde bu yol kapalıdır,
çünkü önceki onayı bozar. İki yol da denetim kaydına girer.

Düzeltme, sayfada görünen farkla birlikte gönderilir. Kayıtlar o sırada (SMS,
düzenli işlem, ikinci sekme) değiştiyse düzeltme yazılmaz; yoksa yeni kayıt
sahte bir gelirle sessizce silinirdi.

## Sonuçlar

- Hesap başına tek mutabakat sürer. Hesap satırı kilitlenir; aynı düzeltme iki
  kez yazılmaz.
- Yalnızca son mutabakat geri alınır. Düzeltme kaydı işlem olarak kalır.
- Gizlilik modunda karşılaştırma çizilmez: tutarlar sayfanın verisinde de yoktur.
- Banka bağlantısı yoktur; bakiyeyi kullanıcı yazar.
- 50.000 işlemli hesapta en yavaş sorgu 0,1 saniye dolayındadır; yeni indeks
  gerekmedi.
