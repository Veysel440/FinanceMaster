# 0065. Genel bakışın üst bölümü ve gruplu menü

- Durum: Kabul edildi
- Tarih: 2026-12-23

## Bağlam

Menüde 28 bağlantı tek listedeydi. Genel bakış ayın hikâyesiyle başlıyordu; "bugün ne kadar
harcayabilirim?" sorusu yanıtsızdı.

## Karar

1. Genel bakış "Bugün" bölümüyle başlar: kullanılabilir bakiye, gelire kalan gün, günlük
   limit, sıradaki ödeme; ardından sağlık, fon ve öne çıkan içgörü. Eski içerik altındadır.
2. Bölüm yeni hesap yapmaz. `TodaySummary` aynı servisleri çağırır. Servisler hesap, kural,
   kredi, bütçe ve bakiyeleri `SharedReads::block` sürerken bir kez okur; iş bitince, hata olsa
   bile bırakılır. Anahtar kullanıcı kimliğini içerir. İstekler arasında önbellek yoktur: az önce
   girilen işlem hemen görünür. Blok içinde kayıt yazılmaz.
3. Kaydı olmayan kullanıcı sıfır dolu kartlar değil başlangıç adımlarını görür. Eksik bilgi
   varsa ne gerektiği yazar.
4. Menü sekiz gruptur ve tarayıcının `details` ögesidir: klavye ve ekran okuyucu desteği
   hazır gelir, JavaScript gerekmez. Etkin sayfanın grubu açık gelir.

## Sonuçlar

- Genel bakış yavaşladı (100.000 işlemde 29 yerine 36 sorgu); ölçüm: [Başarım](../performance-report.md).
- Kullanıcının açtığı grup sayfa değişince hatırlanmaz.

## Kodda

`SharedReads`, `TodaySummary`, `partials/today`, `partials/nav`; `DashboardTodayTest`.
