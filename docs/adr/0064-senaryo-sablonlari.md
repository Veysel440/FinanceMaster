# 0064. Senaryo şablonları ve hedeflere etkisi

- Durum: Kabul edildi
- Tarih: 2026-12-23

## Bağlam

Senaryolar (ADR 0035) güçlüydü ama ilk adım kullanıcıya kalıyordu ve sonuç yalnızca bakiyeydi.

## Karar

1. On iki şablon ilk değişikliği kurar; tutar, yüzde ve süre formda değiştirilebilir.
2. Yeni değişiklik türü `monthly_save`: bakiyeden çıkar ama harcama değildir, fona eklenir.
3. Sonuca aylık fark, ayda kalan para, hedeflere yetip yetmediği ve acil durum fonu eklendi.
   Varsayımlar sayfada yazar.
4. Aylık ortalamalar tam N aylık penceredendir. Son gün girmez; yoksa bugün başlayan aylık
   ödeme N ayda N+1 kez sayılırdı.
5. Hiçbir şablon gerçek kayda dokunmaz.

## Sonuçlar

- Değişen varsayılan: "gelirsiz kalma" şablonu altı yerine üç ay, "zam" yüzde 20'dir. Kayıtlı
  senaryolar değişmez.
- Fon, senaryoda bakiye altına inerse eksik fondan karşılanır varsayılır.

## Kodda

`Scenarios`, `ScenarioImpact`; `ScenarioTemplatesTest`.
