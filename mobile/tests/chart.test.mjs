import { test } from "node:test";
import assert from "node:assert/strict";
import { axisTicks, balanceChart } from "../src/utils/chart.ts";

test("eksen yuvarlak adımlarla bütün aralığı kapsar", () => {
    assert.deepEqual(axisTicks(0, 100000), [0, 50000, 100000]);
    for (const [lo, hi] of [[-123456, 987654], [0, 1], [500, 500], [-300, -200], [99999999, 100000001], [0, 999999999999]]) {
        const ticks = axisTicks(lo, hi);
        assert.ok(ticks[0] <= lo && ticks.at(-1) >= hi, `${lo}–${hi}: ${ticks}`);
        assert.ok(ticks.length >= 2 && ticks.length <= 6, `${lo}–${hi}: ${ticks.length} çizgi`);
        assert.ok(ticks.every((t) => Number.isInteger(t) && t % 100 === 0));
    }
});

test("bakiye grafiği: uçlar kenarda, yüksek tutar yukarıda, bant kapalı", () => {
    const point = (expected, low, high) => ({ expected, low, high });
    const { line, band, ticks, x, y, rows } = balanceChart([point("1000.00", "900.00", "1100.00"), point("500.00", "-200.00", "800.00"), point("750.50", "100.00", "1200.00")], 300, 200);
    assert.deepEqual([x(0), x(1), x(2)], [0, 150, 300]);
    assert.deepEqual([y(ticks[0]), y(ticks.at(-1))], [200, 0]);
    assert.ok(ticks[0] < 0 && ticks.includes(0));
    assert.ok(y(rows[0].expected) < y(rows[1].expected));
    assert.equal(rows[2].expected, 75050);
    assert.equal(line.split("L").length, 3);
    assert.equal(band.split("L").length, 6);
    assert.ok(band.endsWith("Z") && !band.includes("NaN"));
});

test("sıfıra yakın bakiyede eksen sıfırdan başlar; tek günlük veride bölme hatası olmaz", () => {
    const flat = (amount) => ({ expected: amount, low: amount, high: amount });
    assert.equal(balanceChart([flat("10.00"), flat("100.00")], 100, 100).ticks[0], 0);
    assert.ok(balanceChart([flat("9000.00"), flat("9100.00")], 100, 100).ticks[0] > 0);
    assert.deepEqual(balanceChart([flat("850.00"), flat("850.00")], 100, 100).ticks, [0, 50000, 100000]);
    assert.equal(balanceChart([flat("0.00")], 100, 100).line.includes("NaN"), false);
});
