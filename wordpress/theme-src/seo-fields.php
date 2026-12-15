<?php
/**
 * Pola SEO stron w szablonach: tytuł, opis, nagłówek H1 i adresy podstron.
 *
 * Szablony (build-theme.mjs) wypisują:
 *   <title> przez bb_page_title( 'domyślny tytuł' ), opis przez bb_page_description( 'domyślny opis' ),
 *   linki do podstron przez bb_page_url( '/wedding/' ) (stały identyfikator strony => jej bieżący adres),
 *   główny nagłówek jako <h1> albo, gdy w panelu wpisano osobny H1, jako zwykły ozdobny napis z H1 nad nim (bb_h1_tag, bb_h1_extra).
 *
 * Tutaj są wersje domyślne (WordPress: zawsze tekst z projektu i adres WordPressa). Wersja na zwykły hosting ma własne,
 * z ustawieniami z panelu /admin/seo (cms/pages.php), i jest wczytywana wcześniej, więc te definicje są wtedy pomijane.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'bb_page_url' ) ) {
	/** Adres strony o danym identyfikatorze (ścieżka z projektu, np. /wedding/ albo /#kontakt). */
	function bb_page_url( $path ) {
		return home_url( $path );
	}
}

if ( ! function_exists( 'bb_page_title' ) ) {
	function bb_page_title( $default ) {
		return $default;
	}
}

if ( ! function_exists( 'bb_page_description' ) ) {
	function bb_page_description( $default ) {
		return $default;
	}
}

if ( ! function_exists( 'bb_h1_tag' ) ) {
	/** Znacznik głównego nagłówka strony: h1, a gdy w panelu jest osobny H1, zwykły akapit (napis zostaje ozdobnym tytułem). */
	function bb_h1_tag() {
		return 'h1';
	}
}

if ( ! function_exists( 'bb_h1_extra' ) ) {
	/** Osobny nagłówek H1 z panelu (wypisywany nad ozdobnym tytułem). */
	function bb_h1_extra() {
	}
}
