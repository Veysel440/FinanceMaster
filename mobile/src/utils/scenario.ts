import type { ScenarioChange, ScenarioTemplate } from "@/api/types";
import { addDays } from "./format.ts";

export type ChangeKind = ScenarioChange["kind"];
type Input = "rule" | "amount" | "percent" | "months";

/** Türün kullandığı alanlar; sunucudaki ChangeKind ile aynıdır (testle denetlenir). */
export const KIND_FIELDS: Record<ChangeKind, readonly Input[]> = {
    once_out: ["amount"],
    once_in: ["amount"],
    monthly_out: ["amount", "months"],
    monthly_in: ["amount", "months"],
    monthly_save: ["amount", "months"],
    rule_amount: ["rule", "amount", "months"],
    rule_percent: ["rule", "percent", "months"],
    rule_stop: ["rule", "months"],
    spending: ["percent", "months"],
};
export const KINDS = Object.keys(KIND_FIELDS) as ChangeKind[];

/** Şablonun sorduğu alanlar; sunucudaki Scenarios::TEMPLATE_FIELDS ile aynıdır (testle denetlenir). */
export const TEMPLATE_FIELDS: Record<ScenarioTemplate, readonly Input[]> = {
    blank: [],
    purchase: ["amount"],
    loan: ["amount", "months"],
    job_loss: ["months"],
    raise: ["percent"],
    salary_cut: ["percent"],
    rent_increase: ["rule", "percent"],
    new_subscription: ["amount"],
    cancel_subscription: ["rule"],
    cut_spending: ["percent"],
    save_more: ["amount"],
    emergency_fund: ["amount"],
};
export const TEMPLATES = Object.keys(TEMPLATE_FIELDS) as ScenarioTemplate[];

export const isOnce = (kind: ChangeKind) => kind === "once_out" || kind === "once_in";

/** Aylık tablonun satırları: ilk günle aynı gün; o ay o gün yoksa ayın son günü. */
export function monthlyRows<T extends { date: string }>(points: T[]): T[] {
    const start = points[0]?.date.slice(8);
    return points.filter(({ date }) => date.slice(8) === start || (date.slice(8) < start && addDays(date, 1).endsWith("-01")));
}
