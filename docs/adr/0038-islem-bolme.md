# ADR 0038: İşlem bölme

- Durum: Kabul edildi
- Tarih: 2026-12-16

## Bağlam

Tek market fişinde gıda, temizlik ve ilaç bir arada olabilir. Kart ekstresinde
bu tek harekettir; bütçede ise üç ayrı kategoridir. Kayıt ayrı ayrı üç işlem
olarak yazılırsa içe aktarma, SMS eşleştirmesi ve mutabakat bankadaki tek
hareketi tanıyamaz.

Araştırılan uygulamalarda iki yol var: işlemi altındaki paylarla tutmak (YNAB)
ya da paylardan oluşan bir grup kurmak (Firefly III). YNAB'de payların toplamı
işlem tutarına eşit olmak zorundadır; eşitlik ayrıca denetlenir.

## Karar

### 1. Banka hareketi tek kayıt kalır

Bölünmüş işlemin tutarı, hesabı ve tarihi değişmez. Bakiye, net varlık,
mutabakat, içe aktarma, SMS ve nakit akışı bölmeyi hiç bilmez.

### 2. Yalnızca başka kategoriye ayrılan pay saklanır

`transaction_splits` ana kategorinin payını içermez; o pay "tutar − ayrılanlar"
olarak bulunur. Böylece paylar ile tutar arasında kuruş farkı oluşamaz.
Kullanıcı da son payı kendisi hesaplamaz.

Kurallar tek yerdedir (`SyncTransactionSplits`) ve işlem satırı kilitliyken
denetlenir: en çok 10 pay, her kategori bir kez, ana kategori pay olamaz, ana
kategoriye en az bir kuruş kalır.

### 3. Kategori toplamları aktarımla düzeltilir

Kategoriye göre toplam alan sorgular eskisi gibi çalışır: tutarın tamamı ana
kategoridedir. `SplitMoves` her pay için iki satır ekler: ana kategoriden eksi,
pay kategorisine artı. İki satırın toplamı sıfır olduğu için genel, günlük ve
aylık toplamlar değişmez. Büyük tablo ikinci kez okunmaz.

Genel Bakış, Raporlar, Bütçeler, Enflasyon ve olağandışı harcama uyarısı bu
yolla payları kendi kategorisinde sayar.

## Sonuçlar

- Kategori süzgeci ve arama, payı o kategoride olan işlemi de bulur; listede
  işlemin tamamı görünür.
- CSV ve Excel dosyasında her pay ayrı satırdır. Bu dosya yeniden içe aktarılırsa
  bölünmüş işlemin satırları tekrar olarak tanınmaz.
- Kategori kuralı bölünmüş işlemin kategorisini değiştirmez, adını değiştirebilir.
- Düzenli işlem ve taksit planı bölünmüş olarak tanımlanamaz; yazdıkları kayıt
  tek tek bölünebilir.
- `splits` alanını bilmeyen eski istemci işlemi düzeltirse paylar korunur.
- Olağandışı harcama uyarısı işlem başına en çok birdir.
