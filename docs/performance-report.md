# Başarım

## İade sorguları ve genel ölçüm

Tarih: 2026-12-26. Önce `82c56e8`, sonra bu sürüm. MySQL 8.4 (Docker, Windows), PHP 8.5, OPcache açık.
Süre üç isteğin ortancasıdır; ayraçta "tek" yazanlar bir kez ölçüldü.

| Durum | Önce | Sonra |
|-------|------|-------|
| Düzenli işlemler, 10.000 işlem, hiç iade yok | 6.292 ms (tek) | 194 ms |
| Yıl özeti, 10.000 işlem, hiç iade yok | 3.112 ms (tek) | 93 ms |
| Gece içgörü işi, 10.000 işlem, hiç iade yok | 7.405 ms (tek) | 1.350 ms (tek) |
| İşlem listesi, 100.000 işlem, hiç iade yok | 190 ms (tek) | 61 ms |
| Çok iadeli harcamayı düzenleme | 1.000 iade: 11.854 ms, 4.023 sorgu (tek) | en çok 50 iade: 612–670 ms, 230 sorgu |
| 20 SMS kaydı, `as_of` 0, 100.000 işlem | 10.117 ms, 154,5 MB (tek) | 1.032 ms, 0,9 MB (tek) |

- **Neden:** iade yokken `reverses_transaction_id` dizininin bütün değerleri boştur. MySQL istatistiği onları aynı
  sayar, dizini bırakır ve geri alınan tutarı bulmak için her işlemde bütün tabloyu okur. Süre satır sayısının
  karesiyle artar; 100.000 işlemde sorgu 92 saniyede bitmedi. Birkaç iade eklemek istatistik yenilenene dek düzeltmez.
  Dizin artık sorguda zorlanır (`Transaction::remaining`, `withReversed`). MariaDB 10.6 bu hataya düşmedi.
- **Öteki sayfalar:** 100.000 işlemle 45 sayfanın ortancası 64 ms, 30'u 100 ms altında; 63 API okuma adresinin
  ortancası 20 ms. `318c7bf` sürümüne göre başka belirgin gerileme yok.
- **Ölçülmedi:** aynı anda çok kullanıcı, gerçek sunucuda büyük veri.

## Projeler, hedefler ve kural önizlemesi

Tarih: 2026-12-24. Önce `7a41e28`, sonra bu sürüm. Veri: 50.000 işlem (20.000'i projeye bağlı),
100 bütçeli proje, 30 hedef, 100 kural, 20 düzenli ödeme. İki sürüm aynı verinin kopyasında sırayla
değişerek üç tur (Projelerim beş tur) çalıştı. Süre turların ortancasıdır; geliştirme bilgisayarınındır.

| Sayfa | Önce | Sonra | Sorgu |
|-------|------|-------|-------|
| Projelerim | 217 ms | 128 ms | 17 → 7 |
| Projelerim, bir proje 2099'da bitiyor | 720 ms | 128 ms | 17 → 7 |
| Proje sayfası | 91 ms | 41 ms | 21 → 11 |
| Hedefler (katkısı olmayan 30 hedef) | 72 ms | 31 ms | 32 → 2 |
| Kural önizlemesi | 308 ms | 256 ms | 9 |

- Proje toplamı ve bütçe harcaması yalnızca dizinden okunur (`transactions_project_cover_index`).
- Bütçe, takvimin bütün kalemlerini değil yalnızca projeye bağlı kuralları, projenin kendi sonuna dek açar.
- Katkısı olmayan hedefin yüklenmiş toplamı `null`'dur; "yüklenmemiş" sayılıp yeniden sorgulanıyordu.
- Kural eşleşmesi aynı açıklamayı bir kez normalleştirir.

Bütün sayfalar ölçüldü: 42 adresin 34'ü 100 ms altındaydı. On iki sayfanın çıktısı iki sürümde aynıdır.
Dokunulmayan en yavaş sayfa Düzenli işlemler'dir (271 ms): sürenin yarısı yıllık ödemeleri aramak için
üç yıllık geçmişi gruplayan sorgudur. Önbellek, az önce girilen işlemi göstermeme riski yüzünden eklenmedi.

## Planlama ve finansal durum modülleri

Tarih: 2026-12-23. "Önce" `c2fef1e`, "ilk hâli" ADR 0058–0065'in eniyileme öncesi, "son" bu sürümdür.
Yöntem ve veri aşağıdaki denetimle aynıdır: 100.000 işlem, sırayla değişen beş tur, turda yedi istek.
Süre beş turun ortancası, ayraçtaki en düşük ve en yüksek turdur. Bilgisayarda bazı turlarda başka
kapsayıcılar da çalışıyordu; süreler bu yüzden oynaktır. Sorgu sayısı ve bellek her turda aynıdır.

| Sayfa | Önce | İlk hâli | Son | Sorgu | Bellek |
|-------|------|----------|-----|-------|--------|
| Genel bakış | 269 ms (250–406) | 579 ms (494–698) | 438 ms (282–713) | 29 → 78 → 36 | 2,0 → 3,7 MB |
| Bütçeler | 236 ms (153–290) | – | 292 ms (191–475) | 11 → 14 | 3,5 MB |
| Nakit akışı | 172 ms (148–233) | – | 174 ms (122–279) | 15 → 14 | 0,8 → 1,2 MB |
| Net varlık | 178 ms (159–253) | – | 224 ms (157–271) | 19 | 1,7 MB |
| Abonelikler | 35 ms (29–68) | 134 ms (92–161) | 153 ms (76–162) | 6 → 12 | 0,7 → 1,3 MB |
| Düzenli işlemler | 1.572 ms (1.023–1.643) | 799 ms (622–1.029) | 808 ms (400–1.651) | 14 | 59 → 10,9 MB |
| Harcama planı | – | 273 ms (203–344) | 257 ms (137–350) | 33 → 22 | 1,3 MB |
| Acil durum fonu | – | 217 ms (185–308) | 216 ms (118–271) | 14 | 1,8 MB |
| Finansal sağlık | – | 388 ms (212–440) | 349 ms (208–391) | 29 → 25 | 3,1 MB |
| İçgörüler (sayfa) | – | – | 45 ms (22–54) | 3 | 0,6 MB |
| İçgörü hesabı (günde bir) | – | 1.424 ms (926–2.481) | 1.080 ms (938–1.511) | 81 → 65 | 13,1 MB |

Genel bakış ikinci bir beş turda da ölçüldü: 303, 743 ve 457 ms (en sakin turlar 214, 519 ve 298 ms).

**Hedefler:** 40 sorgunun altı tutuldu. 300 ms tutmadı; yalnızca en sakin turlarda altına iniyor. Sayfa
artık harcama limitini, sıradaki ödemeyi, sağlık puanını, fonu ve içgörüyü de gösterir ve eskisinden yavaştır.

Ne değişti:

- Hesap, kural, kredi, borç, bütçe, kategori ve planlı kalemler bir hesap boyunca bir kez okunur
  (`SharedReads`, ADR 0065). İstek ya da kullanıcı arasında önbellek yoktur.
- Aylık özet dizinden okunur: `expense_class` ve `loan_id` kapsayan dizine eklendi, tek sorgu 69 ms'den 39 ms'ye indi.
- Yıllık öneri `GROUP_CONCAT` ile bütün geçmişi sıralatmıyor.
- Fon, kullanmadığı kredi faizini çözmüyor; bütçe ve borç günleri metin olarak karşılaştırılıyor.

Kalan darboğaz: sürenin yarısı veritabanıdır. Aylık özet (~40 ms) ve bakiye toplamı (~28 ms) kayıt
sayısıyla uzar; kalanı sorgu başına birkaç milisaniyelik gidiş dönüştür (Docker, Windows). Bakiye ya da
özet önbelleği süreyi düşürürdü, ama az önce girilen işlemin görünmemesi riskini getirirdi; yapılmadı.
Sayfaların çıktısı eniyileme öncesiyle karşılaştırıldı: 32 sayfada fark yok.

# Önceki denetim

Tarih: 2026-12-22. Önce: `cd11c3b`. Sonra: o denetimin çalışma ağacı.

## Yöntem

- MySQL 8.4 (Docker, Windows), PHP 8.5, OPcache açık, uygulama önbelleği boş.
- Uydurma veri: 1 kullanıcı, 100.000 işlem, 3.000 transfer, 30 hesap, 100 kategori,
  300 bütçe, 30 kredi, 300 kişisel borç, 2.000 portföy hareketi.
- İki sürüm aynı verinin kopyasında, sırayla değişerek 5 tur çalıştı. Tablodaki süre
  ve bellek 5 turun ortancasıdır. Bellek, isteğin eklediği en yüksek kullanımdır.
- Süreler geliştirme bilgisayarınındır: karşılaştırma içindir, üretim süresi değildir.
  Sorgu başına gidiş dönüş burada birkaç milisaniyedir; aynı sunucudaki veritabanında azalır.

## Sonuç (100.000 işlem)

| Metrik | Önce | Sonra | Değişim |
|--------|------|-------|---------|
| Dashboard SQL sayısı | 13 | 27 | +14 |
| Dashboard yanıt süresi | 115 ms | 225 ms | +%95 |
| Dashboard bellek tüketimi | 2,0 MB | 2,0 MB | Aynı |
| Nakit akışı süresi | 135 ms | 116 ms | −%14 (22 → 14 sorgu) |
| Net varlık süresi | 147 ms | 148 ms | Aynı |
| Bütçe hesaplama süresi | 142 ms | 153 ms | Ölçüm oynaklığı içinde (11 sorgu, aynı) |
| Ekstre içe aktarma süresi (2.000 satır) | 4.189 ms | 343 ms | −%92 (2.035 → 43 sorgu) |
| Veri dışa aktarma süresi (JSON) | 9.937 ms | 2.669 ms | −%73 |

Senaryolar 207 → 149 ms (24 → 16 sorgu). Takvim, raporlar, işlemler, hesaplar,
borçlar ve portföy sayfalarında anlamlı bir fark yok. İçe aktarmanın belleği
5,6 MB'den 7 MB'ye çıktı; dışa aktarmanınki kayıt sayısıyla büyümez (2 MB).

## Genel bakış neden yavaşladı?

Sayfa artık hesaplardaki parayı ve 30 günlük tahmini gösteriyor. Eklenen 14 sorgu
bu bilgiyi okur; döngüde ya da iki kez çalışan ağır sorgu yok. En pahalısı 100 bin
işlemin bakiyesini toplayan sorgudur (yaklaşık 28 ms). Bakiyeyi önbelleğe almak süreyi
düşürürdü, ama az önce girilen işlemin görünmemesi riskini getirirdi; yapılmadı.

## Ne değişti?

- **İçe aktarma:** Satırlar, denetim kayıtları ve bütçe eşikleri toplu işlenir.
- **Dışa aktarma:** İşlemler model kurulmadan, parça parça okunur.
- **Nakit akışı ve senaryo:** Aylık geçmiş ay başına ayrı sorgu yerine tek sorgudur.

## Dizinler

En sık sorguların planı 100 bin işlemde incelendi. Bakiye ve toplamlar mevcut
kapsayan dizinleri kullanıyor. Yeni dizin yazmayı yavaşlatır, ölçülen bir kazanç
sağlamazdı; eklenmedi.

## Ölçülmeyenler

Eşzamanlı kullanıcı yükü, üretim donanımı ve tarayıcıda sayfa açılış süresi (LCP) ölçülmedi.
