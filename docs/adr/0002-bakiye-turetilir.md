# 0002 — Hesap bakiyesi saklanmaz, hareketlerden türetilir

**Durum:** Kabul edildi

## Bağlam

Bakiyeyi bir sütunda tutup her işlemde artırıp azaltmak hızlıdır, ama
her yazma yolunun (işlem ekleme, düzenleme, silme, transfer, içe aktarma,
tekrarlayan işlem) bakiyeyi doğru güncellemesini gerektirir. Bir tek yolun
unutulması ya da yarıda kalması bakiyeyi kalıcı olarak bozar ve bu bozulma
fark edilmez.

## Karar

Bakiye hiçbir yerde saklanmaz. Her seferinde hareketlerden hesaplanır:

    açılış bakiyesi + gelirler − giderler + gelen transferler − giden transferler

Yalnızca bugüne (Türkiye takvimine göre, ADR 0022) kadarki hareketler
sayılır. İleri tarihli hareketler `Account::$upcoming` alanında ayrı
toplanır ve API'de `upcoming` olarak döner (2026-12 eki).

Listedeki bütün hesaplar için üç toplu sorgu çalışır (işlemlerin neti,
giden ve gelen transferler); hesap sayısı arttıkça sorgu sayısı artmaz.
Bugüne kadarki ve ileri tarihli toplam aynı taramada koşullu `SUM` ile
çıkar. Sonuç `Account::$balance` (kalıcı olmayan özellik) alanına `Money`
olarak yazılır.

`transactions (account_id, date, type, amount_minor)` dizini sorguyu
tablodan satır okumadan yanıtlar (48 bin işlemde 174 ms → 58 ms).

## Sonuçlar

- Bakiye her zaman hareketlerle tutarlıdır; "bakiye düzeltme" işi yoktur.
- İşlem silmek ya da düzenlemek bakiyeyi kendiliğinden düzeltir; transfer
  silindiğinde iki hesap da eski hâline döner (testle doğrulanır).
- Bedeli: hesap listesi her açılışta toplama sorguları çalıştırır. Kişisel
  finans ölçeğinde (yılda birkaç bin hareket) bu ihmal edilebilir; sorgu
  `user_id` ve `account_id` dizinlerini kullanır.
- Çok büyük hacimde ileride aylık kapanış özetleri (snapshot) eklenebilir;
  bu kararın yerine geçmez, onu hızlandırır.

## Değerlendirilen alternatifler

- **Saklanan bakiye + tetikleyici:** Mantık veritabanına dağılır, test ve
  taşınabilirlik zorlaşır.
- **Saklanan bakiye + uygulama içi güncelleme:** Yukarıda anlatılan
  kayma riski.

## Kodda

- `app/Services/AccountService.php` (bakiye hesabı),
  `database/migrations/2026_12_17_090000_cover_transaction_balance_index.php`
- Testler: `tests/Feature/Api/AccountApiTest.php`,
  `tests/Feature/Api/TransferApiTest.php::test_deleting_transfer_restores_balances`
