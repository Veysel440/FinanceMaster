# 0030. Excel (.xlsx) ekstreyi içe aktarma

- Durum: Kabul edildi
- Tarih: 2026-12-10

## Bağlam

Bankaların çoğu hesap hareketlerini internet şubesinden Excel olarak verir.
İçe aktarma yalnızca CSV ve PDF okuyordu; kullanıcıya "önce CSV olarak
kaydedin" deniyordu. Bu ek adımda Türkçe Excel tarihleri ve ondalık
virgülleri bozabiliyor, kullanıcı da çoğu zaman vazgeçiyordu.

.xlsx bir ZIP içinde XML parçalarıdır. Dışarıdan gelen ZIP ve XML; sıkıştırma
bombası, XXE, varlık genişletme ve yol aşımı gibi bilinen saldırıların
taşıyıcısıdır. Bu yüzden genel amaçlı bir kütüphane yerine, yalnızca bir
ekstrenin ihtiyaç duyduğunu okuyan küçük bir okuyucu yazıldı.

## Karar

`App\Services\Import\Xlsx\XlsxTableReader`, dosyayı CSV ve PDF ile aynı
hücre tablosuna (`list<list<string>>`) çevirir. Başlık bulma, banka şablonu,
öğrenilen şablon, tarih/tutar ayrıştırma ve mükerrer denetimi değişmeden
aynı yoldan geçer. Biçim uzantıdan değil içerikten anlaşılır: `PK\x03\x04`
xlsx, OLE imzası eski .xls ya da parolalı dosya demektir.

### Ne okunur

- İlk **görünür** sayfa (`hidden`/`veryHidden` atlanır), 1904 tarih sistemi
  dahil.
- Paylaşılan dizeler (zengin metin birleştirilir, okunuş metni `rPh`
  atılır), satır içi dize, formül sonucu, mantıksal değer. Hata hücresi boş.
- Sayı hücresi stiline bakılır: tarih biçimli (yerleşik 14–22, 27–36,
  45–58 ya da özel kodda d/m/y/h/s) ise seri gün `Y-m-d` tarihine çevrilir.
  1900 sistemindeki Excel artık gün hatası (1900-02-29) hesaba katılır.
- Diğer sayılar ondalık noktalı metne yazılır; kayan nokta kalıntısı
  (`-349.99000000000001`) 10 basamakta yuvarlanır. Tam üç ondalıklı sayıya
  dördüncü sıfır eklenir: `1.234` CSV kuralında binlik ayraç sanılırdı.
- Sütun, hücrenin `r` adresinden alınır; boş hücreler atlanmış olsa da
  sütunlar kaymaz.

### Güvenlik

- **Sıkıştırma bombası:** her parça akış olarak açılır, açılan bayt bir akış
  süzgecinde (`ByteLimitFilter`) sayılır ve 16 MB'ta kesilir; ötesi hiç
  açılmaz. Arşivde en fazla 500 parça. Sayfa okunurken gereken satır
  sayısına (başlık taraması + 2000 + 1) ulaşılınca okuma durur; dev bir
  sayfanın kalanı açılmaz. Gereken satırlara ulaşılamadan sınıra gelinirse
  dosya "çok büyük" diye reddedilir.
- **XXE ve varlık genişletme:** DOCTYPE içeren her parça reddedilir;
  `LIBXML_NONET`, ağdan hiçbir şey yüklenmez. libxml'in metin düğümü sınırı
  kaldırılmaz.
- **Yol aşımı:** ilişki hedefinde `:` ya da `\` varsa, kökün üstüne çıkıyorsa
  ya da `TargetMode="External"` ise izlenmez.
- **Bozuk XML yarım tablo döndürmez:** okuma sırasında herhangi bir XML
  hatası dosyayı reddeder. Aksi hâlde eksik satırlar fark edilmeden içe
  aktarılırdı (veri kaybı).
- CSV ile aynı sınırlar: 50 sütun, satır başına 4096 bayt, 2000 satır;
  yükleme sınırı CSV'deki gibi.
- Geçici dosya `finally` içinde silinir; açık akışlar ve libxml durumu her
  hâlde geri alınır.

### Kullanıcıya mesajlar

Eski .xls ya da parolalı dosya, bozuk dosya, sayfası olmayan dosya ve çok
büyük dosya için ayrı, ne yapılacağını söyleyen mesajlar.

## Sonuçlar

- Excel ekstresi dönüştürmeden yüklenir; önizleme `source: "xlsx"` döner,
  arayüz "Excel" etiketi gösterir. Kendi dışa aktardığımız .xlsx (ADR 0029)
  geri yüklenebilir.
- Eski .xls okunmaz (ikili BIFF biçimi; ayrı ve riskli bir ayrıştırıcı
  gerekir). Kullanıcıya .xlsx olarak kaydetmesi söylenir.
- Formüller hesaplanmaz; dosyada kayıtlı son sonuç okunur.

## Ölçümler

2000 satırlık banka dosyası (83 KB) ve 1,6 MB'lık, 50 bin satırlık dosyanın
ilk 2000 satırı:

| Tur | Değişiklik | 2000 satır | 50 bin satırlık dosya | Bellek (büyük) |
|---|---|---|---|---|
| 1 | Parçayı dizeye okuyup XMLReader | ~56 ms | ~115 ms | +14,1 MB |
| 2 | Akışla okuma, bayt süzgeci, erken durma | ~56 ms | ~53 ms | +1,2 MB |
| 3 | Her düğümde `@` hata bastırması kaldırıldı | ~54 ms | ~50 ms | +1,2 MB |

Küçük dosyada (300 satır) 3. tur ~17 ms'den ~10 ms'ye indi.

## Testler

`tests/Feature/Api/XlsxImportTest.php` (15 test): gerçekçi banka düzeni,
metin hücreleri, dışa aktarılan dosyanın geri yüklenmesi, hücre türleri ve
seyrek sütunlar, gizli sayfa ve 1904 tarihleri, satır sınırı, XXE ve
varlık genişletme, yol aşımı, sıkıştırma bombası ve parça sayısı, eski/bozuk/
yabancı dosyalar, sütun ve satır uzunluğu sınırları, öğrenilen şablon,
seri gün takvimi, tarih biçim kodları, sayı yazımı.

Mutasyon denemesi: 21 değişikliğin 20'si yakalandı. Kaçan tek değişiklik
(hedefte `:` ve `\` denetimini kaldırmak) davranışı değiştirmiyor: böyle bir
yol arşivde zaten bulunmaz. Denetim, ileride değişebilecek bir ayrıntıya
güvenmemek için kalıyor.
