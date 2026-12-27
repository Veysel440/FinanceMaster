# Kalan teknik borç

Tarih: 2026-12-27. Hiçbiri veri kaybına ya da yanlış kayda yol açmaz.

| Öncelik | Konu | Etki | Öneri |
|---------|------|------|-------|
| 1 | Üç istemcinin bakımı (Blade, Next.js, mobil) | Bir veri hatası birden çok yerde düzeltilebiliyor; yeni modüller Next.js'te yok | Kullanan yoksa Next.js'i emekliye ayırma kararı. Önce mobilin kullandığı ortak dosyalar (`@shared/*`) taşınmalı ([ADR 0082](adr/0082-mobil-uygulama.md), kapsam: [denetim](technical-audit.md)) |
| 2 | Larastan 5. düzeyde | Tür hatalarının bir bölümü görülmez | 6. düzeye kademeli geçiş |
| 3 | `public/favicon.ico` boş | Eski tarayıcı simge göstermez | Var olan simgeden üret |
| 4 | Ekstre önizlemesi tamamlanmamış eklemeyi görmeyebilir | Çok dar bir aralık | Hesap başına sıra numarası |
| 5 | Dosyada oturum tutan kurulumda öteki tarayıcı oturumu uzaktan kapatılamaz | Yalnızca `SESSION_DRIVER=file` | Varsayılan `database` kalsın |
| 6 | Menüde açılan grup hatırlanmaz | Sayfa değişince yalnızca etkin grup açık | Tercihi çerezde tut |
| 7 | Genel bakış eskisinden yavaş ([ölçüm](performance-report.md)) | 100.000 işlemde 0,3–0,45 sn | Yavaşlık yaşanırsa bakiyeyi işlem yazılırken güncellenen sütunda tut |
| 8 | İçgörü ve puan eşikleri sabit | Herkese aynı ölçü | Kullanım verisi olmadan değiştirme |
| 9 | `migrate:reset` Aralık 2026'daki kart dizini göçünde durur (master'da da) | Veritabanını sıfıra geri alma; yükseltme etkilenmez | O göçün `down()` sırasını ayrı bir değişiklikte düzelt |
| 10 | Mobil uygulama gerçek telefonda denenmedi | Klavye, geri tuşu, güvenli saklama, uygulama kilidi, klasör seçme ve anlık bildirim yalnızca kodda ve web önizlemesinde görüldü | Mağazadan önce Android ve iPhone'da dene ([liste](magazaya-cikis.md#24-kendi-telefonunda-deneme)) |
| 11 | Hisse listesini herkese göstermek için OpenFIGI'nin yazılı teyidi alınmadı | Özellik kapalı gelir (`STOCKS_ENABLED=false`) | Teyit gelince aç ([ADR 0077](adr/0077-hisse-listesi.md)) |
| 12 | Dinî bayram tarihleri 2030'a kadar tabloda | Sonrasında iş günü kayması bayramı bilmez; `finance:ops:check` önceden uyarır | Resmî tarihler açıklanınca ekle |

## Kapananlar (2026-12-23)

Rapor kırılımında metin tutarlar, bütçe hızında ileri tarihli harcama, çevrilmemiş API iletileri,
silinemeyen devir kuralı, adla bulunan "Kredi faizi" kategorisi, denetim kaydı süzgeci ve
OpenAPI'de senaryonun koşullu alanları. Her birinin testi vardır.
