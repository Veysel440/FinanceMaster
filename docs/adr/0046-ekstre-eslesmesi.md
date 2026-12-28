# 0046. Ekstre satırı ile kaydın eşleşmesi

- Durum: Kabul edildi
- Tarih: 2026-12-22

**Sonradan değişenler (2026-12-27):** Eşleştirmenin sonuna düzenli kayıt ve beklenen ödeme adımları eklendi ([ADR 0053](0053-duzenli-kayit-eslesmesi.md), [ADR 0054](0054-bekleyen-odemeler.md)).

## Bağlam

Önizleme "aynı gün, tür ve tutarda kayıt var mı" diye soruyordu. Hesapta bir,
dosyada iki aynı kahve varsa ikisi de tekrar sayılıyor, gerçek harcama
kayboluyordu. Kredi ödemesi uygulamada anapara transferi ve faiz gideridir;
banka bunu tek satır da yazar iki satır da. Önizleme ile kayıt arasında başka
sekmede eklenen kayıtlar da görülmüyordu.

## Karar

1. Eşleşme bire birdir: hesaptaki her kayıt en çok bir satırı karşılar. Sıra
   sabittir: kredi ödemeleri, aynı gün, taksit, sonra SMS'in ±1 günü.
2. Kredi ödemesi ya toplamıyla tek satırı ya da anapara ve faiziyle iki satırı
   karşılar, ikisini birden değil.
3. Hangi satırın karşılandığı veriden anlaşılmıyorsa satır `uncertain` olur.
   Uygulama karar vermez; kullanıcıdan bakmasını ister.
4. Önizleme `as_of` (hesabın son işlem ve transfer kimliği) verir. Kaydederken bundan sonra
   aynı satırlardan biri işlem, transfer ya da kredi taksiti olarak eklenmişse hiçbir şey yazılmaz: 409 `import_stale`.
   `as_of` isteğe bağlıdır; göndermeyen istemci eskisi gibi çalışır.
5. Satırlar hesap kilidi altında toplu eklenir.

## Sonuçlar

- `as_of` alındığı anda commit edilmemiş bir ekleme görülmeyebilir. Etkisi, o
  satırın tekrar denetiminden kaçmasıdır; çift istek zaten tekrar anahtarı ve
  kullanıcı kilidiyle engellenir.
