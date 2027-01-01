# 0094. Gün takibinin hesaba, portföye ve net varlığa bağlanması

- Durum: Kabul edildi
- Tarih: 2027-01-01

## Bağlam

Gün takibi ([ADR 0093](0093-gun-takibi.md)) yalnızca kayıttı. Verilen para hesaptan elle düşülüyor, içerideki alacak net
varlıkta görünmüyor, toplanma günü hatırlatılmıyordu.

## Karar

1. "Verdim" ve "Aldım" günü ve paranın yerini sorar. Yer seçmek isteğe bağlıdır; son seçilen hazır gelir.

   | Ne toplanıyor? | Verirken | Alırken |
   |---|---|---|
   | TL | TL hesabı | TL hesabı |
   | Dolar, euro | aynı birimde hesap ya da portföy | aynı birimde hesap ya da portföy |
   | Altın | TL hesabı (kuyumcuya ödenen tutar yazılır) ya da portföy | portföy |

2. Hesaptaki karşılık, borçlardaki gibi karşı ucu boş transferdir ([ADR 0043](0043-borc-ve-krediler.md)); gelir ve gider
   sayılmaz. Portföydeki karşılık o günün **alış** fiyatıyla, masrafsız bir alış ya da satış kaydıdır: altın el değiştirince
   net varlık değişmez. Fiyat bilinmiyorsa ya da elde o kadar altın yoksa kayıt reddedilir.
3. Dönem en çok birine bağlıdır (`savings_circle_rounds.transfer_id`, `portfolio_trade_id`; ikisi de tekil ve `RESTRICT`).
   Bağlı transfer (409 `circle_linked`) ve portföy kaydı tek başına değişmez ya da silinmez. "Geri al" ve günü silmek ikisini
   birlikte siler; hesap arşivdeyse ya da alınan altın bu arada satıldıysa reddedilir.
4. Kilit sırası hesaplar, kullanıcı, gündür. İkinci tıklama ikinci kayıt yazmaz.
5. Alacak ya da borç, gün başına bir kalem olarak net varlığa girer, geçmişi de işaretlerden hesaplanır. Altında değer
   portföydeki gibi alış fiyatıyladır. Yer değiştiren para hesaptaki ya da portföydeki karşılığını tam götürür; kalan değişim
   "Altın ve döviz fiyatı"na yazılır. Hesaba yansıtılmadan işaretlenen dönem "Eklenen ve kapanan kalemler"de görünür.
6. Gün bitip bütün sıralar alındıysa alacak ve borç sıfırdır; miktar yolda değiştiği için kalan fark taşınmaz.
7. Toplanma günleri takvimde ve ödeme hatırlatmasındadır (`circle`, `circle_turn`). Kişi adı hiçbirine yazılmaz.
8. Nakit akışı ve harcama planı yalnızca TL ve dövizde **verilecekleri** sayar. Kullanıcının sırasında eline geçecek para,
   kişilerden alacaklar gibi sayılmaz; altının tutarı fiyata bağlı olduğundan o da girmez. Günü geçmiş ama işaretlenmemiş
   dönem çoğunlukla verilmiştir; plana bugünün gideri diye yazılmaz.
9. Veri dosyasının biçimi 13'tür: dönemlere `transfer_id` ve `portfolio_trade_id` eklendi. `finance:ledger:check` bağın
   yönünü ve miktarını denetler (`circle.links`).

## Sonuçlar

- `/savings-circles` uçları ve telefon ekranları web'le aynı servisi, aynı kuralları ve aynı metinleri kullanır. Miktarı,
  kalanı ve TL karşılığını sunucu hesaplar; telefon yalnızca yazar.
- Gün takibi sayfası borcun TL karşılığını satış fiyatıyla, net varlık alış fiyatıyla gösterir; aradaki fark makastır.
- "Hepsini yapıldı say" hesaba ve portföye yazmaz: geçmiş ödemeler bakiyede zaten olabilir.
- Sıra alındıktan sonra verilenler "ödediğin borç anaparası" satırına girmez.
- Göçün geri alınması bağlı transferleri siler, portföy kayıtlarını bırakır.

## Kapsam dışı

- Hesaptan ya da portföyden kısmen verme; bir dönem tek yerden yazılır.
