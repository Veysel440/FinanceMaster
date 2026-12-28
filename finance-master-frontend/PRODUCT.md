# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

Türkçe konuşan bireyler; kendi gelir ve giderlerini, aylık bütçelerini ve birikim hedeflerini takip eder. Genellikle ay başında (maaş, kira) ve harcama anında kısa kayıt girmek, ay içinde de "bu ay ne durumdayım" sorusuna hızlı yanıt almak için açar.

## Product Purpose

Kişisel finans defteri: işlem kaydı, kategori, aylık kategori bütçesi (%80 ve %100 eşik bildirimleri), birikim hedefleri, raporlar ve aylık e-posta özeti. Başarı: kullanıcı ayın durumunu birkaç saniyede anlar ve kayıt girmek zahmetsizdir.

## Operating Context

- Bu belge isteğe bağlı Next.js istemcisini anlatır; varsayılan arayüz kök projedeki Blade'dir ve yeni sayfalar yalnızca oraya eklenir.
- Laravel 13 API + Next.js 16 (App Router) arayüz; oturum Sanctum SPA çereziyle, veri TanStack Query önbelleğinde.
- Para tutarları API'den ondalık metin ("450.00") olarak gelir; biçim kullanıcının para birimi (TRY/USD/EUR) ve diline (tr/en) göre yapılır.
- Masaüstü ve mobil tarayıcı; açık/koyu/sistem teması.

## Capabilities and Constraints

- İşlemler (gelir/gider), kategoriler (varsayılan + kullanıcıya ait), bütçeler (kategori + ay başına bir), hedefler, bildirimler, raporlar (özet, kategori dağılımı, 12 aylık trend, günlük gider), hesaplar ve transferler, kartlar ve taksitler, düzenli işlemler, takvim, nakit akışı, kategori kuralları, ekstre içe aktarma, SMS ile kayıt, kişisel enflasyon, profil ve şifre, ayarlar.
- Bu istemcide olmayanlar (Blade'de vardır): krediler, portföy, net varlık, senaryolar, projeler, harcama planı, acil durum fonu, finansal sağlık, içgörüler, hisseler.
- Arayüz dili Türkçe (kaynak) ve İngilizce; next-intl ile, URL'de dil öneki yok.
- Tutarlar yalnızca formatMoney ile biçimlenir (gizlilik modu orada uygulanır).

## Evidence on Hand

- `database/seeders/DemoSeeder.php` (kök projede): 6 aylık örnek veri, yalnızca yerel/demo için. Gerçek kullanıcı yorumu, müşteri veya istatistik yok; uydurulmayacak.

## Product Principles

- Önce ayın durumu: açılan ilk ekran "bu ay ne oldu" sorusunu yanıtlar.
- Rakamlar hizalı ve kesin; hata durumunda 0 gösterilmez, hata söylenir.
- Kayıt girmek her ekrandan tek dokunuş uzaklıkta.
- Renk yalnızca durum ve eylem için kullanılır.

## Accessibility & Inclusion

WCAG 2.1 AA hedefi: klavye ile kullanılabilirlik, görünür odak, ekran okuyucu için grafiklerin tablo karşılığı, `prefers-reduced-motion` desteği.

(Not: Bu kayıt, proje incelemesi ve kullanıcıyla daha önce kararlaştırılan "Finans Defteri" yönüne dayanılarak çıkarıldı.)
