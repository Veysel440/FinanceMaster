import { Directory } from "expo-file-system";

/**
 * Dosyayı kullanıcının seçtiği klasöre yazar; vazgeçilirse false. Uygulamanın kendi
 * klasöründe kopya kalmaz: paylaşma penceresi geçici dosya isterdi.
 */
export async function saveFile(name: string, content: string | Uint8Array, type: string): Promise<boolean> {
    let folder: Directory;
    try {
        folder = await Directory.pickDirectoryAsync();
    } catch (e) {
        if (/cancell?ed/i.test((e as { code?: string }).code ?? "")) return false;
        throw e;
    }
    await folder.createFile(name, type).write(content);
    return true;
}
