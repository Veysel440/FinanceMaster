"use client";

import { useEffect, useState } from "react";

/** Değer `delay` ms boyunca değişmeden kalınca güncellenir (arama kutusu gibi). */
export function useDebouncedValue<T>(value: T, delay = 300): T {
    const [debounced, setDebounced] = useState(value);
    useEffect(() => {
        const id = setTimeout(() => setDebounced(value), delay);
        return () => clearTimeout(id);
    }, [value, delay]);
    return debounced;
}
