import type { PickedFile } from "./pickFile";

/** Tarayıcı önizlemesinde dosya kutusu. */
export function pickFile(maxBytes = 4 * 1024 * 1024, mimeTypes?: string[]): Promise<PickedFile | "tooBig" | null> {
    return new Promise((resolve) => {
        const input = document.createElement("input");
        input.type = "file";
        input.accept = mimeTypes?.join() ?? "";
        input.onchange = () => {
            const file = input.files?.[0];
            resolve(!file ? null : file.size > maxBytes ? "tooBig" : { name: file.name, part: file });
        };
        input.oncancel = () => resolve(null);
        input.click();
    });
}
