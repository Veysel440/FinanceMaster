/**
 * Hazır cümlelerdeki tutarları gizlilik modunda "•••" yapar (bildirim, SMS).
 * Arka uçtaki app/View/PrivateText.php ile aynı kurallar; biri değişirse
 * diğeri de değişmeli. Kaçırmaktansa fazla gizlenir: ayraçlı her sayı ve para
 * birimine değen her sayı tutar sayılır. Tarih, yüzde ve düz sayı okunur kalır;
 * tasarruf oranı gizlenir.
 */
const NUM = String.raw`\p{Nd}+(?:[.,\s'’]\p{Nd}+)*`;
const CODE = "TRY|TL|USD|EUR|GBP";

// PCRE'deki (*SKIP)(*FAIL) yerine "keep", \K yerine "prefix" grubu kullanılır.
const PATTERN = new RegExp(
    [
        "(?<keep>" +
            [
                String.raw`(?<![\p{Nd}.,])\p{Nd}{1,2}(?<sep>[.\/\-])\p{Nd}{1,2}\k<sep>(?:20)?\p{Nd}{2}(?!\p{Nd})`, // 25.12.2026
                String.raw`(?<!oranın )%[\-+−]?\p{Nd}{1,3}(?:[.,]\p{Nd}{1,2})?(?![.,]?\p{Nd})`, // %45,1
                String.raw`(?<![\p{Nd}.,])\p{Nd}{1,3}(?:[.,]\p{Nd}{1,2})?%(?!\p{Nd})`, // 45.1%
            ].join("|") +
            ")",
        `(?<=oranın %)${NUM}`,
        String.raw`${NUM}(?=\s?(?:[₺$€£]|${CODE}|l[iıİ]ra))`,
        String.raw`(?<prefix>(?:[₺$€£]|(?<![\p{L}\p{N}_])(?:${CODE}))\s?[\-+−]?)${NUM}`,
        String.raw`(?<!\p{Nd})\p{Nd}{1,3}(?:[\s'’]\p{Nd}{3})+(?:[.,]\p{Nd}+)*(?!\p{Nd})`,
        String.raw`\p{Nd}+(?:[.,]\p{Nd}+)+`,
    ].join("|"),
    "giu",
);

export function privateText(text: string, hidden: boolean): string {
    if (!hidden) return text;
    return text.replace(PATTERN, (match, ...args) => {
        const { keep, prefix } = args.at(-1) as { keep?: string; prefix?: string };
        return keep ?? `${prefix ?? ""}•••`;
    });
}
