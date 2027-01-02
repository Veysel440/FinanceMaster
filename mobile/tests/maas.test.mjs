// Maaş: aylık kesinti toplamı ve üst dilime geçilen ay.
import { test } from "node:test";
import assert from "node:assert/strict";
import { monthKey, salaryRows } from "../src/utils/salary.ts";

test("kesinti kuruşu kaybetmez; dilim düşerse (yeni iş) yükseldi sayılmaz", () => {
    const month = (n, rate) => ({ month: n, gross: "1.00", premium: "0.10", taxes: "0.20", rate, net: "0.70" });
    const rows = salaryRows([month(1, 15), month(2, 20), month(3, 20), month(4, 15)]);
    assert.deepEqual(rows.map((r) => r.up), [false, true, false, false]);
    assert.equal(rows[0].cuts, 0.3);
    assert.equal(monthKey(2027, 3), "2027-03");
});
