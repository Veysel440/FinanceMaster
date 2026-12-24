# Kalan teknik borç

Tarih: 2026-12-23. Hiçbiri veri kaybına ya da yanlış kayda yol açmaz.

| Öncelik | Konu | Etki | Öneri |
|---------|------|------|-------|
| 1 | İki arayüzün bakımı | Her veri hatası iki yerde düzeltiliyor; yeni modüller Next.js'te yok | Kullanan yoksa Next.js'i emekliye ayırma kararı (kapsam: [denetim](technical-audit.md)) |
| 2 | Larastan 5. düzeyde | Tür hatalarının bir bölümü görülmez | 6. düzeye kademeli geçiş |
| 3 | `public/favicon.ico` boş | Eski tarayıcı simge göstermez | Var olan simgeden üret |
| 4 | Ekstre önizlemesi tamamlanmamış eklemeyi görmeyebilir | Çok dar bir aralık | Hesap başına sıra numarası |
| 5 | Dosyada oturum tutan kurulumda öteki tarayıcı oturumu uzaktan kapatılamaz | Yalnızca `SESSION_DRIVER=file` | Varsayılan `database` kalsın |
| 6 | Menüde açılan grup hatırlanmaz | Sayfa değişince yalnızca etkin grup açık | Tercihi çerezde tut |
| 7 | Genel bakış eskisinden yavaş ([ölçüm](performance-report.md)) | 100.000 işlemde 0,3–0,45 sn | Yavaşlık yaşanırsa bakiyeyi işlem yazılırken güncellenen sütunda tut |
| 8 | İçgörü ve puan eşikleri sabit | Herkese aynı ölçü | Kullanım verisi olmadan değiştirme |
| 9 | `migrate:reset` Aralık 2026'daki kart dizini göçünde durur (master'da da) | Veritabanını sıfıra geri alma; yükseltme ve son yedi göçün geri alınması etkilenmez | O göçün `down()` sırasını ayrı bir değişiklikte düzelt |

## Kapananlar (2026-12-23)

Rapor kırılımında metin tutarlar, bütçe hızında ileri tarihli harcama, çevrilmemiş API iletileri,
silinemeyen devir kuralı, adla bulunan "Kredi faizi" kategorisi, denetim kaydı süzgeci ve
OpenAPI'de senaryonun koşullu alanları. Her birinin testi vardır.
