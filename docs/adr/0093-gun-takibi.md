# 0093. Gün takibi

- Durum: Kabul edildi
- Tarih: 2027-01-01

## Bağlam

Altın günü ve para gününde her dönem aynı miktar toplanır, toplananı sırası gelen alır. Kişi sırasını alana kadar alacaklı,
aldıktan sonra borçludur; bunu çoğu kişi kâğıtta ya da aklında tutuyor.

## Karar

1. `/savings-circles` yalnızca kullanıcının kendi kaydıdır. Üye daveti, ortak liste, ileti ve ödeme yoktur.
2. Gün (`savings_circles`) ne toplandığını (TL, dolar, euro, gram, çeyrek, yarım ya da tam altın), hisse başına miktarı ve
   sıklığı tutar. Her hisse bir dönemdir (`savings_circle_rounds`). Miktar, portföydeki gibi birimin on binde biridir.
3. Alacak ve borç saklanmaz; işaretlenen dönemlerden tam sayıyla hesaplanır:

   ```text
   başkasının sırası: verilen = miktar × kullanıcının hissesi
   kendi sırası     : alınan  = miktar × (toplam hisse − kullanıcının hissesi)
   durum            = verilen − alınan      (artı alacak, eksi borç)
   ```

   Sıra sahibinin kendi payını koyup geri alması sonucu değiştirmez; bu yüzden ayrıca sorulmaz. Gün bitince durum sıfırdır.
4. İşaretlenen dönem o günkü miktarı saklar. Gün sonradan düzeltilirse (üye ayrıldı, miktar değişti, sıralar değişti)
   yalnızca kalan dönemler değişir.
5. Kura her toplanmada çekilebilir; sıra boş bırakılabilir, sonra yazılır.
6. TL karşılığı son fiyatla gösterilir: alacakta alış, borçta satış fiyatı. Fiyat eskiyse günü yazılır, yoksa karşılık yazılmaz.
7. Sıradaki kişinin adı isteğe bağlıdır ve tutarlar gizliyken o da gizlenir. Veri dosyasına girer, hesapla birlikte silinir.

## Sonuçlar

- Hesap bakiyesi, net varlık, takvim ve hatırlatma bu kaydı henüz bilmez; ikinci aşamanın işidir.
- Geç verilen ödemenin gerçek günü sorulmaz, toplanma günü yazılır.

## Kapsam dışı

- Hesaba bağlama, hatırlatma ve net varlık (2. aşama); API ve telefon (3. aşama).
- Dönemden döneme değişen miktar: gün düzeltilerek girilir.
