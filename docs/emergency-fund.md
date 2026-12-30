# Acil durum fonu

Tarih: 2026-12-23.

## Kullanıcı ihtiyacı

Gelir kesilirse zorunlu giderlerin kaç ay karşılanacağını görmek. Karar: [ADR 0060](adr/0060-acil-durum-fonu.md). Sayfa: `/emergency-fund`; mobil uygulamada "Acil durum fonum".

## Hesaplama yöntemi

```text
aylık ihtiyaç = zorunlu gider (son 6 kayıtlı tam ayın ortalaması) + açık kredilerin taksidi
fon           = seçilen hesapların artı bakiyesi + seçilen varlıklar + elle yazılan birikim
süre          = fon / aylık ihtiyaç (ay ve gün; bir ay 30 gün)
hedef         = aylık ihtiyaç × seçilen ay sayısı
varış         = (hedef − fon) / aylık katkı, yukarı yuvarlanır
```

## Veri kaynakları

Gider sınıfları ([ADR 0058](adr/0058-gider-siniflari.md)), hesap bakiyeleri, krediler, portföy ve otomatik birikim planları.

## Finansal varsayımlar

- Kredi faizi yaşam giderinden çıkarılır; taksidin içinde sayılır.
- Hedef katkısı ayrıca eklenmez, para zaten hesaptadır.
- Varlığın değeri bugünkü alış fiyatıdır ve "yaklaşık" diye işaretlenir.

## Eksik veri davranışı

Zorunlu gider bilinmiyorsa süre, hedef ve yüzde gösterilmez; gider sınıflarına ya da elle girişe yönlendirilir. Sınıflandırılmamış giderin payı yazılır. Aylık katkı yoksa varış tarihi verilmez.

## Yuvarlama yöntemi

Aylık ihtiyaç yukarı, süre aşağı yuvarlanır: fon olduğundan iyi görünmez.

## Para birimi davranışı

Fon tek birimdedir. Altın ve döviz yalnızca TRY fonunda ve kullanıcı seçerse sayılır.

## Sınır durumları

Eksi bakiyeli hesap sıfır sayılır, öteki hesabı azaltmaz. Kredi kartı seçilemez. 600 aydan uzak varış tarihi gösterilmez. Hareketsiz ay ve yalnızca kredi taksidi yazılmış ay ortalamaya girmez.

## Performans yaklaşımı

Aylık özet tek gruplu sorgudur; genel bakışta sağlık puanıyla paylaşılır. Ölçüm: [başarım](performance-report.md).

## Test kanıtları

`tests/Feature/EmergencyFundTest.php`: hedef ay seçenekleri, eksik gider, eksi bakiye, varlık, katkı, tarih, gizlilik, API ve kullanıcı ayrımı.

## Bilinen sınırlamalar

İşsizlik ödeneği ve tazminat gibi gelirler hesaba katılmaz. Bozdurma kesintisi ve vergi düşülmez.
