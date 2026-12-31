# 0089. Araçlar ve son günleri

- Durum: Kabul edildi
- Tarih: 2026-12-31

## Bağlam

Aracı olan kullanıcının yılda birkaç kaçırılmaması gereken günü vardır: iki MTV taksiti, muayene, egzoz ölçümü, trafik sigortası
ve kasko. Bazılarını kaçırmanın bedeli yasada yazılıdır. Aracın gideri ise uygulamada zaten kayıtlıdır; "Sürekli" proje
([ADR 0066](0066-projeler.md)) onu toplar.

## Karar

1. `/vehicles` araçları izler (`vehicles`): ad, dört son gün, MTV ödenip ödenmediği, isteğe bağlı taksit tutarı ve proje bağı.
   Plaka istenmez.
2. Gider ikinci kez yazılmaz. Aylık maliyet bağlı projenin raporundan okunur (`ProjectReport`); yalnızca süren projeler bağlanır.
   Proje silinirse araç kalır, bağı boşalır.
3. MTV günü saklanmaz: ocak ve temmuzun son günüdür, hafta sonuna rastlarsa pazartesiye geçer (31 Ocak 2027 pazar → 1 Şubat).
   Öbür günleri kullanıcı belgesinden yazar; aracın yaşından ya da türünden tahmin edilmez.
4. Kurallar resmî metindendir ve sayfada yazılıdır:

   | Kural | Değer | Kaynak |
   |---|---|---|
   | MTV | ocak ve temmuzda iki eşit taksit | [197 sayılı Kanun](https://www.mevzuat.gov.tr/mevzuat?MevzuatNo=197&MevzuatTur=1&MevzuatTertip=5) m. 9 |
   | Muayene | hususi otomobil ve iki, üç tekerlekli 3 yaş sonunda, sonra 2 yılda bir; öbür motorlu taşıtlar 1 yaş sonunda, sonra her yıl | [Muayene Yönetmeliği](https://www.mevzuat.gov.tr/mevzuat?MevzuatNo=36213&MevzuatTur=7&MevzuatTertip=5) m. 14 |
   | Geciken muayene | her ay için ücret %5 fazla | [2918 sayılı Kanun](https://www.mevzuat.gov.tr/mevzuat?MevzuatNo=2918&MevzuatTur=1&MevzuatTertip=5) m. 35 |
   | Geciken trafik sigortası | her 30 gün için prim %5, en çok %50 fazla | [Tarife Yönetmeliği](https://www.mevzuat.gov.tr/mevzuat?MevzuatNo=11444&MevzuatTur=7&MevzuatTertip=5) m. 7 |

   Egzoz ölçümünün geçerlilik süresi resmî metinden doğrulanmadı; sayfa süre söylemez, tarihi kullanıcı yazar.
5. Günler takvimde ve hatırlatmada görünür ([ADR 0087](0087-kira-ve-garanti-hatirlatmasi.md)). MTV bir ödemedir, Ayarlar'da
   seçilen gün kadar önce hatırlatılır; öbürleri randevu ve teklif için 30 gün önce. Takvim API'sine `vehicle_tax`,
   `inspection_end`, `exhaust_end`, `insurance_end` ve `casco_end` türleri eklendi.
6. "MTV taksitini ödedim" yalnızca işarettir: ödeme yapmaz, gider yazmaz. İşaretli taksit hatırlatılmaz. Eski açık kalmış sayfa bir
   sonraki taksiti işaretleyemez.
7. MTV tutarını kullanıcı yazar, uygulama hesaplamaz. Tutar hatırlatmada görünür; takvimde yazılmaz ve planlanan gidere girmez,
   çünkü aynı ödeme düzenli işlem olarak da kayıtlı olabilir.
8. Satılan aracın izlenmesi bırakılır, kaydı silinmez. Kullanıcı başına en çok 10 araç: her aracın maliyeti ayrı okunur.

## Sonuçlar

- İşaretlenmeden günü geçen MTV taksiti "gecikti" diye gösterilmez, sıradaki taksite geçilir: ödenip ödenmediği bilinmez.
- Bayrama rastlayan ya da idarenin uzattığı süre bilinmez. Gösterilen MTV günü yasal günden önce olabilir, sonra olamaz.
- Telefonda günler takvimde görünür, dokununca sayfa açılmaz: araç ekranı henüz yoktur.

## Kapsam dışı

- Yakıt, kilometre ve kilometre başına maliyet: [ADR 0090](0090-yakit-ve-kilometre.md). API ve telefon ekranları: ondan sonra.
- Trafik cezası ve HGS sorgusu, MTV hesabı, ikinci el değeri, sigorta önerisi, ticari araçlar.
