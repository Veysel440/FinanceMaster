# 0040. Altın ve döviz portföyü

- Durum: Kabul edildi
- Tarih: 2026-12-17

**Sonradan değişenler (2026-12-27):**

- Portföy API'dedir: `/api/v1/portfolio` ([ADR 0051](0051-modullerin-apisi.md)).
- Kaynağın fiyatı bayatsa boş fiyat kendiliğinden dolmaz, kullanıcı yazar ([ADR 0048](0048-fiyat-tazeligi.md)).

## Bağlam

Kullanıcı "ne kadar altınım ve dövizim var, kaça geldi, bugün ne eder?"
sorusunun cevabını istiyor. Kurlar sayfası fiyatı gösteriyordu, ama eldeki
miktarı bilmiyordu. Net varlıkta altın ancak elle yazılan bir tutardı ve fiyat
değişince güncel kalmıyordu.

Altında iki ayrıntı önemlidir: alış ile satış fiyatı arasında makas vardır ve
takıda ödenen işçilik bozdururken geri gelmez.

## Karar

### 1. Yalnızca alış ve satış kayıtları saklanır

`portfolio_trades` gün, miktar, birim fiyat ve masraf tutar. Eldeki miktar,
maliyet, değer ve kâr saklanmaz; kayıtlar üzerinden tek geçişte hesaplanır.
Eski bir kayıt düzeltilince bütün sonuçlar kendiliğinden düzelir.

Miktar birimin, fiyat TL'nin on binde biri cinsinden tam sayıdır; masraf ve
toplamlar kuruştur. Çarpım 64 bite sığmayabildiği için bölme, sayının
basamaklarıyla elde bölme gibi yürütülür (`IntegerMath::mulDiv`). Kayan nokta
kullanılmaz.

### 2. Maliyet ağırlıklı ortalamadır

Alış masrafı maliyete eklenir, satış masrafı gelirden düşer. Satılan payın
maliyeti miktarıyla orantılıdır; kalanın ortalaması değişmez ve hepsi satılınca
maliyet tam sıfır olur. Her an `maliyet = yatırılan net para + satışlardan kâr`
eşitliği kuruşu kuruşuna tutar; testler bunu rastgele defterlerde doğrular.

Aynı günün alışları satışlarından önce sayılır: giriş sırası sonucu değiştirmez.
Hiçbir gün eldekinden fazla satılamaz. Satışı karşılayan bir alış da silinemez,
azaltılamaz ya da ileri tarihe alınamaz.

### 3. Değer alış fiyatıyladır

Değer, bugün bozdurulsa ele geçecek tutardır. Yeni alınan altın bu yüzden ilk
gün makas kadar zararda görünür; doğru olan budur.

Bir günün fiyatı, o güne kadarki son kayıtlı fiyattır (`market_rate_days`).
Altının geçmişi yalnızca izlemenin başladığı günden beri vardır. Daha eski bir
günde kullanıcının o güne kadarki son alış ya da satış fiyatı kullanılır ve
sayfada söylenir. Bugünkü fiyatla geçmişi değerlemek yanlış bir kâr çizerdi.

Fiyat alanı boş bırakılırsa bugün için ekrandaki fiyat (alırken satış, satarken
alış), geçmiş gün için o günün kayıtlı fiyatı yazılır. 12 günden eski kayıt o
günün fiyatı sayılmaz; kullanıcıdan istenir.

### 4. Hesap isteğe bağlıdır ve gider yazılmaz

Altın almak para harcamak değil, paranın biçim değiştirmesidir. Hesap seçilirse
tutar, karşı ucu boş bir transferle hesaptan düşer (satışta girer). Transfer
gelir ve gider sayılmadığı için raporlar ve bütçeler etkilenmez. Bakiye,
mutabakat ve ekstre karşılaştırması transferleri zaten okuduğu için ayrıca bir
hesap gerekmez.

Hesap seçilmezse yalnızca portföy değişir (düğünde takılan altın gibi).

- Yalnızca açık TL hesapları seçilebilir; kart seçilemez.
- Bağlı transfer tek başına silinemez (409 `portfolio_linked`; veritabanında
  `RESTRICT`). Kayıt değişince eski transfer silinip yenisi yazılır.
- Hesap arşivdeyse kaydın para kısmı değişmez; not düzeltilebilir.

### 5. Net varlığa kendiliğinden girer

Portföydeki her varlık net varlığın bir kalemidir. Değişimin nedenlerine "Altın
ve döviz fiyatı" eklendi. Portföye konan para, hesaptan çıkan transferle aynı
nedende (eklenen ve kapanan kalemler) toplanır: hesaptan alışta ikisi birbirini
götürür. Makas, masraf ve fiyat değişimi "Altın ve döviz fiyatı"ndadır.
Nedenlerin toplamı yine değişimin kendisidir.

### 6. Eşzamanlılık

Her yazma önce hesabı, sonra kullanıcıyı kilitler; eldeki miktar bu kilit
altında denetlenir. Aynı altını aynı anda iki kez satan istekten yalnızca biri
geçer (`PortfolioConcurrencyTest`, ayrı süreçler).

## Sonuçlar

- Kullanıcı başına en çok 2.000 kayıt. Bu sınırda, 16 varlık ve üç yıllık fiyat
  geçmişiyle hesap yaklaşık 15 milisaniyedir.
- API'de transferin `from_account_id` ya da `to_account_id` alanı boş olabilir;
  `portfolio_trade_id` kaydı gösterir. Portföyün kendisi henüz API'de yoktur.
- Döviz hesabı olan kullanıcı aynı parayı portföye de yazarsa iki kez sayılır;
  form bunu hatırlatır.
- Uygulama al ya da sat önerisi vermez.

## Değerlendirilen seçenekler

- **İlk giren ilk çıkar (FIFO):** Vergi hesabında yaygındır, ama evdeki altında
  hangi parçanın satıldığı bilinmez. Ortalama daha kolay anlaşılır.
- **Alışı gider yazmak:** Basittir, ama bütçeyi şişirir ve satışı gelir gösterir.
- **Transfer yerine ayrı bir hareket tablosunu bakiyeye katmak:** Bakiye hesaplayan
  altı yerin her birine yeni bir sorgu eklerdi; biri unutulursa bakiye yanlış olurdu.
- **Eldeki miktarı ve maliyeti saklamak:** Okuması hızlıdır, ama geriye dönük
  düzeltmede yanlış kalır.
