# 0049. Güvenlik değişikliğinde oturum kuralı

- Durum: Kabul edildi
- Tarih: 2026-12-22

## Bağlam

Web ve API aynı değişiklikte farklı davranıyordu: şifre değişikliği bir yerde
bütün oturumları, ötekinde yalnızca belirteçleri kapatıyordu. İki adımlı
doğrulamanın kapatılması öteki cihazlara dokunmuyordu.

## Karar

| Olay | Öteki cihazlar | Bu cihaz |
|------|----------------|----------|
| Şifre değişikliği | Kapanır | Açık kalır, oturum kimliği yenilenir |
| İki adımlı doğrulamayı açma, kapatma | Kapanır | Açık kalır, oturum kimliği yenilenir |
| Şifre sıfırlama | Kapanır | Kapanır |
| E-posta adresinin değişmesi | Kapanır | Kapanır |
| Art arda yanlış şifre | Kapanır | Kapanır |

İlk iki satırda isteği yapan şifresini ya da kodunu az önce doğrulamıştır.
Ötekilerde isteğin sahibi kesin değildir. Kural tek yerdedir:
`App\Services\Auth\Sessions`.

## Sonuçlar

- Tarayıcı oturumları yalnızca `SESSION_DRIVER=database` iken uzaktan
  kapatılabilir (varsayılan budur). `file` sürücüsünde API belirteçleri kapanır,
  başka tarayıcılardaki oturum süresi dolana dek kalır.
