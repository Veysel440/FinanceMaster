# SaaS hazırlığı

Tarih: 2026-12-23. Bu belge yalnızca teknik değerlendirmedir. Ödeme, abonelik,
kiracı (tenant) paketi ve sağlayıcı seçimi yapılmadı; ücretsiz özellikler ve
lisans değişmedi. Hukuki görüş içermez.

## Bugünkü durum

| Konu | Durum | Dayanak |
|------|-------|---------|
| Veri ayrımı | Hazır. Her finansal kayıt `user_id` taşır, erişim Policy ve kullanıcı kapsamlı sorguyla denetlenir, başkasının kaydı 404'tür | `app/Policies`, `AuthorizationTest`, API testleri |
| Kiracı modeli | Yok. Bir hesap bir kişidir; ortak hesap, ekip ya da aile kavramı yok | Şema |
| Çift yazma koruması | Hazır | `EnsureIdempotency`, `SubmitOnce` |
| Kişisel verinin dışa aktarılması ve silinmesi | Hazır | `DataExporter`, `AccountEraser` |
| Denetim kaydı | Kullanıcının kendi kayıtları için var; yönetici eylemi kavramı yok | `audit_logs` |
| Kötüye kullanım sınırı | Hesap ve IP başına hız sınırı var; hesap başına toplam kota kısmi | `AppServiceProvider`, `MAX_PER_USER` sabitleri |
| Birden çok uygulama sunucusu | Oturum, önbellek ve kuyruk veritabanında olduğu için mümkün. Profil fotoğrafı ve yedek yerel disktedir | `config/filesystems.php` |
| Zamanlanmış işler | `onOneServer` ve kilit var; kullanıcıları parça parça gezer | `routes/console.php` |
| Yedek | Şifreli, denetlenen, provası yapılan tam yedek. Tek kullanıcıyı geri yükleme yok | `BackupManager` |
| Yönetim paneli ve destek aracı | Yok | – |
| İzleme | Sağlık adresi, zamanlayıcı ve kuyruk uyarısı var; merkezî ölçüm ve izleme yok | `finance:ops:check` |

## Yeni modüller ve gelecekteki haklar

Harcama planı, acil durum fonu, finansal sağlık, içgörüler, abonelik merkezi, projeler, hisse listesi ve
mobil uygulama ücretsizdir;
hiçbirine kilit konmadı. Her modülün hesabı tek servistedir ve web ile API aynı servisi çağırır.
İleride bir hak denetimi gerekirse yeri bu servislerin çağrıldığı iki denetleyicidir; hesaplar
plan kavramını bilmez. Yeni modüller dış servise kullanıcı verisi göndermez, Redis ya da sürekli çalışan
işçi istemez.

## Verilen karar

Hesap modeli bireysel kalır: bir hesap bir kişidir, abonelik kişiye bağlanır
([ADR 0052](adr/0052-hesap-modeli.md)). Bugünkü `user_id` yeterlidir.

## Karar verilmesi gerekenler

1. **Açık kaynak lisansı.** Kod MIT'tir. Ticari sürümün kapsamı ve marka ayrı bir karardır.
2. **Verinin yeri ve saklama süresi.** Barındırma ülkesi, yedek süresi ve alt
   işleyenler gizlilik bildirimini belirler.

## Yol haritası

| Sıra | İş | Neden | Bağımlılık |
|------|----|-------|------------|
| 1 | Merkezî hata ve ölçüm izleme; paylaşımlı sunucudan Docker'a geçiş (sürekli çalışan `worker` orada hazır) | Kullanıcı bildirmeden arızayı görmek | Barındırma seçimi |
| 2 | Fotoğraf ve yedeği nesne deposuna alma | Birden çok sunucu, sunucu kaybı | Barındırma seçimi |
| 3 | Yönetici rolü: en az yetki, iki adımlı doğrulama zorunlu, her eylem denetim kaydında, tutarlar varsayılan gizli | Destek verebilmek | – |
| 4 | Plan ve hak katmanı: tek `Entitlements` noktası, bugünkü özelliklerin tamamı ücretsiz planda | Sınırların koda dağılmaması | – |
| 5 | Ödeme sağlayıcısı, imzalı ve tekrar güvenli webhook, fatura | Gelir | 4, hukuk ve muhasebe |
| 6 | Yük testi ve kapasite hedefi, geri yükleme süresi hedefi | Hizmet taahhüdü | 1, 2 |

Redis bugün zorunlu değildir. Veritabanındaki önbellek, oturum ve kuyruk ölçülen
bir darboğaz olduğunda eklenir; kod Laravel arayüzlerini kullandığı için yalnızca ayar değişir.

## Hukukçuya danışılacak konular

- KVKK aydınlatma metni, açık rıza gereken işler ve saklama süreleri
- Yurt dışına aktarım (barındırma, e-posta, sızmış parola denetimi)
- Veri işleyen sözleşmeleri ve ihlal bildirim süreci
- Finansal hesaplamaların yatırım ya da kredi tavsiyesi sayılmaması için gereken uyarılar
- Banka SMS'i ve ekstresinin işlenmesi (üçüncü kişilerin verisi)
- Mesafeli satış, abonelik iptali ve iade koşulları, ticari elektronik ileti izni
