# 0010 — OpenAPI koddan üretilir, ön yüz tipleri ondan türetilir

**Durum:** Kabul edildi

## Bağlam

Arka uç bir alanı yeniden adlandırdığında ya da türünü değiştirdiğinde
(ör. tutarın sayıdan metne geçmesi) ön yüz bunu ancak çalışma anında,
genellikle kullanıcının ekranında fark ediyordu. Elle yazılan API belgesi
de koddan hızla uzaklaşıyordu.

## Karar

- OpenAPI belgesi **koddan** üretilir (Scramble): FormRequest kuralları
  girdiyi, tipli JsonResource sınıfları çıktıyı tanımlar. Belge
  `docs/openapi.json` olarak depoya girer (`php artisan api:openapi`).
- Ön yüz tipleri bu belgeden üretilir (`openapi-typescript`,
  `npm run api:types` → `src/api/schema.d.ts`).
- CI iki şeyi denetler:
  - `php artisan api:openapi --check`: belge koda göre güncel mi?
  - `npm run api:types` + `git diff --exit-code`: tipler belgeye göre güncel mi?
- İç içe listeler için ayrı Resource sınıfları kullanılır (`array_map`
  closure'ları belgede boş tip üretir).

## Sonuçlar

- Sözleşme kırılması CI'da, birleştirmeden önce yakalanır.
- Belge her zaman çalışan koda karşılık gelir.
- Bedeli: her API değişikliğinde iki dosyanın yeniden üretilip işlenmesi
  gerekir. CI bunu unutturmaz.

## Kodda

- `app/Console/Commands/ExportOpenApi.php`, `docs/openapi.json`,
  `finance-master-frontend/src/api/schema.d.ts`, `.github/workflows/`
