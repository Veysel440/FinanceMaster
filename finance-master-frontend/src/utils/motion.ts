/** Kullanıcı hareketi azaltmayı seçtiyse kaydırma anında yapılır. */
export function scrollBehavior(): ScrollBehavior {
    return typeof window !== "undefined" && window.matchMedia("(prefers-reduced-motion: reduce)").matches ? "auto" : "smooth";
}
