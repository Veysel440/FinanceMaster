# 0102. Zekât takibi

- Durum: Kabul edildi
- Tarih: 2027-01-02

## Bağlam

Zekâta giren para, altın, döviz ve alacak uygulamada zaten kayıtlıdır; kullanıcı yine de her yıl bunları elle topluyordu. Kurallar Diyanet
İşleri Başkanlığı'nın "Zekât Sıkça Sorulanlar" kitabından ve fetva sitesinden ([fetva.diyanet.gov.tr](https://fetva.diyanet.gov.tr)) alındı.

## Karar

1. Nisap 80,18 gram 24 ayar altındır; güncel alış fiyatıyla TL'ye çevrilir. Zekât, net tutarın kırkta biridir. Fiyat yoksa hesap yapılmaz.
2. Kalemler net varlıktan gelir ([ADR 0036](0036-net-varlik.md)). Her kalem katılabilir ya da çıkarılabilir: ziynet altını, ümit kesilen alacak ve
   ev için biriken para kişiye ve mezhebe göre değişir. Yalnızca varsayılandan farklı seçim saklanır.

   | Kalem | Varsayılan |
   |---|---|
   | Hesap, vadedeki anapara, altın ve döviz, kişilerden alacak, günde biriken, elle yazılan "yatırım" | katılır |
   | Ev, araç, elle yazılan "diğer varlık" | katılmaz |
   | Kart borcu, kişilere borç, elle yazılan "diğer borç" | tamamı düşülür |
   | Taksit ve kredi | yalnızca bir kamerî yıl içinde ödenecek kısmı düşülür |
   | Elle yazılan kredi | düşülmez; bu yıl ödenecek kısmı bilinmez |

3. Kredide düşülen, anapara payıdır. Faiz günü gelmeden borç değildir; bu tercih zekâtı eksik değil fazla çıkarır.
4. Yıl kamerîdir. Gün, 30 yılda 10.631 gün oranıyla başlangıçtan hesaplanır; `ext-intl` gerekmez. Hilale göre bir gün oynayabilir.
5. Günü gelen yıl, kullanıcı düğmeye basınca o günkü tutarlarla saklanır ve sonradan değişmez. Nisaba ulaşılmadıysa yıl yazılmaz, kullanıcı
   yeni başlangıcı yazar.
6. Verilenler ayrı tabloda durur, hesap bakiyesini değiştirmez. Kalan, bütün yılların zekâtı eksi verilen zekâttır; önceden verilen eksi görünür ve
   sıradaki yıldan düşer. Fitre ve sadaka kalandan düşmez.

## Sonuçlar

- Veri dışa aktarma biçimi 20 oldu: `zakat_settings`, `zakat_years`, `zakat_payments`.
- Başlangıç en çok üç yıl önce olabilir; daha eski yılların tutarı bilinemez.

## Kapsam dışı

- Ticaret malı, tarım ürünü ve hayvan zekâtı; fitre tutarının önerilmesi.
- Takvim ve hatırlatma, verileni hesaba gider olarak yazma, API ve telefon ekranı sonraki aşamalardadır.
