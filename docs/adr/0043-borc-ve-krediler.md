# 0043. Borç, alacak ve krediler

- Durum: Kabul edildi
- Tarih: 2026-12-17

## Bağlam

Kredi ve elden borç yalnızca net varlıkta elle güncellenen bir kalemdi (ADR 0036).
Kalan borç, faizin payı ve bitiş günü bilinmiyordu. Kredi taksiti düzenli gider
yazılınca anapara da harcama sayılıyordu.

## Karar

### 1. Faiz oranı sorulmaz, hesaplanır

Çekilen tutar, aylık taksit ve taksit sayısı yeter. Aylık oran eşit taksit
denkleminden bcmath ile ikiye bölerek bulunur (`LoanSchedule`). Banka taksiti
KKDF ve BSMV dâhil olduğu için bulunan oran da vergiler dâhildir; vergi oranları
ve yasal sınırlar koda yazılmaz. Anapara ve faiz kuruşları taksiti, anaparalar
çekilen tutarı tam verir. Bankanın planından birkaç kuruş sapabilir.

### 2. Yalnızca faiz giderdir

Taksit günü gelince anapara payı, karşı ucu boş bir transferle hesaptan çıkar
(ADR 0040'taki gibi); faiz ve vergi payı gider yazılır. Elden verilen ve alınan
borç da transferdir. Hiçbiri gelir ya da gider olmaz, net varlığı yalnızca faiz
azaltır.

`finance:post-loans` her gün 00:20'de çalışır. (kredi, taksit no) tekildir ve
kredi satırı kilitlenir; kaçan günler sırayla yazılır. Hesap arşivdeyse taksit
bekler ve sayfada söylenir. Eklenmeden önceki taksitler, istenmedikçe, hesaba
yazılmadan ödenmiş sayılır.

### 3. Taksit dışı ödeme planı yeniler

Süre kısalır, taksit düşer ya da kredi kapanır. Yeni plan kalan borçtan ve aynı
orandan kurulur. Ödeme son taksit günündeymiş gibi hesaplanır; gün farkı faizi
bankada farklı olabilir, bu yüzden "tahmin" denir. Kapatırken kalan borçtan fazla
ödenen kısım faiz ve tazminat gideridir. Yalnızca son ödeme geri alınabilir;
önceki plan ödemenin yanında saklanır.

### 4. Bağlı kayıtlar tek başına değişmez

Krediye ve borca ait transfer ya da faiz kaydı kendi sayfasından düzeltilir. API
409 `debt_linked` ya da `loan_managed` döner. Veritabanında bu bağlar `RESTRICT`tir.

### 5. Çift sayım önlenir

- Kalan taksitler nakit akışına, takvime, hatırlatmaya ve "Almadan önce dene"ye
  kendiliğinden girer. Kredi faizi günlük değişken harcamaya katılmaz.
- Net varlıkta elle izlenen borç seçilirse o kalem bugün kapanır; geçmişi kalır,
  kredi bugünden sayılır.
- Aynı tutarda düzenli gider varsa kredi sayfası uyarır.
- Banka ekstresindeki tek satırlık taksit, anapara ve faiz toplamıyla tanınır.

### 6. Alacak kesin para değildir

Alacak takvimde ve hatırlatmada görünür, nakit akışı tahminine girmez. Kişiye
hiçbir ileti gönderilmez. Kişi adı transfer açıklamasına ve uygulama içi bildirime
yazılmaz, gizlilik modunda gizlenir; veri dışa aktarmada yer alır, hesapla silinir.

### 7. "Fazladan ödersem?" kayıt oluşturmaz

Tutarlar oturumda durur, adreste görünmez. Fazladan para önce en yüksek faize ya
da önce en küçük borca gider; biten kredinin taksiti sıradakine eklenir. İki yol
yan yana gösterilir. Konut kredisinde erken ödeme tazminatı olabileceği yazılır,
tutarı tahmin edilmez.

## Sonuçlar

- 50.000 işlem, 30 kredi (3.600 taksit) ve 300 kişiyle yıllık tahmin 276 ms,
  "Fazladan ödersem?" 32 ms sürer. Sorgu sayısı kayıt sayısıyla artmaz.
- Kapsam dışı: kartın asgari ödemesi ve faizi ([ADR 0084](0084-kart-borcu-plani.md) ile eklendi), değişken faizli ya da eşit
  olmayan taksitli kredi, karşı tarafla ortak takip.
