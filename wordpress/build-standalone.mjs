/*
 * Paczka strony na zwykły hosting PHP (bez WordPressa), z edycją na stronie.
 *
 * Uruchomienie z głównego folderu projektu:   node wordpress/build-standalone.mjs
 *
 * Najpierw buduje motyw (wordpress/build-theme.mjs: szablony, edytor i galeria), a potem dokłada do niego lekką warstwę
 * z wordpress/standalone/ (index.php, cms/: logowanie, zapis zmian, wgrywanie zdjęć), która zastępuje WordPressa.
 * Te same szablony i ten sam edytor działają więc w obu wersjach.
 *
 * Wynik w wordpress/dist/:
 *   djblazej-hosting.zip               pierwsze wdrożenie (cała strona, puste dane, kod instalacyjny)
 *   djblazej-hosting-aktualizacja.zip  aktualizacja istniejącej strony (bez data/ i uploads/, więc nie kasuje zmian klienta)
 *   KOD-INSTALACYJNY.txt               kod do założenia konta w /admin po pierwszym wgraniu (NIE jest w paczce)
 *   sprawdz-hosting-<losowe>.php       jednorazowy skrypt do sprawdzenia hostingu przed wdrożeniem (NIE jest w paczce)
 *   wersja-testowa/                    paczki wersji testowej z hasłem i noindex (tylko po STAGING=1, opis niżej)
 *
 * Przed spakowaniem paczka jest sprawdzana (wytyczne SEO, punkt 8): produkcyjna musi mieć robots.txt zezwalający na wszystko,
 * żadnej strony z noindex, żadnej blokady z wersji testowej i wszystkie przekierowania 301 z wordpress/redirects-lock.txt.
 *
 * W paczce są też: robots.txt i favicon.ico, przekierowania ze starych adresów poprzedniej strony na WordPressie
 * (lista w wordpress/redirects.mjs) oraz dane SEO (cms/seo-data.php z wordpress/seo.mjs): canonical, Open Graph, dane strukturalne,
 * Google Tag Manager i mapa strony /sitemap.xml z datami zmian (tworzy ją index.php, adres strony: zmienna SITE_URL).
 */
import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';
import { execFileSync } from 'node:child_process';
import { exact as REDIRECTS_EXACT, rules as REDIRECT_RULES } from './redirects.mjs';
import { business as SEO_BUSINESS, gtm as SEO_GTM, defaultImage as SEO_DEFAULT_IMAGE, pages as SEO_PAGES } from './seo.mjs';

/* Wersja testowa (wytyczne SEO, punkt 8): STAGING=1 SITE_URL=https://test.djblazej.pl node wordpress/build-standalone.mjs
   Strona pod własnym adresem (subdomena), dostępna po wpisaniu hasła, z noindex na każdej stronie i pliku, z robots.txt blokującym
   wszystko i bez Google Tag Managera (cms/staging.php). Paczki, kod instalacyjny i hasło trafiają do wordpress/dist/wersja-testowa/,
   a paczki produkcyjne w wordpress/dist/ zostają bez zmian. Hasło jest stałe między budowaniami (nowe: usuń plik z hasłem). */
const STAGING = process.env.STAGING === '1';
const PRODUCTION_HOSTS = ['djblazej.pl', 'www.djblazej.pl'];

const root = path.resolve(import.meta.dirname, '..');
const dist = path.join(root, 'wordpress', 'dist');
const theme = path.join(dist, 'djblazej');
const src = path.join(root, 'wordpress', 'standalone');
const outDir = STAGING ? path.join(dist, 'wersja-testowa') : dist;   // gdzie trafiają paczki zip i pliki z kodami
const out = path.join(dist, STAGING ? 'standalone-test' : 'standalone');
const outUpdate = path.join(dist, STAGING ? 'standalone-test-update' : 'standalone-update');
const ZIP_FULL = STAGING ? 'djblazej-TEST-hosting.zip' : 'djblazej-hosting.zip';
const ZIP_UPDATE = STAGING ? 'djblazej-TEST-aktualizacja.zip' : 'djblazej-hosting-aktualizacja.zip';

const GUARD = '<?php http_response_code( 404 ); exit; ?>\n';

/* Adres strony po wdrożeniu (do sitemap.xml i robots.txt), bez ścieżki. Inny adres: SITE_URL=https://www.djblazej.pl node wordpress/build-standalone.mjs */
const SITE_URL = (process.env.SITE_URL || 'https://djblazej.pl').replace(/\/+$/, '');
if (!/^https?:\/\/[a-z0-9.-]+(:\d+)?$/i.test(SITE_URL)) throw new Error('SITE_URL musi być adresem bez ścieżki, np. https://djblazej.pl (jest: ' + SITE_URL + ')');
const SITE_HOST = new URL(SITE_URL).hostname.toLowerCase();
if (STAGING && (!process.env.SITE_URL || PRODUCTION_HOSTS.includes(SITE_HOST))) {
  throw new Error('Wersja testowa potrzebuje własnego adresu (subdomeny), innego niż djblazej.pl, np.: STAGING=1 SITE_URL=https://test.djblazej.pl node wordpress/build-standalone.mjs');
}
if (!STAGING && !PRODUCTION_HOSTS.includes(SITE_HOST) && process.env.ALLOW_OTHER_SITE !== '1') {
  throw new Error(`Paczka produkcyjna z adresem ${SITE_URL} zamiast djblazej.pl. Wersja testowa: STAGING=1 SITE_URL=${SITE_URL} node wordpress/build-standalone.mjs. Celowo inny adres docelowy: ALLOW_OTHER_SITE=1.`);
}

/* 1. motyw (szablony, edytor, galeria) */
execFileSync(process.execPath, [path.join(root, 'wordpress', 'build-theme.mjs')], { stdio: 'inherit' });
if (!fs.existsSync(path.join(theme, 'front-page.php'))) throw new Error('Brak zbudowanego motywu w ' + theme);

/* strony: adres => szablon w theme/ (routes.php) i plik źródłowy w repozytorium (sprawdzamy w nim noindex) */
const PAGES = [
  ['/', 'front-page', 'index.html'],
  ['/eventy/', 'page-eventy', 'eventy/index.html'],
  ['/studniowki/', 'page-studniowki', 'studniowki/index.html'],
  ['/wedding/', 'page-wedding', 'wedding/index.html'],
  ['/referencje-dj-blazej/', 'page-referencje-dj-blazej', 'referencje-dj-blazej/index.html'],
  ['/polityka-prywatnosci-i-plikow-cookies/', 'page-polityka-prywatnosci-i-plikow-cookies', 'polityka-prywatnosci-i-plikow-cookies/index.html']
];

/* Mapa strony zawiera tylko strony, które wyszukiwarki mają indeksować: te z <meta name="robots" content="noindex"> (np. szkice
   czekające na akceptację) są pomijane, żeby sitemap nie przeczyła samej stronie. Po zdjęciu noindex wystarczy zbudować paczkę ponownie. */
const hasNoindex = (file) => (fs.readFileSync(path.join(root, file), 'utf8').split('</head>')[0].match(/<meta\b[^>]*\bname=["']robots["'][^>]*>/gi) || []).some((m) => /noindex/i.test(m));
const indexable = PAGES.filter(([, , file]) => !hasNoindex(file)).map(([route]) => route);
const skipped = PAGES.filter(([, , file]) => hasNoindex(file)).map(([route]) => route);
/* Na djblazej.pl żadna strona nie ma noindex bez powodu (wytyczne SEO, punkt 8): noindex w HTML strony przerywa budowanie
   paczki produkcyjnej. Celowo ukryta strona (np. szkic czekający na akceptację): ALLOW_NOINDEX=1. */
if (!STAGING && skipped.length && process.env.ALLOW_NOINDEX !== '1') {
  throw new Error(`Strony z <meta name="robots" content="noindex"> w HTML: ${skipped.join(' ')}. Na djblazej.pl nie mogą wypaść z Google przez pomyłkę: usuń noindex z pliku strony albo, gdy to celowe, zbuduj z ALLOW_NOINDEX=1.`);
}
/* Bez Disallow dla /admin: strony panelu mają własny noindex, a zablokowanie ich w robots.txt uniemożliwiłoby wyszukiwarkom jego odczytanie.
   Wersja testowa: blokada wszystkiego, bez mapy strony (strony i tak wymagają hasła i mają noindex). */
const robots = STAGING
  ? 'User-agent: *\nDisallow: /\n'
  : `User-agent: *\nAllow: /\n${indexable.length ? `\nSitemap: ${SITE_URL}/sitemap.xml\n` : ''}`;
const rootFiles = ['.htaccess', 'index.php', 'robots.txt', 'favicon.ico'];


/* Przekierowania ze starych adresów (wordpress/redirects.mjs). Sprawdzamy listę przy budowie: cel musi istnieć w nowym serwisie,
   adresy mają mieć postać znormalizowaną (małe litery, ukośnik na końcu), a wyrażenia muszą się kompilować. */
const TARGETS = new Set([...PAGES.map(([route]) => route), '/sitemap.xml']);
const normKey = (p) => {
  const k = p.toLowerCase().replace(/\/{2,}/g, '/');
  const last = k.slice(k.lastIndexOf('/') + 1);
  return last && !last.includes('.') ? k + '/' : k;
};
const checkTarget = (to, what) => {
  if (!to.startsWith('/') || !TARGETS.has(to.split('#')[0] || '/')) throw new Error(`Przekierowanie ${what}: cel ${to} nie jest stroną nowego serwisu (${[...TARGETS].join(', ')})`);
};
const phpStr = (s) => "'" + String(s).replace(/\\/g, '\\\\').replace(/'/g, "\\'") + "'";
const exactPhp = [];
for (const [from, to] of Object.entries(REDIRECTS_EXACT)) {
  if (from !== normKey(from)) throw new Error(`Przekierowanie: adres ${from} ma mieć małe litery i ukośnik na końcu (${normKey(from)})`);
  if (PAGES.some(([route]) => route === from)) throw new Error(`Przekierowanie: ${from} jest stroną nowego serwisu, nie wpisujemy go`);
  checkTarget(to, from);
  exactPhp.push(`\t\t${phpStr(from)} => ${phpStr(to)},`);
}
const rulesPhp = [];
for (const { match, to, label } of REDIRECT_RULES) {
  if (match.includes('~')) throw new Error(`Przekierowanie: wyrażenie ${match} nie może zawierać znaku ~`);
  new RegExp(match); // błąd składni przerwie budowanie
  checkTarget(to, match);
  rulesPhp.push(`\t\tarray( ${phpStr('~' + match + '~i')}, ${phpStr(to)}, ${phpStr(label || match)} ),`);
}
/* Przy każdej publikacji nie usuwamy istniejących przekierowań 301 (wytyczne SEO, punkt 8). Adresy, które już przekierowują, są
   zapisane w wordpress/redirects-lock.txt (w repozytorium, uzupełnia go samo budowanie). Gdy z wordpress/redirects.mjs albo z adresów
   stron w wordpress/seo.mjs zniknie któryś z nich, budowanie się przerywa. Celowe usunięcie: ALLOW_REDIRECT_REMOVAL=1.
   Przekierowania dodane w panelu (/admin/przekierowania) są w data/ na serwerze, a paczka aktualizacji ich nie dotyka. */
const lockFile = path.join(root, 'wordpress', 'redirects-lock.txt');
const redirectSources = [
  ...Object.keys(REDIRECTS_EXACT),
  ...REDIRECT_RULES.map(({ match }) => 'regex ' + match),
  ...Object.entries(SEO_PAGES).filter(([, c]) => c.slug).map(([route]) => route)   // dawny adres strony (np. /wedding/ => /wesela/)
].sort();
const locked = fs.existsSync(lockFile) ? fs.readFileSync(lockFile, 'utf8').split(/\r?\n/).filter((l) => l.trim() && !l.startsWith('#')) : [];
const removedRedirects = locked.filter((s) => !redirectSources.includes(s));
if (removedRedirects.length && process.env.ALLOW_REDIRECT_REMOVAL !== '1') {
  throw new Error(`Zniknęły przekierowania 301 opublikowane wcześniej (${removedRedirects.length}): ${removedRedirects.slice(0, 10).join(', ')}${removedRedirects.length > 10 ? '...' : ''}. Przywróć je w wordpress/redirects.mjs (albo adres w wordpress/seo.mjs). Celowe usunięcie: ALLOW_REDIRECT_REMOVAL=1.`);
}
if (!STAGING) {
  const lockText = '# Adresy przekierowywane 301 w opublikowanej stronie (wordpress/build-standalone.mjs pilnuje, żeby żaden nie zniknął).\n'
    + '# Plik uzupełnia budowanie paczki; dopisuj nowe przekierowania w wordpress/redirects.mjs, nie tutaj.\n'
    + redirectSources.join('\n') + '\n';
  if (!fs.existsSync(lockFile) || fs.readFileSync(lockFile, 'utf8') !== lockText) fs.writeFileSync(lockFile, lockText);
}
const redirectsPhp = `<?php
/* Przekierowania 301 ze starych adresów i z drugiego wariantu domeny. Wygenerowane przy budowie paczki z wordpress/redirects.mjs. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
return array(
	'site'  => ${phpStr(SITE_URL)},
	'exact' => array(
${exactPhp.join('\n')}
	),
	'rules' => array(
${rulesPhp.join('\n')}
	),
);
`;
/* Dane SEO (cms/seo-data.php): tytuł i opis z pliku strony, ustawienia z wordpress/seo.mjs, data zmiany pliku strony do mapy strony
   (ostatni commit z tym plikiem, a gdy ma niezapisane zmiany: czas budowy; późniejsze zmiany z edytora dopisuje cms/seo.php). */
const decodeHtml = (s) => s.replace(/&quot;/g, '"').replace(/&#0?39;|&apos;/g, "'").replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&nbsp;/g, ' ').replace(/&amp;/g, '&');
const headOf = (file) => fs.readFileSync(path.join(root, file), 'utf8').split('</head>')[0];
const gitTime = (file) => {
  try {
    if (execFileSync('git', ['status', '--porcelain', '--', file], { cwd: root, encoding: 'utf8' }).trim()) return Math.floor(Date.now() / 1000);
    const ct = execFileSync('git', ['log', '-1', '--format=%ct', '--', file], { cwd: root, encoding: 'utf8' }).trim();
    return ct ? Number(ct) : Math.floor(Date.now() / 1000);
  } catch { return Math.floor(Date.now() / 1000); }
};
for (const route of Object.keys(SEO_PAGES)) if (!PAGES.some(([r]) => r === route)) throw new Error(`wordpress/seo.mjs: ${route} nie jest stroną serwisu`);
/* adresy stron z projektu (slug, np. /wesela/ dla /wedding/): poprawne, inne niż adresy i identyfikatory pozostałych stron */
{
  const seen = new Map(PAGES.map(([route]) => [route, route]));
  for (const [route, cfg] of Object.entries(SEO_PAGES)) {
    if (!cfg.slug) continue;
    if (route === '/') throw new Error('wordpress/seo.mjs: strona główna nie może mieć innego adresu');
    if (!/^\/[a-z0-9]+(?:-[a-z0-9]+)*(?:\/[a-z0-9]+(?:-[a-z0-9]+)*)*\/$/.test(cfg.slug)) throw new Error(`wordpress/seo.mjs: niepoprawny adres ${cfg.slug} (małe litery, cyfry, myślniki, ukośnik na końcu)`);
    if (seen.has(cfg.slug) && seen.get(cfg.slug) !== route) throw new Error(`wordpress/seo.mjs: adres ${cfg.slug} ma już strona ${seen.get(cfg.slug)}`);
    seen.set(cfg.slug, route);
  }
}
const seoImages = [SEO_BUSINESS.logo, SEO_BUSINESS.image, SEO_DEFAULT_IMAGE, ...Object.values(SEO_PAGES).map((p) => p.image).filter(Boolean)];
for (const img of seoImages) if (!fs.existsSync(path.join(root, img))) throw new Error('wordpress/seo.mjs: brak pliku ' + img);
if (SEO_GTM && !/^GTM-[A-Z0-9]+$/.test(SEO_GTM)) throw new Error('wordpress/seo.mjs: niepoprawny identyfikator GTM ' + SEO_GTM);
/* nazwa strony (ostatni element okruszków, np. „Wedding”; do danych strukturalnych BreadcrumbList i do panelu SEO) i tekst nagłówka H1 (podpowiedź w panelu) */
const textOf = (s) => decodeHtml(s.replace(/<br\s*\/?>/gi, ' ').replace(/<[^>]+>/g, '')).replace(/\s+/g, ' ').trim();
const seoPages = {};
for (const [route, , file] of PAGES) {
  const html = fs.readFileSync(path.join(root, file), 'utf8');
  const head = headOf(file);
  const title = (/<title>([^<]*)<\/title>/.exec(head) || [])[1];
  const description = (/<meta name="description" content="([^"]*)">/.exec(head) || [])[1];
  if (!title || !description) throw new Error(file + ': brak <title> albo <meta name="description">');
  const crumb = route === '/' ? 'Strona główna' : textOf((/class="subhero__crumbs"[^>]*>[\s\S]*?<span aria-current="page">([\s\S]*?)<\/span>/.exec(html) || [])[1] || '');
  const h1 = textOf((/<h1[^>]*>([\s\S]*?)<\/h1>/.exec(html) || [])[1] || '');
  if (!crumb || !h1) throw new Error(file + ': brak okruszków (span aria-current="page" w .subhero__crumbs) albo nagłówka <h1>');
  seoPages[route] = { title: decodeHtml(title.trim()), description: decodeHtml(description.trim()), name: crumb, h1, ...(SEO_PAGES[route] || {}) };
}
const seoData = {
  site: SITE_URL,
  business: SEO_BUSINESS,
  gtm: STAGING ? '' : SEO_GTM || '',   // wersja testowa bez pomiaru (nie psuje statystyk)
  defaultImage: SEO_DEFAULT_IMAGE,
  pages: seoPages,
  sitemap: Object.fromEntries(PAGES.filter(([route]) => indexable.includes(route)).map(([route, , file]) => [route, gitTime(file)]))
};
const seoPhp = `<?php
/* Dane SEO: firma, GTM, tytuły, opisy i obrazki podglądu stron, daty zmian do mapy strony. Wygenerowane przy budowie paczki
   z wordpress/seo.mjs i plików stron; zmiany robi się tam, nie tutaj. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
return json_decode( ${phpStr(JSON.stringify(seoData))}, true );
`;


/* Podstrony tworzone w panelu (/admin/podstrony, cms/custom-pages.php).
   1. Szablon theme/page-custom.php powstaje z szablonu podstrony Wesela: ten sam nagłówek, menu, duży nagłówek strony, formularz
      zapytania z telefonem i stopka, a w miejscu sekcji Wesel sekcje z panelu. Każda podmiana jest sprawdzana (dokładnie jedno trafienie),
      więc zmiana układu podstrony Wesela, która by ją zepsuła, przerwie budowanie zamiast dać zepsutą stronę.
   2. W menu i stopce wszystkich szablonów są miejsca na linki do opublikowanych podstron z panelu (bb_nav_extra).
   3. theme/inc/opinions.json: opinie ze strony Referencje (klucze tekstów z edytora), do wyboru w bloku opinii. */
const customTemplate = (src) => {
  let t = src;
  const rep = (re, to, what) => {
    const n = (t.match(new RegExp(re.source, re.flags.includes('g') ? re.flags : re.flags + 'g')) || []).length;
    if (n !== 1) throw new Error(`page-custom.php: ${what}: ${n} trafień zamiast 1 (zmienił się szablon podstrony Wesela?)`);
    t = t.replace(re, to);
  };
  rep(/bb_page_title\( '[^']*' \)/, "bb_page_title( bb_cp_meta( 'title' ) )", 'tytuł strony');
  rep(/bb_page_description\( '(?:[^'\\]|\\.)*' \)/, "bb_page_description( bb_cp_meta( 'description' ) )", 'opis strony');
  rep(/<body class="subpage">/, '<body class="subpage subpage--custom">', 'body');
  const current = (t.match(/ aria-current="page"/g) || []).length;
  if (current < 1) throw new Error('page-custom.php: brak oznaczenia bieżącej strony w menu');
  t = t.replace(/" aria-current="page">/g, '">');   // link w menu (atrybut za adresem z PHP)
  rep(/<section class="subhero">/, '<section class="subhero subhero--custom<?php bb_cp_hero_class(); ?>">', 'sekcja nagłówka');
  rep(/(?:<!-- tło:[^>]*-->\s*)?<div class="subhero__bg" aria-hidden="true">[\s\S]*?<\/div>/, '<!-- tło: zdjęcie główne z panelu (bez zdjęcia nagłówek jest niższy, na ciemnym tle) -->\n      <?php bb_cp_hero_bg(); ?>', 'tło nagłówka');
  rep(/<nav class="subhero__crumbs"[\s\S]*?<\/nav>/, '<?php bb_cp_crumbs(); ?>', 'okruszki');
  rep(/<\?php bb_h1_extra\(\); \?><<\?php echo bb_h1_tag\(\); \?>[^>]*>[\s\S]*?<\/<\?php echo bb_h1_tag\(\); \?>>/, '<?php bb_cp_h1(); ?>', 'nagłówek H1');
  rep(/<p class="subhero__lead"[^>]*>[\s\S]*?<\/p>/, '<?php bb_cp_lead(); ?>', 'wstęp');
  /* sekcje Wesel (między nagłówkiem a formularzem) => sekcje z panelu */
  const heroStart = t.indexOf('<section class="subhero');
  const heroEnd = t.indexOf('</section>', heroStart) + '</section>'.length;
  const ctaStart = t.indexOf('<section class="sub-cta"');
  if (heroStart < 0 || ctaStart < heroEnd) throw new Error('page-custom.php: nie znaleziono sekcji między nagłówkiem a formularzem');
  t = t.slice(0, heroEnd) + '\n\n    <?php bb_cp_blocks(); ?>\n\n    ' + t.slice(ctaStart);
  rep(/(<select id="inq-type"[^>]*>)[\s\S]*?(<\/select>)/, '$1<?php bb_cp_type_options(); ?>$2', 'lista rodzajów wydarzeń');
  rep(/<div class="sub-cta__also">[\s\S]*?<\/ul>\s*<\/div>/, '<?php bb_cp_also(); ?>', '„Zobacz też”');
  rep(/\n\s*<script src="[^"]*\/js\/media\.js[^"]*" defer><\/script>/, '', 'skrypt ściany mediów');
  for (const left of ['bb_gallery(', 'data-bb-gallery', 'bb_img_src(', 'data-portfolio', 'aria-current']) {
    if (t.includes(left)) throw new Error(`page-custom.php: w szablonie zostało „${left}” z podstrony Wesela`);
  }
  return t;
};
const navHooks = (name, src) => {
  let t = src;
  const hook = (re, to, expected, what) => {
    const n = (t.match(re) || []).length;
    if (n !== expected) throw new Error(`${name}: ${what}: ${n} miejsc zamiast ${expected}`);
    t = t.replace(re, to);
  };
  const isFront = name === 'front-page.php';
  hook(/(<span class="subhead__offer">[\s\S]*?)(\n(\s*)<\/span>)/g, (m, a, b, ind) => `${a}\n${ind}  <?php bb_nav_extra( 'subhead' ); ?>${b}`, isFront ? 0 : 1, 'menu podstron');
  hook(/(<ul class="submenu" id="sub(?:Bar|Side|Sec)">[\s\S]*?)(\n(\s*)<\/ul>)/g, (m, a, b, ind) => `${a}\n${ind}  <?php bb_nav_extra( 'submenu' ); ?>${b}`, isFront ? 3 : 0, 'menu „Oferta”');
  hook(/(<nav class="foot-links foot-info__nav" aria-label="Oferta">[\s\S]*?)(<\/nav>)/g, "$1<?php bb_nav_extra( 'footer' ); ?>$2", 1, 'stopka');
  /* FAQ nad stopką (cms/faq.php) na każdej stronie: na stronie głównej tuż przed stopką w sekcji Kontakt, na podstronach
     (także polityce prywatności i podstronach z panelu) na końcu <main> */
  if (isFront) hook(/(\n[ \t]*)(<footer class="footer">)/g, '$1<?php bb_faq_render(); ?>$1$2', 1, 'FAQ przed stopką');
  else hook(/(\n[ \t]*)(<\/main>)/g, '$1<?php bb_faq_render(); ?>$1$2', 1, 'FAQ na końcu strony');
  return t;
};
const refTpl = fs.readFileSync(path.join(theme, 'page-referencje-dj-blazej.php'), 'utf8');
const opinions = [...refTpl.matchAll(/<figure class="ref"[^>]*>([\s\S]*?)<\/figure>/g)]
  .map(([, inner]) => ({ p: [...inner.matchAll(/<p data-bb="([a-z0-9]+)">/g)].map((x) => x[1]), a: (/<figcaption data-bb="([a-z0-9]+)">/.exec(inner) || [])[1] || '' }))
  .filter((o) => o.p.length);
if (opinions.length < 10) throw new Error(`Referencje: znaleziono tylko ${opinions.length} opinii (zmienił się kod opinii?)`);
const customTpl = navHooks('page-custom.php', customTemplate(fs.readFileSync(path.join(theme, 'page-wedding.php'), 'utf8')));
function prepareTheme(dir) {
  const td = path.join(dir, 'theme');
  for (const f of fs.readdirSync(td).filter((f) => /^(front-page|page-[a-z0-9-]+)\.php$/.test(f))) {
    fs.writeFileSync(path.join(td, f), navHooks(f, fs.readFileSync(path.join(td, f), 'utf8')));
  }
  fs.writeFileSync(path.join(td, 'page-custom.php'), customTpl);
  fs.writeFileSync(path.join(td, 'inc', 'opinions.json'), JSON.stringify(opinions));
}

/* Wymuszenie https w .htaccess (tylko gdy adres strony jest https); drugi wariant domeny (www) obsługuje index.php */
const FORCE_HTTPS = SITE_URL.startsWith('https://')
  ? '  # Adres tylko przez https (drugi wariant domeny, www, obsługuje index.php)\n  RewriteCond %{HTTPS} !=on\n  RewriteCond %{HTTP:X-Forwarded-Proto} !https\n  RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]\n'
  : '';
/* HSTS: przeglądarka przez rok łączy się z domeną tylko przez https (tylko gdy adres strony jest https) */
const HSTS = SITE_URL.startsWith('https://') ? '  Header set Strict-Transport-Security "max-age=31536000"\n' : '';
/* Wersja testowa: noindex także dla plików wysyłanych bez PHP (zdjęcia, PDF); PHP wysyła go dodatkowo, gdyby mod_headers nie działał */
const STAGING_HEADERS = STAGING ? '  # Wersja testowa: żaden adres ani plik nie trafia do Google\n  Header always set X-Robots-Tag "noindex, nofollow"\n' : '';
/* Hasło wersji testowej: 16 losowych znaków, zapisane tylko w pliku w dist/wersja-testowa/ (poza paczką), w paczce jest jego skrót */
const STAGING_PASS_FILE = path.join(outDir, 'HASLO-WERSJI-TESTOWEJ.txt');
let STAGING_HASH = '';
if (STAGING) {
  fs.mkdirSync(outDir, { recursive: true });
  const old = fs.existsSync(STAGING_PASS_FILE) ? (/\b([A-Z2-9]{4}(?:-[A-Z2-9]{4}){3})\b/.exec(fs.readFileSync(STAGING_PASS_FILE, 'utf8')) || [])[1] : '';
  const abc = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
  const pass = old || Array.from(crypto.randomBytes(16), (b) => abc[b % abc.length]).join('').match(/.{4}/g).join('-');
  if (!old) {
    fs.writeFileSync(STAGING_PASS_FILE, `Hasło do wersji testowej strony (${SITE_URL}):\n\n${pass}\n\nPodaj je tylko osobom, które mają oglądać wersję testową (np. specjaliście SEO). To nie jest hasło do panelu /admin.\nNowe hasło: usuń ten plik i zbuduj wersję testową ponownie, potem wgraj paczkę aktualizacji.\n`);
  }
  STAGING_HASH = crypto.createHash('sha256').update(pass).digest('hex');
}

function assemble(dir, withData) {
  fs.rmSync(dir, { recursive: true, force: true });
  fs.mkdirSync(dir, { recursive: true });
  fs.cpSync(theme, path.join(dir, 'theme'), { recursive: true });
  prepareTheme(dir);
  fs.cpSync(path.join(src, 'cms'), path.join(dir, 'cms'), { recursive: true });
  fs.copyFileSync(path.join(src, 'index.php'), path.join(dir, 'index.php'));
  /* stopka mailowa pod /stopka/ (strona z przyciskiem kopiowania): poza Google; adresy obrazków są w wysłanych mailach, więc muszą zostać stałe */
  const sig = path.join(root, 'stopka', 'dj');
  fs.cpSync(path.join(sig, 'img'), path.join(dir, 'stopka', 'img'), { recursive: true });
  fs.writeFileSync(path.join(dir, 'stopka', 'index.php'), "<?php header( 'X-Robots-Tag: noindex, nofollow' ); ?>\n" + fs.readFileSync(path.join(sig, 'index.html'), 'utf8'));
  fs.writeFileSync(path.join(dir, '.htaccess'), fs.readFileSync(path.join(src, 'htaccess.txt'), 'utf8').replace('{{FORCE_HTTPS}}', () => FORCE_HTTPS).replace('{{HSTS}}', () => HSTS).replace('{{STAGING}}', () => STAGING_HEADERS));
  /* tryb paczki (cms/staging.php): plik jest w obu paczkach, więc wgranie paczki produkcyjnej zawsze wyłącza wersję testową */
  fs.writeFileSync(path.join(dir, 'cms', 'mode.php'), `<?php
/* Tryb paczki: ${STAGING ? 'WERSJA TESTOWA (hasło, noindex)' : 'wersja produkcyjna'}. Wygenerowany przy budowie paczki (wordpress/build-standalone.mjs). */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
return array( 'staging' => ${STAGING ? `true, 'hash' => ${phpStr(STAGING_HASH)}` : 'false'} );
`);
  /* druga warstwa ochrony: pliki PHP z cms/ i theme/ nie mogą być otwierane bezpośrednio z internetu */
  for (const d of ['cms', 'theme']) fs.copyFileSync(path.join(src, 'php-deny-htaccess.txt'), path.join(dir, d, '.htaccess'));
  fs.writeFileSync(path.join(dir, 'cms', 'redirects.php'), redirectsPhp);
  fs.writeFileSync(path.join(dir, 'cms', 'seo-data.php'), seoPhp);
  fs.writeFileSync(path.join(dir, 'robots.txt'), robots);
  fs.copyFileSync(path.join(root, 'favicon.ico'), path.join(dir, 'favicon.ico'));
  /* adresy stron: ścieżka => szablon */
  fs.writeFileSync(path.join(dir, 'cms', 'routes.php'), `<?php
/* Adresy stron i ich szablony (z theme/). Wygenerowane przy budowie paczki. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
return array(
${PAGES.map(([route, tpl]) => `\t${`'${route}'`.padEnd(15)}=> '${tpl}',`).join('\n')}
);
`);
  if (withData) {
    for (const d of ['data', 'uploads']) {
      fs.mkdirSync(path.join(dir, d), { recursive: true });
      fs.writeFileSync(path.join(dir, d, 'index.html'), '');
    }
    fs.copyFileSync(path.join(src, 'data-htaccess.txt'), path.join(dir, 'data', '.htaccess'));
    fs.copyFileSync(path.join(src, 'uploads-htaccess.txt'), path.join(dir, 'uploads', '.htaccess'));
  }
}

/* Uprawnienia w zip: budowa na Windows zapisuje foldery jako 777 i pliki jako 666, a „Rozpakuj” w panelu hostingu przenosi je na serwer.
   Ustawiamy 755 i 644 w spisie plików zipa (zawartość zostaje bez zmian). */
function zipPermissions(zipPath) {
  const b = fs.readFileSync(zipPath);
  let end = b.length - 22;
  while (end >= 0 && b.readUInt32LE(end) !== 0x06054b50) end--;
  if (end < 0) throw new Error('Uszkodzony zip: ' + zipPath);
  const count = b.readUInt16LE(end + 10);
  let off = b.readUInt32LE(end + 16);
  for (let i = 0; i < count; i++) {
    if (b.readUInt32LE(off) !== 0x02014b50) throw new Error('Uszkodzony spis plików zipa: ' + zipPath);
    const nameLen = b.readUInt16LE(off + 28);
    const folder = b[off + 46 + nameLen - 1] === 0x2f;
    b[off + 5] = 3; // uprawnienia w formacie Unix
    b.writeUInt32LE((((folder ? 0o40755 : 0o100644) << 16) | (folder ? 0x10 : 0)) >>> 0, off + 38);
    off += 46 + nameLen + b.readUInt16LE(off + 30) + b.readUInt16LE(off + 32);
  }
  fs.writeFileSync(zipPath, b);
}

function zip(zipName, dir, entries) {
  const zipPath = path.join(outDir, zipName);
  fs.rmSync(zipPath, { force: true });
  if (process.platform === 'win32') {
    execFileSync('C:\\Windows\\System32\\tar.exe', ['-a', '-c', '-f', zipPath, '-C', dir, ...entries], { stdio: 'inherit' });
  } else {
    execFileSync('zip', ['-rq', zipPath, ...entries], { cwd: dir, stdio: 'inherit' });
  }
  zipPermissions(zipPath);
  return (fs.statSync(zipPath).size / 1048576).toFixed(1);
}

/* Kontrola gotowej paczki (wytyczne SEO, punkt 8): produkcyjna bez blokad wersji testowej i ze wszystkimi przekierowaniami 301,
   testowa z hasłem i blokadami. Błąd przerywa budowanie, zanim paczka trafi na serwer. */
function audit(dir, label) {
  const fail = (m) => { throw new Error(`Kontrola paczki ${label}: ${m}`); };
  const read = (f) => fs.readFileSync(path.join(dir, f), 'utf8');
  const robotsTxt = read('robots.txt');
  const ht = read('.htaccess');
  const mode = read('cms/mode.php');
  const seo = read('cms/seo-data.php');
  const red = read('cms/redirects.php');
  if (STAGING) {
    if (!/^Disallow: \/$/m.test(robotsTxt) || /^Allow:|Sitemap:/mi.test(robotsTxt)) fail('robots.txt wersji testowej ma blokować wszystko, bez mapy strony');
    if (!ht.includes('Header always set X-Robots-Tag "noindex, nofollow"')) fail('.htaccess bez nagłówka X-Robots-Tag: noindex');
    if (!/'staging' => true, 'hash' => '[0-9a-f]{64}'/.test(mode)) fail('cms/mode.php bez trybu testowego i hasła');
    if (!seo.includes('"gtm":""')) fail('wersja testowa z Google Tag Managerem');
  } else {
    if (!robotsTxt.startsWith('User-agent: *\nAllow: /\n') || /^Disallow:/mi.test(robotsTxt)) fail('robots.txt ma zezwalać na wszystko (bez Disallow)');
    if (indexable.length && !robotsTxt.includes(`Sitemap: ${SITE_URL}/sitemap.xml`)) fail('robots.txt bez adresu mapy strony');
    if (/X-Robots-Tag/i.test(ht)) fail('.htaccess z nagłówkiem X-Robots-Tag (blokada z wersji testowej)');
    if (!/return array\( 'staging' => false \);/.test(mode)) fail('cms/mode.php nie jest w trybie produkcyjnym');
    if (process.env.ALLOW_NOINDEX !== '1') {
      for (const f of fs.readdirSync(path.join(dir, 'theme')).filter((f) => f.endsWith('.php'))) {
        if (/<meta[^>]+name=["']robots["'][^>]*noindex/i.test(read('theme/' + f))) fail(`theme/${f} ma noindex`);
      }
    }
    if (SEO_GTM && !seo.includes(`"gtm":"${SEO_GTM}"`)) fail('brak Google Tag Managera ' + SEO_GTM);
    if (!seo.includes(`"site":"${SITE_URL.replace(/\//g, '\\/')}"`) && !seo.includes(`"site":"${SITE_URL}"`)) fail('dane SEO z innym adresem strony niż ' + SITE_URL);
  }
  for (const from of Object.keys(REDIRECTS_EXACT)) if (!red.includes(phpStr(from) + ' => ')) fail('w cms/redirects.php brakuje przekierowania ' + from);
  if ((red.match(/^\t\tarray\( '~/gm) || []).length !== REDIRECT_RULES.length) fail('w cms/redirects.php brakuje reguł przekierowań');
  if (!red.includes(`'site'  => ${phpStr(SITE_URL)}`)) fail('cms/redirects.php z innym adresem strony niż ' + SITE_URL);
}

/* 2. pierwsze wdrożenie: z pustymi folderami data/ i uploads/ oraz kodem instalacyjnym */
assemble(out, true);
const alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
const raw = Array.from(crypto.randomBytes(16), (b) => alphabet[b % alphabet.length]).join('');
const code = raw.match(/.{4}/g).join('-');
fs.writeFileSync(path.join(out, 'data', 'setup.php'), GUARD + JSON.stringify({ hash: crypto.createHash('sha256').update(code).digest('hex') }));
fs.writeFileSync(path.join(outDir, 'KOD-INSTALACYJNY.txt'), `Kod instalacyjny do założenia konta w /admin (po pierwszym wgraniu strony na hosting${STAGING ? ', wersja testowa ' + SITE_URL : ''}):\n\n${code}\n\nKod działa tylko przy tej paczce (${ZIP_FULL}) i przestaje być potrzebny po założeniu konta. Nie wysyłaj go klientowi razem z paczką.\n`);
audit(out, ZIP_FULL);
const mbFull = zip(ZIP_FULL, out, [...rootFiles, 'cms', 'theme', 'stopka', 'data', 'uploads']);

/* 3. aktualizacja: sama strona, bez danych klienta */
assemble(outUpdate, false);
audit(outUpdate, ZIP_UPDATE);
const mbUpdate = zip(ZIP_UPDATE, outUpdate, [...rootFiles, 'cms', 'theme', 'stopka']);

/* 4. jednorazowy skrypt sprawdzający hosting (poza paczką); nazwa losowa, żeby nikt jej nie zgadł, gdy plik chwilę leży na serwerze */
for (const f of fs.readdirSync(outDir)) if (/^sprawdz-hosting-[0-9a-f]+\.php$/.test(f)) fs.rmSync(path.join(outDir, f));
const probeName = `sprawdz-hosting-${crypto.randomBytes(6).toString('hex')}.php`;
fs.copyFileSync(path.join(root, 'wordpress', 'narzedzia', 'sprawdz-hosting.php'), path.join(outDir, probeName));

if (STAGING) {
  console.log(`WERSJA TESTOWA dla ${SITE_URL}: hasło przed wejściem, noindex na każdej stronie i pliku, robots.txt blokuje wszystko, bez GTM, maile z dopiskiem [WERSJA TESTOWA]`);
  console.log(`Kontrola paczki testowej: OK (robots.txt, X-Robots-Tag, hasło, bez GTM, ${exactPhp.length} + ${rulesPhp.length} przekierowań)`);
  console.log(`Hasło do wersji testowej: w pliku ${STAGING_PASS_FILE}`);
  console.log(`Kod instalacyjny konta w /admin: w pliku ${path.join(outDir, 'KOD-INSTALACYJNY.txt')}`);
  console.log(`Skrypt sprawdzający hosting: ${path.join(outDir, probeName)}`);
  console.log(`Gotowe: ${path.join(outDir, ZIP_FULL)} (${mbFull} MB)`);
  console.log(`Gotowe: ${path.join(outDir, ZIP_UPDATE)} (${mbUpdate} MB)`);
  console.log('Na djblazej.pl wgrywaj tylko paczki z wordpress/dist/ (bez STAGING=1), nigdy z folderu wersja-testowa.');
} else {
  console.log(`Przekierowania ze starych adresów: ${exactPhp.length} dokładnych + ${rulesPhp.length} reguł (wordpress/redirects.mjs), adres docelowy ${SITE_URL}${FORCE_HTTPS ? ', wymuszony https' : ''}`);
  console.log(`Kontrola paczki produkcyjnej: OK (robots.txt zezwala na wszystko, bez noindex i blokad wersji testowej, wszystkie przekierowania z wordpress/redirects-lock.txt na miejscu: ${redirectSources.length}${removedRedirects.length ? `, celowo usunięte: ${removedRedirects.join(' ')}` : ''})`);
  console.log(`Skrypt sprawdzający hosting: ${path.join(dist, probeName)}`);
  console.log(`Mapa strony (${SITE_URL}/sitemap.xml, tworzy ją index.php): ${indexable.length ? indexable.map((r) => (SEO_PAGES[r] && SEO_PAGES[r].slug) || r).join(' ') : 'brak stron do zaindeksowania'} (i opublikowane podstrony z panelu)`);
  console.log(`SEO: canonical, Open Graph i dane strukturalne na ${Object.keys(seoPages).length} stronach${SEO_GTM ? ', Google Tag Manager ' + SEO_GTM : ', bez GTM'}`);
  const slugs = Object.entries(SEO_PAGES).filter(([, c]) => c.slug).map(([r, c]) => `${r} => ${c.slug}`);
  if (slugs.length) console.log(`Adresy stron z projektu (stary adres przekierowuje 301): ${slugs.join(', ')}`);
  console.log(`Podstrony z panelu: szablon page-custom.php (z podstrony Wesela), ${opinions.length} opinii z Referencji do wyboru`);
  if (skipped.length) console.log(`  pominięte (noindex w HTML): ${skipped.join(' ')}`);
  console.log(`Gotowe: ${path.join(dist, 'djblazej-hosting.zip')} (${mbFull} MB)`);
  console.log(`Gotowe: ${path.join(dist, 'djblazej-hosting-aktualizacja.zip')} (${mbUpdate} MB)`);
  console.log(`Kod instalacyjny (też w ${path.join(dist, 'KOD-INSTALACYJNY.txt')}): ${code}`);
}
