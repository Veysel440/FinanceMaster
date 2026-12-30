/** Tarayıcı önizlemesinde indirme. */
export async function saveFile(name: string, content: string | Uint8Array, type: string): Promise<boolean> {
    const link = document.createElement("a");
    link.href = URL.createObjectURL(new Blob([content as BlobPart], { type }));
    link.download = name;
    link.click();
    URL.revokeObjectURL(link.href);
    return true;
}
