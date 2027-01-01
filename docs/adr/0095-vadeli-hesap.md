# 0095. Vadeli hesap

- Durum: Kabul edildi
- Tarih: 2027-01-01

## Bağlam

Vadeli hesap açan kullanıcı iki şeyi bilmek ister: vade ne zaman doluyor ve vergi kesildikten sonra eline ne geçecek.
Uygulamada vadeli paranın yeri yoktur; hesap açılırsa faizi, elle izlenen varlık açılırsa vadesi görünmez.

## Karar

1. `/term-deposits` vadeli hesapları izler (`term_deposits`): banka, para birimi, anapara, yıllık oran, açılış ve vade günü.
   Bu aşamada yalnızca kayıttır; hesap bakiyesi ve net varlık değişmez.
2. Getiri saklanmaz, hesaplanır (`DepositRules`). Faiz ve vergi ayrı ayrı kuruşa, yarım yukarı yuvarlanır:

   ```text
   gün  = vade günü − açılış günü
   brüt = anapara × yıllık oran × gün ÷ 365
   net  = brüt − brüt × kesinti
   ```

3. Kesinti boş bırakılırsa açılış gününe göre yasal oran kullanılır; yazılırsa o geçerlidir. Oranı tabloda olmayan eski
   günlerde kullanıcıya sorulur, tahmin edilmez.

   | Kural | Değer | Kaynak |
   |---|---|---|
   | TL, 6 aya kadar ve 1 yıla kadar | %17,5 ve %15 | [10041 sayılı Karar](https://www.resmigazete.gov.tr/eskiler/2025/07/20250709-6.pdf), 9 Temmuz 2025'ten sonra açılan ya da yenilenen hesap |
   | TL, 1 yıldan uzun | %10 | [Yapı Kredi](https://www.yapikredi.com.tr/bireysel-bankacilik/mevduat-urunleri/mevduat-stopaj-oranlari) |
   | Döviz | %25 | aynı banka sayfası, 28 Haziran 2023'ten sonra |
   | Güvence sınırı, 2026 ve 2027 | 1.200.000 ve 1.600.000 TL | [haber](https://www.memurlar.net/haber/1187579/mevduat-sigortasi-limiti-2027de-1-6-milyon-tl-oldu.html); TMSF'nin sayfası okunamadı |

4. Güvence sınırı kişi ve banka başınadır, faiz dâhildir. Aynı bankadaki TL hesapların vade sonu toplamı sınırı aşarsa uyarılır.
   Banka adının büyük küçük harfi ve boşluğu önemsizdir. Yılın sınırı yazılmadıysa bilinen son yıl kullanılır ve yılı söylenir.
5. Vadesi dolan hesap **yenilenir**: eskisi yenisinin açıldığı gün, ele geçen tutarla kapanır; ikisi tek DB işleminde yazılır.
   Ya da **kapatılır**. Erken bozmada faizi banka belirler; uygulama tahmin etmez, ele geçen toplamı kullanıcı yazar.
6. Yanlış kapatılan hesap yeniden açılabilir. Yenileme geri alınacaksa yeni hesap ayrıca silinir.

## Sonuçlar

- Oranlar ve sınır değişince `DepositRules` tablolarına yeni gün ya da yıl eklenir; eski kayıtların hesabı değişmez.
- Banka kuruşu farklı yuvarlayabilir ya da dövizde 360 günlük yıl kullanabilir; gerçek bir dekontla karşılaştırılmadı.

## Kapsam dışı

- Banka faizlerini karşılaştırmak ve nereye yatırılacağını önermek.
- Altın hesabı, ara ödemeli ve değişken faizli hesap.
- Aynı bankadaki vadesiz ve döviz hesaplarını güvence sınırına katmak; sayfa bunların da sayıldığını söyler.
- API ve telefon: sonraki aşama. Hesaba, net varlığa, takvime ve hatırlatmalara bağı [ADR 0096](0096-vadeli-hesap-baglantilari.md) kurdu.
