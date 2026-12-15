<?php
/**
 * Wersja testowa strony (wytyczne SEO, punkt 8: bezpieczne wdrażanie zmian).
 *
 * Tryb paczki zapisuje przy budowie plik cms/mode.php: w paczce produkcyjnej array( 'staging' => false ), w paczce testowej
 * (STAGING=1 node wordpress/build-standalone.mjs) array( 'staging' => true, 'hash' => skrót hasła ).
 * Plik jest w obu paczkach, więc wgranie paczki produkcyjnej (także aktualizacji) zawsze wyłącza tryb testowy.
 *
 * Wersja testowa:
 *   - każda strona, panel i zapis wymagają hasła (formularz, potem ciasteczko na 30 dni), bez hasła: 401 i noindex,
 *   - nagłówek X-Robots-Tag: noindex i <meta name="robots" content="noindex, nofollow"> na każdej stronie,
 *   - robots.txt blokuje wszystko, bez mapy strony; bez Google Tag Managera (nie psuje statystyk),
 *   - maile z formularza mają w temacie [WERSJA TESTOWA], a na stronach jest znaczek „Wersja testowa”.
 *
 * Wersja produkcyjna pod innym adresem niż docelowy (np. kopia na adresie tymczasowym hostingu) wysyła noindex,
 * żeby Google nie zaindeksował kopii (canonical i tak wskazuje adres docelowy).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Ustawienia trybu z cms/mode.php ( [ 'staging' => bool, 'hash' => ... ] ). */
function bb_mode() {
	static $mode = null;
	if ( null === $mode ) {
		$file = __DIR__ . '/mode.php';
		$mode = is_file( $file ) ? (array) include $file : array();
	}
	return $mode;
}

/** Czy to wersja testowa strony. */
function bb_staging() {
	$mode = bb_mode();
	return ! empty( $mode['staging'] );
}

/** Wartość ciasteczka po podaniu hasła (wyliczona ze skrótu hasła, więc zmiana hasła unieważnia stare ciasteczka). */
function bb_staging_token() {
	$mode = bb_mode();
	return hash_hmac( 'sha256', 'bb-wersja-testowa', isset( $mode['hash'] ) ? (string) $mode['hash'] : '' );
}

function bb_staging_cookie_ok() {
	return isset( $_COOKIE['bb_test'] ) && is_string( $_COOKIE['bb_test'] ) && hash_equals( bb_staging_token(), $_COOKIE['bb_test'] );
}

/** Adres powrotu po wpisaniu hasła: tylko adres na tej stronie (bez //inna-domena i \), żeby formularz nie przekierowywał na obce strony. */
function bb_staging_return_to( $uri ) {
	$uri = (string) preg_replace( '/[\x00-\x1f\x7f]/', '', (string) $uri );
	return ( preg_match( '#^/(?![/\\\\])#', $uri ) && false === strpos( $uri, '\\' ) ) ? $uri : home_url( '/' );
}

/** Host żądania (małe litery, bez portu i kropki na końcu). */
function bb_request_host() {
	$host = isset( $_SERVER['HTTP_HOST'] ) ? strtolower( (string) $_SERVER['HTTP_HOST'] ) : '';
	return rtrim( (string) preg_replace( '/:\d+$/', '', $host ), '.' );
}

/** Adres lokalny (komputer, na którym sprawdza się stronę przed wgraniem). */
function bb_host_local( $host ) {
	return in_array( $host, array( 'localhost', '127.0.0.1', '[::1]', '::1' ), true ) || (bool) preg_match( '/\.(localhost|test)$/', $host );
}

/**
 * Bramka wersji testowej: wpuszcza z ciasteczkiem, przyjmuje hasło z formularza, a bez niego pokazuje formularz (401).
 * Na wersji produkcyjnej nic nie robi poza noindex dla kopii pod obcym adresem.
 */
function bb_staging_gate( $path, $method ) {
	if ( ! bb_staging() ) {
		$cfg  = function_exists( 'bb_redirect_config' ) ? bb_redirect_config() : array();
		$main = strtolower( (string) parse_url( isset( $cfg['site'] ) ? (string) $cfg['site'] : '', PHP_URL_HOST ) );
		$host = bb_request_host();
		if ( '' !== $main && '' !== $host && ! bb_host_local( $host ) && $host !== $main && $host !== ( 0 === strpos( $main, 'www.' ) ? substr( $main, 4 ) : 'www.' . $main ) ) {
			header( 'X-Robots-Tag: noindex, nofollow' );   // kopia strony pod innym adresem: poza Google
		}
		return;
	}
	header( 'X-Robots-Tag: noindex, nofollow' );
	if ( bb_staging_cookie_ok() ) {
		return;
	}
	$error = '';
	if ( 'POST' === $method && isset( $_POST['bb_test_pass'] ) && is_string( $_POST['bb_test_pass'] ) ) {
		$mode = bb_mode();
		$pass = strtoupper( (string) preg_replace( '/[^A-Za-z0-9]/', '', $_POST['bb_test_pass'] ) );
		$want = isset( $mode['hash'] ) ? (string) $mode['hash'] : '';
		if ( '' !== $want && hash_equals( $want, hash( 'sha256', implode( '-', str_split( $pass, 4 ) ) ) ) ) {
			setcookie( 'bb_test', bb_staging_token(), bb_cookie_options( time() + 30 * 86400 ) );
			header( 'Location: ' . bb_staging_return_to( isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '/' ), true, 303 );
			header( 'Cache-Control: no-store' );
			exit;
		}
		usleep( 800000 );   // spowalnia zgadywanie (hasło i tak ma 16 losowych znaków)
		$error = 'Nieprawidłowe hasło.';
	}
	http_response_code( 401 );
	header( 'Cache-Control: no-store' );
	if ( 0 === strpos( $path, '/cms-api/' ) ) {
		header( 'Content-Type: application/json; charset=UTF-8' );
		echo wp_json_encode( array( 'code' => 'bb_test', 'message' => 'Wersja testowa: najpierw wpisz hasło na stronie.' ) );
		exit;
	}
	$prod = in_array( bb_request_host(), array( 'djblazej.pl', 'www.djblazej.pl' ), true );
	header( 'Content-Type: text/html; charset=UTF-8' );
	echo '<!doctype html><html lang="pl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
		. '<meta name="robots" content="noindex, nofollow"><title>Wersja testowa</title>'
		. '<style>*{box-sizing:border-box}body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;font:17px/1.5 -apple-system,"Segoe UI",Roboto,Arial,sans-serif;background:#111;color:#fff}'
		. 'main{width:100%;max-width:400px}h1{font-size:26px;margin:0 0 8px}p{margin:0 0 18px;color:#cfcfcf}label{display:block;font-weight:600;margin:0 0 6px}'
		. 'input{width:100%;font:inherit;padding:12px 14px;border-radius:8px;border:1px solid #555;background:#1c1c1c;color:#fff;letter-spacing:.06em}'
		. 'button{margin-top:14px;width:100%;font:inherit;font-weight:600;padding:12px;border:0;border-radius:8px;background:#fff;color:#111;cursor:pointer}'
		. '.err{color:#ff8a80;margin:10px 0 0}.warn{background:#5c1a1a;border-radius:8px;padding:12px 14px;color:#fff}</style></head><body><main>'
		. '<h1>Wersja testowa</h1><p>To jest wersja testowa strony DJ Błażej Biurkowski, niewidoczna w Google. Wpisz hasło, żeby ją zobaczyć.</p>'
		. ( $prod ? '<p class="warn">Ta strona działa pod adresem docelowym, a wgrano na nią paczkę testową. Wgraj paczkę produkcyjną (djblazej-hosting-aktualizacja.zip).</p>' : '' )
		. '<form method="post"><label for="bb-test-pass">Hasło</label><input id="bb-test-pass" name="bb_test_pass" type="password" autocomplete="current-password" required autofocus>'
		. ( '' !== $error ? '<p class="err" role="alert">' . $error . '</p>' : '' )
		. '<button type="submit">Wejdź</button></form></main></body></html>';
	exit;
}

/** Znaczek „Wersja testowa” na stronach (dopisywany przed </body>). */
function bb_staging_badge( $html ) {
	// pionowa zakładka przy prawej krawędzi, w połowie wysokości: rogi ekranu zajmują pasek edytora (lewy dół),
	// pasek szkicu podstrony (prawy dół), pasek cookies i nagłówek strony
	$badge = '<div aria-hidden="true" style="position:fixed;right:0;top:50%;transform:translateY(-50%);writing-mode:vertical-rl;z-index:2147483000;'
		. 'pointer-events:none;background:#b71c1c;color:#fff;font:600 11px/1 -apple-system,\'Segoe UI\',Roboto,Arial,sans-serif;letter-spacing:.08em;'
		. 'padding:10px 5px;border-radius:8px 0 0 8px;opacity:.92">WERSJA TESTOWA</div>';
	$pos   = strripos( $html, '</body>' );
	return false === $pos ? $html : substr( $html, 0, $pos ) . $badge . substr( $html, $pos );
}
