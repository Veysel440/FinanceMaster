// Tarayıcı önizlemesinde ekran kilidi yoktur; akış denensin diye onay penceresi sorulur.
export async function hasScreenLock(): Promise<boolean> {
    return true;
}

export async function verifyOwner(message: string): Promise<boolean> {
    return window.confirm(message);
}
