/*
 * Dane SEO strony na hostingu (wersja bez WordPressa): firma, Google Tag Manager i ustawienia podstron.
 *
 * Z tych danych skrypt budujący paczkę (wordpress/build-standalone.mjs) tworzy cms/seo-data.php, a cms/seo.php dopisuje
 * na każdej stronie: adres kanoniczny (canonical), znaczniki Open Graph i Twitter (podgląd linku na Facebooku, Messengerze,
 * WhatsAppie), dane strukturalne JSON-LD (firma, a na podstronach usług także usługa) oraz kod Google Tag Managera
 * z trybem zgody (Consent Mode v2). Tytuł i opis strony są brane z <title> i <meta name="description"> pliku strony,
 * więc nie trzeba ich tu powtarzać.
 *
 * Zasady:
 *  - dane firmy (nazwa, adres, telefon) muszą być takie same jak w stopce stron i w polityce prywatności,
 *  - obrazki podglądu: 1200 x 630 px, ścieżka względem motywu (assets/og/...),
 *  - nie oznaczamy ocen ani opinii (aggregateRating): Google nie pokazuje gwiazdek dla opinii publikowanych przez firmę o sobie.
 */

export const business = {
  name: 'DJ Błażej Biurkowski',
  legalName: 'BG Błażej Biurkowski',            // administrator danych w polityce prywatności
  telephone: '+48502169499',
  email: 'info@biurkowski.pl',
  address: { streetAddress: 'ul. Słowiańska 30', postalCode: '96-500', addressLocality: 'Sochaczew', addressCountry: 'PL' },
  areaServed: ['Warszawa', 'województwo mazowieckie'],
  sameAs: [
    'https://www.instagram.com/djblazejb/',
    'https://www.facebook.com/djblazejbiurkowski',
    'https://www.youtube.com/user/blazejbiurkowski',
    'https://www.tiktok.com/@biurkowskievents'
  ],
  logo: 'assets/icons/logo-512.png',               // kwadratowe, co najmniej 112 x 112 px (wymóg Google)
  image: 'assets/about-portrait.webp'
};

/* Google Tag Manager: identyfikator kontenera (pusty = bez GTM). Inny: GTM_ID=GTM-XXXX node wordpress/build-standalone.mjs */
export const gtm = process.env.GTM_ID ?? 'GTM-MJX4BZRF';

/* Formularz „Zapytaj o dostępność terminu” (motyw: inc/form.json, obsługa w inc/inquiry.php):
   to        adres, na który przychodzą zapytania (Odpowiedz w poczcie pisze od razu do pytającego),
   from      nadawca wiadomości: adres na domenie strony (na tym samym serwerze), żeby poczta nie trafiała do spamu,
   keepDays  ile dni kopia zapytania zostaje w panelu (/admin/zapytania, tylko wersja na hosting); 0 = bez kopii,
   minSeconds najkrótszy czas wypełniania formularza (szybciej wysyłają tylko automaty). */
export const form = {
  to: 'info@biurkowski.pl',
  from: 'formularz@djblazej.pl',
  fromName: 'Formularz djblazej.pl',
  keepDays: 90,
  minSeconds: 3
};

/* Obrazek podglądu linku (Facebook, Messenger, WhatsApp, iMessage…): ten sam na wszystkich stronach, jak hero strony głównej.
   Źródło do edycji tekstu: wordpress/og/dj-blazej-biurkowski.html. Inny obrazek dla jednej strony: panel /admin/seo. */
export const defaultImage = 'assets/og/dj-blazej-biurkowski.jpg';

/* Ustawienia podstron (identyfikator strony => ustawienia):
   service  nazwa usługi do bloku Service w danych strukturalnych,
   slug     publiczny adres strony, gdy ma być inny niż identyfikator (folder w projekcie). Stary adres przekierowuje wtedy (301)
            na nowy, a linki w menu, canonical, mapa strony i przekierowania ze starej strony idą za nowym. Klient może go jeszcze
            zmienić w panelu (/admin/seo). /wedding/ ma adres /wesela/: pary szukają w Google „wesele”, nie „wedding”. */
export const pages = {
  '/': {},
  '/wedding/': { slug: '/wesela/', service: 'Oprawa muzyczna wesel: DJ, wodzirej i muzycy na żywo' },
  '/eventy/': { service: 'Oprawa muzyczna i techniczna eventów i konferencji' },
  '/studniowki/': { service: 'Oprawa muzyczna i techniczna studniówek' },
  '/referencje-dj-blazej/': {},
  '/polityka-prywatnosci-i-plikow-cookies/': {}
};
