import { shiftMonth } from "@shared/utils/calendar.ts";

/** Alışveriş en çok bu kadar ay sonrası için denenir (InstallmentTrial::MAX_MONTHS_AHEAD). */
const MONTHS_AHEAD = 6;

/** Denenebilen son gün: ayın günü yoksa o ayın son günü (31 Ağustos → 28 Şubat). */
export function lastTrialDay(today: string): string {
    const month = shiftMonth(today.slice(0, 7), MONTHS_AHEAD);
    const [year, number] = month.split("-").map(Number);
    const days = new Date(Date.UTC(year, number, 0)).getUTCDate();
    return `${month}-${String(Math.min(Number(today.slice(8)), days)).padStart(2, "0")}`;
}
