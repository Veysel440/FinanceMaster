import type { CalendarDay, CalendarEvent, CalendarMonth } from "@/api/types";
import { sumMinor } from "./money.ts";

const pad = (n: number) => String(n).padStart(2, "0");

/** "2026-03" ± n ay */
export function shiftMonth(month: string, n: number): string {
    const [y, m] = month.split("-").map(Number);
    const d = new Date(y, m - 1 + n, 1);
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}`;
}

/** Pazartesiyle başlayan haftalara bölünmüş ay: ay dışındaki hücreler null. */
export function monthGrid(month: string): (string | null)[][] {
    const [y, m] = month.split("-").map(Number);
    const lead = (new Date(y, m - 1, 1).getDay() + 6) % 7;
    const count = new Date(y, m, 0).getDate();
    const cells: (string | null)[] = Array(lead).fill(null);
    for (let d = 1; d <= count; d++) cells.push(`${month}-${pad(d)}`);
    while (cells.length % 7 !== 0) cells.push(null);
    const weeks: (string | null)[][] = [];
    for (let i = 0; i < cells.length; i += 7) weeks.push(cells.slice(i, i + 7));
    return weeks;
}

/** Bakiyeyi değiştirecek plan türleri. Kart ödemesi ve beklenen alacak toplama girmez: harcamalar zaten sayılıyor, alacak kesin değil. */
export const PLANNED_KINDS: CalendarEvent["kind"][] = ["recurring", "installment", "loan", "debt", "circle"];

/** Bugünden sonra beklenen para hareketleri; yalnızca verilen para birimi. */
const plannedFrom = (events: CalendarEvent[], currency: string, today: string) =>
    events.filter((e) => PLANNED_KINDS.includes(e.kind) && e.currency === currency && e.date >= today);

/** Kalan planlı giderin en yoğun olduğu hafta (monthGrid sırası, tutar kuruş); CalendarGrid::build ile aynı: eşitlikte ilk hafta, plan yoksa null. */
export function busiestWeek(events: CalendarEvent[], month: string, currency: string, today: string): { week: number; amount: number } | null {
    const expenses = plannedFrom(events, currency, today).filter((e) => e.type === "expense");
    const loads = monthGrid(month).map((week) => sumMinor(expenses.filter((e) => week.includes(e.date)).map((e) => e.amount)));
    const amount = Math.max(...loads);
    return amount > 0 ? { week: loads.indexOf(amount), amount } : null;
}

/** Ayın gerçekleşen ve bugünden sonra beklenen toplamları, kuruşla; yalnızca verilen para birimi. */
export function monthTotals(data: Pick<CalendarMonth, "days" | "events">, currency: string, today: string) {
    const days = data.days.filter((d) => d.currency === currency);
    const planned = plannedFrom(data.events, currency, today);
    return {
        income: sumMinor(days.map((d) => d.income)),
        expense: sumMinor(days.map((d) => d.expense)),
        plannedIncome: sumMinor(planned.filter((e) => e.type === "income").map((e) => e.amount)),
        plannedExpense: sumMinor(planned.filter((e) => e.type === "expense").map((e) => e.amount)),
    };
}

/** Ayın günlere dağıtılmış kayıtları ve planları. */
export function byDate(data: Pick<CalendarMonth, "days" | "events"> | null | undefined) {
    const days = new Map<string, CalendarDay[]>();
    const events = new Map<string, CalendarEvent[]>();
    for (const d of data?.days ?? []) days.set(d.date, [...(days.get(d.date) ?? []), d]);
    for (const e of data?.events ?? []) events.set(e.date, [...(events.get(e.date) ?? []), e]);
    return { days, events };
}
