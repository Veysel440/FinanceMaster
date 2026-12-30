import { File } from "expo-file-system";
import { Platform } from "react-native";

/** Sunucunun kabul ettiği en büyük dosya (PreviewImportRequest). */
export const MAX_FILE_BYTES = 4 * 1024 * 1024;

/** Seçilen dosya bellekte tutulur; `part` doğrudan FormData'ya eklenir. */
export type PickedFile = { name: string; part: unknown };

/** Telefonun kendi dosya seçicisi; vazgeçilirse null. Tür verilmezse süzülmez: bankaların CSV'si Android'de çok farklı türlerle görünür. */
export async function pickFile(maxBytes = MAX_FILE_BYTES, mimeTypes?: string[]): Promise<PickedFile | "tooBig" | null> {
    const picked = await File.pickFileAsync({ mimeTypes });
    if (picked.canceled) return null;
    const file = picked.result;
    try {
        if (file.size > maxBytes) return "tooBig";
        const { name } = file;
        const type = file.type || "application/octet-stream";
        const bytes = await file.bytes();
        return { name, part: { name, type, bytes: async () => bytes } };
    } finally {
        // iOS geçici bir kopya verir, ekstre telefonda kalmasın. Android'de bu dosyanın aslıdır, dokunulmaz.
        if (Platform.OS === "ios") file.delete();
    }
}
