<?php
/**
 * Strona DJ Błażej Biurkowski na zwykłym hostingu PHP (bez WordPressa), z edycją na stronie.
 *
 * Ten plik obsługuje wszystkie adresy, które nie są istniejącymi plikami (patrz .htaccess):
 *   /, /eventy/, /studniowki/, /wesela/ (w projekcie /wedding/),
 *   /referencje-dj-blazej/, /polityka-prywatnosci-i-plikow-cookies/   strony (szablony z theme/; adres podstrony można zmienić
 *                                           w panelu /admin/seo, cms/pages.php)
 *   podstrony utworzone w panelu            /admin/podstrony (cms/custom-pages.php, szablon theme/page-custom.php)
 *   stare adresy                            przekierowanie 301 na odpowiednik (cms/redirect.php: panel /admin/przekierowania,
 *                                           dawne adresy stron i lista ze starej strony z wordpress/redirects.mjs)
 *   /index.php                              przekierowanie 301 na / (bez duplikatu strony głównej)
 *   /sitemap.xml                            mapa strony z datami ostatnich zmian (cms/seo.php)
 *   /admin                                  konto: logowanie, hasło, historia zmian, SEO stron, przekierowania, zapytania
 *   /cms-api/...                            zapis zmian z edytora i formularz zapytania
 * Zdjęcia, style i skrypty (theme/, uploads/) serwer wysyła bezpośrednio.
 * Wersja testowa (paczka STAGING=1): wszystko powyżej dopiero po wpisaniu hasła, z noindex (cms/staging.php).
 */

define( 'ABSPATH', __DIR__ . '/' );

require __DIR__ . '/cms/compat.php';

/** Czas ostatniej zmiany treści lub motywu (dla nagłówka Last-Modified: odwiedzający dostają 304, gdy nic się nie zmieniło). */
function bb_last_modified() {
	$time = 0;
	foreach ( array_merge( array( bb_data_path( 'options' ) ), (array) glob( __DIR__ . '/theme/*.php' ), (array) glob( __DIR__ . '/theme/inc/*' ) ) as $f ) {
		if ( is_file( $f ) ) {
			$time = max( $time, (int) filemtime( $f ) );
		}
	}
	return $time;
}

function bb_render_page( $template ) {
	bb_load_theme();
	header( 'Content-Type: text/html; charset=UTF-8' );
	header( 'X-Content-Type-Options: nosniff' );
	if ( bb_session() ) {
		header( 'Cache-Control: no-store' );   // zalogowany widzi zawsze aktualną stronę z edytorem
	} else {
		$modified = bb_last_modified();
		header( 'Cache-Control: public, max-age=0, must-revalidate' );
		if ( $modified ) {
			header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s', $modified ) . ' GMT' );
			if ( isset( $_SERVER['HTTP_IF_MODIFIED_SINCE'] ) && (int) strtotime( (string) $_SERVER['HTTP_IF_MODIFIED_SINCE'] ) >= $modified ) {
				http_response_code( 304 );
				return;
			}
		}
	}
	if ( bb_staging() ) {
		ob_start( 'bb_staging_badge' );   // znaczek „Wersja testowa”
	}
	include __DIR__ . '/theme/' . $template . '.php';
}

function bb_not_found() {
	http_response_code( 404 );
	header( 'Content-Type: text/html; charset=UTF-8' );
	echo '<!doctype html><html lang="pl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">'
		. '<title>Nie znaleziono strony</title><style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;font:18px/1.5 -apple-system,"Segoe UI",Roboto,Arial,sans-serif;background:#111;color:#fff;text-align:center}a{color:#fff}</style></head>'
		. '<body><div><h1>Nie znaleziono strony</h1><p><a href="' . htmlspecialchars( home_url( '/' ), ENT_QUOTES, 'UTF-8' ) . '">Wróć na stronę główną</a></p></div></body></html>';
}

function bb_run() {
	$path   = bb_request_path();
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : 'GET';

	// wersja testowa: hasło i noindex; wersja produkcyjna pod obcym adresem: noindex (cms/staging.php)
	bb_staging_gate( $path, $method );

	// drugi wariant domeny (www albo bez www) kierujemy na docelową; tylko zwykłe odczyty (przekierowanie zapisu zgubiłoby dane)
	if ( ( 'GET' === $method || 'HEAD' === $method ) && 0 !== strpos( $path, '/cms-api/' ) ) {
		$to = bb_redirect_host( isset( $_SERVER['HTTP_HOST'] ) ? $_SERVER['HTTP_HOST'] : '', isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '/' );
		if ( null !== $to ) {
			bb_redirect_send( $to );
		}
	}

	$read  = ( 'GET' === $method || 'HEAD' === $method );
	$uri   = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '/';
	$query = (string) parse_url( $uri, PHP_URL_QUERY );
	$query = '' !== $query ? '?' . preg_replace( '/[\x00-\x1f\x7f]/', '', $query ) : '';

	// /index.php pokazywał pełną stronę główną pod drugim adresem (duplikat w Google): 301 na adres główny
	if ( $read && bb_base_path() . '/index.php' === (string) parse_url( $uri, PHP_URL_PATH ) ) {
		bb_redirect_send( home_url( '/' ) . $query );
	}
	// mapa strony z datami zmian (cms/seo.php)
	if ( $read && '/sitemap.xml' === $path ) {
		bb_seo_sitemap();
		exit;
	}

	if ( 0 === strpos( $path, '/cms-api/' ) ) {
		bb_rest_dispatch( substr( $path, 9 ) );
		exit;
	}
	if ( '/admin' === rtrim( $path, '/' ) || 0 === strpos( $path, '/admin/' ) ) {
		bb_admin( $path );
		exit;
	}

	// strona pod bieżącym adresem (adres podstrony może być zmieniony w panelu): strona ma pierwszeństwo przed przekierowaniami
	// szkic podstrony z panelu widzi tylko zalogowany; odwiedzający dostaje to, co było pod tym adresem wcześniej (przekierowanie albo 404)
	$routes = bb_routes();
	$id     = bb_page_by_slug( $path );
	if ( null !== $id && bb_cp_hidden( $id ) ) {
		$id = null;
	}
	if ( null !== $id ) {
		$GLOBALS['bb_route'] = $id;   // identyfikator strony: dla tytułu, canonical, Open Graph i danych strukturalnych (cms/seo.php)
		bb_render_page( $routes[ $id ] );
		return;
	}
	// adres bez ukośnika na końcu (np. /eventy) przekierowujemy na właściwy, z parametrami (np. utm_source), żeby pomiar ich nie zgubił
	if ( null !== bb_page_by_slug( $path . '/' ) && ! bb_cp_hidden( (string) bb_page_by_slug( $path . '/' ) ) ) {
		bb_redirect_send( home_url( $path . '/' ) . $query );
	}
	// stary adres (z panelu, dawny adres strony albo z poprzedniej strony na WordPressie): 301 od razu na stronę docelową,
	// z parametrami, żeby zachować pozycje w Google i pomiar kampanii
	$to = bb_redirect_lookup( $path );
	if ( null !== $to ) {
		$final = bb_redirect_resolve( $to );
		if ( null !== $final ) {
			bb_redirect_send( bb_redirect_url( $final, $query ) );
		}
	}
	bb_not_found();
}

bb_run();
