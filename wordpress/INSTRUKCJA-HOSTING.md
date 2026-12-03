# Strona na zwykłym hostingu (bez WordPressa), z edycją na stronie

Ta wersja to ta sama strona i ten sam edytor co w motywie WordPressa (teksty, zdjęcia, linki, galerie portfolio edytuje się klikając na stronie),
ale działa bez WordPressa i bez bazy danych. Wystarczy hosting z PHP i domena.

Budowa paczki (na komputerze, z głównego folderu projektu):

```bash
node wordpress/build-standalone.mjs
```

Wynik w `wordpress/dist/`:

| Plik | Do czego |
| --- | --- |
| `djblazej-hosting.zip` | **pierwsze wdrożenie** (cała strona, puste dane, kod instalacyjny) |
| `djblazej-hosting-aktualizacja.zip` | **aktualizacja** istniejącej strony (nie zawiera `data/` ani `uploads/`, więc nie kasuje zmian klienta) |
| `KOD-INSTALACYJNY.txt` | kod do założenia konta (tylko dla Ciebie, nie jest w paczce, nie wysyłaj go klientowi razem z paczką) |

## Wymagania hostingu

- **PHP 7.4 lub nowszy** (zalecane 8.x). Zwykle jest na każdym współdzielonym hostingu.
- **Apache lub LiteSpeed z włączonym `.htaccess` i `mod_rewrite`** (standard). Dla **nginx** jest fragment konfiguracji niżej.
- Rozszerzenie **GD z obsługą WebP** (zdjęcia wgrywane w edytorze są zmniejszane i zapisywane jako WebP). Bez GD wszystko działa, ale zdjęcia
  zostają w oryginalnym rozmiarze, co spowalnia stronę. Rozszerzenie **exif** jest zalecane (poprawny obrót zdjęć z telefonu).
- Zapis do folderów `data/` i `uploads/` (zwykle uprawnienia 755 wystarczą, gdy PHP działa na tym samym koncie co FTP; jeśli edytor pisze
  „Nie udało się zapisać”, ustaw na tych dwóch folderach 775).
- **HTTPS** (certyfikat Let's Encrypt jest na każdym hostingu). Logowanie przez zwykłe http jest mniej bezpieczne.
- Do wgrywania dużych zdjęć przydaje się limit żądania `post_max_size` co najmniej 16M (typowo jest 32M lub więcej).

## Pierwsze wdrożenie

1. Rozpakuj `djblazej-hosting.zip` na komputerze. **Wgraj całą zawartość przez FTP do katalogu domeny** (zwykle `public_html`), razem z plikiem
   `.htaccess` (jest ukryty, upewnij się, że program FTP pokazuje ukryte pliki).
   W katalogu mają się znaleźć: `index.php`, `.htaccess`, `robots.txt`, `favicon.ico`, `cms/`, `theme/`, `data/`, `uploads/`.
2. Otwórz `https://twoja-domena.pl/`. Strona powinna wyglądać tak jak w podglądzie.
3. Otwórz `https://twoja-domena.pl/admin`. Zobaczysz „Pierwsze uruchomienie”. Wpisz **kod instalacyjny** z pliku `KOD-INSTALACYJNY.txt`,
   wybierz login i hasło (co najmniej 10 znaków) i kliknij „Załóż konto”. Konto zakłada się raz, kod przestaje wtedy działać.
4. Po założeniu konta strona pokaże się z czerwonym przyciskiem **„Edytuj teksty, zdjęcia i linki”** w lewym dolnym rogu. Tak wygląda codzienna praca klienta.

Przy instalacji w podkatalogu (np. `domena.pl/nowa/`) wgraj całość do tego podkatalogu. Strona sama wykrywa swój adres.

## Sprawdzenie hostingu przed wdrożeniem

Zamiast wersji testowej można sprawdzić hosting jednym plikiem. Przy budowaniu paczki powstaje `wordpress/dist/sprawdz-hosting-<losowe znaki>.php` (poza paczką, nazwa jest za każdym razem inna).

1. Wgraj ten plik do folderu domeny (tam, gdzie ma stanąć strona, np. `domains/djblazej.pl/public_html`).
2. Otwórz `https://djblazej.pl/sprawdz-hosting-....php` (z tą nazwą). Skrypt sprawdza dokładnie to, czego potrzebuje strona, na tej samej domenie i z tą samą wersją PHP:
   wersję PHP, wymagane funkcje, GD z zapisem WebP (próbnym obrazem), exif, limity pamięci i wgrywania, zapis plików i blokady, HTTPS oraz to, czy serwer stosuje
   reguły `.htaccess` (robi próbę na tymczasowym podfolderze, który od razu usuwa).
3. Skopiuj wynik z dołu strony. Werdykt: **zielony** (wszystko jest), **żółty** (można wdrażać, są uwagi) albo **czerwony** (jest coś do naprawy przed wdrożeniem; przy każdym punkcie jest podane, co zrobić).
4. Plik **sam się usuwa** po wyświetleniu wyniku (żeby go zostawić, dopisz do adresu `?zostaw=1`). Jeśli serwer nie pozwala zapytać samego siebie, próba `.htaccess` pokaże „nie udało się sprawdzić”: wtedy wystarczy, że po wgraniu strony otworzy się `/admin`.
   Do adresu można też dopisać `?bez-proby=1`, żeby pominąć próbę `.htaccess`.

Skrypt niczego nie zmienia poza własnym plikiem i tymczasowymi podfolderami (usuwanymi od razu). Nie ma go w `djblazej-hosting.zip`.

## Wdrożenie na domenę, na której działa stara strona (WordPress)

1. **Kopia.** Pobierz na dysk folder starej strony (`domains/<domena>`; w panelu „Archiwizuj” i „Pobierz”) oraz bazę danych WordPressa (phpMyAdmin → Eksport albo kopia baz w panelu). Poczta nie jest w tym folderze i wdrożenie jej nie dotyka.
2. **Sprawdzenie hostingu** (wyżej), najlepiej ze starą stroną jeszcze na miejscu.
3. **Przełączenie.** W menedżerze plików, w folderze domeny:
   - utwórz obok `public_html` nowy folder, np. `stara-strona-wp` (nie wewnątrz `public_html`, bo byłby dostępny z internetu),
   - przenieś do niego całą zawartość `public_html` **oprócz folderu `.well-known`** (służy do odnawiania certyfikatu SSL), razem ze starym `.htaccess`,
   - wgraj `djblazej-hosting.zip` do `public_html` i rozpakuj go tam („Extract”), razem z ukrytym `.htaccess`,
   - od razu otwórz `https://domena.pl/admin` i załóż konto kodem z `KOD-INSTALACYJNY.txt`.
4. **Po przełączeniu** sprawdź: stronę główną i trzy podstrony, `/admin`, kilka starych adresów (patrz niżej), `http://` i `www` (powinny przekierować na `https://domena.pl`). Jeśli stary `.htaccess` ustawiał wersję PHP, a nowy ją zresetował, wybierz właściwą wersję PHP w panelu.
5. **Wycofanie** (gdyby coś poszło źle): usuń zawartość `public_html` z wyjątkiem `.well-known` i przenieś z powrotem pliki z `stara-strona-wp`. Stara strona wróci w takim stanie, w jakim była.
6. Po kilku tygodniach, gdy wszystko działa, folder `stara-strona-wp` i bazę starego WordPressa można usunąć.

## Zgoda na cookies

Przy pierwszej wizycie, chwilę po załadowaniu strony, w rogu pojawia się minimalistyczny pasek z dwoma równorzędnymi przyciskami **Odrzucam** i **Akceptuję** oraz linkiem do polityki prywatności (na telefonie pasek jest na całą szerokość u dołu).
Działa to na wszystkich sześciu stronach i na zwykłym hostingu, i w WordPressie (plik `js/consent.js`).

- Wybór zapisuje się we własnym cookie `bb_consent` na 12 miesięcy (cookie niezbędne: zapamiętuje ustawienia prywatności). Odwiedzający może zmienić zdanie przyciskiem **„Ustawienia cookies”** w stopce każdej strony.
- **Google Tag Manager** (kontener z `wordpress/seo.mjs`) ładuje się na każdej stronie w trybie zgody Google (Consent Mode v2): domyślnie wszystkie zgody
  analityczne i reklamowe są **odmówione**, a po kliknięciu „Akceptuję” strona zmienia je na udzielone (i z powrotem po „Odrzucam”). Przy każdym wyborze idzie do GTM
  zdarzenie `bb_consent_update` (pole `bb_consent`: `accepted` albo `rejected`), a kliknięcia w telefon i e-mail jako `click_phone` i `click_email`.
  **Tagi w GTM muszą korzystać z tych zgód** (ustawienia zgody tagu w GTM; tagi Google robią to same): to zadanie osoby, która konfiguruje GTM.
  Zalogowany użytkownik edytora nie ładuje GTM (jego wizyty nie psują statystyk).
- Własny kod spoza GTM wstawia się tak, żeby ruszał dopiero po zgodzie: `BBConsent.onAccept(function () { ...kod narzędzia... });`
  (pomocnicze: `BBConsent.accepted()` i `BBConsent.get()`; po każdym wyborze idzie też zdarzenie `bb:consent`).
- Zalogowany użytkownik edytora nie widzi paska automatycznie (przeszkadzałby w edycji), a w oknie prywatnym i u odwiedzających pokazuje się normalnie.
- Tekst paska jest w `js/consent.js` (zmienia się w kodzie, nie w edytorze treści).
- Polityka prywatności (skopiowana ze starej strony) mówi o trzech możliwościach: zaakceptować wszystko, odrzucić wszystko i wybrać kategorie. Pasek daje dwie pierwsze; gdy pojawią się narzędzia opcjonalne, warto dodać wybór kategorii i zaktualizować politykę.

## Strony Referencje i Polityka prywatności

Obie strony są przeniesione ze starej strony i mają ten sam adres co tam, więc nie trzeba ich przekierowywać:

- `/referencje-dj-blazej/`: film (odtwarzacz YouTube ładuje się dopiero po kliknięciu, więc przed kliknięciem nic nie idzie do zewnętrznych serwerów) i 58 opinii w jednej kolumnie.
  Teksty opinii i podpisy klient poprawia w edytorze jak każdy inny tekst; adres filmu zmienia, klikając w plakat (jak zwykły link, wystarczy adres z youtu.be albo youtube.com).
  Dodawanie i usuwanie całych opinii nie jest jeszcze w edytorze: robi się to w kodzie (`referencje-dj-blazej/index.html`) i wgrywa aktualizację.
  Z opinii pominięto jeden dokładny duplikat (Paulina i Krzysztof), a jedna opinia nie ma podpisu, tak jak na starej stronie.
- `/polityka-prywatnosci-i-plikow-cookies/`: tekst skopiowany bez zmian ze starej strony (stan z 15 lipca 2026 r.), w tym tabela celów przetwarzania, która na telefonie zamienia się w karty.
  Wszystkie akapity, nagłówki i komórki tabeli można poprawiać w edytorze. **Treść wymaga przeglądu**: formularz zapytania (opis niżej, w „Formularz »Zapytaj o dostępność terminu«”),
  narzędzia analityczne (GTM) i pasek zgody na cookies trzeba opisać tak, jak działają teraz.

Linki do obu stron są w stopce każdej strony. **Referencje** mają też skrót w menu: na stronie głównej w górnym pasku, w menu w sekcji głównej i w sekcji skrótów
(górny pasek ma układ 3 + 3: Home, O mnie, Oferta | Portfolio, Referencje, Kontakt), a na podstronach obok „Strona główna”; są też w bloku „Zobacz też” na podstronach oferty.
Mapa strony (`sitemap.xml`) zawiera obie strony.

## Przekierowania ze starych adresów

Strona nie traci pozycji w Google, jeśli stare adresy kierują (kodem 301) na odpowiedniki w nowej. Lista jest w `wordpress/redirects.mjs` i powstała z map witryny starej strony (10 stron, 18 wpisów, 9 kategorii, 129 tagów):

- strony: `/oferta-weselna/` → `/wedding/`, `/oferta-studniowkowa/` → `/studniowki/`, `/oferta-eventy/` → `/eventy/`, `/portfolio-zdjecia/` i `/portfolio-video/` → `/#portfolio`, `/kontak-dj-blazej/` → `/#kontakt`, `/oferta-2/` → `/#oferta`; strony `/referencje-dj-blazej/` i `/polityka-prywatnosci-i-plikow-cookies/` istnieją w nowym serwisie pod tym samym adresem, więc nie potrzebują przekierowania,
- wpisy starego bloga: wesela → `/wedding/`, imprezy → `/eventy/`, studniówki → `/studniowki/` (adres `/eventy/` jest taki sam jak nowa strona i działa sam),
- kategorie i tagi: według tematu (80 tagów → wesele, 23 → eventy, 8 → studniówki, 18 ogólnych → strona główna),
- stare mapy witryny (`/sitemap_index.xml` itd.) → `/sitemap.xml`; `/sitemap.xml` zostaje tym samym adresem, który stara strona podawała w `robots.txt`, więc Search Console go nie zgubi,
- adresy z wytycznych SEO: `/oferta/`, `/portfolio/`, `/aktualnosci/` → `/`; `/kontakt/` → `/#kontakt`; `/the-gentleman/`, `/saksofonista-na-przyjeciu-weselnym/`, `/duet-saksofonistek/`,
  `/profesjonalny-dj-weselu/`, `/atrakcje-na-weselach/pierwszy-taniec/` → `/wedding/`; `/monika-pawel/` → `/referencje-dj-blazej/`,
- pliki starej strony `/wp-content/uploads/...` (stare zdjęcia, do których mogą prowadzić linki z zewnątrz) → `/`.

Każde przekierowanie prowadzi od razu do strony docelowej (bez łańcuchów). Działa to w `index.php` (nie w `.htaccess`), więc nie zależy od ustawień serwera. Zapytanie z `?utm_...` też jest obsługiwane (zapytanie się nie przenosi).
Adres strony bez ukośnika na końcu (np. `/eventy?utm_source=fb`) przekierowuje na `/eventy/?utm_source=fb` razem z parametrami, a `/index.php` na `/` (żeby strona główna nie miała drugiego adresu w Google).
Żeby zmienić listę, edytuj `wordpress/redirects.mjs` i zbuduj paczkę ponownie: skrypt budujący sprawdza, że każdy cel istnieje w nowym serwisie.

Do tego paczka przekierowuje wariant domeny z `www` na adres docelowy (`SITE_URL`, domyślnie `https://djblazej.pl`), a `.htaccess` wymusza `https`.
Po wdrożeniu Google potrzebuje kilku tygodni na przeniesienie pozycji i w tym czasie wahania w wynikach są normalne. W Search Console warto wejść w „Mapy witryn” i podać `sitemap.xml`.

## Codzienna edycja (dla klienta)

Wchodzi na swoją stronę, loguje się pod `/admin` (hasło zapamiętuje przeglądarka) i klika czerwony przycisk. Dalej tak samo jak w WordPressie
(opis w `INSTRUKCJA.md`, etapy 2 do 4): teksty klika i pisze, zdjęcia i linki zmienia po kliknięciu, a portfolio układa w oknie „Galeria”.
Różnice względem WordPressa:

- „Wybierz z biblioteki mediów” pokazuje listę zdjęć wgranych wcześniej przez edytor (nie ma całej biblioteki WordPressa).
- Przy przycisku jest **„Wyloguj”**.
- Pod `/admin` są: zmiana hasła, **Zapytania z formularza** (kopie zapytań z ostatnich 90 dni i e-mail testowy) i **Historia zmian**.
  Przed każdym zapisem strona zapamiętuje poprzedni stan treści (60 ostatnich zapisów) i można do niego wrócić jednym kliknięciem.

## Aktualizacja strony (nowa wersja projektu)

1. Zbuduj paczkę: `node wordpress/build-standalone.mjs`.
   **Przed wgraniem porównaj pliki na serwerze z repozytorium** (`theme/`, `cms/`, `index.php`, `.htaccess`): jeśli ktoś zmienił coś ręcznie na serwerze
   (np. dopisał kod GTM do szablonu), aktualizacja to nadpisze. Takie zmiany trzeba najpierw przenieść do projektu (GTM jest już w `wordpress/seo.mjs`).
2. Wgraj zawartość `djblazej-hosting-aktualizacja.zip` na hosting **z nadpisaniem** istniejących plików. Ta paczka celowo nie ma folderów `data/` i `uploads/`,
   więc zmiany klienta (teksty, zdjęcia, galerie, konto) zostają.
3. Po aktualizacji odśwież stronę z Ctrl+F5. Jeśli w nowej wersji zmieniły się teksty w projekcie, zmiany klienta dla tych tekstów mogą przestać obowiązywać
   (klucz tekstu zależy od jego treści domyślnej), dlatego po wdrożeniu teksty zmienia klient w edytorze, a my zmieniamy kod i wygląd.

## Mapa strony (sitemap.xml) i robots.txt

`robots.txt` (wskazuje mapę) powstaje przy budowaniu paczki, a mapę strony `/sitemap.xml` (lista stron do zaindeksowania z datami ostatnich zmian) tworzy na bieżąco `index.php`.
Stary plik `sitemap.xml` z poprzednich wersji paczki można usunąć z serwera (`.htaccess` i tak kieruje ten adres do `index.php`).

- Data zmiany strony (`lastmod`) to późniejsza z dwóch: ostatni commit z plikiem tej strony w repozytorium (a gdy plik ma niezapisane zmiany: czas budowania paczki)
  albo ostatni zapis w edytorze, który zmienił coś na tej stronie (tekst, zdjęcie, link, galeria). Tekst wspólny dla kilku stron (np. menu) oznacza zmianę na każdej z nich,
  a zapis bez zmiany treści nie zmienia daty. Przywrócenie wersji z historii zmian też ustawia datę stronom, których dotyczy.
- Adres w mapie to domyślnie `https://djblazej.pl`. Inny (np. z `www`) ustawia się przy budowaniu paczki:
  `SITE_URL=https://www.djblazej.pl node wordpress/build-standalone.mjs` (w PowerShellu: `$env:SITE_URL='https://www.djblazej.pl'; node wordpress/build-standalone.mjs`).
  Adres musi być taki, pod jakim strona naprawdę działa (z `www` albo bez, z `https`).
- Do mapy trafiają tylko strony bez `<meta name="robots" content="noindex">`. Podstrony oznaczone jako szkic (noindex) są pomijane, a skrypt wypisuje je po budowaniu.
  Po akceptacji treści wystarczy usunąć tę linię z HTML i zbudować paczkę jeszcze raz: podstrona sama pojawi się w mapie.
- Po wdrożeniu na docelową domenę: w Google Search Console dodaj usługę dla domeny, wejdź w „Mapy witryn” i wpisz `sitemap.xml`.
- Panel `/admin` ma własny `noindex`, więc nie trafia do wyszukiwarki (nie blokujemy go w `robots.txt`, żeby wyszukiwarka mogła ten znacznik odczytać).

## SEO: canonical, podgląd w mediach społecznościowych, dane strukturalne, szybkość

Ustawienia są w `wordpress/seo.mjs` (dane firmy, identyfikator GTM, obrazki podglądu i nazwy usług), a tytuły i opisy stron w `<title>` i `<meta name="description">` plików HTML.
Przy budowaniu paczki trafiają do `cms/seo-data.php`, a `cms/seo.php` wstawia je do każdej strony:

- **canonical** z adresem strony (bez parametrów typu `?utm_source`), więc wszystkie warianty adresu liczą się w Google jako jedna strona,
- **Open Graph i Twitter** (tytuł, opis, obrazek 1200 × 630 z `assets/og/`): ładny podgląd linku na Facebooku, Messengerze, WhatsAppie i w innych serwisach,
- **dane strukturalne JSON-LD**: firma (EntertainmentBusiness: nazwa, adres w Sochaczewie, obszar Warszawa i województwo mazowieckie, telefon, e-mail, logo,
  profile społecznościowe) na każdej stronie, WebSite na stronie głównej i Service na stronach Wedding, Eventy i Studniówki. Bez ocen gwiazdkowych:
  Google nie pokazuje ich dla opinii wystawianych sobie samemu na własnej stronie,
- **Google Tag Manager** w nagłówku i zaraz po `<body>` (opis zgód wyżej, w „Zgoda na cookies”). Inny kontener: `GTM_ID=GTM-XXXX node wordpress/build-standalone.mjs`,
  bez GTM: `GTM_ID= node wordpress/build-standalone.mjs`.

Szybkość i porządek:

- czcionki Montserrat i Lora są na serwerze strony (`assets/fonts/`, tylko znaki łacińskie z polskimi), bez pobierania z Google Fonts; główna czcionka jest wczytywana z wyprzedzeniem,
- `css/style.css` w paczce jest zminifikowany (ok. 30% mniej), a style i skrypty mają w adresie wersję pliku (`?v=...`), więc przeglądarka trzyma je rok i pobiera nowe tylko po zmianie,
- ikona strony (`favicon.ico`, ikony 192 px i Apple), opisy logo i przycisków galerii dla czytników ekranu, w stopce każdej strony dane firmy (NAP) i linki do trzech usług,
- `.htaccess`: kompresja, pamięć podręczna, nagłówki bezpieczeństwa (`X-Content-Type-Options`, `Referrer-Policy`, `X-Frame-Options`) i HSTS (przeglądarka przez rok łączy się tylko przez https).

Obrazki podglądu (`assets/og/*.jpg`) i ikony (`assets/icons/`) są w repozytorium; po zmianie zdjęcia na stronie obrazek podglądu trzeba podmienić osobno (to plik, nie element edytora).
Sprawdzenie po wdrożeniu: [Test wyników z elementami rozszerzonymi](https://search.google.com/test/rich-results) dla strony głównej i jednej usługi oraz
[Sharing Debugger Facebooka](https://developers.facebook.com/tools/debug/) dla podglądu linku.

## Formularz „Zapytaj o dostępność terminu”

Formularz jest na stronie głównej (sekcja Kontakt, zamiast dawnego okna kontaktowego) i na dole stron Wedding, Eventy i Studniówki. Przyciski „Zarezerwuj już dziś!”,
„Opowiedz nam o swoim wydarzeniu” i przycisk w sekcji głównej przewijają do niego. Pola: imię, e-mail, telefon (wystarczy jedno z nich), data wydarzenia albo „Jeszcze nie wiem”,
rodzaj wydarzenia (na podstronach usługi wybrany od razu), miejscowość lub sala, liczba gości, wiadomość i zgoda z linkiem do polityki prywatności.
Błędy pokazują się przy polach, a po wysłaniu w miejscu formularza pojawia się podziękowanie (bez przeładowania strony).

**Gdzie trafiają zapytania**

- **E-mailem na `info@biurkowski.pl`**, od nadawcy `Formularz djblazej.pl <formularz@djblazej.pl>`. Temat: rodzaj, data i imię, np. „Zapytanie: Wesele, 12.06.2027 (Anna)”.
  „Odpowiedz” w programie pocztowym pisze od razu do osoby pytającej (nagłówek Reply-To). Gdy ktoś podał tylko telefon, wiadomość mówi, żeby oddzwonić.
- **Kopia w panelu: `/admin` → „Zapytania z formularza”**, razem z informacją, czy e-mail wyszedł. Jeśli poczta zawiedzie, zapytanie nie przepada.
  Kopie usuwają się same po 90 dniach, a pojedyncze zapytanie można usunąć przyciskiem (np. na prośbę osoby, która je wysłała). Adresów IP nie zapisujemy.
- Adres odbiorcy, nadawcę i liczbę dni zmienia się w `wordpress/seo.mjs` (`form`) i buduje paczkę ponownie.

**Po wdrożeniu**

1. Wejdź na `/admin` → „Zapytania z formularza” i kliknij **„Wyślij e-mail testowy”**. Komunikat mówi, czy serwer przyjął wiadomość; potem sprawdź skrzynkę `info@biurkowski.pl` (także spam).
2. Wyślij jedno prawdziwe zapytanie ze strony (np. z telefonu) i sprawdź, czy przyszło i czy jest w panelu.
3. Poczta wychodzi funkcją `mail()` serwera, z adresem nadawcy na domenie strony (domena ma rekord SPF hostingu, więc wiadomości z tego serwera powinny przechodzić
   weryfikację; potwierdzi to e-mail testowy). Warto założyć w panelu skrzynkę `formularz@djblazej.pl` albo przekierowanie z niej na `info@biurkowski.pl`, żeby ewentualne zwroty (np. literówka w adresie) gdzieś trafiały.
   Gdyby wiadomości nie dochodziły albo lądowały w spamie, kolejny krok to wysyłka przez SMTP skrzynki hostingu (hasło do skrzynki wpisuje klient u siebie, nie przesyła się go mailem).

**Ochrona przed spamem** (bez CAPTCHA, odwiedzający niczego nie przepisuje): ukryte pole-pułapka, którego człowiek nie widzi, minimalny czas wypełniania (3 sekundy),
limit 5 zapytań w 10 minut i 20 na dobę z jednego adresu, odrzucanie wysyłki z obcych stron. Wszystkie pola są sprawdzane drugi raz na serwerze,
a nowe linie w polach jednowierszowych nie mogą dopisać nagłówków do e-maila.

**Google Tag Manager**: po udanym wysłaniu idzie zdarzenie `generate_lead` z polami `form_name` (`zapytanie_o_termin`) i `event_type` (np. `wesele`, `studniowka`), bez danych osobowych.
Konwersję w GTM (GA4, Google Ads) najlepiej oprzeć na regule „Zdarzenie niestandardowe” `generate_lead`, a nie na regule „Przesłanie formularza”: ta druga widzi też kliknięcia,
po których formularz pokazał błędy i niczego nie wysłał.

**Polityka prywatności** musi opisywać formularz: jakie dane zbiera (imię, kontakt, szczegóły wydarzenia), w jakim celu (odpowiedź na zapytanie i przygotowanie oferty),
że kopia jest przechowywana w panelu strony przez 90 dni, a wiadomość e-mail trafia do skrzynki firmy. Tekst poprawia się w edytorze na stronie polityki.

W podglądzie statycznym (Vercel, plik HTML otwarty z dysku) formularz nie wysyła zapytań: po kliknięciu „Wyślij” pokazuje e-mail i telefon.
W motywie WordPressa formularz wysyła e-mail przez `wp_mail` (bez kopii w panelu; najlepiej z wtyczką SMTP).

## Kopia zapasowa

Wystarczy skopiować dwa foldery: **`data/`** (treści, konto, historia zmian, zapytania z formularza) i **`uploads/`** (wgrane zdjęcia). Reszta to kod, który zawsze można wgrać ponownie.
Kopię robi się przez FTP albo w panelu hostingu. Warto robić ją raz w miesiącu i przed większymi zmianami.

## Zapomniane hasło

1. Przez FTP usuń plik `data/auth.php`.
2. Wgraj z oryginalnej paczki (`djblazej-hosting.zip`) plik `data/setup.php` (ten sam kod instalacyjny z `KOD-INSTALACYJNY.txt` znów zadziała).
3. Wejdź na `/admin` i załóż konto od nowa. Treści strony zostają.

## nginx (zamiast .htaccess)

```nginx
location / {
    try_files $uri $uri/ /index.php?$query_string;
}
location ~ ^/(data|cms)/ { deny all; }
location ~* ^/uploads/.*\.(php|phtml|phar)$ { deny all; }
```

Pliki z `data/` i tak mają w środku zabezpieczenie (każdy kończy się na `.php` i zaczyna od polecenia przerywającego wykonanie), więc nawet bez tej reguły
ich zawartość nie wyjdzie na zewnątrz.

## Bezpieczeństwo (co jest zrobione)

- Hasło jest zapisane tylko jako skrót (bcrypt), nigdy jawnie. Po 5 błędnych próbach logowania z jednego adresu IP logowanie jest blokowane na 15 minut.
- Sesja to losowy token w ciasteczku (HttpOnly, SameSite=Lax, Secure na https), a każda zmiana z edytora wymaga dodatkowego tokenu wyliczonego z sesji.
- Wszystkie treści wpisywane przez klienta są oczyszczane (dozwolone tylko pogrubienie, kursywa, złamanie linii, wyróżnienie), adresy linków sprawdzane
  (tylko http, https, mailto, tel i adresy w obrębie strony), opisy zabezpieczone przed wstrzyknięciem kodu.
- Wgrywane pliki są sprawdzane i zapisywane od nowa (tylko JPG, PNG, WebP), pod losowymi nazwami, a w `uploads/` skrypty nie mogą się wykonywać.
- Dane leżą w plikach poza dostępem z sieci. Odwiedzający nigdy nie dostają kodu edytora ani danych galerii.
- Formularz zapytania: dane sprawdzane na serwerze, ochrona przed spamem i limit zapytań (opis wyżej), treści z formularza w panelu wyświetlane jako zwykły tekst (bez wykonywania kodu).
- Nagłówki bezpieczeństwa w `.htaccess`: strona nie da się osadzić w ramce na obcej stronie, przeglądarka nie zgaduje typów plików, adres strony nie wycieka w pełni do innych serwisów, a HSTS wymusza https.

## Jeśli coś nie działa

| Objaw | Co sprawdzić |
| --- | --- |
| Biała strona albo błąd 500 po wgraniu | wersja PHP w panelu hostingu (min. 7.4); czy wgrano `.htaccess` w całości |
| Wszystkie podstrony poza główną dają 404 | `.htaccess` nie został wgrany albo hosting ignoruje `.htaccess` (nginx: użyj konfiguracji wyżej) |
| „Nie udało się zapisać” w edytorze | uprawnienia zapisu do `data/` i `uploads/` (775) |
| Wgrywanie zdjęcia kończy się błędem | zbyt duży plik wobec limitu hostingu (`post_max_size`); zmniejsz zdjęcie do ok. 4000 px z dłuższego boku |
| Po zalogowaniu nie ma czerwonego przycisku | odśwież stronę z Ctrl+F5; sprawdź, czy przeglądarka nie blokuje ciasteczek tej domeny |
| Zmiana nie jest widoczna dla odwiedzających | wtyczki/CDN z pamięcią podręczną (np. Cloudflare): wyczyść ich pamięć |
| Zapytania z formularza nie przychodzą e-mailem | `/admin` → „Zapytania z formularza”: są tam z dopiskiem „e-mail nie wyszedł”? Wtedy e-mail testowy i poczta w panelu hostingu (funkcja `mail()`, folder spam, skrzynka `formularz@djblazej.pl`) |

## Co jest sprawdzone, a czego nie

Cała warstwa została uruchomiona w prawdziwym PHP 8.3 (w node, ten sam kod co na hostingu) i przetestowana end-to-end (strony, logowanie, zabezpieczenia,
zapis treści, wgrywanie i przetwarzanie zdjęć z obrotem EXIF, galerie, historia, hasło, wylogowanie). **Nie była uruchomiona na prawdziwym serwerze Apache/LiteSpeed**,
więc przy pierwszym wdrożeniu sprawdź: stronę główną, podstrony, `/admin`, zapis tekstu i wgranie zdjęcia. Reguły `.htaccess` są standardowe, ale mogą różnić się
w szczegółach między hostingami.
