# 0068. Proje bütçesi

- Durum: Kabul edildi
- Tarih: 2026-12-24

## Bağlam

Projeler ([ADR 0066](0066-projeler.md)) geçmişi gösterir: "kaça mal oldu?" Kullanıcı harcarken
"planladığımı aşacak mıyım?" sorusunun yanıtını da ister.

## Karar

1. Bütçe isteğe bağlıdır ve `projects` satırında durur. Süreli projede toplam, süren projede her
   takvim ayının tutarıdır. Artan ya da aşan tutar sonraki aya geçmez.
2. Harcanan, projenin maliyetiyle aynı kuraldır: gider eksi iade. Yalnızca bütçenin para birimindeki
   işlemler sayılır; dönüşüm yapılmaz ve bu sayfada söylenir.
3. Günlük pay = (kalan − yaklaşan) / bugün dahil kalan gün, aşağı yuvarlanır. Yaklaşan, projeye bağlı
   ve dönemde henüz yazılmamış düzenli giderlerdir (`PlannedItems::recurring`); takvimin kural başına 400
   tekrar sınırı burada uygulanmaz. Beklenen gelir düşülmez.
4. Bitiş günü olmayan süreli projenin günlük payı yoktur. Bitmiş süreli projenin sonucu görünür;
   bitmiş süren projenin "bu ayı" yoktur.
5. Kategori bütçelerinden bağımsızdır; iki bütçe toplanmaz ve işlem kaydını engellemez.
6. %80 dolunca ve bütçe aşılınca uygulama içi bildirim yazılır. Her eşik süreli projede bir kez,
   süren projede ayda bir kez uyarır. Bütçe değişince sayaç baştan başlar.
7. Uyarı, yazma yollarına bağlanmaz: işlem elle, ekstreden, SMS'ten, kuraldan ya da toplu bağlamadan
   gelebilir. `finance:check-project-budgets` 15 dakikada bir toplama bakar. Hak, bildirimle aynı
   veritabanı işleminde koşullu güncellemeyle alınır.

## Sonuçlar

- Bildirim en çok 15 dakika gecikir; e-posta gönderilmez.
- Bitmiş proje uyarı vermez; geç gelen gider sayfada görünür.
- Proje içinde kategori bütçesi yoktur.

## Kodda

`ProjectBudgets`, `ProjectBudgetAlerts`, `ProjectBudgetNotification`; `ProjectBudgetTest`.
