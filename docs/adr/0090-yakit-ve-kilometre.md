# 0090. Yakıt ve kilometre

- Durum: Kabul edildi
- Tarih: 2026-12-31

## Bağlam

Araç sayfası ([ADR 0089](0089-araclar-ve-son-gunleri.md)) aylık maliyeti gösteriyordu, ama aracın ne kadar yaktığını ve bir
kilometrenin kaça geldiğini göstermiyordu. Yakıt gideri zaten yazılıyor; eksik olan litre ile kilometre.

## Karar

1. Litre ve kilometre ayrı bir sayfada değil, giderin formunda yazılır ("Yakıt aldım"). `fuel_fills` her yakıt giderine en çok
   bir satır ekler; gün ve tutar kopyalanmaz, giderden okunur. Gider silinirse ya da gelire çevrilirse yakıt kaydı da silinir.
2. Tüketim iki dolu depo arasında hesaplanır. İlk dolumun yakıtı önceki yolda harcanmıştır, sayılmaz; aradaki eksik dolumlar
   toplama girer. Bir dolu depo varsa sayı gösterilmez.

   ```text
   100 km'de tüketim = ilk dolu depodan sonra alınan litre × 100 ÷ iki dolu depo arasındaki km
   km başına yakıt   = aynı alışların tutarı ÷ aynı km
   ```

3. Km başına toplam maliyet, ilk kayıttan sonraki günden son kayda kadar projeye yazılan bütün giderler eksi iadelerdir,
   aradaki yola bölünür. Araca proje bağlanmadıysa gösterilmez. Dönem sayının yanında yazılır, çünkü yılda bir ödenen sigorta
   kısa dönemde sonucu yükseltir.
4. Hesap tam sayıyladır: litre santilitre olarak saklanır, sonuç yarımda yukarı yuvarlanır.
5. Kilometre, tarihi önceki kayıttan düşük, sonraki kayıttan yüksek olamaz. Aynı günün kayıtları karşılaştırılmaz.
6. Yeni yakıt giderinde proje seçilmezse aracın projesi yazılır (projenin tarihleri uyuyorsa); formda söylenir. Düzeltmede
   proje kendiliğinden değişmez.
7. İade edilen tutar düşülür; tümüyle iade edilen alış sayılmaz. Yakıtlar farklı para birimlerindeyse maliyet gösterilmez.
8. API ve telefon aynı kaydı ve hesabı kullanır: araçlar `/vehicles`, yakıt alanları `/transactions` içindedir. Yakıt alanlarını
   göndermeyen eski istemcinin düzeltmesi litreyi ve kilometreyi silmez.

## Sonuçlar

- Yazılmayan bir yakıt alışı tüketimi olduğundan düşük gösterir; uygulama bunu bilemez.
- Fişte yakıttan başka ürün varsa ya da işlem kategorilere bölündüyse tutarın tamamı yakıt sayılır.
- Taksitli alışa ve krediye yakıt bilgisi yazılmaz: tutar taksitlere bölünmüştür.

## Kapsam dışı

- Elektrikli araçta kWh ve LPG ile benzinin ayrı izlenmesi.
- Banka metninden ya da fiş fotoğrafından litre okuma.
