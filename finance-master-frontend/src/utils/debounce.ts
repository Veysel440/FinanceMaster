export function debounce<A extends unknown[]>(fn: (...args: A) => void, wait = 400) {
    let t: ReturnType<typeof setTimeout> | undefined;
    return (...args: A) => {
        clearTimeout(t);
        t = setTimeout(() => fn(...args), wait);
    };
}
