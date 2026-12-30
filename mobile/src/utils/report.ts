import { addDays } from "./format.ts";

/** Özel aralık en çok 366 gündür (PeriodReportRequest::MAX_CUSTOM_DAYS). Başlangıç seçilince bitiş sınırın içine çekilir. */
export function customRange(from: string, to: string): { from: string; to: string } {
    const last = addDays(from, 365);
    return { from, to: to < from ? from : to > last ? last : to };
}
