# Kalan teknik borç

Tarih: 2026-12-22. Hiçbiri veri kaybına ya da yanlış kayda yol açmaz.

| Öncelik | Konu | Etki | Öneri |
|---------|------|------|-------|
| 1 | İki arayüzün bakımı | Her veri hatası iki yerde düzeltiliyor; yeni modüller Next.js'te yok | Kullanan yoksa Next.js'i emekliye ayırma kararı (kapsam: [denetim](technical-audit.md)) |
| 2 | Rapor API'si kırılımları kayan noktayla döndürür | İstemci toplarsa kuruş farkı görebilir | `/api/v2` ya da ek metin alanları |
| 3 | Bütçe hızı, gelecek tarihli harcamayı bugün harcanmış sayar | Tahmin yüksek çıkabilir | Tahminde bugünden sonrasını ayır |
| 4 | API durum iletilerinin bir kısmı yalnızca Türkçe | İngilizce istemci Türkçe ileti görür; `code` değişmez | İleti metinlerini dil dosyasına taşı |
| 5 | Bütçesi silinmiş kategorideki devir kuralı silinemez | Etkisiz bir kural kalır | Kuralı kategoriyle sil |
| 6 | "Kredi faizi" kategorisi adla bulunur | Dil değişince ikinci bir kategori oluşur; reddedilen kredi boş kategori bırakabilir | Kategoriye sabit anahtar |
| 7 | Denetim kaydı API süzgeci yeni kayıt türlerini kabul etmez | Kredi, borç ve portföy yalnızca süzgeçsiz listede | Süzgeç listesini genişlet |
| 8 | OpenAPI, senaryo değişikliğinin koşullu alanlarını zorunlu gösterir | Üretilen tipler gereğinden katı | Scramble açıklamasıyla ayrıştır |
| 9 | Larastan 5. düzeyde | Tür hatalarının bir bölümü görülmez | 6. düzeye kademeli geçiş |
| 10 | `public/favicon.ico` boş | Eski tarayıcı simge göstermez | Var olan simgeden üret |
| 11 | Ekstre önizlemesi tamamlanmamış eklemeyi görmeyebilir | Çok dar bir aralık | Hesap başına sıra numarası |
| 12 | Dosyada oturum tutan kurulumda öteki tarayıcı oturumu uzaktan kapatılamaz | Yalnızca `SESSION_DRIVER=file` | Varsayılan `database` kalsın |
