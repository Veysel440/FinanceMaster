# 0100. Maaş ve vergi dilimi

- Durum: Kabul edildi
- Tarih: 2027-01-01

## Bağlam

Brüt maaşı değişmeyen çalışanın neti yıl içinde azalıyor; hangi ay ve ne kadar azalacağı bordroya kadar bilinmiyor.

## Karar

1. `/salary` brüt maaştan yılın on iki aylık netini hesaplar. Yalnızca hesaptır: gelir kaydı açmaz, bakiye değiştirmez.
2. Kayıt `salary_entries` tablosundadır: ay, tür ve brüt tutar. `salary` sonraki kayda kadar sürer (0: o aydan sonra maaş yok),
   `extra` yalnızca o aya eklenir. Kişi, ay ve tür tekildir; aynı ay yeniden yazılınca değişir. Net saklanmaz.
3. Hesap `Payroll`'dadır, tam sayıyla yapılır. Yılın asgari ücreti ve ücret tarifesi koddadır; girilmemiş yılda hesap yapılmaz.
4. Yeni işte matrah ve istisna sıfırdan başlar. Çalışan eski matrahını yeni işverenine bildirdiyse iş değişikliğini işaretlemez.
5. Yıllık beyan gerekiyorsa sayfa söyler; iş değiştirende martta çıkacak yaklaşık fark vergiyi yazar.
6. Gizlilik modunda tutarlarla birlikte dilim de gizlenir: hangi ay dilim değiştiği maaşı ele verir.

## Dayanaklar (1 Ocak 2027'de okundu)

| Kural | Kaynak |
|---|---|
| Günlük brüt asgari ücret 1.432,20 TL, 2027 boyunca; aylığı 30 katı | [Asgari Ücret Tespit Komisyonu Kararı](https://www.resmigazete.gov.tr/eskiler/2026/12/20261225-6-1.pdf) |
| SGK tavanı asgari ücretin 9 katı | [5510 sayılı Kanun](https://www.mevzuat.gov.tr/MevzuatMetin/1.5.5510.pdf) m. 82 |
| Asgari ücret istisnası; birden çok işverende yalnızca en yüksek ücrette | [193 sayılı Kanun](https://www.mevzuat.gov.tr/MevzuatMetin/1.4.193.pdf) m. 23/18 |
| Hesap sırası, prim toplamı %15, damga binde 7,59, istisnanın işe başlanan aydan sayılması | [Tebliğ 319](https://resmigazete.gov.tr/eskiler/2022/01/20220127-5.htm), örnek 5, 7 ve 15 |
| Yeni işverenin sıfır matrahla başlaması ve çalışanın bildirim hakkı; ilk işvereni çalışanın seçmesi | [Tebliğ 311](https://www.resmigazete.gov.tr/eskiler/2020/05/20200527-10.htm) m. 19, 21 |
| Beyan sınırları: toplamda dördüncü, sonraki işverenlerde ikinci dilim | 193 sayılı Kanun m. 86/1-b |
| 2027 dilimleri | Gelir Vergisi Genel Tebliği Seri No 337 ([ADR 0091](0091-kira-beyani.md) ile aynı kaynak) |

`PayrollTest` tebliğin örnek tablolarını kuruşuna kadar doğrular.

## Sonuçlar

- Veri dışa aktarma biçimi 18 oldu: `salary_entries`.
- Her yılın sonunda yeni asgari ücret ve tarife `Payroll::YEARS` tablosuna eklenmelidir; eklenmezse sayfa o yıl hesap yapmaz.
- Hesaba katılmayanlar sayfada yazar: işverenin yaptığı diğer kesintiler, sendika aidatı, engellilik indirimi, yemek ve yol, aynı anda iki iş,
  SGK tavanını aşan ikramiyenin sonraki aylara kalan primi.
- Netin düzenli gelire ve nakit akışına bağlanması, API ve telefon ekranı [ADR 0101](0101-maasin-duzenli-gelire-baglanmasi.md)'dedir.
- `down()` maaş kayıtlarını siler.
