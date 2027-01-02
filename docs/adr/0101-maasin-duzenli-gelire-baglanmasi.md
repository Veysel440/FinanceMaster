# 0101. Maaşın düzenli gelire bağlanması

- Durum: Kabul edildi
- Tarih: 2027-01-02

## Bağlam

Maaş sayfası ([ADR 0100](0100-maas-ve-vergi-dilimi.md)) yıl içinde neti değişen ayları hesaplıyordu, ama düzenli gelir ve nakit akışı
tahmini yıl boyunca aynı tutarı kullanıyordu.

## Karar

1. Kullanıcı maaşını her ay yatan, sabit tutarlı bir TL düzenli gelirine bağlar (`salary_links`, kişi başına bir). Uygulama kendisi bağlamaz.
2. Bağlarken yatan paranın hangi ayın maaşı olduğu sorulur: ayın başında yatan maaş önceki ayındır, vergisi o ayda hesaplanır.
3. Takvim, harcama planı ve nakit akışı bağlı gelirin her tekrarında o ayın hesaplanan netini "tahmini" olarak kullanır
   (`PlannedItems`). Hesaplanamayan ayda kuralın tutarı kalır. Maaş yazılmayan (0) ayda ödeme beklenmez.
4. Düzenli gelirin tutarı yalnızca onayla değişir. Yalnızca sıradaki ödeme onaylanır; ekranda görülen gün ve tutar formla gelir,
   o arada değiştiyse yazılmaz. Kaydedilmiş gelirler değişmez.
5. Bir liradan küçük fark değişiklik sayılmaz: yuvarlama neti aydan aya bir kuruş oynatır.
6. Net bir önceki ödemeye göre değişiyorsa, ödeme hatırlatmasının günlük özetinde bir kez haber verilir. Süre, Ayarlar'da seçilen gündür.
7. Tutarlar gizliyken onay düğmesi görünmez.

[ADR 0088](0088-yeni-kiraya-gecis.md) kirada ileri tarihli tutar saklamamıştı; burada da saklanmaz, kayıtlardan hesaplanır.

## Sonuçlar

- Onaylanmayan ödeme eski tutarla yazılır; nakit akışı o güne dek yeni neti göstermiştir. Kullanıcı kaydı sonradan düzeltebilir.
- İkramiye yazılan ayda net artar, ertesi ay düşer: iki ayrı onay gerekir.
- Bağ, kural sorgusuyla birlikte okunur: maaşını bağlamayan kullanıcıda ek sorgu yoktur, bağlayanda tahmin bir sorgu daha yapar.
- SMS eşleştirmesi ve aboneliklerin karşılaştırması kuralın kayıtlı tutarını kullanır.
- Veri dışa aktarma biçimi 19 oldu: `salary_links`. Takvim ve tahmindeki tutarlar bağlı gelirde değişir.
- `/api/v1/salary` ve telefondaki Maaş ve vergi dilimi ekranı aynı hesabı gösterir (`SalaryReport`). Kayıt `PUT` ile yazılır: aynı ay yeniden
  gönderilince ikinci kayıt açılmaz. Eskimiş onay 409 `salary_changed` döner.
- `down()` bağı siler; düzenli gelir ve maaş kayıtları kalır.
