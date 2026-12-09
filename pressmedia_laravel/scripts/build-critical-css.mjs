// Builds one inline "critical" stylesheet per public page type: resources/critical/<type>.css, plus manifest.json.
// A file holds the rules of public/assets/css/app.min.css that the page can use: those matching an element of the page
// (hover/focus states and pseudo-elements included, at 390, 768 and 1350 px, after scrolling the whole page), those whose
// classes all appear in the Blade views, the chrome HTML or the scripts (conditional blocks, states set by app.js).
// layouts: site/layout.blade.php inlines the file and loads the full app.min.css without blocking the first paint
// (App\Support\CriticalCss). A page with no file, a manifest built from another app.min.css, or a page showing a flash
// message keeps the blocking full stylesheet: a stale or missing file is always safe.
//
// Needs a running site (php -S from public/, or php artisan serve) and "puppeteer-core" (npm i --no-save puppeteer-core,
// or TOOLS_DIR=<folder holding node_modules/puppeteer-core>) with Chrome (CHROME_PATH, else the usual locations).
// Usage: node scripts/build-critical-css.mjs http://127.0.0.1:8000
// Run again after `php artisan site:assets` brought a new app.min.css, or after changing a page layout.
import { readFileSync, writeFileSync, mkdirSync, existsSync, readdirSync } from 'node:fs';
import { createRequire } from 'node:module';
import { createHash } from 'node:crypto';
import { join } from 'node:path';

const require = createRequire(import.meta.url);
let puppeteer;
try { puppeteer = require('puppeteer-core'); } catch (e) {
    if (!process.env.TOOLS_DIR) throw e;
    puppeteer = createRequire(join(process.env.TOOLS_DIR, 'x.js'))('puppeteer-core');
}
let minify = null;
try { minify = require('esbuild').transform; } catch (e) { /* un-minified output */ }

const base = (process.argv[2] || 'http://127.0.0.1:8000').replace(/\/$/, '');
const chromePath = process.env.CHROME_PATH || [
    'C:/Program Files/Google/Chrome/Application/chrome.exe', '/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser',
].find((p) => existsSync(p));
const CSS_FILE = 'public/assets/css/app.min.css';
const OUT = 'resources/critical';

// page type => sample URLs (French and English, several articles) and the views/chrome files of the type.
// Types are the ones of App\Support\CriticalCss::type(); the build checks each sample announces its own type.
const ARTICLES = ['cap-vert-sous-le-diktat-des-catastrophes-naturelles', 'gambie-la-succession-de-barrow-entre-enjeux-et-scenarios', 'rdc-2025-top-10-des-entreprises-phares', 'securite-avis-de-tempete-sur-la-destination-soudan-du-sud'];
const TYPES = {
    home: { urls: ['/fr', '/en'], views: ['site/home'] },
    article: { urls: [...ARTICLES.map((s) => `/fr/articles/${s}`), `/en/articles/cape-verde-at-the-mercy-of-natural-disasters`], views: ['site/articles/show'] },
    thematic: { urls: ['/fr/societe', '/fr/sport', '/en/society', '/fr/authors/pressafrica-media'], views: ['site/sections/thematic', 'site/authors/show'] },
    archive: { urls: ['/fr/presse-en-ligne'], views: ['site/sections/archive'] },
    'landing-podcasts': { urls: ['/fr/podcasts', '/en/podcasts'], views: ['site/sections/landing', 'site/sections/media/podcasts'] },
    'landing-videos': { urls: ['/fr/videos'], views: ['site/sections/landing', 'site/sections/media/videos'] },
    'landing-magazine': { urls: ['/fr/magazine'], views: ['site/sections/landing', 'site/sections/media/magazine'] },
    'landing-directory': { urls: ['/fr/radios-africaines', '/fr/television-africaine'], views: ['site/sections/landing', 'site/sections/media/directory'] },
    'landing-soon': { urls: [], like: 'thematic', views: ['site/sections/landing', 'site/sections/media/soon'] },
    about: { urls: ['/fr/qui-sommes-nous', '/en/about-us'], chrome: ['page-about-fr', 'page-about-en'] },
    contact: { urls: ['/fr/contact', '/en/contact'], chrome: ['page-contact-fr', 'page-contact-en'] },
    search: { urls: ['/fr/recherche?q=afrique', '/fr/recherche?q=zzzzzz', '/en/search?q=africa'], chrome: ['page-search-fr', 'page-search-en'] },
    legal: { urls: ['/fr/mentions-legales', '/fr/politique-de-confidentialite', '/fr/politique-cookies', '/en/privacy-policy'], chrome: ['page-legal-fr', 'page-legal-en', 'page-privacy-fr', 'page-privacy-en', 'page-cookies-fr', 'page-cookies-en'] },
};

// States set by scripts, shown on demand or by the browser: kept whenever the page has the element.
const VIEWPORTS = [[390, 844], [768, 1024], [1350, 940]];
const fullCss = readFileSync(CSS_FILE, 'utf8');
const source = createHash('md5').update(readFileSync(CSS_FILE)).digest('hex');

/* ---- Parse the CSS text itself (the CSSOM rewrites shorthands that hold var()) ---- */
function skipString(css, i) { const q = css[i]; i++; while (i < css.length && css[i] !== q) { if (css[i] === '\\') i++; i++; } return i; }
function parseRules(css) {
    const items = []; let i = 0;
    while (i < css.length) {
        while (i < css.length && /\s/.test(css[i])) i++;
        if (i >= css.length) break;
        if (css.startsWith('/*', i)) { i = css.indexOf('*/', i) + 2; continue; }
        const start = i; let paren = 0;
        while (i < css.length && !((css[i] === '{' || css[i] === ';') && paren === 0)) {
            if (css[i] === '"' || css[i] === "'") i = skipString(css, i); else if (css[i] === '(') paren++; else if (css[i] === ')') paren--;
            i++;
        }
        const prelude = css.slice(start, i).trim();
        if (css[i] === ';') { items.push({ kind: 'aux', text: prelude + ';' }); i++; continue; }
        let depth = 1; const bodyStart = ++i;
        while (i < css.length && depth > 0) {
            if (css[i] === '"' || css[i] === "'") i = skipString(css, i); else if (css[i] === '{') depth++; else if (css[i] === '}') depth--;
            i++;
        }
        const body = css.slice(bodyStart, i - 1);
        if (/^@(media|supports|layer|container)\b/.test(prelude)) items.push({ kind: 'group', prelude, inner: parseRules(body) });
        else if (prelude.startsWith('@')) items.push({ kind: 'aux', text: `${prelude}{${body}}` });
        else items.push({ kind: 'rule', prelude, text: `${prelude}{${body}}` });
    }
    return items;
}
function splitSelectors(s) {
    const out = []; let depth = 0; let cur = '';
    for (const ch of s) {
        if (ch === '(' || ch === '[') depth++;
        if (ch === ')' || ch === ']') depth--;
        if (ch === ',' && depth === 0) { out.push(cur.trim()); cur = ''; } else cur += ch;
    }
    out.push(cur.trim());
    return out;
}
const tree = parseRules(fullCss);
const selectorSet = new Set();
(function collect(items) { for (const it of items) { if (it.kind === 'rule') splitSelectors(it.prelude).forEach((s) => selectorSet.add(s)); else if (it.kind === 'group') collect(it.inner); } })(tree);
const selectors = [...selectorSet];

/* ---- Classes written in views, chrome files and scripts ---- */
const read = (f) => (existsSync(f) ? readFileSync(f, 'utf8') : '');
const classTokens = (src, set) => { for (const m of src.matchAll(/class\s*=\s*(?:\\?"([^"]*)"|'([^']*)')/g)) for (const t of (m[1] ?? m[2]).split(/[^\w-]+/)) if (t) set.add(t); };
const viewFile = (dotted) => { const f = 'resources/views/' + dotted.replace(/\./g, '/') + '.blade.php'; return existsSync(f) ? f : null; };
// A view, plus every Blade view it extends or includes (site.partials.card-lg...), recursively.
function withIncludes(file, seen = new Set()) {
    if (!file || seen.has(file)) return seen;
    seen.add(file);
    for (const m of read(file).matchAll(/@(?:include|extends|includeIf|includeWhen|each)\(\s*(?:[^'"]*,\s*)?['"]([\w.-]+)['"]/g)) withIncludes(viewFile(m[1]), seen);
    for (const m of read(file).matchAll(/view\(\s*['"]([\w.-]+)['"]/g)) withIncludes(viewFile(m[1]), seen);
    return seen;
}
function templateClasses(def) {
    const set = new Set();
    const files = new Set(['resources/chrome/header-fr.html', 'resources/chrome/footer-fr.html', 'resources/chrome/header-en.html', 'resources/chrome/footer-en.html', 'resources/chrome/sprite.html']);
    for (const v of ['site/layout', ...(def.views || [])]) withIncludes(`resources/views/${v}.blade.php`).forEach((f) => files.add(f));
    for (const c of def.chrome || []) files.add(`resources/chrome/${c}.html`);
    for (const f of files) classTokens(read(f), set);
    // Classes toggled or written by the scripts: classList.add/remove/toggle("x"), className = "x y", class="x y" in HTML strings.
    for (const f of ['public/assets/js/app.js', 'public/js/agp-server.js']) {
        const js = read(f);
        for (const m of js.matchAll(/classList\.(?:add|remove|toggle|contains|replace)\(([^)]*)\)/g)) for (const t of m[1].matchAll(/["']([\w-]+)["']/g)) set.add(t[1]);
        for (const m of js.matchAll(/className\s*=\s*["']([^"']*)["']/g)) for (const t of m[1].split(/\s+/)) if (t) set.add(t);
        for (const m of js.matchAll(/class=\\?["']([^"'\\]*)/g)) for (const t of m[1].split(/\s+/)) if (t) set.add(t);
    }
    return set;
}

// Runs in the page: which selectors match an element (states and pseudo-elements stripped), plus every class in the DOM.
function inPage(list) {
    const strip = (sel) => sel
        .replace(/::?(before|after|first-line|first-letter|placeholder|selection|marker|backdrop|file-selector-button|-webkit-[\w-]+|-moz-[\w-]+|-ms-[\w-]+|view-transition[\w-]*(\([^)]*\))?)/gi, '')
        .replace(/:(hover|focus|focus-visible|focus-within|active|visited|target|link|any-link|checked|disabled|enabled|invalid|valid|required|optional|placeholder-shown|read-only|read-write|indeterminate|default|user-invalid|autofill)\b/gi, '')
        .replace(/\[data-theme=["']?(dark|light)["']?\]/g, '')
        .trim();
    const matched = [];
    for (const sel of list) {
        let ok;
        try { const c = strip(sel); ok = !c || /^[>+~\s]/.test(c) || document.querySelector(c) !== null; } catch (e) { ok = true; }
        if (ok) matched.push(sel);
    }
    const classes = new Set();
    for (const el of document.querySelectorAll('*')) for (const c of el.classList) classes.add(c);
    for (const t of document.querySelectorAll('template')) for (const el of t.content.querySelectorAll('*')) for (const c of el.classList) classes.add(c);
    return { matched, classes: [...classes], type: document.querySelector('style[data-critical]')?.getAttribute('data-critical') ?? null, hw: document.documentElement.scrollWidth <= document.documentElement.clientWidth };
}

const launch = () => puppeteer.launch({ executablePath: chromePath, headless: 'shell', args: ['--no-sandbox'] });
let browser = await launch();
async function sample(url, w, h) {
    for (let essai = 0; ; essai++) {
        let page;
        try {
            page = await browser.newPage();
            await page.setViewport({ width: w, height: h });
            const resp = await page.goto(base + url, { waitUntil: 'load', timeout: 60000 });
            if (!resp || resp.status() !== 200) { await page.close(); return null; }
            await page.evaluate(() => document.fonts.ready);
            await page.evaluate(async () => { for (let y = 0; y < document.body.scrollHeight; y += 500) { window.scrollTo(0, y); await new Promise((r) => setTimeout(r, 60)); } window.scrollTo(0, 0); });
            await new Promise((r) => setTimeout(r, 800));
            const r = await page.evaluate(inPage, selectors);
            await page.close();
            return r;
        } catch (e) {
            try { await page?.close(); } catch (_) { /* gone */ }
            if (essai >= 2) throw e;
            try { await browser.close(); } catch (_) { /* gone */ }
            browser = await launch();
        }
    }
}

const sampled = {}; // url => union of matched selectors and DOM classes (shared by types borrowing each other's pages)
// CRIT_CACHE=<file>: keep the page samples between runs, to tune the rules without visiting the pages again.
const cacheFile = process.env.CRIT_CACHE;
if (cacheFile && existsSync(cacheFile)) for (const [u, v] of Object.entries(JSON.parse(readFileSync(cacheFile, 'utf8')))) sampled[u] = { ...v, matched: new Set(v.matched), classes: new Set(v.classes) };
async function sampleUrl(url) {
    if (sampled[url]) return sampled[url];
    const acc = { matched: new Set(), classes: new Set(), type: null, ok: true };
    for (const [w, h] of VIEWPORTS) {
        const r = await sample(url, w, h);
        if (!r) { acc.ok = false; break; }
        r.matched.forEach((s) => acc.matched.add(s)); r.classes.forEach((c) => acc.classes.add(c)); acc.type = r.type;
    }
    return (sampled[url] = acc);
}

mkdirSync(OUT, { recursive: true });
const manifest = { source, built: new Date().toISOString().slice(0, 10), types: {} };
let problems = 0;
for (const [type, def] of Object.entries(TYPES)) {
    const urls = def.urls.length ? def.urls : TYPES[def.like].urls;
    const matched = new Set(); const dom = new Set();
    for (const url of urls) {
        const s = await sampleUrl(url);
        if (!s.ok) { console.warn('IGNORED (not 200):', type, url); problems++; continue; }
        if (def.urls.length && s.type !== null && s.type !== type) { console.warn('TYPE MISMATCH:', url, 'announces', s.type, 'expected', type); problems++; }
        s.matched.forEach((x) => matched.add(x)); s.classes.forEach((c) => dom.add(c));
    }
    if (!matched.size) { console.warn('NO SAMPLE for', type); problems++; continue; }
    const known = templateClasses(def); dom.forEach((c) => known.add(c));
    const allKnown = (sel) => { const c = sel.match(/\.-?[_a-zA-Z][\w-]*/g); return Boolean(c) && c.every((x) => known.has(x.slice(1))); };
    const build = async (used) => {
        const ruleUsed = (it) => splitSelectors(it.prelude).some(used);
        const kept = [];
        for (const it of tree) {
            if (it.kind === 'rule') { if (ruleUsed(it)) kept.push(it.text); }
            else if (it.kind === 'group') {
                const inner = it.inner.map((r) => (r.kind === 'rule' ? (ruleUsed(r) ? r.text : '') : (r.text ?? ''))).join('');
                if (inner) kept.push(`${it.prelude}{${inner}}`);
            } else kept.push(it);
        }
        const rulesText = kept.filter((k) => typeof k === 'string').join('');
        const auxUsed = (t) => {
            if (t.startsWith('@font-face')) { const m = t.match(/font-family:\s*["']?([^;"'}]+)/i); return Boolean(m) && rulesText.includes(m[1].trim()); }
            if (/^@(-webkit-)?keyframes/.test(t)) return rulesText.includes(t.split(/[\s{]+/)[1]);
            const prop = (t.match(/@property\s+(--[\w-]+)/) || [])[1];
            return prop ? rulesText.includes(prop) : true;
        };
        const out = kept.map((k) => (typeof k === 'string' ? k : (auxUsed(k.text) ? k.text : ''))).join('').replace(/url\((["']?)\.\.\//g, 'url($1/assets/');
        return minify ? (await minify(out, { loader: 'css', minify: true, legalComments: 'none' })).code : out;
    };
    const css = await build((sel) => matched.has(sel) || allKnown(sel));
    if (process.env.CRIT_DEBUG) console.log('   only rules matching the DOM:', (await build((sel) => matched.has(sel))).length);
    writeFileSync(`${OUT}/${type}.css`, css);
    manifest.types[type] = css.length;
    console.log(type.padEnd(20), String(css.length).padStart(6), 'bytes', `(${urls.length} pages)`);
}
writeFileSync(`${OUT}/manifest.json`, JSON.stringify(manifest, null, 2) + '\n');
if (cacheFile) writeFileSync(cacheFile, JSON.stringify(Object.fromEntries(Object.entries(sampled).map(([u, v]) => [u, { ...v, matched: [...v.matched], classes: [...v.classes] }]))));
await browser.close();
console.log('Full stylesheet', fullCss.length, 'bytes; problems:', problems);
process.exit(problems ? 1 : 0);
