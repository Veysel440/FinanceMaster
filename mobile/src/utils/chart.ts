import { minorOf } from "@shared/utils/money.ts";

/** Eksen değerleri (kuruş): aralığı kapsayan, 1-2-5 adımlı en çok altı yuvarlak sayı. */
export function axisTicks(lo: number, hi: number): number[] {
    const raw = Math.max((hi - lo) / 4, 100);
    const power = 10 ** Math.floor(Math.log10(raw));
    const step = ([1, 2, 5, 10].find((n) => n * power >= raw) ?? 10) * power;
    const first = Math.floor(lo / step);
    const last = Math.max(Math.ceil(hi / step), first + 1);
    return Array.from({ length: last - first + 1 }, (_, i) => (first + i) * step);
}

/** Bakiye tahmininin çizimi: beklenen çizgi, olası aralık ve eksen; tutarlar kuruş, konumlar piksel. */
export function balanceChart(points: { expected: string; low: string; high: string }[], width: number, height: number) {
    const rows = points.map((p) => ({ expected: minorOf(p.expected), low: minorOf(p.low), high: minorOf(p.high) }));
    let lo = Math.min(...rows.map((r) => r.low));
    const hi = Math.max(...rows.map((r) => r.high));
    // Sıfıra yakın ya da hiç değişmeyen bakiyede eksen sıfırdan başlar: küçük bir iniş büyük görünmesin.
    if (lo > 0 && (lo === hi || lo * 100 < hi * 35)) lo = 0;
    const ticks = axisTicks(lo, hi);
    const bottom = ticks[0];
    const top = ticks[ticks.length - 1];

    const x = (i: number) => (rows.length < 2 ? 0 : (i * width) / (rows.length - 1));
    const y = (minor: number) => height - ((minor - bottom) * height) / (top - bottom);
    const at = (i: number, minor: number) => `${x(i).toFixed(1)},${y(minor).toFixed(1)}`;
    const line = `M${rows.map((r, i) => at(i, r.expected)).join("L")}`;
    const band = `M${rows.map((r, i) => at(i, r.low)).join("L")}L${rows.map((r, i) => at(i, r.high)).reverse().join("L")}Z`;
    return { rows, ticks, x, y, line, band };
}
