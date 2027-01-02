# 0103. Zekâtın takvime, hatırlatmaya ve hesaba bağlanması

- Durum: Kabul edildi
- Tarih: 2027-01-02

## Bağlam

[ADR 0102](0102-zekat-takibi.md) zekât gününü ve verilenleri yalnızca `/zakat` sayfasında gösteriyordu. Gün gelince haber verilmiyor, hesaptan
verilen zekât için ayrıca gider eklemek gerekiyordu.

## Karar

1. Sıradaki zekât günü `Deadlines` içinden çıkar (`zakat_due`); takvim ve hatırlatma aynı günü okur. Tutar yazılmaz: nisap o günün altın
   fiyatına, zekât o günkü varlığa bağlıdır, önceden yazılan tutar yanıltır.
2. Hatırlatma 15 gün önce ve günün kendisinde (`zakat_today`), her biri bir kez gider. Hatırlatmayı kapatan kullanıcıya gitmez.
3. Verilen için TL hesabı seçilirse aynı tutar ve günle "Zekât ve bağış" kategorisinde gider yazılır (`transactions.zakat_payment_id`).
   Hesap seçmek isteğe bağlıdır; nakit verilen ya da gideri zaten yazılmış olan hesapsız kaydedilir.
4. Giderin tutarı, günü, türü ve hesabı oradan yönetilir (409 `zakat_managed`); kategorisi ve açıklaması değişebilir. Zekât kaydı silinince
   gideri de silinir. Yanlış kayıt silinip yeniden yazılır.
5. Bağlı gider, tekrarlayan gider önerisine ve toplu kural uygulamasına girmez. `finance:ledger:check` tutarı ve günü denetler (`zakat.links`).

## Sonuçlar

- Veri dışa aktarma biçimi 21 oldu: işlemlerde `zakat_payment_id`, zekât kayıtlarında `id`.
- Göç geri alınırsa giderler elle yazılmış kayıt olarak kalır.

## Kapsam dışı

- Var olan bir gideri sonradan zekât kaydına bağlamak; döviz ya da altınla verilen zekâtı o hesaptan yazmak.
- API ve telefon ekranı sonraki aşamadadır; telefon takviminde zekât günü görünür ama sayfa açmaz.
