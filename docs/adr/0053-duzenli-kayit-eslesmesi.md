# 0053. Düzenli kuralın yazdığı kayıt bankadaki satırla eşleşir

- Durum: Kabul edildi
- Tarih: 2026-12-22

**Sonradan değişenler (2026-12-27):** Kuralın gününden önce çekilen ödeme artık sıradaki tekrarı kapatır ([ADR 0054](0054-bekleyen-odemeler.md)).

## Bağlam

Düzenli kural sabit günde sabit tutar yazar. Banka aynı ödemeyi birkaç gün sonra ya
da zamlı tutarla çekebilir. Ekstre yalnızca günü ve tutarı aynı olan kaydı, SMS ise
±1 gündeki aynı tutarı tanıyordu. Kural 199 ₺, banka 249 ₺ yazınca gider 448 ₺
oluyordu.

## Karar

1. Ekstre ve SMS satırı, başka yolla eşleşmediyse aynı hesap ve türdeki düzenli
   kayıtlarla karşılaştırılır (`RecurringMatcher`). Her kayıt en çok bir satırı
   karşılar. Sıra: işyeri ve tutar aynı (±5 gün); işyeri aynı, tutar farklı (±5 gün,
   en çok üç kat); yalnızca tutar aynı (±3 gün).
2. İşyeri adı sadeleştirilmiş sözcüklerle karşılaştırılır; "fatura", "ödeme" gibi
   genel sözcükler sayılmaz; yalnız bunlardan oluşan ad ("Su faturası") bütün olarak aranır. Kullanıcının adlandırma kuralı da hesaba katılır.
3. Tutar aynıysa satır tekrar sayılır; yalnızca tutara dayanıyorsa ayrıca `uncertain`
   olur.
4. Tutar farklıysa uygulama karar vermez. Kullanıcı kaydın tutarını düzeltir, satırı
   ayrı işlem olarak ekler ya da atlar. Web'de seçim yapılmadan kaydedilmez.
5. Düzeltme yalnızca tutarı değiştirir; gün, kategori ve kuralın kendisi aynı kalır.
   Denetim kaydı ve bütçe uyarısı elle düzenlemedeki gibi çalışır.
6. API eklemeleri isteğe bağlıdır: ekstrede `recurring` ve `recurring_updates`, SMS'te
   `recurring` ve `action: correct`. Bu alanları bilmeyen istemcide satır tekrar
   sayılır, gider iki kez yazılmaz.

## Sonuçlar

- Banka, kuralın gününden önce çekmiş ve kural henüz yazmamışsa satır yeni işlem olur;
  kural günü gelince ikinci kaydı yazar. Bekleyen ödemeyle eşleştirme sonraki aşamadadır.
- Kuralın tutarı güncellenmediği için zam sonrası her ay yeniden sorulur.
- Döviz tutarlı SMS, hesabın biriminde tutar girilmeden eşleşmez.
