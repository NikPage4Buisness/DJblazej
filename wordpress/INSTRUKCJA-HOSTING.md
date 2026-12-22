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

Wersja testowa na subdomenę (z hasłem, bez indeksowania) ma osobne paczki w `wordpress/dist/wersja-testowa/`: opis w „Wersja testowa na subdomenie”.
Paczki stamtąd nigdy nie trafiają na djblazej.pl.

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
   W katalogu mają się znaleźć: `index.php`, `.htaccess`, `robots.txt`, `favicon.ico`, `cms/`, `theme/`, `stopka/`, `data/`, `uploads/`.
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
- **GTM wczytuje się z opóźnieniem**: 3 s po wczytaniu strony albo wcześniej, przy pierwszym przewinięciu, dotknięciu, kliknięciu lub klawiszu. Zgody i zdarzenia
  z tego czasu czekają w kolejce `dataLayer` i GTM przetwarza je po wczytaniu, więc nic nie ginie. Skutek dla statystyk: wizyta krótsza niż ok. 3 s,
  w której nikt nie ruszył strony, nie trafia do GA4 (liczba sesji i współczynnik odrzuceń mogą się nieco zmienić względem danych sprzed wdrożenia).
  Opóźnienie ustawia się w `cms/seo.php` (funkcja `bb_seo_gtm_head`, wartość 3000 ms).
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

- strona wesel: ma adres `/wesela/` (wytyczne SEO, punkt 4), a adres z projektu `/wedding/` przekierowuje na niego. W plikach projektu ta strona nadal nazywa się `/wedding/`
  (folder `wedding/`, ustawienia w panelu), adres publiczny ustawia `slug` w `wordpress/seo.mjs`. Wszystkie wpisy niżej prowadzą od razu na `/wesela/`, bez pośredniego `/wedding/`,
- strony: `/oferta-weselna/` → `/wesela/`, `/oferta-studniowkowa/` → `/studniowki/`, `/oferta-eventy/` → `/eventy/`, `/portfolio-zdjecia/` i `/portfolio-video/` → `/#portfolio`, `/kontak-dj-blazej/` → `/#kontakt`, `/oferta-2/` → `/#oferta`; strony `/referencje-dj-blazej/` i `/polityka-prywatnosci-i-plikow-cookies/` istnieją w nowym serwisie pod tym samym adresem, więc nie potrzebują przekierowania,
- wpisy starego bloga: wesela → `/wesela/`, imprezy → `/eventy/`, studniówki → `/studniowki/` (adres `/eventy/` jest taki sam jak nowa strona i działa sam),
- kategorie i tagi: według tematu (80 tagów → wesele, 23 → eventy, 8 → studniówki, 18 ogólnych → strona główna),
- stare mapy witryny (`/sitemap_index.xml` itd.) → `/sitemap.xml`; `/sitemap.xml` zostaje tym samym adresem, który stara strona podawała w `robots.txt`, więc Search Console go nie zgubi,
- adresy z wytycznych SEO: `/oferta/`, `/portfolio/`, `/aktualnosci/` → `/`; `/kontakt/` → `/#kontakt`; `/the-gentleman/`, `/saksofonista-na-przyjeciu-weselnym/`, `/duet-saksofonistek/`,
  `/profesjonalny-dj-weselu/`, `/atrakcje-na-weselach/pierwszy-taniec/` → `/wesela/`; `/monika-pawel/` → `/referencje-dj-blazej/`,
- pliki starej strony `/wp-content/uploads/...` (stare zdjęcia, do których mogą prowadzić linki z zewnątrz) → `/`.

Każde przekierowanie prowadzi od razu do strony docelowej (bez łańcuchów). Działa to w `index.php` (nie w `.htaccess`), więc nie zależy od ustawień serwera.
Parametry z adresu (np. `?utm_source=fb`) przechodzą na adres docelowy, żeby statystyki kampanii się nie gubiły (poza przekierowaniem na inną stronę internetową).
Adres strony bez ukośnika na końcu (np. `/eventy?utm_source=fb`) przekierowuje na `/eventy/?utm_source=fb` razem z parametrami, a `/index.php` na `/` (żeby strona główna nie miała drugiego adresu w Google).
Żeby zmienić listę na stałe, edytuj `wordpress/redirects.mjs` i zbuduj paczkę ponownie: skrypt budujący sprawdza, że każdy cel istnieje w nowym serwisie.
Własne przekierowania, zmianę celu wpisu z tej listy i jego wyłączenie klient robi sam w panelu: `/admin` → **Przekierowania** (opis niżej, w „Panel SEO stron i przekierowania”).

Do tego paczka przekierowuje wariant domeny z `www` na adres docelowy (`SITE_URL`, domyślnie `https://djblazej.pl`), a `.htaccess` wymusza `https`.
Po wdrożeniu Google potrzebuje kilku tygodni na przeniesienie pozycji i w tym czasie wahania w wynikach są normalne. W Search Console warto wejść w „Mapy witryn” i podać `sitemap.xml`.

## Codzienna edycja (dla klienta)

Wchodzi na swoją stronę, loguje się pod `/admin` (hasło zapamiętuje przeglądarka) i klika czerwony przycisk. Dalej tak samo jak w WordPressie
(opis w `INSTRUKCJA.md`, etapy 2 do 4): teksty klika i pisze, zdjęcia i linki zmienia po kliknięciu, a portfolio układa w oknie „Galeria”.
Różnice względem WordPressa:

- „Wybierz z biblioteki mediów” pokazuje listę zdjęć wgranych wcześniej przez edytor (nie ma całej biblioteki WordPressa).
- Po zalogowaniu cała galeria portfolio jest w kodzie strony (okno „Galeria” widzi wszystkie zdjęcia). Odwiedzający dostają w kodzie tylko 12 pierwszych,
  a resztę strona dokłada po „Pokaż więcej” albo filtrze. Na ekranie wygląda to tak samo, różnica jest tylko w szybkości.
- Przy przycisku jest **„Wyloguj”**.
- Pod `/admin` są: zmiana hasła, **Zapytania z formularza** (kopie zapytań z ostatnich 90 dni i e-mail testowy), **Podstrony** (nowe podstrony z szablonu, opis niżej), **FAQ nad stopką** (pytania i odpowiedzi, opis niżej),
  **SEO stron** (tytuły, opisy, H1, adresy stron, obrazki podglądu linku), **Przekierowania** i **Historia zmian**.
  Przed każdym zapisem strona zapamiętuje poprzedni stan treści i ustawień SEO (60 ostatnich zapisów) i można do niego wrócić jednym kliknięciem.
- **Nazwy plików zdjęć** (wytyczne SEO, punkt 11): zdjęcie wgrane w edytorze, w panelu podstron albo w panelu SEO dostaje nazwę z nazwy pliku z komputera
  (małe litery, bez polskich znaków, słowa rozdzielone myślnikami), np. `Pierwszy taniec Ani i Tomka.JPG` → `pierwszy-taniec-ani-i-tomka.webp`
  oraz mniejsze wersje `-1024.webp` i `-400.webp`. Nazwy z aparatu i telefonu nic nie mówią (`IMG_1234`, `DSC_0042`, `PXL_...`, `WhatsApp Image ...`,
  `Zrzut ekranu ...`, `pobrane`), więc takie zdjęcie dostaje nazwę od strony, na której je wgrano: `wesela-dj-blazej.webp`, a na stronie głównej
  `dj-blazej-biurkowski.webp`. Zajęta nazwa dostaje `-2`, `-3` itd. Obrazek podglądu linku z panelu SEO nazywa się np. `wesele-w-palacu-1200x630.jpg`.
  Najlepiej więc przed wgraniem nazwać plik na komputerze tym, co jest na zdjęciu. Zdjęcia wgrane wcześniej zachowują swoje nazwy.

## Aktualizacja strony (nowa wersja projektu)

1. Zbuduj paczkę: `node wordpress/build-standalone.mjs`.
   **Przed wgraniem porównaj pliki na serwerze z repozytorium** (`theme/`, `cms/`, `index.php`, `.htaccess`): jeśli ktoś zmienił coś ręcznie na serwerze
   (np. dopisał kod GTM do szablonu), aktualizacja to nadpisze. Takie zmiany trzeba najpierw przenieść do projektu (GTM jest już w `wordpress/seo.mjs`).
2. Wgraj zawartość `djblazej-hosting-aktualizacja.zip` na hosting **z nadpisaniem** istniejących plików. Ta paczka celowo nie ma folderów `data/` i `uploads/`,
   więc zmiany klienta (teksty, zdjęcia, galerie, konto) zostają. Paczki zapisują uprawnienia 755 dla folderów i 644 dla plików; foldery z `777` na serwerze (z wcześniejszego wgrania) warto ręcznie zmienić na 755 i sprawdzić zapis w edytorze.
3. Po aktualizacji odśwież stronę z Ctrl+F5. Jeśli w nowej wersji zmieniły się teksty w projekcie, zmiany klienta dla tych tekstów mogą przestać obowiązywać
   (klucz tekstu zależy od jego treści domyślnej), dlatego po wdrożeniu teksty zmienia klient w edytorze, a my zmieniamy kod i wygląd.

## Kontrola paczki produkcyjnej (przed każdą publikacją)

Budowanie paczki dla djblazej.pl samo sprawdza rzeczy, które po pomyłce mogłyby wyrzucić stronę z Google (wytyczne SEO, punkt 8). Na końcu wypisuje
„Kontrola paczki produkcyjnej: OK (...)”. Jeśli coś się nie zgadza, budowanie przerywa się z opisem błędu i **paczka nie powstaje**:

| Sprawdzenie | Gdy się nie zgadza |
| --- | --- |
| adres strony to `https://djblazej.pl` (albo `www`) | błąd z podpowiedzią, jak zbudować wersję testową; celowo inny adres: `ALLOW_OTHER_SITE=1` |
| żadna strona nie ma w HTML `noindex` | błąd z listą stron; celowo ukryta strona (szkic): `ALLOW_NOINDEX=1` |
| `robots.txt` zezwala na wszystko i wskazuje mapę strony, `.htaccess` bez nagłówka `X-Robots-Tag`, `cms/mode.php` w trybie produkcyjnym | błąd (to znaczy, że do paczki trafiło coś z wersji testowej) |
| są wszystkie przekierowania 301 opublikowane wcześniej (lista w `wordpress/redirects-lock.txt`, teraz 58) | błąd z listą brakujących adresów; celowe usunięcie: `ALLOW_REDIRECT_REMOVAL=1` |
| Google Tag Manager i dane SEO z właściwym adresem strony | błąd |

`wordpress/redirects-lock.txt` jest w repozytorium i aktualizuje się sam przy budowaniu paczki produkcyjnej, gdy przybędzie przekierowań (zmianę widać w commicie).
Flag `ALLOW_...` używaj tylko świadomie, jednorazowo, przy jednym budowaniu (w PowerShellu: `$env:ALLOW_NOINDEX='1'; node wordpress/build-standalone.mjs`,
potem `Remove-Item Env:ALLOW_NOINDEX`).

Przy aktualizacji paczką produkcyjną plik `cms/mode.php` zawsze wraca do trybu produkcyjnego, więc nawet pomyłkowo wgrana wcześniej wersja testowa przestaje blokować stronę.

## Wersja testowa na subdomenie (hasło, bez indeksowania)

Do pokazania zmian klientowi albo osobie od SEO przed publikacją. Wersja testowa to ta sama strona z edytorem, ale:

- przed wejściem prosi o **hasło** (jedno dla wszystkich, w formacie `XXXX-XXXX-XXXX-XXXX`, przeglądarka pamięta je 30 dni); bez hasła nie otworzy się żadna
  strona, panel ani mapa strony. Pliki zdjęć, stylów i skryptów serwer podaje bez hasła (tylko pod dokładnym adresem pliku), ale też z `noindex`,
- każda strona i plik ma `noindex, nofollow` (znacznik w HTML i nagłówek `X-Robots-Tag`), a `robots.txt` blokuje wszystko (`Disallow: /`), więc nawet gdy ktoś
  wklei link, Google jej nie zaindeksuje,
- nie ma Google Tag Managera (testy nie psują statystyk), a e-maile z formularza mają w temacie `[WERSJA TESTOWA]`,
- przy prawej krawędzi każdej strony jest czerwona zakładka „WERSJA TESTOWA” (nie zasłania przycisków edytora ani paska cookies).

**Raz, w panelu SEOHOST:** dodaj subdomenę `test.djblazej.pl` (osobny katalog, nie katalog głównej strony) i włącz dla niej certyfikat SSL (Let's Encrypt).

**Budowanie** (z głównego folderu projektu):

```powershell
$env:STAGING='1'; $env:SITE_URL='https://test.djblazej.pl'; node wordpress/build-standalone.mjs; Remove-Item Env:STAGING, Env:SITE_URL
```

Wynik jest osobno, w `wordpress/dist/wersja-testowa/`: `djblazej-TEST-hosting.zip` (pierwsze wgranie), `djblazej-TEST-aktualizacja.zip` (kolejne),
`KOD-INSTALACYJNY.txt` (konto edytora na wersji testowej) i `HASLO-WERSJI-TESTOWEJ.txt` (hasło dla oglądających; to samo przy kolejnych budowaniach,
nowe po usunięciu pliku). Wersja testowa bez subdomeny albo z adresem `djblazej.pl` się nie zbuduje.

**Wgrywanie:** zawartość `djblazej-TEST-...zip` tylko do katalogu subdomeny `test.djblazej.pl`. **Nigdy nie wgrywaj paczek z folderu `wersja-testowa` na djblazej.pl**
(zablokowałyby stronę hasłem i noindexem). Na djblazej.pl idą wyłącznie `djblazej-hosting.zip` i `djblazej-hosting-aktualizacja.zip` z `wordpress/dist/`.
Hasło przekazuj osobno (nie w tym samym mailu co link).

**Lista przed publikacją na djblazej.pl:**

1. Zmiany obejrzane i zaakceptowane na `test.djblazej.pl`.
2. Paczka produkcyjna zbudowana bez flag `STAGING` i `SITE_URL` (albo z `SITE_URL=https://djblazej.pl`), z „Kontrola paczki produkcyjnej: OK” na końcu.
3. Wgrana `djblazej-hosting-aktualizacja.zip` z `wordpress/dist/` (nie z `wersja-testowa/`).
4. Po wgraniu: `https://djblazej.pl/robots.txt` ma `Allow: /` i adres mapy, strona otwiera się bez hasła, w kodzie strony nie ma `noindex`
   (Ctrl+U i szukaj „noindex”), a stary adres z listy przekierowań (np. `/oferta-weselna/`) przenosi na nową stronę.

## Mapa strony (sitemap.xml) i robots.txt

`robots.txt` (wskazuje mapę) powstaje przy budowaniu paczki, a mapę strony `/sitemap.xml` (lista stron do zaindeksowania z datami ostatnich zmian) tworzy na bieżąco `index.php`.
Stary plik `sitemap.xml` z poprzednich wersji paczki można usunąć z serwera (`.htaccess` i tak kieruje ten adres do `index.php`).

- Data zmiany strony (`lastmod`) to późniejsza z dwóch: ostatni commit z plikiem tej strony w repozytorium (a gdy plik ma niezapisane zmiany: czas budowania paczki)
  albo ostatni zapis w edytorze, który zmienił coś na tej stronie (tekst, zdjęcie, link, galeria). Tekst wspólny dla kilku stron (np. menu) oznacza zmianę na każdej z nich,
  a zapis bez zmiany treści nie zmienia daty. Przywrócenie wersji z historii zmian też ustawia datę stronom, których dotyczy.
- Adres w mapie to domyślnie `https://djblazej.pl`. Inny (np. z `www`) ustawia się przy budowaniu paczki:
  `SITE_URL=https://www.djblazej.pl node wordpress/build-standalone.mjs` (w PowerShellu: `$env:SITE_URL='https://www.djblazej.pl'; node wordpress/build-standalone.mjs`).
  Adres musi być taki, pod jakim strona naprawdę działa (z `www` albo bez, z `https`).
- Do mapy trafiają tylko strony bez `<meta name="robots" content="noindex">` i opublikowane podstrony z panelu (szkice nie). Podstrony oznaczone jako szkic (noindex) są pomijane, a skrypt wypisuje je po budowaniu.
  Po akceptacji treści wystarczy usunąć tę linię z HTML i zbudować paczkę jeszcze raz: podstrona sama pojawi się w mapie.
  Mapa pomija też strony ukryte w panelu (`/admin` → SEO stron → „Ukryj stronę przed wyszukiwarkami”) i strony z innym adresem kanonicznym, a po zmianie adresu strony w panelu podaje nowy adres.
- Po wdrożeniu na docelową domenę: w Google Search Console dodaj usługę dla domeny, wejdź w „Mapy witryn” i wpisz `sitemap.xml`.
- Panel `/admin` ma własny `noindex`, więc nie trafia do wyszukiwarki (nie blokujemy go w `robots.txt`, żeby wyszukiwarka mogła ten znacznik odczytać).

## SEO: canonical, podgląd w mediach społecznościowych, dane strukturalne, szybkość

Ustawienia są w `wordpress/seo.mjs` (dane firmy, identyfikator GTM, obrazki podglądu i nazwy usług), a tytuły i opisy stron w `<title>` i `<meta name="description">` plików HTML
(klient może je nadpisać w panelu, opis niżej). Przy budowaniu paczki trafiają do `cms/seo-data.php`, a `cms/seo.php` wstawia je do każdej strony:

- **canonical** z adresem strony (bez parametrów typu `?utm_source`), więc wszystkie warianty adresu liczą się w Google jako jedna strona,
- **Open Graph i Twitter** (tytuł, opis, obrazek 1200 × 630, ten sam na wszystkich stronach: połowa twarzy, monogram i nazwa jak w hero; plik `assets/og/dj-blazej-biurkowski.jpg`, albo własny z panelu): ładny podgląd linku na Facebooku, Messengerze, WhatsAppie i w innych serwisach,
- **dane strukturalne JSON-LD**: firma (EntertainmentBusiness: nazwa, adres w Sochaczewie, obszar Warszawa i województwo mazowieckie, telefon, e-mail, logo,
  profile społecznościowe) na każdej stronie, WebSite na stronie głównej, Service na stronach Wesela, Eventy i Studniówki (i podstronach z panelu typu „Usługa”) oraz okruszki (BreadcrumbList:
  Strona główna → podstrona) na każdej podstronie. Bez ocen gwiazdkowych: Google nie pokazuje ich dla opinii wystawianych sobie samemu na własnej stronie,
- **Google Tag Manager** w nagłówku i zaraz po `<body>` (opis zgód wyżej, w „Zgoda na cookies”). Inny kontener: `GTM_ID=GTM-XXXX node wordpress/build-standalone.mjs`,
  bez GTM: `GTM_ID= node wordpress/build-standalone.mjs`.

Szybkość i porządek:

- czcionki Montserrat i Lora są na serwerze strony (`assets/fonts/`, tylko znaki łacińskie z polskimi), bez pobierania z Google Fonts; główna czcionka jest wczytywana z wyprzedzeniem,
- `css/style.css` w paczce jest zminifikowany (ok. 30% mniej), a style i skrypty mają w adresie wersję pliku (`?v=...`), więc przeglądarka trzyma je rok i pobiera nowe tylko po zmianie,
- ikona strony (`favicon.ico`, ikony 192 px i Apple), opisy logo i przycisków galerii dla czytników ekranu, w stopce każdej strony dane firmy (NAP) i linki do trzech usług,
- `.htaccess`: kompresja, pamięć podręczna, nagłówki bezpieczeństwa (`X-Content-Type-Options`, `Referrer-Policy`, `X-Frame-Options`) i HSTS (przeglądarka przez rok łączy się tylko przez https),
- **lżejsza galeria**: w kodzie strony jest tylko 12 pierwszych zdjęć portfolio (strona główna i podstrony). Pozostałe serwer wysyła w `<template>`,
  więc przeglądarka nie buduje ich i nie pobiera zdjęć, dopóki ktoś nie kliknie „Pokaż więcej” albo filtra. Strona główna ma przez to ok. 440 elementów zamiast ok. 1 130.
  Zalogowany edytor widzi od razu całą galerię (okno „Galeria” i podmiana zdjęć działają jak wcześniej),
- **mniejsze zdjęcia na telefonie**: kafelki portfolio mają miniatury 480 px (`assets/portfolio/small/`), zdjęcia z biblioteki rozmiar 400 px, a duże zdjęcia
  podstron (karuzela Eventy, sale, scena, telewizory na Weselach), postać w hero i portret „O mnie” mają warianty 360-1360 px. Przeglądarka sama wybiera
  rozmiar pasujący do ekranu (`srcset`), powiększenie zawsze pokazuje pełne zdjęcie. Zdjęcie podmienione przez klienta w edytorze ma jeden rozmiar,
- **pierwszy ekran ma pierwszeństwo**: zdjęcia 2 i 3 w tle nagłówka podstron pobierają się 1,5 s po wczytaniu strony (przenikanie zaczyna się w tym samym
  momencie co wcześniej), wstęgi w tle „O mnie” dopiero, gdy sekcja zbliża się do ekranu, a polskie litery są w małych plikach czcionek (13-17 KB zamiast do 75 KB),
- **Google Tag Manager (ok. 200 KB) wczytuje się z opóźnieniem** (opis w „Zgoda na cookies”). Odchudzenie kontenera (usunięcie zbędnych tagów) zostaje po stronie
  osoby od SEO (wytyczne, punkt 7.3),
- **LCP na telefonie** (wytyczne, punkt 7: główne zdjęcie ma się pokazać w mniej niż 2,5 s). Na starcie strona pobiera tylko to, co widać na pierwszym ekranie:
  telewizory w „W roli Eksperta” na Weselach mają wersje 400 px (11-17 KB zamiast 25-40 KB), karuzela na Eventach pobiera najpierw 3 widoczne zdjęcia,
  a 4 z tyłu bryły dopiero, gdy karuzela zbliża się do ekranu, przy pierwszym dotknięciu albo 3 s po wczytaniu strony (obrót i tak pokazuje je po kilku sekundach),
  a ruchome smugi światła w tle karuzeli ruszają sekundę po wczytaniu strony (wcześniej rysowały się od pierwszej klatki, bo ich skraj widać na telefonie).
  Wypróbowane i odrzucone: `content-visibility` na sekcjach podstron (w pomiarach na zmianę z tą samą paczką bez tej reguły nie przyspieszało, a dwie podstrony
  zwalniało o ok. 0,15 s).

Wyniki Lighthouse (telefon, łącze symulowane jak w PageSpeed Insights, mediany pomiarów na lokalnym serwerze testowym): Wesela 98, LCP ok. 2,4 s
(wcześniej 2,9 s), Studniówki 97-99, LCP 2,1-2,5 s, strona główna 94-95, LCP 2,6-2,7 s (bez zmian w tym kroku), Eventy 93-97, LCP 2,6-3,2 s
(najcięższa podstrona: karuzela 3D i efekty świetlne; zejście wyraźnie niżej wymagałoby zmiany wyglądu tej sekcji). Lokalny serwer testowy obsługuje jedno żądanie naraz, a pomiary wahają się o kilka dziesiątych sekundy, więc **miarodajny jest pomiar po wdrożeniu**:
[PageSpeed Insights](https://pagespeed.web.dev/) dla `https://djblazej.pl/`, `/wesela/`, `/eventy/` i `/studniowki/`, zakładka „Na komórce”, najlepiej 2-3 razy.
Dane od prawdziwych użytkowników (sekcja „Sprawdź, jak działa strona u Twoich użytkowników” i raport „Podstawowe wskaźniki internetowe” w Search Console)
pojawiają się po ok. 28 dniach ruchu.

Obrazek podglądu (`assets/og/dj-blazej-biurkowski.jpg`, wspólny dla wszystkich stron, także podstron z panelu) i ikony (`assets/icons/`) są w repozytorium.
Tekst na obrazku jest w pliku źródłowym `wordpress/og/dj-blazej-biurkowski.html` (po zmianie zrób z niego zrzut 1200 × 630 i zapisz jako JPG). Zdjęcie na stronie i obrazek podglądu linku to dwie osobne rzeczy:
osobny obrazek dla jednej strony klient ustawia w panelu (`/admin` → SEO stron → „Obrazek podglądu linku”).
**Dane strukturalne (wytyczne, punkt 9)** są sprawdzone lokalnie na wszystkich stronach serwisu i na przykładowych podstronach z panelu (usługa z FAQ i poradnik):
poprawny JSON, wymagane pola Google dla firmy, usługi, okruszków, artykułu i FAQ, dane zgodne z tym, co widać na stronie (adres, telefon, e-mail w stopce
i w polityce prywatności, nazwy i adresy w okruszkach, pytania i odpowiedzi), bez ocen gwiazdkowych. Oficjalne narzędzia potrzebują publicznego adresu, więc
**po wdrożeniu** sprawdź:

- [Test wyników z elementami rozszerzonymi](https://search.google.com/test/rich-results): strona główna, `/wesela/` i jedna podstrona z panelu z FAQ
  (oczekiwane: „Elementy menu nawigacyjnego” i ewentualnie „Najczęstsze pytania”, bez błędów; ostrzeżenia o polach opcjonalnych są w porządku),
- [Schema Markup Validator](https://validator.schema.org/): te same adresy, zero błędów,
- [Sharing Debugger Facebooka](https://developers.facebook.com/tools/debug/) dla podglądu linku.

Wersji testowej nie da się tak sprawdzić (hasło i `noindex`): w razie potrzeby kod strony (Ctrl+U) można wkleić w zakładce „Kod” obu narzędzi.

## Panel SEO stron i przekierowania

**`/admin` → SEO stron**: lista stron z tytułem, długością opisu i oznaczeniami (ukryta, własny H1, zmieniony adres, własny obrazek). Po kliknięciu „Edytuj”:

- **Tytuł strony (title)** i **Opis (meta description)**: tekst w wynikach Google. Licznik znaków (zalecane ok. 60 i ok. 155) i podgląd wyniku wyszukiwania zmieniają się
  w trakcie pisania. Puste pole oznacza tekst z projektu (widać go jako podpowiedź). Ten sam tytuł i opis trafiają do podglądu linku (Open Graph).
- **Nagłówek H1**: puste pole zostawia jako H1 duży napis na górze strony (np. „WEDDING”). Wpisany tekst (np. „DJ na wesele w Krakowie i Małopolsce”) pojawia się nad dużym
  napisem małymi wersalikami jako H1, a duży napis zostaje ozdobnym tytułem (`<p>`, wygląd bez zmian). Na stronie jest zawsze dokładnie jeden H1.
- **Adres strony**: np. `/dj-na-wesele/` zamiast `/wesela/` (małe litery, cyfry, myślniki; polskie znaki i spacje zamieniają się same). Po zapisie strona działa pod nowym adresem,
  stary przekierowuje na nowy (301), a linki w menu, stopkach, przyciskach, mapie strony, canonical i Open Graph zmieniają się same. Przekierowania ze starej strony
  (np. `/oferta-weselna/`) też prowadzą od razu pod nowy adres. Przy kolejnej zmianie poprzedni adres dostaje przekierowanie automatycznie (widać je w „Przekierowaniach”).
  Nazwa w menu i okruszkach się nie zmienia (to tekst w edytorze). Adresu strony głównej nie da się zmienić, a zajęte adresy (`/admin/`, `/uploads/` itp. i adresy innych stron) są odrzucane.
  Adres zmienia się rzadko: Google przenosi pozycję na nowy adres w kilka tygodni.
- **Adres kanoniczny (canonical)**: zostaw pusty (strona wskazuje samą siebie). Inny adres tylko dla strony, która jest kopią innej; taka strona wypada z mapy strony.
- **Ukryj stronę przed wyszukiwarkami (noindex)**: strona działa, ale dostaje `<meta name="robots" content="noindex, follow">` i znika z mapy strony.
- **Obrazek podglądu linku**: nowy plik albo zdjęcie wgrane wcześniej przez edytor. Panel przycina je do 1200 × 630 px (środek kadru, trochę powyżej środka) i zapisuje
  w `uploads/og/`. Mniejsze niż 600 px szerokości dostaje ostrzeżenie. „Obrazek z projektu strony” wraca do wspólnego obrazka z `assets/og/`.
  Facebook pamięta stary podgląd: po zmianie wklej adres strony w Sharing Debuggerze i kliknij „Pobierz ponownie”.
- **Przywróć ustawienia z projektu**: czyści wszystkie pola strony (także adres, wtedy strona wraca pod adres z projektu, a ostatni adres przekierowuje na niego).

**`/admin` → Przekierowania**:

- **Dodaj przekierowanie**: stary adres (np. `/stara-podstrona/`, wystarczy część po domenie) i nowy: strona serwisu (`/eventy/`, `/#kontakt`, podpowiedzi w polu)
  albo pełny adres innej strony (`https://...`). Przy zapisie panel sprawdza, czy cel istnieje i czy nie powstaje pętla. Przekierowanie do strony serwisu idzie za nią,
  gdy zmieni się jej adres. Ukośnik na końcu i wielkość liter nie mają znaczenia.
- **Twoje przekierowania**: lista z przyciskami „Zmień” i „Usuń”. Oznaczenie „cel nie istnieje” pojawia się, gdy wpis prowadzi do usuniętego wpisu albo pliku.
- **Ze starej strony**: 51 wpisów z `wordpress/redirects.mjs`. „Zmień” tworzy własny wpis o tym samym starym adresie (ma pierwszeństwo; po jego usunięciu wraca wpis z listy),
  „Wyłącz” sprawia, że adres pokazuje stronę 404.
- **Reguły dla grup adresów** (tagi i kategorie starego bloga, stare zdjęcia): tylko do wglądu, zmienia się je w projekcie.
- Gdy pod adresem jest strona, strona ma pierwszeństwo przed przekierowaniem (panel nie pozwala dodać takiego wpisu, a zmiana adresu strony na adres z listy usuwa ten wpis).

Ustawienia są w `data/options.php` (opcje `bb_seo_pages` i `bb_redirects`) i trafiają do historii zmian jak treści z edytora. Zmiana tytułu, opisu, H1 albo adresu ustawia stronie datę zmiany w mapie strony.

## Nowe podstrony (panel `/admin` → Podstrony)

Klient sam dodaje podstrony usług (np. „DJ na wesele Warszawa”) i poradniki, bez programisty. Każda podstrona powstaje z szablonu podstrony Wesela:
ten sam nagłówek i menu, na dole zawsze formularz „Zapytaj o dostępność terminu” z przyciskami e-mail i telefon, „Zobacz też” i stopka.
Treść strony jest w kodzie HTML od razu (bez doczytywania skryptem), więc Google widzi całość.

**Nowa podstrona**: nazwa, adres i rodzaj. Adres to małe litery, cyfry i myślniki z ukośnikiem na końcu (np. `/dj-na-wesele-warszawa/`); polskie znaki i spacje
zamieniają się same, a zajęte adresy (inne strony, `/admin/` itp.) są odrzucane. Rodzaj ustala startowy układ sekcji i dane strukturalne:

| Rodzaj | Sekcje na start | Dane dla Google |
| --- | --- | --- |
| Usługa (oferta) | szkic strony, galeria, opinie, pytania i odpowiedzi | Service (nazwa z H1) |
| Poradnik (artykuł) | szkic strony, pytania i odpowiedzi | Article z datą publikacji i zmiany |
| Inna | szkic strony | tylko okruszki |

Nowa podstrona to **szkic**: widzi ją tylko zalogowany (z paskiem „Szkic: odwiedzający jeszcze nie widzą tej podstrony” i linkiem do edycji), ma `noindex` i nie ma jej w menu ani w mapie strony.
Odwiedzający pod tym adresem dostają 404, a gdy adres był dotąd przekierowaniem (np. stary adres z WordPressa), przekierowanie działa dalej aż do publikacji.
Po zmianie stanu na **Opublikowana** strona działa dla wszystkich, ma pierwszeństwo przed przekierowaniem z tego adresu i trafia do mapy strony (z datą ostatniej zmiany).

**Edycja podstrony** (formularz po kliknięciu „Edytuj”; „Zapisz i zobacz” otwiera stronę po zapisie):

- **Stan i miejsce w menu**: szkic albo opublikowana; link w menu „Oferta” i w stopce, tylko w stopce albo bez linku (wtedy prowadzą do niej linki z innych podstron).
  Krótka nazwa do menu i stopki: najlepiej jedno, dwa słowa. Gdy w menu są dodatkowe pozycje, menu podstron ma na każdej szerokości ekranu dwa rzędy
  (u góry logo, „Strona główna”, „Referencje”, „Kontakt”, niżej pozycje oferty); długa nazwa łamie się w swojej pozycji, nie rozpycha strony.
- **Strona nadrzędna** (np. Wesela): okruszki „Strona główna / Wesela / Nazwa” na stronie i w danych dla Google. Podstrona z własnymi podstronami nie może mieć nadrzędnej (najwyżej dwa poziomy).
- **Nagłówek strony**: H1 (jeden na stronie; długi tekst sam dostaje mniejszą czcionkę), wstęp pod nim, zdjęcie główne w tle z opisem ALT (nowy plik albo zdjęcie z biblioteki)
  albo nagłówek bez zdjęcia, rodzaj wydarzenia wybrany na start w formularzu zapytania.
- **Sekcje**: każda ma nagłówek H2 (z niego powstaje kotwica, np. `[cennik](#cennik)`), strzałki do zmiany kolejności i usuwanie. Nową sekcję dodaje się na dole („Dodaj sekcję”)
  albo w dowolnym miejscu: między sekcjami jest przerywana linia z przyciskiem **„+ Wstaw sekcję tutaj”**, który rozwija wybór rodzaju sekcji.
  - *Szkic strony* (domyślny pierwszy układ każdej nowej podstrony): kratka 24 kolumn, na której zaznacza się **obszary na tekst i na zdjęcia**. Przeciągnięcie myszką (albo palcem)
    po wolnych kratkach tworzy obszar wybranego rodzaju (przełącznik „Zaznaczam: obszar tekstu / obszar zdjęcia”), samo kliknięcie wolnego miejsca tworzy obszar o domyślnym rozmiarze
    (tekst 12 na 5 kratek, zdjęcie 10 na 10). Obszar przesuwa się przeciągając, a **powiększa i pomniejsza uchwytami w rogach** (albo strzałkami: strzałki przesuwają,
    Shift ze strzałkami zmienia rozmiar; można też wpisać liczby w „Położenie i rozmiar”). Obszary nie nachodzą na siebie. Kliknięcie obszaru otwiera jego pola obok szkicu:
    - *obszar tekstu*: tekst z tym samym formatowaniem co zwykła sekcja tekstu, czcionki strony (tekst w kroju do czytania, „Nagłówek” i „Duży nagłówek” w kroju nagłówków)
      i **rozmiar czcionki**: Mały, Normalny, Duży, Nagłówek, Duży nagłówek;
    - *obszar zdjęcia*: zdjęcie z komputera albo z biblioteki, opis ALT, **obramowanie** (bez ramki oraz trzy rodzaje: cienka ramka z odstępem, passe-partout z cieniem, zaokrąglona
      czyli owal albo koło), dopasowanie (wypełnij okno albo pokaż całe zdjęcie) i kadr (suwaki: które miejsce zdjęcia zostaje w oknie).
    Na stronie obszary stoją dokładnie tak jak na szkicu (wiersze rosną razem z tekstem, więc długi tekst nigdy nie wychodzi poza obszar), a **na telefonie (do 760 px)
    układają się jeden pod drugim, od góry do dołu**. Puste obszary (tekst bez treści, zdjęcie bez pliku) nie są pokazywane. Opis strony w Google bierze pierwszy tekst ze szkicu.
    Bez JavaScriptu każdy obszar ma pola z liczbami i przyciski „Dodaj obszar tekstu / zdjęcia”, więc panel działa też bez skryptu. Najwyżej 60 obszarów w jednym szkicu.
  - *Tekst*: pusty wiersz zaczyna nowy akapit, `### Podtytuł` to nagłówek H3, `- pozycja` lista punktowana, `1. pozycja` lista numerowana, `**ważne**` pogrubienie,
    `[tekst linku](/eventy/)` link do podstrony, `[zadzwoń](tel:+48502169499)`, `[napisz](mailto:...)`, `[Instagram](https://...)` (inna strona otwiera się w nowej karcie).
    Ściąga jest w formularzu („Jak formatować tekst”). Link do podstrony, której adres się później zmieni, sam prowadzi pod nowy adres. Inny kod HTML jest pokazywany jako zwykły tekst.
  - *Galeria zdjęć* (jedna na stronie): zdjęcia z komputera (kilka naraz) albo z biblioteki, opis ALT przy każdym zdjęciu (puste pole jest oznaczone „brak”,
    a na stronie dostaje opis „Nazwa, zdjęcie N”), kolejność strzałkami. Odwiedzający dostają 12 pierwszych zdjęć, resztę po „Pokaż więcej zdjęć” (jak na Weselach).
  - *Opinie z Referencji*: zaznacza się wybrane opinie z listy 58 opinii strony Referencje; pod nimi link „Wszystkie opinie”.
  - *Pytania i odpowiedzi (FAQ)*: pary pytanie i odpowiedź (odpowiedź z tym samym formatowaniem co tekst). Odpowiedzi są w kodzie strony (zwinięte tylko wizualnie),
    a Google dostaje je też jako dane FAQPage.
- Limity: 100 podstron, 30 sekcji na podstronie, 60 obszarów w szkicu, 120 zdjęć w galerii, 40 pytań.

**SEO podstrony**: tytuł „Nazwa | DJ Błażej Biurkowski” i opis ze wstępu (albo z pierwszego tekstu, ok. 155 znaków) powstają same. Zmienia się je, razem z adresem
i obrazkiem podglądu linku, w `/admin` → **SEO stron** (podstrona ma tam oznaczenie „podstrona z panelu”, a jej H1 zmienia się w formularzu podstrony).
Zmiana adresu działa jak przy innych stronach: stary adres przekierowuje (301) na nowy, a linki w menu i treści zmieniają się same.

**Usunięcie podstrony** (przycisk na dole formularza, z potwierdzeniem): strona znika z menu i mapy strony. Jeśli była kiedyś opublikowana, jej adres przekierowuje (301)
na stronę nadrzędną albo na stronę główną, a przekierowania, które do niej prowadziły, dostają ten sam nowy cel. Szkic, który nigdy nie był opublikowany, po prostu znika.
Podstrony, ich treść i ustawienia są w `data/options.php` (opcja `bb_custom_pages`) i trafiają do historii zmian, więc usuniętą podstronę można przywrócić w „Historii zmian”.

Szybkość: podstrona używa tych samych stylów i skryptów co Wesela (bez dodatkowych plików), zdjęcie główne ma warianty rozmiarów i pierwszeństwo pobierania,
a zdjęcia galerii doczytują się przy przewijaniu.

## FAQ nad stopką (panel `/admin` → FAQ nad stopką)

Najczęstsze pytania z odpowiedziami pokazują się **na każdej stronie**: na stronie głównej w sekcji Kontakt tuż nad stopką, na podstronach (także w polityce prywatności i na podstronach dodanych w panelu) na końcu strony, pod formularzem zapytania.
Pytania rozwijają się po kliknięciu, a odpowiedzi są w kodzie strony, więc widzi je też Google. Pytania są wspólne dla wszystkich stron.
- Dopóki nikt nie zapisze FAQ w panelu, sekcja jest **ukryta na wszystkich stronach**, a w panelu czekają **cztery pytania przykładowe** (termin, rodzaje wydarzeń, obszar działania, nagłośnienie). Klient przegląda je i poprawia, zaznacza „Pokazuj sekcję FAQ na stronie” i zapisuje: dopiero wtedy FAQ pojawia się nad stopką.
- W panelu: poprawa każdego pytania i odpowiedzi, przyciski „↑ Wyżej” i „↓ Niżej” (kolejność na stronie), „Usuń pytanie” (z potwierdzeniem), puste pole „Nowe pytanie” na końcu listy i przycisk „Zapisz i dodaj kolejne”.
  Każde pytanie potrzebuje odpowiedzi (i odwrotnie), pusty zestaw pól jest pomijany. Można też zmienić nagłówek sekcji (domyślnie „Najczęstsze pytania”) albo odznaczyć „Pokazuj sekcję FAQ na stronie”, żeby schować ją na wszystkich stronach bez kasowania pytań.
- Odpowiedź ma to samo lekkie formatowanie co sekcje podstron z panelu: pusty wiersz to nowy akapit, `- pozycja` lista, `**ważne**` pogrubienie, `[tekst](adres)` link (ściąga „Jak formatować tekst” jest w formularzu). Inny kod HTML jest pokazywany jako zwykły tekst.
- Limity: 40 pytań, pytanie do 300 znaków, odpowiedź do 4000 znaków, nagłówek do 80 znaków.
- Dla zalogowanego pod FAQ na stronie jest link „Edytuj pytania i odpowiedzi w panelu” (odwiedzający go nie widzą).
- Dane są w `data/options.php` (opcja `bb_faq`) i trafiają do historii zmian, więc poprzednią wersję FAQ można przywrócić w „Historii zmian”. Zapis pustej listy chowa sekcję i nie przywraca pytań przykładowych (bez zapisu FAQ jest ukryte, z pytaniami przykładowymi w panelu).
- Jeśli podstrona z panelu ma własną sekcję pytań, jej nagłówek („Najczęstsze pytania”) może się powtórzyć z nagłówkiem FAQ ze stopki. Wtedy zmień nagłówek jednego z nich (FAQ ze stopki w panelu FAQ, pytania podstrony w jej sekcji).
- Dane strukturalne FAQPage dla Google dotyczą tylko pytań z sekcji podstrony z panelu; FAQ ze stopki ich nie dodaje (jest taki sam na każdej stronie, a Google ogranicza rozszerzone wyniki z pytaniami).

## Formularz „Zapytaj o dostępność terminu”

Formularz jest na stronie głównej (sekcja Kontakt, zamiast dawnego okna kontaktowego) i na dole stron Wesela, Eventy, Studniówki i podstron dodanych w panelu. Przyciski „Zarezerwuj już dziś!”,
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

Wystarczy skopiować dwa foldery: **`data/`** (treści, ustawienia SEO i przekierowania, konto, historia zmian, zapytania z formularza) i **`uploads/`** (wgrane zdjęcia i obrazki podglądu linku). Reszta to kod, który zawsze można wgrać ponownie.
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
- Panel SEO i przekierowań: tylko po zalogowaniu, każdy zapis z tokenem sesji, wpisane teksty i adresy zabezpieczone przed wstrzyknięciem kodu, adresy stron i przekierowań
  nie mogą przejąć panelu ani plików strony, a przekierowania nie mogą tworzyć pętli.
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
| Strona zniknęła z Google albo z mapy strony | `/admin` → SEO stron: czy nie ma oznaczenia „ukryta (noindex)” albo „inny canonical” |
| Po zmianie adresu strony Facebook pokazuje stary podgląd | Sharing Debugger Facebooka → „Pobierz ponownie” |
| Zapytania z formularza nie przychodzą e-mailem | `/admin` → „Zapytania z formularza”: są tam z dopiskiem „e-mail nie wyszedł”? Wtedy e-mail testowy i poczta w panelu hostingu (funkcja `mail()`, folder spam, skrzynka `formularz@djblazej.pl`) |
| Wynik PageSpeed niższy niż w opisie wyżej | pierwszy pomiar po wdrożeniu bywa gorszy (pusta pamięć serwera), zmierz 2-3 razy; sprawdź, czy hosting kompresuje (w PageSpeed brak uwagi „Włącz kompresję tekstu”); GTM nie wlicza się do pomiaru, bo wczytuje się dopiero po 3 s |

## Co jest sprawdzone, a czego nie

Cała warstwa została uruchomiona w prawdziwym PHP 8.3 (w node, ten sam kod co na hostingu) i przetestowana end-to-end (strony, logowanie, zabezpieczenia,
zapis treści, wgrywanie i przetwarzanie zdjęć z obrotem EXIF, galerie, historia, hasło, wylogowanie, formularz zapytania, panel SEO stron ze zmianą adresu i obrazkami
podglądu, panel przekierowań, podstrony z panelu (tworzenie, szkic, publikacja, sekcje, menu, mapa strony, usuwanie), galeria z 12 zdjęciami na start i mniejszymi wariantami zdjęć, z pomiarem Lighthouse na telefon przed zmianami i po nich, nazwy wgrywanych plików, wersja testowa z hasłem i noindexem, kontrola paczki produkcyjnej (także celowo zepsute paczki), dane strukturalne na wszystkich stronach, a w przeglądarce karuzela, smugi i przewijanie do formularza). **Nie była uruchomiona na prawdziwym serwerze Apache/LiteSpeed**,
więc przy pierwszym wdrożeniu sprawdź: stronę główną, podstrony, `/admin`, zapis tekstu i wgranie zdjęcia. Reguły `.htaccess` są standardowe, ale mogą różnić się
w szczegółach między hostingami.

## Stopka mailowa

Po wgraniu paczki jest pod adresem `https://djblazej.pl/stopka/`. Są tam dwie wersje tej samej krótkiej stopki (jasna i ciemna), przyciski „Kopiuj stopkę” i „Kopiuj kod HTML” oraz instrukcja dla Gmaila, Outlooka, Apple Mail i iPhone'a. Strony nie ma w menu ani w Google. Folderu `stopka/img/` nie należy usuwać ani zmieniać nazw plików: obrazki z niego wczytują się w każdym wysłanym mailu. Żeby zmienić dane w stopce, trzeba poprawić `stopka/dj/index.html` w repozytorium, zbudować paczkę i wgrać aktualizację, a potem skopiować stopkę w programie pocztowym od nowa.
