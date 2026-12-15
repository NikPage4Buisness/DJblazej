<?php
/**
 * Przekierowania 301: ze starych adresów na nowe oraz z wariantu domeny (www) na docelowy.
 *
 * Skąd biorą się przekierowania (kolejność sprawdzania, pierwsze pasujące wygrywa; strona pod danym adresem zawsze ma pierwszeństwo):
 *   1. przekierowania z panelu (/admin/przekierowania, opcja bb_redirects: items), także dodane same po zmianie adresu strony,
 *   2. dawny adres strony, której adres zmieniono w panelu (np. /wedding/ po zmianie na /wesela/),
 *   3. lista ze starej strony na WordPressie (cms/redirects.php z wordpress/redirects.mjs), bez wpisów wyłączonych w panelu (bb_redirects: off),
 *   4. reguły dla całych grup adresów (tagi, kategorie, kanały RSS, dawne zdjęcia).
 * Cel jest zawsze rozwiązywany do końca (bb_redirect_resolve): przekierowanie prowadzi od razu na stronę docelową, bez łańcuchów,
 * a cel wskazujący stronę, której adres się zmienił, prowadzi na jej nowy adres.
 *
 * Funkcje są czyste (nic nie wysyłają), żeby dało się je sprawdzić testami; wysyła je index.php.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function bb_redirect_config() {
	static $cfg = null;
	if ( null === $cfg ) {
		$file = __DIR__ . '/redirects.php';
		$cfg  = is_file( $file ) ? (array) include $file : array();
	}
	return $cfg;
}

/** Postać ścieżki do porównań: małe litery, bez podwójnych ukośników, z ukośnikiem na końcu (poza plikami z kropką). */
function bb_redirect_key( $path ) {
	$path = strtolower( (string) $path );
	$path = preg_replace( '#/{2,}#', '/', $path );
	if ( '' === $path || '/' !== $path[0] ) {
		$path = '/' . $path;
	}
	$last = substr( $path, (int) strrpos( $path, '/' ) + 1 );
	if ( '' !== $last && false === strpos( $last, '.' ) ) {
		$path .= '/';
	}
	return $path;
}

/** Cel z listy ze starej strony (wpis albo reguła) dla adresu, bez uwzględniania panelu; null, gdy adres nie jest na liście. */
function bb_redirect_old( $path ) {
	$cfg = bb_redirect_config();
	$key = bb_redirect_key( $path );
	if ( isset( $cfg['exact'][ $key ] ) ) {
		return (string) $cfg['exact'][ $key ];
	}
	foreach ( isset( $cfg['rules'] ) ? (array) $cfg['rules'] : array() as $rule ) {
		if ( isset( $rule[0], $rule[1] ) && 1 === preg_match( $rule[0], $key ) ) {
			return (string) $rule[1];
		}
	}
	return null;
}

/** Przekierowania z panelu: [ items => [ stary adres => [ from, to, auto, time ] ], off => [ stary adres => true ] ]. */
function bb_redirects_custom( $set = null ) {
	if ( is_array( $set ) ) {
		$GLOBALS['bb_redirects_custom'] = $set;   // sprawdzenie zmian przed zapisem (np. czy nie powstaje pętla)
		return $set;
	}
	if ( isset( $GLOBALS['bb_redirects_custom'] ) && is_array( $GLOBALS['bb_redirects_custom'] ) ) {
		return $GLOBALS['bb_redirects_custom'];
	}
	$raw   = function_exists( 'get_option' ) ? get_option( 'bb_redirects', array() ) : array();
	$items = array();
	$off   = array();
	foreach ( isset( $raw['items'] ) && is_array( $raw['items'] ) ? $raw['items'] : array() as $it ) {
		if ( is_array( $it ) && isset( $it['from'], $it['to'] ) && is_string( $it['from'] ) && is_string( $it['to'] ) && '' !== $it['to'] ) {
			$key           = bb_redirect_key( $it['from'] );
			$items[ $key ] = array(
				'from' => $key,
				'to'   => $it['to'],
				'auto' => ! empty( $it['auto'] ),
				'time' => isset( $it['time'] ) ? (int) $it['time'] : 0,
			);
		}
	}
	foreach ( isset( $raw['off'] ) && is_array( $raw['off'] ) ? $raw['off'] : array() as $k ) {
		if ( is_string( $k ) ) {
			$off[ bb_redirect_key( $k ) ] = true;
		}
	}
	$GLOBALS['bb_redirects_custom'] = array(
		'items' => $items,
		'off'   => $off,
	);
	return $GLOBALS['bb_redirects_custom'];
}

/** Szkic podstrony z panelu oglądany przez odwiedzającego: dla przekierowań tak, jakby tej strony nie było (cms/custom-pages.php). */
function bb_redirect_hidden( $id ) {
	return function_exists( 'bb_cp_hidden' ) && bb_cp_hidden( $id );
}

/** Po zapisie w panelu: następne odczyty biorą przekierowania z pliku danych. */
function bb_redirects_reset() {
	unset( $GLOBALS['bb_redirects_custom'] );
}

/**
 * Cel przekierowania dla adresu (ścieżka strony, z kotwicą albo bez, albo pełny adres) albo null.
 * Nie sprawdza stron: o tym, że strona pod danym adresem ma pierwszeństwo, decyduje index.php (strony są sprawdzane wcześniej).
 */
function bb_redirect_lookup( $path ) {
	$key    = bb_redirect_key( $path );
	$custom = bb_redirects_custom();
	if ( isset( $custom['items'][ $key ] ) ) {
		return $custom['items'][ $key ]['to'];
	}
	if ( function_exists( 'bb_routes' ) ) {
		$routes = bb_routes();
		if ( isset( $routes[ $key ] ) && bb_page_slug( $key ) !== $key && ! bb_redirect_hidden( $key ) ) {
			return $key;   // dawny adres strony, której adres zmieniono: na jej nowy adres
		}
	}
	$cfg = bb_redirect_config();
	if ( isset( $cfg['exact'][ $key ] ) ) {
		return isset( $custom['off'][ $key ] ) ? null : (string) $cfg['exact'][ $key ];
	}
	foreach ( isset( $cfg['rules'] ) ? (array) $cfg['rules'] : array() as $rule ) {
		if ( isset( $rule[0], $rule[1] ) && 1 === preg_match( $rule[0], $key ) ) {
			return (string) $rule[1];
		}
	}
	return null;
}

/** Ścieżka (z kotwicą) dla pełnego adresu na tej stronie (adres strony z budowy albo bieżąca domena); null dla adresu zewnętrznego. */
function bb_redirect_local( $url ) {
	$host = strtolower( (string) parse_url( (string) $url, PHP_URL_HOST ) );
	if ( '' === $host ) {
		return null;
	}
	$cfg   = bb_redirect_config();
	$hosts = array();
	foreach ( array( isset( $cfg['site'] ) ? (string) parse_url( (string) $cfg['site'], PHP_URL_HOST ) : '', isset( $_SERVER['HTTP_HOST'] ) ? preg_replace( '/:\d+$/', '', (string) $_SERVER['HTTP_HOST'] ) : '' ) as $h ) {
		$h = strtolower( (string) $h );
		if ( '' !== $h ) {
			$hosts[] = $h;
			$hosts[] = 0 === strpos( $h, 'www.' ) ? substr( $h, 4 ) : 'www.' . $h;
		}
	}
	if ( ! in_array( $host, $hosts, true ) ) {
		return null;
	}
	$path = (string) parse_url( (string) $url, PHP_URL_PATH );
	$base = function_exists( 'bb_base_path' ) ? bb_base_path() : '';
	if ( '' !== $base && 0 === strpos( $path, $base . '/' ) ) {
		$path = substr( $path, strlen( $base ) );
	}
	$frag = (string) parse_url( (string) $url, PHP_URL_FRAGMENT );
	return ( '' === $path ? '/' : $path ) . ( '' !== $frag ? '#' . $frag : '' );
}

/**
 * Ostateczny cel przekierowania (bez łańcuchów): ścieżka strony z kotwicą (np. /wesela/ albo /#kontakt) albo pełny adres zewnętrzny.
 * Cel wskazujący stronę (jej dawny albo bieżący adres) prowadzi na jej bieżący adres, a cel, który sam jest przekierowany, prowadzi dalej.
 * null, gdy przekierowania tworzą pętlę.
 */
function bb_redirect_resolve( $to ) {
	$to   = (string) $to;
	$seen = array();
	for ( $i = 0; $i < 16; $i++ ) {
		if ( preg_match( '#^https?://#i', $to ) ) {
			$local = bb_redirect_local( $to );
			if ( null === $local ) {
				return $to;
			}
			$to = $local;
		}
		$hash = '';
		$path = $to;
		$pos  = strpos( $to, '#' );
		if ( false !== $pos ) {
			$hash = substr( $to, $pos );
			$path = substr( $to, 0, $pos );
		}
		if ( '' === $path ) {
			$path = '/';
		}
		if ( function_exists( 'bb_routes' ) ) {
			$page = bb_page_by_slug( $path );
			if ( null !== $page && ! bb_redirect_hidden( $page ) ) {
				return $path . $hash;
			}
			$routes = bb_routes();
			if ( isset( $routes[ $path ] ) && ! bb_redirect_hidden( $path ) ) {
				return bb_page_slug( $path ) . $hash;
			}
		}
		$key = bb_redirect_key( $path );
		if ( isset( $seen[ $key ] ) ) {
			return null;
		}
		$seen[ $key ] = true;
		$next         = bb_redirect_lookup( $path );
		if ( null === $next ) {
			return $path . $hash;   // adres spoza list (np. mapa strony albo plik): bez zmian
		}
		/* kotwica: z celu, a gdy cel jej nie ma, z wcześniejszego kroku */
		$to = ( '' !== $hash && false === strpos( $next, '#' ) && ! preg_match( '#^https?://#i', $next ) ) ? $next . $hash : $next;
	}
	return null;
}

/** Pełny adres przekierowania dla rozwiązanego celu; parametry (np. utm_source) przechodzą na adres na tej stronie. */
function bb_redirect_url( $final, $query = '' ) {
	if ( preg_match( '#^https?://#i', (string) $final ) ) {
		return (string) $final;
	}
	$hash = '';
	$path = (string) $final;
	$pos  = strpos( $path, '#' );
	if ( false !== $pos ) {
		$hash = substr( $path, $pos );
		$path = substr( $path, 0, $pos );
	}
	return home_url( '' === $path ? '/' : $path ) . (string) $query . $hash;
}

/** Pełny adres na docelowej domenie, gdy żądanie przyszło na jej drugi wariant (www albo bez www); w innym razie null. */
function bb_redirect_host( $host, $uri ) {
	$cfg  = bb_redirect_config();
	$site = isset( $cfg['site'] ) ? rtrim( (string) $cfg['site'], '/' ) : '';
	$main = strtolower( (string) parse_url( $site, PHP_URL_HOST ) );
	if ( '' === $main ) {
		return null;
	}
	$alt  = ( 0 === strpos( $main, 'www.' ) ) ? substr( $main, 4 ) : 'www.' . $main;
	$host = strtolower( (string) preg_replace( '/:\d+$/', '', (string) $host ) );
	if ( $host !== $alt ) {
		return null;
	}
	$uri = (string) preg_replace( '/[\x00-\x1f\x7f]/', '', (string) $uri );
	if ( '' === $uri || '/' !== $uri[0] ) {
		$uri = '/';
	}
	return $site . $uri;
}

function bb_redirect_send( $url ) {
	header( 'Location: ' . $url, true, 301 );
	header( 'Cache-Control: public, max-age=3600' );
	exit;
}
