// Tarayıcı yalnızca geliştirme önizlemesidir: kimlik bellekte durur, sayfa yenilenince silinir.
const values = new Map<string, string>();

export async function read(key: string): Promise<string | null> {
    return values.get(key) ?? null;
}

export async function write(key: string, value: string | null): Promise<void> {
    if (value === null) values.delete(key);
    else values.set(key, value);
}
