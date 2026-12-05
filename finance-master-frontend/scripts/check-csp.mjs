// Çalışan bir ön yüzde CSP'nin gerçekten uygulandığını denetler:
//   node scripts/check-csp.mjs http://127.0.0.1:3000 [--same-origin]
// --same-origin: API aynı kökende (Docker); politikada başka köken olmamalı.
// Her sayfa için: başlık var mı, nonce her istekte değişiyor mu, sayfadaki
// her <script> etiketi o isteğin nonce'unu taşıyor mu (yoksa tarayıcı
// betiği engeller ve sayfa çalışmaz).

const args = process.argv.slice(2);
const sameOrigin = args.includes("--same-origin");
const base = (args.find((a) => !a.startsWith("--")) ?? "http://127.0.0.1:3000").replace(/\/+$/, "");
const paths = ["/login", "/register", "/gizlilik", "/"];
const failures = [];

function nonceOf(policy) {
    return /'nonce-([^']+)'/.exec(policy ?? "")?.[1] ?? null;
}

async function fetchPage(path) {
    const response = await fetch(base + path, { redirect: "manual" });
    return { response, html: await response.text() };
}

for (const path of paths) {
    const first = await fetchPage(path);
    const second = await fetchPage(path);
    const policy = first.response.headers.get("content-security-policy");
    const nonce = nonceOf(policy);

    if (!policy || !nonce) {
        failures.push(`${path}: Content-Security-Policy başlığı ya da nonce yok`);
        continue;
    }
    if (nonce === nonceOf(second.response.headers.get("content-security-policy"))) {
        failures.push(`${path}: nonce iki istekte aynı (sayfa önbellekten geliyor olabilir)`);
    }
    if (/unsafe-eval/.test(policy)) {
        failures.push(`${path}: üretimde 'unsafe-eval' olmamalı`);
    }
    if (sameOrigin && /https?:\/\//.test(policy)) {
        failures.push(`${path}: aynı kökenli kurulumda politikada dış köken var: ${policy}`);
    }
    if (first.response.status >= 300) {
        // Yönlendirme yanıtında betik yok; yalnızca başlık denetlenir.
        console.log(`✓ ${path} (${first.response.status}, yalnızca başlık)`);
        continue;
    }

    const scripts = [...first.html.matchAll(/<script\b[^>]*>/gi)].map((m) => m[0]);
    const missing = scripts.filter((tag) => !tag.includes(`nonce="${nonce}"`));
    if (scripts.length === 0) {
        failures.push(`${path}: sayfada betik bulunamadı`);
    } else if (missing.length > 0) {
        failures.push(`${path}: ${missing.length}/${scripts.length} betik nonce taşımıyor: ${missing[0].slice(0, 120)}`);
    } else {
        console.log(`✓ ${path} (${scripts.length} betik, hepsi nonce'lu)`);
    }
}

if (failures.length > 0) {
    console.error(failures.map((f) => `✗ ${f}`).join("\n"));
    process.exit(1);
}
console.log("CSP denetimi geçti.");
