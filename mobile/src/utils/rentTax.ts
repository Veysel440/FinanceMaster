import { minorOf } from "@shared/utils/money.ts";
import type { RentTax } from "@/api/types";

/** Ev adının ve gider notunun sınırları (App\Http\Requests\Web\SaveRentalHomeForm, App\Http\Requests\Rent\SaveRentExpenseRequest). */
export const MAX_NAME = 80;
export const MAX_NOTE = 120;

/** Hesaplanan ilk yıl (App\Domain\Rent\RentTax::FIRST_YEAR). */
export const FIRST_YEAR = 2026;

/** Gider türleri, formdaki sırasıyla (App\Models\RentalHomeExpense::KINDS). */
export const KINDS = ["repair", "insurance", "utilities", "management", "tax", "depreciation", "price_share", "own_rent", "compensation"] as const;

/** İstisna soruları (App\Models\RentTaxAnswer::QUESTIONS). */
export const QUESTIONS = ["business", "over_limit", "other_income"] as const;

/** İki yöntemin farkı, kuruş: artıysa gerçek giderde vergi daha az. Gider yazılmadıysa null. */
export const savedByReal = ({ lump, real }: Pick<RentTax, "lump" | "real">) => (lump === null || real === null ? null : minorOf(lump.tax) - minorOf(real.tax));
