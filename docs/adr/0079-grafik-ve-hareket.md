# 0079. Ortak grafik alanı ve sayfa hareketi

- Durum: Kabul edildi
- Tarih: 2026-12-25

## Bağlam

Her sayfa grafiğini kendi çiziyordu. Eksende tutar yoktu, değerler yalnızca tabloda okunuyordu. Aynı gelir-gider ikilisi
üç sayfada üç ayrı renkteydi ve koyu temada varlık ile borç, renk körlüğünde birbirine karışıyordu.

## Karar

1. **Çizim sunucuda kalır**, grafik kitaplığı eklenmez. `ChartScale` bütün grafiklerin ölçeğidir: sıfırı hep içerir, kılavuz
   çizgileri 1, 2, 5 × 10ⁿ aralığına oturur, konumlar 1000 × 1000 birimlik alanda tam sayıdır.
2. **Tek bileşen takımı:** `chart.plot` (kılavuz, eksen, değer kutusu), `chart.columns`, `chart.flow` (gelir-gider),
   `chart.legend` ve doluluk çubukları için `ui.meter`. Sayfa yalnızca kendi verisini verir.
3. **Değer kutusu** fareyle, dokunarak ve ok tuşlarıyla açılır (Alpine: `chart`). Metinler sunucuda biçimlenir, sayfaya
   `textContent` ile yazılır. Değere tek yol değildir: her grafiğin tablosu ya da ekran okuyucu listesi vardır.
4. **Gizlilik modunda** grafik çizilmez, verisi de sayfaya yazılmaz. Taksit takviminde bütün aylar eşit boydadır.
5. **Renk:** gelir ve varlık `chart-in`, gider ve borç `chart-out`. İkili iki temada da renk körlüğü ve karşıtlık
   denetiminden geçti (en yakın fark açıkta ΔE 8,2, koyuda 9,8; sınır 8). Kırmızı yalnızca aşım ve eksi bakiye içindir.
6. **Hareket kısadır ve bir kez olur** (en çok bir saniye): bölümler sırayla yerleşir, sütun yükselir, çubuk dolar, çizgi
   soldan sağa çizilir. Ekranda olmayan grafik görününce başlar. İşletim sisteminde hareketi azalt açıksa hareket yoktur;
   JavaScript kapalıysa ve yazdırırken grafik tam görünür.

## Sonuçlar

- Yeni grafik için geometri yazılmaz; `ChartScale::of()` ve bileşen yeter.
- Yıllık senaryoda değer kutusu en çok 120 günde durur, çizgi yine her günü gösterir.
- Tarayıcının sayfalar arası geçişi (View Transitions) denendi ve alınmadı: on tıklamanın ikisinde göründü, konsola hata yazdı.
