/** Araç adının sınırı (App\Http\Requests\Vehicle\SaveVehicleRequest). */
export const MAX_NAME = 80;

/** Kalan gün bundan çoksa vurgulanmaz (resources/views/vehicles/partials/item.blade.php). */
export const SOON = 30;

/** Kullanıcının yazdığı son günler, formdaki sırasıyla (App\Models\Vehicle::DATES). */
export const DATES = ["inspection_on", "exhaust_on", "insurance_on", "casco_on"] as const;
