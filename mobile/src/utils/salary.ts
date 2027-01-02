import { fromMinor, minorOf } from "@shared/utils/money.ts";
import type { Salary } from "@/api/types";

/** 2027, 6 → "2027-06" */
export const monthKey = (year: number, month: number) => `${year}-${String(month).padStart(2, "0")}`;

/** Ayların kesinti toplamı ve bir önceki aya göre üst dilime geçilip geçilmediği. */
export const salaryRows = (months: Salary["months"]) => months.map((m, i) => ({ ...m, cuts: fromMinor(minorOf(m.premium) + minorOf(m.taxes)), up: i > 0 && m.rate > months[i - 1].rate }));
