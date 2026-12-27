# 0017 — Ön yüzde istek başına nonce'lu içerik güvenlik politikası

**Durum:** Kabul edildi

**Sonradan değişenler (2026-12-27):** Bu kayıt Next.js istemcisini anlatır. Varsayılan Blade arayüzünün nonce'lu politikası `app/Http/Middleware/WebSecurityHeaders.php` içindedir ([ADR 0044](0044-docker-blade-arayuzu.md)).

## Bağlam

Ön yüz finansal verileri gösterir ve oturum çerezine dayanır (ADR 0007).
Çerez `HttpOnly` olduğu için betik onu okuyamaz, ama sayfada çalışan bir
betik kullanıcının adına API'ye istek atabilir: işlem silebilir, veriyi
dışa aktarabilir. React metni kaçışlar ve `dangerouslySetInnerHTML`
kullanılmaz; yine de bir bağımlılıktaki ya da ileride eklenecek bir
bileşendeki hata sayfaya HTML sızdırabilir. İçerik güvenlik politikası
(CSP) bu durumda ikinci savunma hattıdır: sızan kod çalışmaz.

Next.js sayfaları satır içi betikler içerir (React sunucu bileşeni
yükü, tema betiği). Bu yüzden `script-src 'self'` tek başına sayfayı
bozar; `'unsafe-inline'` ise CSP'yi XSS'e karşı anlamsız kılar.

Seçenekler:

1. **Statik başlık + `'unsafe-inline'`** (`next.config.ts`): sayfalar
   statik kalır, ama betik kısıtı yoktur.
2. **Betik özetleri (SRI, deneysel)**: statik üretimle uyumlu; Next.js'te
   deneysel ve satır içi RSC betiklerini kapsamaz.
3. **İstek başına nonce** (`proxy.ts`): her yanıt yeni bir nonce taşır;
   Next.js nonce'u kendi betiklerine ekler. Sayfalar istek anında
   üretilmek zorundadır.

## Karar

Üçüncü seçenek. Uygulama oturum açmış kullanıcıya özel veri gösterdiği
için zaten statik önbelleklemeden yararlanmıyordu; maliyet küçüktür.

- `src/security/csp.ts` politikayı üretir, bağımlılığı yoktur ve
  `node --test` ile doğrudan test edilir.
- `src/proxy.ts` her sayfa isteğinde Web Crypto ile 128 bit nonce üretir,
  politikayı hem yanıta hem isteğe (Next.js oradan okur) yazar, nonce'u
  `x-nonce` ile kök layout'a geçirir. İstemcinin gönderdiği aynı adlı
  başlıklar üzerine yazılır.
- Kök layout `headers()` okur; bu, bütün sayfaları istek anında
  üretilmeye zorlar (derleme çıktısında hepsi `ƒ`).

Politika:

| Yönerge | Değer | Neden |
|---------|-------|-------|
| `script-src` | `'self' 'nonce-…' 'strict-dynamic'` (+ geliştirmede `'unsafe-eval'`) | Yalnızca nonce'lu betikler ve onların yüklediği parçalar |
| `style-src` | `'self' 'unsafe-inline'` | Sunucuda yazılan `style="…"` öznitelikleri (bkz. sonuçlar) |
| `img-src` | `'self' data:` (+ ayrı API kökeni) | 2FA karekodu, profil fotoğrafı |
| `connect-src` | `'self'` (+ ayrı API kökeni) | Veri yalnızca kendi API'mize gider |
| `object-src`, `base-uri`, `frame-src`, `frame-ancestors` | `'none'` | Eklenti, `<base>` ile yol kaçırma, çerçeve |
| `form-action` | `'self'` | Sızan form başka adrese gönderilemez |

Ayrı API kökeni yalnızca yerel geliştirmede vardır
(`NEXT_PUBLIC_API_ORIGIN`, varsayılan `http://localhost:8000`). Değer
URL olarak ayrıştırılır; yalnızca `http`/`https` kökeni yazılır, böylece
ortam değişkeniyle politikaya yeni yönerge eklenemez. Docker kurulumunda
API aynı kökendedir ve politikada `'self'` dışında köken yoktur.

## Doğrulama

- `scripts/csp.test.mjs`: nonce rastgeleliği ve uzunluğu, üretimde
  `eval` olmaması, kısıtlı yönergeler, köken normalleştirme, yönerge
  enjeksiyonunun reddi (10 test, CI ön yüz işi).
- `scripts/check-csp.mjs`: çalışan sunucuda başlığın varlığı, nonce'un her
  istekte değişmesi ve sayfadaki **her** `<script>` etiketinin o isteğin
  nonce'unu taşıması. CI'da `next start` üzerinde ve Docker yığınında
  (`--same-origin`: dış köken yok) çalışır.
- Elle: tarayıcıda 15 sayfa `securitypolicyviolation` dinleyicisiyle
  gezildi, ihlal yok; sayfaya `onerror=` taşıyan HTML eklendiğinde işleyici
  çalışmadı, `script-src-attr` ihlali kaydedildi.

## Sonuçlar

- Sızan HTML betik çalıştıramaz; satır içi olay işleyicileri ve
  `javascript:` bağlantıları engellenir.
- Sayfalar CDN'de önbelleklenemez ve her istekte sunucuda üretilir.
- `style-src 'unsafe-inline'` bilinçli bir ödündür: stil enjeksiyonu betik
  çalıştıramaz; dış kökene istek `img-src`/`connect-src` ile kapalı olduğu
  için CSS ile veri sızdırma da büyük ölçüde engellenir. Tehdit modelinde
  açık risk olarak durur.
- Yeni bir üçüncü taraf betik ya da kaynak eklenirse politika bilerek
  güncellenmelidir; aksi hâlde tarayıcı engeller ve CI denetimi bunu
  yakalamaz (yalnızca `<script>` nonce'larını denetler), elle denenmelidir.
