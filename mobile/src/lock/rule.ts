/** Bu süreden kısa ayrılıkta (SMS kopyalamak, dosya seçmek) kilit sorulmaz. */
export const GRACE_MS = 60_000;

/** Uygulama arkada kilidi gerektirecek kadar kaldı mı? Telefonun saati geri alınmışsa da kilitlenir. */
export function awayTooLong(leftAt: number | null, now: number): boolean {
    return leftAt !== null && Math.abs(now - leftAt) >= GRACE_MS;
}
