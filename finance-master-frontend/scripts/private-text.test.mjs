// Gizlilik modu: cümle içindeki tutarlar. Örnekler arka uçtaki
// tests/Feature/Web/PrivacyLeakTest.php ile aynıdır.
import { test } from "node:test";
import assert from "node:assert/strict";
import { privateText } from "../src/utils/privateText.ts";

const SENTENCES = [
    ["Market bütçen 100,00 TRY aşıldı (harcanan 1.100,00 / limit 1.000,00).", "Market bütçen ••• TRY aşıldı (harcanan ••• / limit •••)."],
    ["Kafe bütçenin %80'ini kullandın; 200,00 TRY kaldı (harcanan 800,00 TRY / limit 1.000,00 TRY, devir dahil).", "Kafe bütçenin %80'ini kullandın; ••• TRY kaldı (harcanan ••• TRY / limit ••• TRY, devir dahil)."],
    ["Geçen ay gelir 1.000,00, gider 500,00, bakiye -500,00 TRY.", "Geçen ay gelir •••, gider •••, bakiye -••• TRY."],
    ["3 ödemen yaklaşıyor. İlki: Kira: 1.234.567,89 TRY (tahmini), 25.12.2026 (3 gün sonra)", "3 ödemen yaklaşıyor. İlki: Kira: ••• TRY (tahmini), 25.12.2026 (3 gün sonra)"],
    ["“Market” kategorisinde 5.000,00 TRY; bu kategoride genelde 100,00 TRY civarı harcıyorsun.", "“Market” kategorisinde ••• TRY; bu kategoride genelde ••• TRY civarı harcıyorsun."],
    ["“Netflix” için her ay yaklaşık 199,99 USD ödüyorsun.", "“Netflix” için her ay yaklaşık ••• USD ödüyorsun."],
    ["“Araba” hedefine 500,00 TRY ayrıldı.", "“Araba” hedefine ••• TRY ayrıldı."],
    ["Kasım verisiyle senin sepetinde son 6 ayda enflasyon %45,1, resmî TÜFE %40,2.", "Kasım verisiyle senin sepetinde son 6 ayda enflasyon %45,1, resmî TÜFE %40,2."],
    ["Geçen ay gelirin bütçeni karşıladı; tasarruf oranın %21.", "Geçen ay gelirin bütçeni karşıladı; tasarruf oranın %•••."],
    ["$1,234.56 and ₺499 and 45.1% off", "$••• and ₺••• and 45.1% off"],
    ["1 234,56 / 12\u00a0345 / 500.000", "••• / ••• / •••"],
    ["TL 45, 45TL'lik, 30 LİRA, €-7", "TL •••, •••TL'lik, ••• LİRA, €-•••"],
    ["200,00 %20 indirimle; 2026-12-22 ve 05/12/26, 1234 ile biten kart, 3/12 taksit", "••• %20 indirimle; 2026-12-22 ve 05/12/26, 1234 ile biten kart, 3/12 taksit"],
];

test("cümledeki tutarlar gizlenir; tarih, yüzde ve düz sayı kalır", () => {
    for (const [text, expected] of SENTENCES) {
        assert.equal(privateText(text, true), expected);
        assert.equal(privateText(text, false), text);
    }
});
