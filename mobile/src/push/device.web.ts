// Tarayıcı önizlemesinde anlık bildirim yoktur; seçenek görünmez.
export const supported = false;

export async function allowed(): Promise<boolean> {
    return false;
}

export async function askPermission(): Promise<boolean> {
    return false;
}

export async function address(): Promise<string> {
    throw new Error("Tarayıcıda anlık bildirim yok.");
}

export function useNotifications(): void {}
