# 0086. Garanti ve iade takibi

- Durum: Kabul edildi
- Tarih: 2026-12-31

## Bağlam

Kullanıcı aldığı ürünü ne zamana kadar geri verebileceğini ve garantisinin sürüp sürmediğini genellikle fişten hatırlamaya
çalışır. Alışveriş uygulamada zaten kayıtlıdır; eksik olan teslim günü ile sürelerdir.

## Karar

1. `/warranties` ürünleri izler (`warranties`): ad, satıcı, alındığı yer, teslim günü, iade ve garanti süresi, tamirde geçen gün.
   Harcama sayfasındaki "Garantisini izle" formu dolu getirir. İşlem silinirse ürün kaydı kalır, bağlantısı boşalır.
2. Son günler saklanmaz, teslim gününden hesaplanır (`Warranty`) ve o gün dâhildir:

   ```text
   iade    = teslim + iade süresi (gün)
   garanti = teslim + garanti süresi (ay) + tamirde geçen gün
   ```

3. Süreler resmî metindendir:

   | Kural | Değer | Kaynak |
   |---|---|---|
   | İnternetten, telefonla ya da kapıda alışta vazgeçme | 14 gün | [Mesafeli Sözleşmeler Yönetmeliği](https://www.mevzuat.gov.tr/mevzuat?MevzuatNo=20237&MevzuatTur=7&MevzuatTertip=5) m. 9, istisnalar m. 15 |
   | Garanti | en az 2 yıl | [6502 sayılı Kanun](https://www.mevzuat.gov.tr/mevzuat?MevzuatNo=6502&MevzuatTur=1&MevzuatTertip=5) m. 56 |
   | Tamirde geçen süre | garantiye eklenir | [Garanti Belgesi Yönetmeliği](https://www.mevzuat.gov.tr/mevzuat?MevzuatNo=19782&MevzuatTur=7&MevzuatTertip=5) m. 6 |
   | Kusursuzluğu satıcının kanıtladığı süre | 6 ay | 6502 m. 10 |

4. İnternetten alışta satıcı 14 günden kısa süre yazmışsa 14 gün sayılır; daha uzunu geçerlidir. İadesi olmayan ürün 0 ile
   belirtilir. Mağazadan alışta yasal süre yoktur: süre yazılmadıysa "satıcıya sor" denir, tahmin edilmez.
5. En yakın son gün üsttedir. İadeye 3, garantiye 30 gün kala satır vurgulanır. İzlenmesi bırakılan ürün silinmez, altta durur.
6. Son günün tatile rastlaması hesaba katılmaz: gösterilen gün yasal günden önce olabilir, sonra olamaz.
7. API ve telefon aynı kuralları kullanır (`/warranties`). Kalan günü sunucu sayar: telefonun saati yanlış olsa da değişmez.

## Kapsam dışı

- Hukuki tavsiye, dilekçe ve ürünün iade edilip edilemeyeceğine karar vermek; istisnalar yalnızca yazılır.
- Fiş ya da garanti belgesi fotoğrafı: kişisel veri ve depolama yükü getirir.
- Hatırlatma ve takvim: [ADR 0087](0087-kira-ve-garanti-hatirlatmasi.md).
