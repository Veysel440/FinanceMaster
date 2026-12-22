# Başarım

Tarih: 2026-12-22. Önce: `cd11c3b`. Sonra: bu denetimin çalışma ağacı.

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
