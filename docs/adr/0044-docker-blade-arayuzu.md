# 0044. Docker'da Blade arayüzü

- Durum: Kabul edildi
- Tarih: 2026-12-22

## Bağlam

Güncel arayüz Blade'dir (ADR 0033); yeni sayfalar yalnızca orada yapılır. Docker
kurulumu ise (ADR 0016) `/api`, `/sanctum` ve `/up` dışındaki her isteği eski
Next.js uygulamasına gönderiyordu. İmajda Vite çıktısı da yoktu: Docker'la kuran
biri güncel arayüze hiç ulaşamıyordu.

Erişim günlüğü ayrıca tam adresi yazıyordu. `/sifre-yenile?token=…&email=…`
bağlantısındaki belirteç ve işlem aramasındaki metin günlükte açıkça duruyordu.

## Karar

### 1. Varsayılan yığın Blade'dir

`compose.yaml`'da `web` hizmeti yoktur. Caddy, statik dosyaları kendisi verir,
geri kalan her isteği Laravel'e iletir. Arayüz varlıkları imaj derlenirken ayrı
bir Node aşamasında üretilir; çalışan imajda Node bulunmaz.

| Yol | Kim sunar | Önbellek |
|-----|-----------|----------|
| `/build/assets/*` | Dosya; adında içerik özeti var | 1 yıl, `immutable` |
| `/sw.js` | Dosya | Saklanmaz |
| Manifest, simgeler, favicon, robots.txt | Dosya | 1 saat |
| `/storage/*` | Dosya; PHP çalışmaz | 1 gün, yalnızca tarayıcıda |
| Nokta ile başlayan dosyalar | 404 | |
| Diğer | Laravel | Uygulama belirler |

### 2. Yalnızca `index.php` çalışır

`php_server` kullanılmaz: o, `public` altındaki her `.php` dosyasını çalıştırır.
Her istek `index.php`'ye yazılır; başka bir `.php` adresi Laravel'in 404'üdür.

### 3. Next.js ayrı bir katmandır

`compose.next.yaml` `web` hizmetini ekler ve Caddy'yi `Caddyfile.next` ile
başlatır. İki Caddyfile günlük, `/storage` ve PHP kurallarını `ortak.caddy`'den
alır. Aynı imaj ve birimler kullanıldığı için iki arayüz arasında veri kaybı
olmadan geçilir. Node yığını 160 MB ile sınırlıdır (`WEB_HEAP_MB`).

### 4. Günlükte sorgu ve başlık yoktur

Caddy'nin `filter` biçimi adresin sorgu bölümünü ve bütün başlıkları atar.
Parametre adı seçilmez: sonradan eklenen bir parametre de sızamaz. Yalnızca
`User-Agent` ayrı alan olarak yazılır. Hata günlüğü ve HTTPS ön kapısı
(`docker/tls/Caddyfile`) aynı süzgeçten geçer.

### 5. Görünümler kapsayıcının içinde derlenir

Giriş betiği `view:cache` çalıştırır. Derlenmiş görünümler `storage` biriminde
değil `bootstrap/cache/views` altındadır. Birim güncellemede eski sürümün
görünümlerini taşırdı; aynı birimi kullanan üç kapsayıcı da açılırken birbirinin
dosyalarını silerdi.

## Değerlendirilen alternatifler

- **Next.js'i varsayılan bırakıp Blade'i başka yola koymak:** e-postalardaki
  bağlantılar iki arayüzde de aynı yolları kullanır; kökte yalnızca biri durabilir.
- **İki ayrı uygulama imajı:** ikisinin farkı bir Caddyfile'dır.
- **Günlükte yalnızca bilinen parametreleri gizlemek:** listeye eklenmesi
  unutulan ilk parametre sızardı.

## Sonuçlar

- Bir kapsayıcı eksilir; 1 GB RAM'li sunucuda Node'un belleği boşa çıkar.
- Var olan kurulum güncellenirken eski `web` kapsayıcısı bir kez
  `--remove-orphans` ile kaldırılır. Adresler ve birimler değişmez.
- `PRIVACY_CONTACT_EMAIL` derleme değişkeni yalnızca Next.js içindir. Blade,
  adresi `.env.docker`'daki `PRIVACY_CONTACT`'tan çalışırken okur.
- İmaj derlemesi npm kayıt deposuna da ihtiyaç duyar.
- Günlükten hangi aramanın ya da bağlantının hata verdiği okunamaz; bilinçli bedel.

## Kodda

`docker/app/`, `docker/tls/Caddyfile`, `compose.next.yaml`,
`docker/duman-testi.sh` (CI'da iki arayüz için de çalışır), `CiHygieneTest`.
