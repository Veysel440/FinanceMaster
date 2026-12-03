// Türkçe ve İngilizce dil dosyalarının aynı anahtarlara sahip olduğunu denetler.
// Kullanım: npm run i18n:check
import { readdirSync, readFileSync } from "node:fs";
import { join } from "node:path";

const root = join(import.meta.dirname, "..", "src", "messages");
const flatten = (obj, prefix = "") =>
    Object.entries(obj).flatMap(([k, v]) =>
        v && typeof v === "object" ? flatten(v, `${prefix}${k}.`) : [`${prefix}${k}`],
    );

let problems = 0;
for (const file of readdirSync(join(root, "tr")).filter((f) => f.endsWith(".json"))) {
    const tr = new Set(flatten(JSON.parse(readFileSync(join(root, "tr", file), "utf8"))));
    const en = new Set(flatten(JSON.parse(readFileSync(join(root, "en", file), "utf8"))));
    for (const k of tr) if (!en.has(k)) { console.error(`en/${file}: eksik anahtar ${k}`); problems++; }
    for (const k of en) if (!tr.has(k)) { console.error(`en/${file}: fazla anahtar ${k}`); problems++; }
}

if (problems > 0) {
    console.error(`\n${problems} sorun bulundu.`);
    process.exit(1);
}
console.log("Dil dosyaları eşleşiyor.");
