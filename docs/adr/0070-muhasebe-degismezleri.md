# 0070. Muhasebe değişmezleri: veritabanı kısıtı ve denetim komutu

- Durum: Kabul edildi
- Tarih: 2026-12-24

## Bağlam

Finansal kurallar yalnızca istek doğrulamasında ve servislerdeydi. Doğrudan SQL ya da yeni bir yazma
yolu eksi tutarlı, aynı hesaba giden, iki ucu boş ya da para birimi hesabınkinden farklı bir transfer
yazabilirdi. Satırlar arası eşitlikler (bölme, kredi, borç, hedef) üretim verisinde denetlenemiyordu.

## Karar

1. **Ayrı defter tablosu yoktur.** `journal_entries` ve `ledger_lines` ikinci bir doğruluk kaynağı
   olurdu; her yazma yolu iki yeri aynı tutmak zorunda kalırdı (ADR 0002'nin çözdüğü sorun). Transfer
   zaten iki bacağı tek satırda tutar.
2. **Tek satırda görülebilen transfer kuralları veritabanındadır.** `CHECK`: tutar artı, en az bir uç
   dolu, uçlar farklı. Bileşik yabancı anahtar `(hesap, para birimi)`: transferin birimi hesabınkidir
   (döviz bozdurmada alan hesap giren birimle eşleşir, [ADR 0076](0076-doviz-bozdurma.md)).
   Boş uç denetlenmez; o uç portföy, kredi ya da kişi borcudur.
3. **Satırlar arası kurallar komutla denetlenir:** `php artisan finance:ledger:check`. On beş kural;
   salt okunur, düzeltmez. Çıktıda tutar ve ad yoktur. Bozuk kayıt varsa çıkış kodu 1'dir. Tetikleyici
   kullanılmaz (ADR 0002, paylaşımlı sunucuda yetki gerekir). Yükseltmeden önce eski şemada da çalışır:
   göçü henüz çalışmamış tablonun kuralı atlanır ve bu yazılır. Göçü çalışmış tablo yoksa komut hata verir.
4. **Göç veri düzeltmez.** Kurala uymayan transfer varsa hiçbir şeyi değiştirmeden durur, sayıyı ve
   komutu yazar. Finansal kayıt tahminle düzeltilmez.
5. İşlem ve bölme paylarının `CHECK` kısıtı bu kararda yoktur: ters kayıt eksi tutarlı gider getirecek,
   kısıt onunla birlikte gelecektir. O zamana kadar komut denetler. (Geldi: [ADR 0071](0071-ters-kayit.md); komut 2026-12-27'de on dokuz kuraldır.)

## Sonuçlar

- Kurala uymayan transfer varsa yükseltme durur; Docker'da uygulama kapsayıcısı açılmaz. Komut
  yeni sürümle gelir ve göçten önce de çalışır.
- Transferi olan hesabın para birimi SQL ile de değiştirilemez.
- Yerel ölçüm (MySQL 8.4 / MariaDB 10.6, 200 bin transfer): göç 4,2 / 2,8 sn, denetim 0,4 sn; toplu
  eklemede ek süre yaklaşık %12. Göç sırasında transfer yazımı bekler.
- Komut zamanlanmamıştır; göçten önce ve şüphede elle çalıştırılır.

## Kodda

- `database/migrations/2027_01_20_090000_constrain_transfers.php`
- `app/Console/Commands/Ops/CheckLedger.php`
- Testler: `tests/Feature/TransferConstraintsTest.php`, `tests/Feature/Console/CheckLedgerTest.php`;
  `FinancialInvariantsTest` rastgele işlemlerden sonra komutu da çalıştırır
