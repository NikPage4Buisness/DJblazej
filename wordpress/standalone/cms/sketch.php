<?php
/**
 * Szkic strony: sekcja podstrony z panelu, w której klient zaznacza obszary na tekst i na zdjęcia, a potem je wypełnia
 * (edytor: cms/sketch-admin.php, bloki podstron: cms/custom-pages.php).
 *
 * Układ to siatka 24 kolumn. Obszar (komórka) ma kolumnę i wiersz początkowy oraz szerokość i wysokość w polach siatki
 * (pole jest kwadratem o boku 1/24 szerokości sekcji), więc szkic wygląda tak samo na każdym ekranie komputera. Obszary się nie
 * nakładają (nakładający się trafia pod ten, na który wchodził). Na telefonie (do 760 px) obszary układają się jeden pod drugim
 * w kolejności od góry do dołu. Wiersze rosną razem z tekstem, więc długi tekst nigdy nie wychodzi poza obszar.
 *
 *   tekst  : treść z lekkim formatowaniem (cms/custom-pages.php, bb_cp_markup) w czcionkach strony, rozmiar s, m, l, h, hh
 *   zdjęcie: zdjęcie z biblioteki z opisem ALT, ramką (none, line, mat, round), dopasowaniem (cover, contain) i kadrem (ox, oy)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BB_SK_COLS', 24 );
define( 'BB_SK_ROWS', 120 );
define( 'BB_SK_MAX', 60 );

/** Rozmiary czcionki obszaru tekstu: klucz => nazwa w panelu (dwa największe to nagłówki w kroju nagłówków strony). */
function bb_sk_sizes() {
	return array(
		's'  => 'Mały',
		'm'  => 'Normalny',
		'l'  => 'Duży',
		'h'  => 'Nagłówek',
		'hh' => 'Duży nagłówek',
	);
}

/** Rodzaje obramowania zdjęcia: klucz => nazwa w panelu. */
function bb_sk_frames() {
	return array(
		'none'  => 'Bez ramki',
		'line'  => 'Cienka ramka (linia z odstępem)',
		'mat'   => 'Passe-partout z cieniem (biała oprawa)',
		'round' => 'Zaokrąglona (owal albo koło)',
	);
}

/** Domyślny rozmiar nowego obszaru: [ szerokość, wysokość ] w polach siatki. */
function bb_sk_default_size( $kind ) {
	return 'text' === $kind ? array( 12, 5 ) : array( 10, 10 );
}

/** Liczba całkowita z zakresu (z zaokrągleniem); zła wartość daje $def. */
function bb_sk_int( $v, $min, $max, $def ) {
	return is_numeric( $v ) ? max( $min, min( $max, (int) round( (float) $v ) ) ) : $def;
}

/** Dwa puste okna na start nowego szkicu: tekst po lewej, zdjęcie po prawej. */
function bb_sk_starter_cells() {
	return bb_sk_cells_norm(
		array(
			array(
				'k' => 'text',
				'c' => 1,
				'r' => 1,
				'w' => 12,
				'h' => 8,
			),
			array(
				'k' => 'photo',
				'c' => 13,
				'r' => 1,
				'w' => 12,
				'h' => 8,
			),
		)
	);
}

/** Jeden obszar szkicu w postaci zapisywanej (zły rodzaj daje null). */
function bb_sk_cell_norm( $cell ) {
	if ( ! is_array( $cell ) || ! isset( $cell['k'] ) || ! in_array( $cell['k'], array( 'text', 'photo' ), true ) ) {
		return null;
	}
	$k    = (string) $cell['k'];
	$size = bb_sk_default_size( $k );
	$c    = bb_sk_int( isset( $cell['c'] ) ? $cell['c'] : 1, 1, BB_SK_COLS, 1 );
	$r    = bb_sk_int( isset( $cell['r'] ) ? $cell['r'] : 1, 1, BB_SK_ROWS, 1 );
	$out  = array(
		'k' => $k,
		'c' => $c,
		'r' => $r,
		'w' => bb_sk_int( isset( $cell['w'] ) ? $cell['w'] : $size[0], 1, BB_SK_COLS - $c + 1, 1 ),
		'h' => bb_sk_int( isset( $cell['h'] ) ? $cell['h'] : $size[1], 1, min( 60, BB_SK_ROWS - $r + 1 ), 1 ),
	);
	if ( 'text' === $k ) {
		$out['body'] = bb_cp_cut( isset( $cell['body'] ) ? $cell['body'] : '', 4000, true );
		$out['fs']   = isset( $cell['fs'], bb_sk_sizes()[ (string) $cell['fs'] ] ) ? (string) $cell['fs'] : 'm';
	} else {
		$out['id']  = isset( $cell['id'] ) ? max( 0, (int) $cell['id'] ) : 0;
		$out['alt'] = bb_cp_cut( isset( $cell['alt'] ) ? $cell['alt'] : '', 200 );
		$out['fr']  = isset( $cell['fr'], bb_sk_frames()[ (string) $cell['fr'] ] ) ? (string) $cell['fr'] : 'none';
		$out['fit'] = isset( $cell['fit'] ) && 'contain' === $cell['fit'] ? 'contain' : 'cover';
		$out['ox']  = bb_sk_int( isset( $cell['ox'] ) ? $cell['ox'] : 50, 0, 100, 50 );
		$out['oy']  = bb_sk_int( isset( $cell['oy'] ) ? $cell['oy'] : 50, 0, 100, 50 );
	}
	return $out;
}

/** Pierwszy obszar z listy, na który wchodzi $n (albo null). */
function bb_sk_hit( $cells, $n ) {
	foreach ( $cells as $o ) {
		if ( $n['c'] < $o['c'] + $o['w'] && $n['c'] + $n['w'] > $o['c'] && $n['r'] < $o['r'] + $o['h'] && $n['r'] + $n['h'] > $o['r'] ) {
			return $o;
		}
	}
	return null;
}

/** Obszary szkicu po sprawdzeniu: poprawne pola, najwyżej BB_SK_MAX, bez nakładania (nakładający się schodzi pod przeszkodę). */
function bb_sk_cells_norm( $cells ) {
	$out = array();
	foreach ( is_array( $cells ) ? $cells : array() as $cell ) {
		if ( count( $out ) >= BB_SK_MAX ) {
			break;
		}
		$n = bb_sk_cell_norm( $cell );
		if ( null === $n ) {
			continue;
		}
		for ( $guard = 0; $guard < 200; $guard++ ) {
			$hit = bb_sk_hit( $out, $n );
			if ( null === $hit ) {
				break;
			}
			$n['r'] = $hit['r'] + $hit['h'];
		}
		if ( $n['r'] + $n['h'] - 1 > BB_SK_ROWS || null !== bb_sk_hit( $out, $n ) ) {
			continue;
		}
		$out[] = $n;
	}
	return $out;
}

/** Nowy pusty obszar w pierwszym wolnym miejscu szkicu (od góry, od lewej) albo null, gdy już się nie mieści. */
function bb_sk_new_cell( $cells, $kind ) {
	if ( count( $cells ) >= BB_SK_MAX ) {
		return null;
	}
	$size = bb_sk_default_size( $kind );
	$n    = array(
		'k' => $kind,
		'c' => 1,
		'r' => 1,
		'w' => $size[0],
		'h' => $size[1],
	);
	for ( $r = 1; $r + $size[1] - 1 <= BB_SK_ROWS; $r++ ) {
		for ( $c = 1; $c + $size[0] - 1 <= BB_SK_COLS; $c++ ) {
			$n['c'] = $c;
			$n['r'] = $r;
			if ( null === bb_sk_hit( $cells, $n ) ) {
				return bb_sk_cell_norm( $n );
			}
		}
	}
	return null;
}

/** Warianty zdjęcia do srcset (miniatura, duży i pełny rozmiar, rosnąco). */
function bb_sk_srcset( $id ) {
	$set = array();
	foreach ( array( 'medium', 'large', 'full' ) as $size ) {
		$s = wp_get_attachment_image_src( $id, $size );
		if ( $s && (int) $s[1] > 0 ) {
			$set[ (int) $s[1] ] = esc_url( $s[0] ) . ' ' . (int) $s[1] . 'w';
		}
	}
	ksort( $set );
	return implode( ', ', $set );
}

/** Pierwszy niepusty tekst szkicu (do opisu strony w Google), w kolejności od góry do dołu. */
function bb_sk_first_text( $b ) {
	$cells = isset( $b['cells'] ) && is_array( $b['cells'] ) ? $b['cells'] : array();
	usort(
		$cells,
		function ( $a, $z ) {
			return $a['r'] === $z['r'] ? $a['c'] - $z['c'] : $a['r'] - $z['r'];
		}
	);
	foreach ( $cells as $cell ) {
		if ( 'text' === $cell['k'] && '' !== trim( $cell['body'] ) ) {
			return $cell['body'];
		}
	}
	return '';
}

/**
 * Obszary szkicu jako HTML siatki (pusty tekst: nic nie wyświetlamy). Kolejność w kodzie to kolejność od góry do dołu,
 * z niej korzysta układ na telefonie; położenie na komputerze wynika ze stylu każdego obszaru.
 */
function bb_sk_render( $b, $p ) {
	$cells = $b['cells'];
	usort(
		$cells,
		function ( $a, $z ) {
			return $a['r'] === $z['r'] ? $a['c'] - $z['c'] : $a['r'] - $z['r'];
		}
	);
	$out   = '';
	$photo = 0;
	foreach ( $cells as $cell ) {
		$pos = 'grid-column:' . (int) $cell['c'] . '/span ' . (int) $cell['w'] . ';grid-row:' . (int) $cell['r'] . '/span ' . (int) $cell['h'];
		if ( 'text' === $cell['k'] ) {
			if ( '' === trim( $cell['body'] ) ) {
				continue;
			}
			$out .= '<div class="cp-sk__cell cp-sk__cell--text cp-sk__fs-' . esc_attr( $cell['fs'] ) . '" style="' . $pos . '"><div class="cp-sk__text cp-prose">' . bb_cp_markup( $cell['body'] ) . "</div></div>\n";
			continue;
		}
		$info = $cell['id'] ? bb_attachment_info( $cell['id'] ) : null;
		if ( ! $info ) {
			continue;
		}
		$photo++;
		$alt   = '' !== $cell['alt'] ? $cell['alt'] : bb_cp_name( $p ) . ', zdjęcie ' . $photo;
		$ar    = max( 0.75, min( 2.2, $cell['w'] / $cell['h'] ) );
		$sizes = '(max-width: 760px) 100vw, ' . min( 100, (int) ceil( $cell['w'] * 100 / BB_SK_COLS * 1.5 ) ) . 'vw';
		$set   = bb_sk_srcset( $cell['id'] );
		$out  .= '<figure class="cp-sk__cell cp-sk__cell--photo" style="' . $pos . ';--ar:' . number_format( $ar, 3, '.', '' ) . '"><div class="cp-sk__frame cp-sk__fr-' . esc_attr( $cell['fr'] ) . '">'
			. '<img class="cp-sk__img cp-sk__fit-' . esc_attr( $cell['fit'] ) . '" src="' . esc_url( $info['src'] ) . '"' . ( '' !== $set ? ' srcset="' . $set . '" sizes="' . esc_attr( $sizes ) . '"' : '' )
			. ' width="' . (int) $info['w'] . '" height="' . (int) $info['h'] . '" alt="' . esc_attr( $alt ) . '" style="object-position:' . (int) $cell['ox'] . '% ' . (int) $cell['oy'] . '%" loading="lazy" decoding="async">'
			. "</div></figure>\n";
	}
	return $out;
}
