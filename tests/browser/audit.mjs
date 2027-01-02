// Sayfanın içinde çalışan denetimler.
export const WIDTHS = [360, 390, 430, 768, 1024, 1280, 1440];

/** Bir sayfayı bütün genişliklerde açar; bulunan sorunların listesi. */
export async function auditPage(page, path, locale) {
    page.errors.length = 0;
    await page.goto(path);
    const found = await page.run(audit, locale);
    for (const width of WIDTHS) {
        await page.resize(width);
        const wide = await page.run(overflow);
        if (wide) found.push(`${width}px: ${wide}`);
        for (const problem of await page.run(squeezed)) found.push(`${width}px: ${problem}`);
    }
    return [...found, ...page.errors].map((problem) => `${path} ${problem}`);
}

/** Sayfa yatay kayıyorsa taşan ilk öğe. */
function overflow() {
    const root = document.documentElement;
    if (root.scrollWidth <= root.clientWidth) return null;
    const clipped = (el) => { for (let p = el.parentElement; p; p = p.parentElement) if (getComputedStyle(p).overflowX !== 'visible') return true; return false; };
    const el = [...document.body.querySelectorAll('*')].find((e) => e.getBoundingClientRect().right > root.clientWidth + 1 && !clipped(e));
    return `${root.scrollWidth} > ${root.clientWidth} ${el ? `${el.tagName}.${el.className} "${el.textContent.trim().slice(0, 40)}"` : ''}`;
}

/** Dar sütunda satıra bölünen tutar ya da yandaki sütuna taşan içerik. */
function squeezed() {
    const out = [];
    for (const el of document.querySelectorAll('main *')) {
        const text = el.children.length ? '' : el.textContent.trim();
        if (/^[-−+]?[₺$€£]?\d[\d.,]{3,}$/.test(text) && el.offsetParent) {
            const range = document.createRange();
            range.selectNodeContents(el);
            if (new Set([...range.getClientRects()].map((r) => Math.round(r.top))).size > 1) out.push(`bölünen tutar "${text}"`);
        }
    }
    for (const grid of document.querySelectorAll('main .grid')) {
        for (const column of grid.children) {
            const edge = column.getBoundingClientRect().right + 16; // düğmelerin bilerek verilen eksi kenar boşluğu sayılmaz
            const el = [...column.querySelectorAll('td, th, dd, a, button, input, select')].find((e) => {
                if (!e.offsetParent || e.getBoundingClientRect().right <= edge || e.closest('.sr-only')) return false;
                for (let p = e.parentElement; p !== column.parentElement; p = p.parentElement) if (getComputedStyle(p).overflowX !== 'visible') return false;
                return true;
            });
            if (el) out.push(`sütundan taşan ${el.tagName} "${el.textContent.trim().slice(0, 40)}"`);
        }
    }
    return [...new Set(out)];
}

function audit(locale) {
    const out = [];
    const name = (el) => (el.getAttribute('aria-label') || el.getAttribute('title') || el.innerText || el.textContent || '').trim()
        || (el.getAttribute('aria-labelledby') ?? '').split(' ').map((id) => document.getElementById(id)?.textContent ?? '').join('').trim();
    if (document.documentElement.lang !== locale) out.push(`lang=${document.documentElement.lang}`);
    if (document.querySelectorAll('h1').length !== 1) out.push(`h1 sayısı ${document.querySelectorAll('h1').length}`);
    for (const el of document.querySelectorAll('a[href], button, summary')) if (!name(el)) out.push(`adsız ${el.outerHTML.slice(0, 120)}`);
    for (const el of document.querySelectorAll('input:not([type=hidden]), select, textarea')) if (!el.labels?.length && !name(el)) out.push(`etiketsiz ${el.outerHTML.slice(0, 120)}`);
    for (const el of document.querySelectorAll('img:not([alt])')) out.push(`alt yok ${el.src}`);
    const ids = [...document.querySelectorAll('[id]')].map((e) => e.id);
    for (const id of new Set(ids.filter((id, i) => ids.indexOf(id) !== i))) out.push(`yinelenen id ${id}`);
    const missing = document.body.innerText.match(/\b[a-z]{3,}(\.[a-zA-Z]{2,}){2,}\b/g)?.filter((t) => !/www|http|\.com|\.tr/.test(t));
    const body = document.body.cloneNode(true);
    for (const el of body.querySelectorAll('script')) el.remove();
    if (/\{\d+\}|\|\s*\[/.test(body.textContent)) out.push('ham çoğul metni');
    if (missing) out.push(`çevrilmemiş anahtar ${missing.join(', ')}`);
    return out;
}
