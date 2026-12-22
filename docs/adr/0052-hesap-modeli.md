# 0052. Hesap modeli bireysel kalır

- Durum: Kabul edildi
- Tarih: 2026-12-22

## Bağlam

Her finansal kayıt bir kişiye aittir: 32 tabloda `user_id` vardır, erişim
`OwnedResourcePolicy` ve kullanıcı kapsamlı sorguyla denetlenir. SaaS'a geçmeden
önce aile ya da ekip paylaşımının gerekip gerekmediğine karar verilmesi gerekiyordu.

## Karar

Bir hesap bir kişidir. Ortak defter, üyelik, davet ve kiracı kavramı eklenmez.
Abonelik de kişiye bağlanır.

## Sonuçlar

- Şema, yetki kuralı ve API değişmez; paylaşım için hazırlık kodu yazılmaz.
- Aynı bütçeyi iki kişi kullanamaz. Parola paylaşımı önerilmez: iki adımlı
  doğrulama, oturum ve denetim kaydı tek kişiye göre çalışır.

## Değerlendirilen alternatifler

- **Aile paylaşımı:** `user_id` "defterin sahibi" anlamında kalır, bir üyelik
  tablosu ve etkin defter seçimi eklenir. Finansal tablolar değişmez, veri
  taşınmaz; bu yüzden gerekirse sonradan eklenebilir. Bedeli, isteğin girdiği
  yaklaşık 118 dosyada yetkinin yeniden denetlenmesidir.
- **Bütün tablolara `ledger_id`:** Kişi başına birden çok defter ve sahiplik devri
  verir; 32 tablonun ve canlı verinin taşınmasını gerektirir. Şirket ya da ekip
  satılmayacağı için gereksizdir.
- **Müşteri başına veritabanı:** Yedek, göç ve zamanlanmış iş yükünü büyütür;
  kişisel finansta karşılığı yoktur.
