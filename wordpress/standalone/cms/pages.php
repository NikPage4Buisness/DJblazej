<?php
/**
 * Strony serwisu i ich ustawienia SEO z panelu (/admin/seo, cms/seo-admin.php).
 *
 * Każda strona ma stały identyfikator: swój adres z projektu (np. /wedding/). Pod nim jest w szablonach (bb_page_url),
 * w datach zmian do mapy strony (bb_page_modified) i w danych SEO z budowy (cms/seo-data.php). Adres publiczny może być inny
 * (np. /wesela/), gdy zmieniono go w panelu: wtedy linki w szablonach, canonical, Open Graph, mapa strony i przekierowania
 * wskazują nowy adres, a stary przekierowuje na niego (301, cms/redirect.php).
 *
 * Ustawienia: opcja bb_seo_pages ( identyfikator => [ title, description, h1, slug, canonical, noindex, image, og ] ).
 * Puste pole oznacza wartość z projektu (tytuł i opis z pliku strony, nagłówek z szablonu, adres i obrazek z wordpress/seo.mjs;
 * /wedding/ ma w projekcie adres /wesela/).
 *
 * Oprócz stron z projektu są podstrony utworzone w panelu (/admin/podstrony, cms/custom-pages.php): ich identyfikatorem jest adres
 * nadany przy tworzeniu, a szablonem theme/page-custom.php. Dane SEO stron (nazwa, tytuł i opis domyślny, usługa) daje bb_page_meta.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Szablony stron: identyfikator => plik szablonu (bez .php) w folderze theme/. Strony z projektu (cms/routes.php z budowy paczki)
 * i podstrony z panelu (szablon page-custom; strona z projektu ma pierwszeństwo, gdyby miała ten sam adres). $reset po zapisie.
 */
function bb_routes( $reset = false ) {
	static $routes = null;
	if ( null === $routes || $reset ) {
		$file   = __DIR__ . '/routes.php';
		$routes = is_file( $file ) ? (array) include $file : array(
			'/'                                       => 'front-page',
			'/eventy/'                                => 'page-eventy',
			'/studniowki/'                            => 'page-studniowki',
			'/wedding/'                               => 'page-wedding',
			'/referencje-dj-blazej/'                  => 'page-referencje-dj-blazej',
			'/polityka-prywatnosci-i-plikow-cookies/' => 'page-polityka-prywatnosci-i-plikow-cookies',
		);
		if ( function_exists( 'bb_custom_pages' ) && is_file( get_theme_file_path( 'page-custom.php' ) ) ) {
			foreach ( array_keys( bb_custom_pages() ) as $id ) {
				if ( ! isset( $routes[ $id ] ) ) {
					$routes[ $id ] = 'page-custom';
				}
			}
		}
	}
	return $routes;
}

/**
 * Dane SEO strony: title i description (domyślne), name (nazwa w okruszkach i panelu), h1, service (usługa do danych
 * strukturalnych), image (obrazek podglądu z projektu); strony z projektu z cms/seo-data.php, podstrony z panelu z ich treści.
 */
function bb_page_meta( $id ) {
	$data = function_exists( 'bb_seo_data' ) ? bb_seo_data() : array();
	if ( isset( $data['pages'][ $id ] ) && is_array( $data['pages'][ $id ] ) ) {
		return $data['pages'][ $id ];
	}
	$p = function_exists( 'bb_custom_page' ) ? bb_custom_page( $id ) : null;
	return null !== $p ? bb_cp_meta_for( $id, $p ) : array();
}

/** Puste ustawienia strony (wszystko z projektu). */
function bb_page_blank() {
	return array(
		'title'       => '',
		'description' => '',
		'h1'          => '',
		'slug'        => '',
		'canonical'   => '',
		'noindex'     => false,
		'image'       => 0,
		'og'          => null,
	);
}

/** Ustawienia SEO wszystkich stron (identyfikator => ustawienia), odczytane raz na żądanie; $reset po zapisie. */
function bb_page_settings( $reset = false ) {
	static $all = null;
	if ( null === $all || $reset ) {
		$raw = get_option( 'bb_seo_pages', array() );
		$raw = is_array( $raw ) ? $raw : array();
		$all = array();
		foreach ( array_keys( bb_routes() ) as $id ) {
			$s = isset( $raw[ $id ] ) && is_array( $raw[ $id ] ) ? $raw[ $id ] : array();
			$p = bb_page_blank();
			foreach ( array( 'title', 'description', 'h1', 'slug', 'canonical' ) as $k ) {
				$p[ $k ] = isset( $s[ $k ] ) && is_string( $s[ $k ] ) ? $s[ $k ] : '';
			}
			$p['noindex'] = ! empty( $s['noindex'] );
			$p['image']   = isset( $s['image'] ) ? (int) $s['image'] : 0;
			if ( isset( $s['og']['f'] ) && is_string( $s['og']['f'] ) && '' !== $s['og']['f'] ) {
				$p['og'] = array(
					'f' => $s['og']['f'],
					'w' => isset( $s['og']['w'] ) ? (int) $s['og']['w'] : 0,
					'h' => isset( $s['og']['h'] ) ? (int) $s['og']['h'] : 0,
				);
			}
			$all[ $id ] = $p;
		}
	}
	return $all;
}

/** Jedno ustawienie strony (null, gdy nie ma takiej strony). */
function bb_page_setting( $id, $key ) {
	$all = bb_page_settings();
	return isset( $all[ $id ] ) && array_key_exists( $key, $all[ $id ] ) ? $all[ $id ][ $key ] : null;
}

/** Adresy zajęte przez samą stronę (panel, zapis z edytora, pliki), których nie mogą przejąć podstrony ani przekierowania. */
function bb_path_reserved( $path ) {
	$first = strtolower( (string) strtok( ltrim( (string) $path, '/' ), '/' ) );
	return in_array( $first, array( 'admin', 'cms-api', 'cms', 'theme', 'uploads', 'data', 'stopka', 'index.php', 'sitemap.xml', 'robots.txt', 'favicon.ico' ), true );
}

/** Poprawny adres podstrony: /slowo/ albo /slowo/drugie/ (małe litery bez polskich znaków, cyfry, pojedyncze myślniki). */
function bb_page_slug_valid( $slug ) {
	return 1 === preg_match( '#^/[a-z0-9]+(?:-[a-z0-9]+)*(?:/[a-z0-9]+(?:-[a-z0-9]+)*)*/$#', (string) $slug ) && ! bb_path_reserved( $slug );
}

/** Adres strony z projektu: slug z wordpress/seo.mjs (np. /wesela/ dla /wedding/) albo sam identyfikator. */
function bb_page_slug_default( $id ) {
	$data = function_exists( 'bb_seo_data' ) ? bb_seo_data() : array();
	$slug = isset( $data['pages'][ $id ]['slug'] ) ? (string) $data['pages'][ $id ]['slug'] : '';
	return ( '/' !== $id && '' !== $slug && bb_page_slug_valid( $slug ) ) ? $slug : (string) $id;
}

/** Publiczny adres strony (np. /wesela/): z panelu, a gdy tam pusty, z projektu. Strona główna ma zawsze /. */
function bb_page_slug( $id ) {
	$slug = (string) bb_page_setting( $id, 'slug' );
	return ( '/' !== $id && '' !== $slug && bb_page_slug_valid( $slug ) ) ? $slug : bb_page_slug_default( $id );
}

/** Identyfikator => publiczny adres, dla wszystkich stron. */
function bb_page_slugs() {
	$out = array();
	foreach ( array_keys( bb_routes() ) as $id ) {
		$out[ $id ] = bb_page_slug( $id );
	}
	return $out;
}

/** Identyfikator strony, która jest pod danym adresem publicznym (albo null). */
function bb_page_by_slug( $path ) {
	$id = array_search( (string) $path, bb_page_slugs(), true );
	return false === $id ? null : (string) $id;
}

/** Bieżący adres strony o danym identyfikatorze, z kotwicą (np. bb_page_url( '/#kontakt' )); inne ścieżki bez zmian. */
function bb_page_url( $path ) {
	$path = (string) $path;
	$hash = '';
	$pos  = strpos( $path, '#' );
	if ( false !== $pos ) {
		$hash = substr( $path, $pos );
		$path = substr( $path, 0, $pos );
	}
	if ( '' === $path ) {
		$path = '/';
	}
	$routes = bb_routes();
	return home_url( isset( $routes[ $path ] ) ? bb_page_slug( $path ) : $path ) . $hash;
}

/** Pełny adres strony (https://domena/adres/). */
function bb_page_full_url( $id ) {
	return bb_seo_url( bb_page_slug( $id ) );
}

/** Adres kanoniczny strony: wpisany w panelu albo jej własny pełny adres. */
function bb_page_canonical( $id ) {
	$c = (string) bb_page_setting( $id, 'canonical' );
	return '' !== $c ? $c : bb_page_full_url( $id );
}

/** Czy strona ma trafić do wyszukiwarek (bez noindex z panelu i z własnym adresem kanonicznym). */
function bb_page_indexable( $id ) {
	return ! bb_page_setting( $id, 'noindex' ) && bb_page_canonical( $id ) === bb_page_full_url( $id );
}

/* ---------- funkcje szablonów (zastępują wersje domyślne z theme/inc/seo-fields.php) ---------- */

function bb_page_title( $default ) {
	$t = (string) bb_page_setting( bb_current_route(), 'title' );
	return '' !== $t ? $t : $default;
}

function bb_page_description( $default ) {
	$t = (string) bb_page_setting( bb_current_route(), 'description' );
	return '' !== $t ? $t : $default;
}

/** Osobny nagłówek H1 z panelu dla bieżącej strony ('' = nagłówkiem jest napis z projektu). */
function bb_h1_text() {
	return (string) bb_page_setting( bb_current_route(), 'h1' );
}

function bb_h1_tag() {
	return '' !== bb_h1_text() ? 'p' : 'h1';
}

function bb_h1_extra() {
	$t = bb_h1_text();
	if ( '' !== $t ) {
		echo '<h1 class="seo-h1">' . esc_html( $t ) . '</h1>';
	}
}
