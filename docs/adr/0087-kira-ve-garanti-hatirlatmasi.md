# 0087. Kira ve garanti hatırlatması

- Durum: Kabul edildi
- Tarih: 2026-12-31

## Bağlam

Kiranın yenilendiği gün ([ADR 0085](0085-kira-artisi.md)) ile iadenin ve garantinin son günü
([ADR 0086](0086-garanti-ve-iade-takibi.md)) yalnızca kendi sayfasında görünüyordu. Kullanıcı sayfayı açmazsa günü kaçırıyordu.

## Karar

1. Bu üç gün saklanmaz, `Deadlines` kayıtlardan hesaplar. Takvim ve hatırlatma aynı yerden okur.
2. Hatırlatma, ödeme hatırlatmasının günlük özetiyle gider ([ADR 0024](0024-odeme-hatirlatici.md)): e-posta ve bildirim, her gün
   için bir kez. Tarih değişirse (tamir günü eklenirse) yeniden hatırlatılır.
3. Süre türe göredir:

   | Gün | Ne kadar önce | Neden |
   |---|---|---|
   | İadenin son günü | Ayarlar'da seçilen gün | İade süresi zaten kısadır |
   | Garantinin son günü | 30 gün | Arızalı ürünü servise götürecek vakit kalsın |
   | Kira yenilemesi | 35 gün | Artış maddesi yoksa bildirim en az 30 gün önce yapılır (Türk Borçlar Kanunu m. 345) |

4. Ödeme hatırlatmasını kapatan kullanıcıya bunlar da gitmez. Ayrı bir ayar açılmadı.
5. Durdurulan, biten ya da hesabı arşivlenen kira ile izlenmeyen ürün hatırlatılmaz, takvimde görünmez.
6. Takvimde tutarsız dururlar, planlanan gidere girmezler. API'nin takvim olaylarına `rent_renewal`, `return_by` ve
   `warranty_end` türleri eklendi; `amount` bunlarda null'dır.
7. Bildirim takvimi ilk kalemin gününde açar: gün sonraki ayda olabilir.
8. Metin "geri verebilirsin" demez, yalnızca sürenin son gününü yazar.

## Sonuçlar

- İzlenen kirası ya da ürünü olan her kullanıcı için günde bir iş kuyruğa girer; günü iş hesaplar.
- Son günü geçmiş ürün için hatırlatma gitmez; süresi içinde eklenen ürün ertesi sabah hatırlatılır.
- Telefonda günler takvimde görünür. Kira ve garanti ekranı henüz olmadığından dokunulunca sayfa açılmaz.

## Kapsam dışı

- Yenilenen kirada düzenli ödemeyi onayla yeni tutara geçirme: [ADR 0088](0088-yeni-kiraya-gecis.md).
- API ve telefon ekranları: sonraki aşama.
