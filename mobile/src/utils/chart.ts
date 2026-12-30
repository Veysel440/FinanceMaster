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

/** Gün gün çizgilerin ortak ekseni; tutarlar kuruş, konumlar piksel. */
export function dayChart(series: number[][], width: number, height: number) {
    let lo = Math.min(...series.flat());
    const hi = Math.max(...series.flat());
    // Sıfıra yakın ya da hiç değişmeyen bakiyede eksen sıfırdan başlar: küçük bir iniş büyük görünmesin.
    if (lo > 0 && (lo === hi || lo * 100 < hi * 35)) lo = 0;
    const ticks = axisTicks(lo, hi);
    const bottom = ticks[0];
    const top = ticks[ticks.length - 1];

    const days = series[0].length;
    const x = (i: number) => (days < 2 ? 0 : (i * width) / (days - 1));
    const y = (minor: number) => height - ((minor - bottom) * height) / (top - bottom);
    const dots = (row: number[]) => row.map((minor, i) => `${x(i).toFixed(1)},${y(minor).toFixed(1)}`);
    return {
        ticks,
        x,
        y,
        line: (row: number[]) => `M${dots(row).join("L")}`,
        area: (low: number[], high: number[]) => `M${dots(low).join("L")}L${dots(high).reverse().join("L")}Z`,
    };
}

/** Isı haritasının tonu (0–4), sunucudaki MonthOverview::days ile aynı: tavan alınır, en küçük harcama da görünür. */
export const heatLevel = (minor: number, max: number) => (minor > 0 && max > 0 ? Math.floor((minor * 4 + max - 1) / max) : 0);

/** Bakiye tahmininin çizimi: beklenen çizgi, olası aralık ve eksen. */
export function balanceChart(points: { expected: string; low: string; high: string }[], width: number, height: number) {
    const rows = points.map((p) => ({ expected: minorOf(p.expected), low: minorOf(p.low), high: minorOf(p.high) }));
    const [expected, low, high] = (["expected", "low", "high"] as const).map((key) => rows.map((r) => r[key]));
    const chart = dayChart([expected, low, high], width, height);
    return { ...chart, rows, line: chart.line(expected), band: chart.area(low, high) };
}
