# 0088. Yeni kiraya onayla geçiş

- Durum: Kabul edildi
- Tarih: 2026-12-31

## Bağlam

Kira artışı sayfası ([ADR 0085](0085-kira-artisi.md)) istenen kirayı yalnızca deniyordu. Yenilemeden sonra kullanıcı düzenli
ödemeyi elle değiştirmezse ödemeler, takvim ve nakit akışı eski tutarla sürüyordu.

## Karar

1. Denenen tutarın yanında "Düzenli ödememi bu tutara geçir" düğmesi durur. Tutar yalnızca bu onayla değişir; kural her zamanki
   yoldan (`SaveRecurringRule`) güncellenir, denetim kaydı düşer. Kaydedilmiş ödemeler değişmez.
2. Geçiş, sıradaki ödeme yeni dönemdeyse yapılabilir (`Rent::canRaiseFor`). Daha erken geçilse eski dönemin ödemesi yeni
   tutarla yazılırdı. Beklenen ödemenin günü sayfada yazar.
3. Ayrı bir "ileri tarihli tutar" saklanmaz. Saklansaydı düzenli ödemenin tutarını okuyan her hesabın onu da bilmesi gerekirdi.
4. `rents` tablosuna onaylanan son artış eklenir: hangi yenileme için (`raised_for`) ve önceki kira (`raised_from_minor`).
   Tavan artıştan sonra da eski kiradan hesaplanır. Aynı yenileme için tutar yeniden değiştirilebilir, önceki kira aynı kalır.
5. Onaylanan tutar ekranda görülendir: formla gelir. Tutarlar gizliyken düğme görünmez.
6. Tavanı aşan tutar uyarılır ama engellenmez: kayıt, gerçekte ödeneni göstermelidir.
7. Yenileme ikinci kez hatırlatılır ([ADR 0087](0087-kira-ve-garanti-hatirlatmasi.md)): Ayarlar'da seçilen gün kala ve geçiş
   yapılabilir olunca. Onaylanmış yenileme bir daha hatırlatılmaz.

## Sonuçlar

- Nakit akışı yeni tutarı onaydan sonra kullanır; yenilemenin ötesine bakan tahmin o güne dek eski kirayla hesaplanır.
- Veri dosyasının sürümü 7 oldu; eski alanlar aynıdır.
- `down()` iki sütunu siler: onaylanan artışın önceki tutarı kaybolur, düzenli ödeme etkilenmez.

## Kapsam dışı

- API ve telefon ekranı: sonraki aşama.
