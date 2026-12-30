/** Kategori kuralının eşleşme biçimleri; sunucudaki TransactionRule::MATCH_TYPES ile aynı. */
export const MATCH_TYPES = ["contains", "starts_with", "equals"] as const;

/** Bir seferde en çok bu kadar kayıt değişir (SaveTransactionRule::APPLY_LIMIT). */
export const APPLY_LIMIT = 500;
