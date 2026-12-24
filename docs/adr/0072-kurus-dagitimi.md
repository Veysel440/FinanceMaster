# 0072. Kuruş dağıtımı tek yerdedir

- Durum: Kabul edildi
- Tarih: 2026-12-24

## Bağlam

Bir bütünü parçalara bölen "en büyük kalan" hesabı iki yerde ayrı ayrı yazılıydı (rapor yüzdeleri ve
kart limit çubuğu). Kısmi iade, bölünmüş işlemin paylarına aynı kuralla dağıtılacak; üçüncü bir kopya
kuruş kaybı riski getirirdi. Ayrıca iki para hesabı kayan noktayla yapılıyordu. Biri yanlış sonuç
veriyordu: 20.000 ₺ bütçeye %0,35 artışla 20.070 ₺ yerine 20.080 ₺ öneriliyordu.

## Karar

1. **`MoneyAllocator` tek dağıtıcıdır.** Herkes aşağı yuvarlanmış payını alır; artan kuruşlar kalanı en
   büyük olanlara birer birer verilir, eşitlikte küçük sıra öncedir. Payların toplamı her zaman
   tutardır, sıfır oran pay almaz, eksi tutarın dağılımı artı olanın ters işaretlisidir. Hepsi sıfır ya
   da eksi oran reddedilir.
2. Ara çarpım 64 bite sığmasa da sonuç tamdır (`IntegerMath::divMod`).
3. **Taksit takvimi ayrı kalır.** Bölünemeyen kuruşların tümü bankalardaki gibi ilk taksite yazılır; en
   büyük kalan yöntemi onları ilk taksitlere dağıtırdı.
4. Değişken fatura ortalaması, enflasyon bütçe önerisi ve hedefin aylık tutarı tam sayıyla hesaplanır.

## Kayan nokta nerede kalır

- Enflasyon oranları, birikimli fiyat seviyeleri ve onlardan çıkan **tahminler** (hedefin vade
  tarihindeki karşılığı, reel gelir ve gider): üslü büyüme tam sayıyla yazılamaz. Kayda dönüşmezler.
- Olağandışı harcama eşiği: istatistiksel karşılaştırmadır.
- Bildirim metinleri ve v1'in grafik sayıları: yalnızca gösterim; tam tutar ondalık metinle de verilir.

## Sonuçlar

- Rapor yüzdeleri ve limit çubuğu değişmez.
- Bütçe önerisi, sonucun 10 birimin tam katı olduğu bazı durumlarda 10 birim düşer.

## Kodda

- `app/Domain/Money/MoneyAllocator.php`, `app/Domain/Money/IntegerMath.php`
- Testler: `tests/Unit/MoneyAllocatorTest.php`, `tests/Feature/Api/InflationTest.php`,
  `tests/Feature/Api/PendingPaymentsTest.php`
