<?php
/**
 * Podstrony tworzone w panelu bez programisty (/admin/podstrony, panel w cms/custom-pages-admin.php).
 *
 * Każda taka podstrona ma wygląd podstron oferty: nagłówek i menu, duży nagłówek ze zdjęciem w tle (H1, wstęp, przycisk zapytania,
 * telefon i e-mail), sekcje ułożone z bloków, formularz zapytania z telefonem na dole i stopkę. Szablon theme/page-custom.php
 * powstaje przy budowie paczki z szablonu podstrony Wesela (wordpress/build-standalone.mjs), więc zmiany wyglądu podstron
 * przechodzą też na nowe podstrony. Cała treść jest wypisywana przez serwer (widać ją w źródle strony, bez czekania na JavaScript).
 *
 * Bloki (sekcje): tekst z nagłówkiem H2 (w treści podtytuły H3, listy, pogrubienia i linki, patrz bb_cp_markup), galeria zdjęć
 * z opisem ALT każdego zdjęcia (jedna na podstronę), opinie wybrane z Referencji i pytania z odpowiedziami (FAQ, rozwijane,
 * odpowiedzi są w kodzie strony).
 *
 * Dane: opcja bb_custom_pages ( identyfikator => podstrona ), z historią zmian jak reszta treści. Identyfikator to adres nadany
 * przy tworzeniu (np. /dj-na-weselu/). Adres, tytuł, opis, canonical, noindex i obrazek podglądu zmienia się w panelu SEO
 * jak przy innych stronach (cms/pages.php), z przekierowaniem 301 ze starego adresu.
 *
 * Szkic widzi tylko zalogowany (z paskiem „Szkic”). Odwiedzający dostają pod jego adresem to, co było tam wcześniej
 * (np. przekierowanie ze starej strony), a mapa strony, menu i stopka go pomijają.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Rodzaje podstron: usługa (dane strukturalne Service), poradnik (Article) i inna. */
function bb_cp_kinds() {
	return array(
		'usluga'   => 'Usługa (oferta)',
		'poradnik' => 'Poradnik (artykuł)',
		'inna'     => 'Inna',
	);
}

/** Gdzie jest link do podstrony. */
function bb_cp_places() {
	return array(
		'menu'   => 'W menu „Oferta” i w stopce',
		'footer' => 'Tylko w stopce',
		'none'   => 'Bez linku w menu i stopce (link z innych podstron)',
	);
}

/** Rodzaje bloków (sekcji). */
function bb_cp_block_types() {
	return array(
		'sketch'   => 'Szkic strony (obszary na tekst i zdjęcia)',
		'text'     => 'Tekst',
		'gallery'  => 'Galeria zdjęć',
		'opinions' => 'Opinie z Referencji',
		'faq'      => 'Pytania i odpowiedzi (FAQ)',
	);
}

/** Tekst najwyżej $max znaków (z polskimi literami), bez znaków sterujących poza nowymi liniami, gdy $multiline. */
function bb_cp_cut( $value, $max, $multiline = false ) {
	$text = is_scalar( $value ) ? (string) $value : '';
	if ( '' === $text || ! preg_match( '//u', $text ) ) {
		return '';
	}
	if ( $multiline ) {
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
		$text = (string) preg_replace( '/[\x00-\x09\x0B-\x1F\x7F]+/u', ' ', $text );
		$text = (string) preg_replace( "/\n{3,}/", "\n\n", $text );
		$text = trim( $text );
	} else {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', (string) preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $text ) ) );
	}
	if ( function_exists( 'mb_substr' ) ) {
		return mb_substr( $text, 0, $max, 'UTF-8' );
	}
	return preg_match( '/^.{0,' . (int) $max . '}/us', $text, $m ) ? $m[0] : '';
}

/** Pusta podstrona (wartości domyślne). */
function bb_cp_blank() {
	return array(
		'name'      => '',
		'menu'      => '',
		'kind'      => 'usluga',
		'parent'    => '',
		'place'     => 'footer',
		'status'    => 'draft',
		'h1'        => '',
		'lead'      => '',
		'image'     => 0,
		'image_alt' => '',
		'type'      => '',
		'blocks'    => array(),
		'created'   => 0,
		'modified'  => 0,
		'pub'       => 0,
	);
}

/** Jeden blok w postaci zapisywanej (nieznane pola i typy są pomijane). */
function bb_cp_block_norm( $b ) {
	if ( ! is_array( $b ) || ! isset( $b['t'] ) || ! isset( bb_cp_block_types()[ (string) $b['t'] ] ) ) {
		return null;
	}
	$t   = (string) $b['t'];
	$out = array(
		't'  => $t,
		'h2' => bb_cp_cut( isset( $b['h2'] ) ? $b['h2'] : '', 150 ),
	);
	if ( 'sketch' === $t ) {
		$out['cells'] = bb_sk_cells_norm( isset( $b['cells'] ) ? $b['cells'] : array() );
	} elseif ( 'text' === $t ) {
		$out['body'] = bb_cp_cut( isset( $b['body'] ) ? $b['body'] : '', 20000, true );
	} elseif ( 'gallery' === $t ) {
		$out['items'] = array();
		foreach ( isset( $b['items'] ) && is_array( $b['items'] ) ? $b['items'] : array() as $it ) {
			if ( is_array( $it ) && ! empty( $it['id'] ) && count( $out['items'] ) < 120 ) {
				$out['items'][] = array(
					'id'  => (int) $it['id'],
					'alt' => bb_cp_cut( isset( $it['alt'] ) ? $it['alt'] : '', 200 ),
				);
			}
		}
	} elseif ( 'opinions' === $t ) {
		$out['ids'] = array();
		foreach ( isset( $b['ids'] ) && is_array( $b['ids'] ) ? $b['ids'] : array() as $k ) {
			if ( is_string( $k ) && preg_match( '/^[a-z0-9]{6,20}$/', $k ) && ! in_array( $k, $out['ids'], true ) ) {
				$out['ids'][] = $k;
			}
		}
	} elseif ( 'faq' === $t ) {
		$out['items'] = array();
		foreach ( isset( $b['items'] ) && is_array( $b['items'] ) ? $b['items'] : array() as $it ) {
			if ( is_array( $it ) && count( $out['items'] ) < 40 ) {
				$q = bb_cp_cut( isset( $it['q'] ) ? $it['q'] : '', 300 );
				$a = bb_cp_cut( isset( $it['a'] ) ? $it['a'] : '', 4000, true );
				if ( '' !== $q || '' !== $a ) {
					$out['items'][] = array(
						'q' => $q,
						'a' => $a,
					);
				}
			}
		}
	}
	return $out;
}

/** Podstrona w postaci zapisywanej (z wartościami domyślnymi dla brakujących pól). */
function bb_cp_norm( $p ) {
	$p   = is_array( $p ) ? $p : array();
	$out = bb_cp_blank();
	foreach ( array( 'name' => 80, 'menu' => 40, 'h1' => 150, 'image_alt' => 200 ) as $k => $max ) {
		$out[ $k ] = bb_cp_cut( isset( $p[ $k ] ) ? $p[ $k ] : '', $max );
	}
	$out['lead']   = bb_cp_cut( isset( $p['lead'] ) ? $p['lead'] : '', 600, true );
	$out['kind']   = isset( $p['kind'] ) && isset( bb_cp_kinds()[ (string) $p['kind'] ] ) ? (string) $p['kind'] : 'usluga';
	$out['place']  = isset( $p['place'] ) && isset( bb_cp_places()[ (string) $p['place'] ] ) ? (string) $p['place'] : 'footer';
	$out['status'] = isset( $p['status'] ) && 'published' === $p['status'] ? 'published' : 'draft';
	$out['parent'] = isset( $p['parent'] ) && is_string( $p['parent'] ) ? $p['parent'] : '';
	$out['type']   = isset( $p['type'] ) && is_string( $p['type'] ) && preg_match( '/^[a-z_]{1,30}$/', $p['type'] ) ? $p['type'] : '';
	foreach ( array( 'image', 'created', 'modified', 'pub' ) as $k ) {
		$out[ $k ] = isset( $p[ $k ] ) ? max( 0, (int) $p[ $k ] ) : 0;
	}
	foreach ( isset( $p['blocks'] ) && is_array( $p['blocks'] ) ? $p['blocks'] : array() as $b ) {
		$b = bb_cp_block_norm( $b );
		if ( null !== $b && count( $out['blocks'] ) < 30 ) {
			$out['blocks'][] = $b;
		}
	}
	return $out;
}

/** Wszystkie podstrony z panelu (identyfikator => podstrona), w kolejności tworzenia; $reset po zapisie. */
function bb_custom_pages( $reset = false ) {
	static $all = null;
	if ( null === $all || $reset ) {
		$raw = get_option( 'bb_custom_pages', array() );
		$all = array();
		foreach ( is_array( $raw ) ? $raw : array() as $id => $p ) {
			$id = (string) $id;
			if ( is_array( $p ) && bb_page_slug_valid( $id ) ) {
				$all[ $id ] = bb_cp_norm( $p );
			}
		}
	}
	return $all;
}

/** Jedna podstrona z panelu albo null (także gdy pod tym identyfikatorem jest strona z projektu). */
function bb_custom_page( $id ) {
	$all    = bb_custom_pages();
	$routes = bb_routes();
	return isset( $all[ $id ], $routes[ $id ] ) && 'page-custom' === $routes[ $id ] ? $all[ $id ] : null;
}

/** Zapis wszystkich podstron (po zapisie trasy i ustawienia stron są odczytywane od nowa). */
function bb_custom_pages_store( $all ) {
	$clean = array();
	foreach ( (array) $all as $id => $p ) {
		$clean[ (string) $id ] = bb_cp_norm( $p );
	}
	$ok = update_option( 'bb_custom_pages', $clean );
	bb_custom_pages( true );
	bb_routes( true );
	bb_page_settings( true );
	return $ok;
}

function bb_cp_published( $id ) {
	$p = bb_custom_page( $id );
	return null !== $p && 'published' === $p['status'];
}

/** Szkic oglądany przez odwiedzającego: strona ma się zachowywać tak, jakby jej nie było. */
function bb_cp_hidden( $id ) {
	$p = bb_custom_page( $id );
	return null !== $p && 'published' !== $p['status'] && ! bb_session();
}

/** Nazwa w menu i okruszkach. */
function bb_cp_name( $p ) {
	return '' !== $p['name'] ? $p['name'] : 'Nowa podstrona';
}

/** Tekst bez formatowania (do opisu meta i danych strukturalnych). */
function bb_cp_plain( $text ) {
	$text = (string) preg_replace( '/\[([^\]\n]+)\]\([^)\s]+\)/u', '$1', (string) $text );
	$text = str_replace( '**', '', $text );
	$text = (string) preg_replace( '/^\s*(?:#{1,6}|[-*•]|\d+[.)])\s+/mu', '', $text );
	return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
}

/** Opis domyślny: wstęp (albo początek pierwszego tekstu) skrócony do ok. 155 znaków na granicy słowa. */
function bb_cp_description( $p ) {
	$text = bb_cp_plain( $p['lead'] );
	if ( '' === $text ) {
		foreach ( $p['blocks'] as $b ) {
			$body = 'sketch' === $b['t'] ? bb_sk_first_text( $b ) : ( 'text' === $b['t'] ? $b['body'] : '' );
			if ( '' !== trim( $body ) ) {
				$text = bb_cp_plain( $body );
				break;
			}
		}
	}
	if ( bb_seo_len( $text ) <= 158 ) {
		return $text;
	}
	$cut = bb_cp_cut( $text, 155 );
	$pos = strrpos( $cut, ' ' );
	return rtrim( false !== $pos ? substr( $cut, 0, $pos ) : $cut, " ,.;:" ) . '…';
}

/** Dane SEO podstrony z panelu (te same pola co cms/seo-data.php dla stron z projektu). */
function bb_cp_meta_for( $id, $p ) {
	$data = bb_seo_data();
	$biz  = isset( $data['business']['name'] ) ? (string) $data['business']['name'] : '';
	$name = bb_cp_name( $p );
	$h1   = '' !== $p['h1'] ? $p['h1'] : $name;
	return array(
		'title'       => $name . ( '' !== $biz ? ' | ' . $biz : '' ),
		'description' => bb_cp_description( $p ),
		'name'        => $name,
		'h1'          => $h1,
		'service'     => 'usluga' === $p['kind'] ? $h1 : '',
		'custom'      => true,
	);
}

/* ---------- wyświetlanie (funkcje szablonu theme/page-custom.php) ---------- */

/** Bieżąca podstrona (strona, którą wyświetla szablon). */
function bb_cp() {
	$p = bb_custom_page( bb_current_route() );
	return null !== $p ? $p : bb_cp_blank();
}

/** Pole z danych SEO bieżącej podstrony (title, description). */
function bb_cp_meta( $key ) {
	$m = bb_page_meta( bb_current_route() );
	return isset( $m[ $key ] ) ? (string) $m[ $key ] : '';
}

/**
 * Adres linku z tekstu podstrony: adres na tej stronie (np. /wesela/, /#kontakt; adres strony, której adres zmieniono,
 * prowadzi od razu na bieżący), pełny adres http(s), e-mail (mailto:) albo telefon (tel:). null dla innych (np. javascript:).
 * Wynik: [ adres, czy zewnętrzny ].
 */
function bb_cp_link( $raw ) {
	$raw = trim( (string) $raw );
	if ( preg_match( '/^(?:mailto|tel):[^\s<>"\']+$/i', $raw ) ) {
		return array( $raw, false );
	}
	if ( preg_match( '/^#[A-Za-z0-9_-]+$/', $raw ) ) {
		return array( $raw, false );
	}
	if ( preg_match( '#^https?://#i', $raw ) ) {
		if ( ! filter_var( $raw, FILTER_VALIDATE_URL ) ) {
			return null;
		}
		$local = bb_redirect_local( $raw );
		if ( null === $local ) {
			return array( $raw, true );
		}
		$raw = $local;
	}
	if ( ! preg_match( '#^/[^\s<>"\'\\\\]*$#', $raw ) || 0 === strpos( $raw, '//' ) ) {
		return null;
	}
	$hash  = '';
	$query = '';
	if ( false !== ( $pos = strpos( $raw, '#' ) ) ) {
		$hash = substr( $raw, $pos );
		$raw  = substr( $raw, 0, $pos );
	}
	if ( false !== ( $pos = strpos( $raw, '?' ) ) ) {
		$query = substr( $raw, $pos );
		$raw   = substr( $raw, 0, $pos );
	}
	$final = bb_redirect_resolve( '' === $raw ? '/' : $raw );
	if ( null === $final || preg_match( '#^https?://#i', $final ) ) {
		$final = '' === $raw ? '/' : $raw;
	}
	if ( false !== ( $pos = strpos( $final, '#' ) ) ) {
		$hash  = '' !== $hash ? $hash : substr( $final, $pos );
		$final = substr( $final, 0, $pos );
	}
	return array( home_url( $final ) . $query . $hash, false );
}

/** Formatowanie w wierszu: **pogrubienie** i [tekst linku](/adres/). Wszystko inne jest zwykłym tekstem. */
function bb_cp_inline( $text ) {
	$bold  = function ( $html ) {
		return (string) preg_replace( '/\*\*(?=\S)(.+?)(?<=\S)\*\*/u', '<strong>$1</strong>', $html );
	};
	$parts = preg_split( '/(\[[^\]\n]{1,300}\]\([^)\s]{1,600}\))/u', (string) $text, -1, PREG_SPLIT_DELIM_CAPTURE );
	$out   = '';
	foreach ( is_array( $parts ) ? $parts : array( (string) $text ) as $i => $part ) {
		if ( 1 === $i % 2 && preg_match( '/^\[([^\]]+)\]\(([^)]+)\)$/u', $part, $m ) ) {
			$link = bb_cp_link( $m[2] );
			if ( null !== $link ) {
				$out .= '<a href="' . esc_url( $link[0] ) . '"' . ( $link[1] ? ' target="_blank" rel="noopener"' : '' ) . '>' . $bold( esc_html( $m[1] ) ) . '</a>';
				continue;
			}
		}
		$out .= $bold( esc_html( $part ) );
	}
	return $out;
}

/**
 * Lekkie formatowanie tekstu z panelu (bez wstawiania kodu HTML):
 *   pusty wiersz        nowy akapit (zwykły nowy wiersz: złamanie linii w akapicie),
 *   ### Podtytuł        nagłówek H3 (wystarczy jeden albo więcej znaków #),
 *   - pozycja           lista punktowana (także * albo •), 1. pozycja: lista numerowana,
 *   **tekst**           pogrubienie,
 *   [tekst](/adres/)    link (do podstrony, kotwicy na stronie, innej strony, mailto: albo tel:).
 */
function bb_cp_markup( $text ) {
	$html  = '';
	$para  = array();
	$list  = '';
	$items = array();
	$flush = function () use ( &$html, &$para, &$list, &$items ) {
		if ( $para ) {
			$html .= '<p>' . implode( '<br>', array_map( 'bb_cp_inline', $para ) ) . "</p>\n";
			$para  = array();
		}
		if ( $items ) {
			$html .= '<' . $list . '>' . implode( '', array_map( function ( $li ) {
				return '<li>' . bb_cp_inline( $li ) . '</li>';
			}, $items ) ) . '</' . $list . ">\n";
			$items = array();
		}
		$list = '';
	};
	foreach ( preg_split( '/\n/', str_replace( array( "\r\n", "\r" ), "\n", (string) $text ) ) as $line ) {
		$t = trim( $line );
		if ( '' === $t ) {
			$flush();
		} elseif ( preg_match( '/^#{1,6}\s+(.+)$/u', $t, $m ) ) {
			$flush();
			$html .= '<h3>' . bb_cp_inline( $m[1] ) . "</h3>\n";
		} elseif ( preg_match( '/^(?:[-*•])\s+(.+)$/u', $t, $m ) || preg_match( '/^\d{1,3}[.)]\s+(.+)$/u', $t, $m ) ) {
			$kind = preg_match( '/^\d/', $t ) ? 'ol' : 'ul';
			if ( $para || ( '' !== $list && $kind !== $list ) ) {
				$flush();
			}
			$list    = $kind;
			$items[] = $m[1];
		} else {
			if ( $items ) {
				$flush();
			}
			$para[] = $t;
		}
	}
	$flush();
	return $html;
}

/** Klasa sekcji nagłówka: bez zdjęcia głównego nagłówek jest niższy, na ciemnym tle (jak na stronie Referencje). */
function bb_cp_hero_class() {
	$p = bb_cp();
	echo ( $p['image'] && wp_attachment_is_image( $p['image'] ) ) ? ' subhero--single' : ' subhero--plain';
}

/** Zdjęcie główne w tle nagłówka (rozmiar dobiera przeglądarka: 400, 1024 albo do 2560 px). */
function bb_cp_hero_bg() {
	$p  = bb_cp();
	$id = (int) $p['image'];
	if ( ! $id || ! wp_attachment_is_image( $id ) ) {
		return;
	}
	$set = array();
	$big = null;
	foreach ( array( 'medium', 'large', 'full' ) as $size ) {
		$src = wp_get_attachment_image_src( $id, $size );
		if ( $src && ! isset( $set[ $src[0] ] ) ) {
			$set[ $src[0] ] = esc_url( $src[0] ) . ' ' . (int) $src[1] . 'w';
		}
		if ( $src && 'large' === $size ) {
			$big = $src;
		}
	}
	$big = $big ? $big : wp_get_attachment_image_src( $id, 'full' );
	echo '<div class="subhero__bg subhero__bg--single" aria-hidden="true"><img src="' . esc_url( $big[0] ) . '" srcset="' . implode( ', ', $set ) . '" sizes="100vw" width="' . (int) $big[1] . '" height="' . (int) $big[2] . '" alt="' . esc_attr( $p['image_alt'] ) . '" decoding="async" fetchpriority="high"></div>' . "\n";
}

/** Okruszki: Strona główna / (strona nadrzędna) / ta podstrona. */
function bb_cp_crumbs() {
	$id     = bb_current_route();
	$p      = bb_cp();
	$sep    = '<span aria-hidden="true">/</span>';
	$out    = '<nav class="subhero__crumbs" aria-label="Okruszki"><a href="' . esc_url( home_url( '/' ) ) . '">Strona główna</a>' . $sep;
	$parent = bb_cp_parent( $id );
	if ( null !== $parent ) {
		$out .= '<a href="' . esc_url( bb_page_url( $parent ) ) . '">' . esc_html( bb_page_meta( $parent )['name'] ) . '</a>' . $sep;
	}
	echo $out . '<span aria-current="page">' . esc_html( bb_cp_name( $p ) ) . '</span></nav>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

/** Strona nadrzędna podstrony (identyfikator istniejącej, widocznej strony) albo null. */
function bb_cp_parent( $id ) {
	$p = bb_custom_page( $id );
	if ( null === $p || '' === $p['parent'] || $p['parent'] === $id || '/' === $p['parent'] ) {
		return null;
	}
	$routes = bb_routes();
	if ( ! isset( $routes[ $p['parent'] ] ) || bb_cp_hidden( $p['parent'] ) ) {
		return null;
	}
	return $p['parent'];
}

/**
 * Szerokość tytułu w em dla stylu (--fit): krótki tytuł mieści się w jednym wierszu na całą szerokość jak „Wesela”,
 * dłuższy łamie się na kilka wierszy, a najdłuższe słowo zawsze mieści się w wierszu.
 */
function bb_cp_fit( $text ) {
	$len     = bb_seo_len( $text );
	$longest = 0;
	foreach ( preg_split( '/\s+/u', (string) $text ) as $w ) {
		$longest = max( $longest, bb_seo_len( $w ) );
	}
	$fit = $len <= 12 ? max( 4.5, $len * 0.78 ) : max( 11, $longest * 0.82 );
	return rtrim( rtrim( number_format( $fit, 2, '.', '' ), '0' ), '.' );
}

/** Dzielnik rozmiaru długiego H1 od liczby znaków (--fit-l w style.css): tekst mieści się w ok. 3 wierszach; '' dla krótkiego H1. */
function bb_cp_fit_len( $text ) {
	$len = bb_seo_len( $text );
	return $len > 24 ? rtrim( rtrim( number_format( $len * 0.23, 2, '.', '' ), '0' ), '.' ) : '';
}

/** Główny nagłówek podstrony (H1). */
function bb_cp_h1() {
	$h1  = bb_cp_meta( 'h1' );
	$tag = bb_h1_tag();
	bb_h1_extra();
	$fl  = bb_cp_fit_len( $h1 );
	echo '<' . $tag . ' class="sec-head__title" style="--fit:' . esc_attr( bb_cp_fit( $h1 ) ) . ( '' !== $fl ? ';--fit-l:' . esc_attr( $fl ) : '' ) . '" data-reveal>' . esc_html( $h1 ) . '</' . $tag . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

/** Wstęp pod nagłówkiem. */
function bb_cp_lead() {
	$p = bb_cp();
	if ( '' !== $p['lead'] ) {
		echo '<p class="subhero__lead" data-reveal>' . implode( '<br>', array_map( 'bb_cp_inline', preg_split( '/\n+/', $p['lead'] ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}

/** Lista rodzajów wydarzeń w formularzu, z rodzajem wybranym w panelu (np. „Wesele” na podstronie o DJ-u na wesele). */
function bb_cp_type_options() {
	$p   = bb_cp();
	$out = '<option value="">Wybierz</option>';
	foreach ( bb_inquiry_types() as $value => $label ) {
		$out .= '<option value="' . esc_attr( $value ) . '"' . ( $value === $p['type'] ? ' selected' : '' ) . '>' . esc_html( $label ) . '</option>';
	}
	echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

/** „Zobacz też”: podstrony oferty i Referencje (bez bieżącej). */
function bb_cp_also() {
	$id    = bb_current_route();
	$links = array( '/wedding/', '/eventy/', '/studniowki/', '/referencje-dj-blazej/' );
	$arrow = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';
	$out   = '';
	foreach ( $links as $l ) {
		if ( $l !== $id && isset( bb_routes()[ $l ] ) ) {
			$out .= '<li><a class="btn btn--line" href="' . esc_url( bb_page_url( $l ) ) . '"><span>' . esc_html( bb_page_meta( $l )['name'] ) . '</span>' . $arrow . '</a></li>';
		}
	}
	echo '<div class="sub-cta__also"><span>Zobacz też</span><ul>' . $out . '</ul></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

/** Opinie z Referencji: [ klucz pierwszego akapitu => [ p => klucze akapitów, a => klucz podpisu ] ] (theme/inc/opinions.json z budowy). */
function bb_cp_opinion_defs() {
	static $defs = null;
	if ( null === $defs ) {
		$defs = array();
		$file = get_theme_file_path( 'inc/opinions.json' );
		$raw  = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : array();
		foreach ( is_array( $raw ) ? $raw : array() as $o ) {
			if ( isset( $o['p'][0] ) && is_array( $o['p'] ) ) {
				$defs[ (string) $o['p'][0] ] = array(
					'p' => array_map( 'strval', $o['p'] ),
					'a' => isset( $o['a'] ) ? (string) $o['a'] : '',
				);
			}
		}
	}
	return $defs;
}

/** Nagłówek H2 sekcji podstrony (z kotwicą do linków w treści, np. [cennik](#cennik)). */
function bb_cp_h2( $b, $n ) {
	if ( '' === $b['h2'] ) {
		return '';
	}
	return '<header class="cp-head"><h2 class="cp-head__title" id="' . esc_attr( bb_cp_anchor( $b['h2'], $n ) ) . '" data-reveal>' . esc_html( $b['h2'] ) . '</h2><span class="draw-line" data-reveal aria-hidden="true"></span></header>';
}

/** Kotwica z nagłówka sekcji (małe litery bez polskich znaków, np. „Ile kosztuje DJ?” => ile-kosztuje-dj). */
function bb_cp_anchor( $text, $n ) {
	$slug = trim( (string) bb_slug_normalize( (string) preg_replace( '/[^\p{L}\p{N}\s-]+/u', ' ', (string) $text ) ), '/' );
	$slug = (string) preg_replace( '/[^a-z0-9-]+/', '', $slug );
	return '' !== $slug ? substr( $slug, 0, 60 ) : 'sekcja-' . (int) $n;
}

/** Sekcje podstrony (bloki z panelu); puste bloki są pomijane. */
function bb_cp_blocks() {
	$p       = bb_cp();
	$n       = 0;
	$gallery = false;
	foreach ( $p['blocks'] as $b ) {
		$n++;
		if ( 'sketch' === $b['t'] ) {
			$html = bb_sk_render( $b, $p );
			if ( '' === $html && '' === $b['h2'] ) {
				continue;
			}
			echo '<section class="sub-sec cp-sec cp-sec--sketch"><div class="sub-sec__inner">' . bb_cp_h2( $b, $n ) . ( '' !== $html ? '<div class="cp-sk"><div class="cp-sk__grid">' . $html . '</div></div>' : '' ) . "</div></section>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} elseif ( 'text' === $b['t'] ) {
			if ( '' === trim( $b['body'] ) && '' === $b['h2'] ) {
				continue;
			}
			echo '<section class="sub-sec cp-sec cp-sec--text"><div class="sub-sec__inner sub-sec__inner--narrow">' . bb_cp_h2( $b, $n )
				. '<div class="cp-prose" data-reveal>' . bb_cp_markup( $b['body'] ) . "</div></div></section>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} elseif ( 'gallery' === $b['t'] && ! $gallery ) {
			$items = array();
			foreach ( $b['items'] as $i => $it ) {
				$info = bb_attachment_info( $it['id'] );
				if ( ! $info ) {
					continue;
				}
				$alt     = '' !== $it['alt'] ? $it['alt'] : bb_cp_name( $p ) . ', zdjęcie ' . ( count( $items ) + 1 );
				$items[] = array_merge(
					$info,
					array(
						'id'   => 'cp' . $i,
						'alt'  => $alt,
						'cats' => array(),
					)
				);
			}
			if ( ! $items ) {
				continue;
			}
			$gallery = true;   // skrypt podstron (js/sub.js) obsługuje jedną galerię na stronie
			echo '<section class="sub-sec sub-portfolio sub-portfolio--light cp-sec cp-sec--gallery" data-portfolio><div class="sub-sec__inner">' . bb_cp_h2( $b, $n ) . '<ul class="sub-gallery">' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			foreach ( array_slice( $items, 0, BB_GALLERY_FIRST ) as $item ) {
				bb_gallery_li( 'sub', $item, false );
			}
			if ( count( $items ) > BB_GALLERY_FIRST ) {
				echo "<template data-gallery-more>\n";
				foreach ( array_slice( $items, BB_GALLERY_FIRST ) as $item ) {
					bb_gallery_li( 'sub', $item, false );
				}
				echo "</template>\n";
			}
			echo '</ul><p class="sub-more"><button type="button" class="sub-more__btn" data-more hidden>Pokaż więcej zdjęć</button></p></div></section>' . "\n";
		} elseif ( 'opinions' === $b['t'] ) {
			$defs = bb_cp_opinion_defs();
			$html = '';
			foreach ( $b['ids'] as $k ) {
				if ( ! isset( $defs[ $k ] ) ) {
					continue;
				}
				$paras = '';
				foreach ( $defs[ $k ]['p'] as $pk ) {
					$t = bb_get( $pk );
					if ( '' !== trim( wp_strip_all_tags( $t ) ) ) {
						$paras .= '<p>' . $t . '</p>';
					}
				}
				if ( '' === $paras ) {
					continue;
				}
				$author = '' !== $defs[ $k ]['a'] ? trim( (string) bb_get( $defs[ $k ]['a'] ) ) : '';
				$html  .= '<figure class="ref" data-reveal><blockquote>' . $paras . '</blockquote>' . ( '' !== $author ? '<figcaption>' . $author . '</figcaption>' : '' ) . '</figure>';
			}
			if ( '' === $html ) {
				continue;
			}
			echo '<section class="sub-sec cp-sec cp-sec--opinions"><div class="sub-sec__inner sub-sec__inner--narrow">' . bb_cp_h2( $b, $n )
				. '<div class="ref-list">' . $html . '</div><p class="cp-more"><a href="' . esc_url( bb_page_url( '/referencje-dj-blazej/' ) ) . '">Wszystkie opinie</a></p></div></section>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} elseif ( 'faq' === $b['t'] ) {
			$html = '';
			foreach ( $b['items'] as $it ) {
				if ( '' === $it['q'] || '' === $it['a'] ) {
					continue;
				}
				$html .= '<details class="cp-faq__item"><summary>' . esc_html( $it['q'] ) . '</summary><div class="cp-faq__a cp-prose">' . bb_cp_markup( $it['a'] ) . '</div></details>';
			}
			if ( '' === $html ) {
				continue;
			}
			echo '<section class="sub-sec cp-sec cp-sec--faq"><div class="sub-sec__inner sub-sec__inner--narrow">' . bb_cp_h2( $b, $n )
				. '<div class="cp-faq" data-reveal>' . $html . "</div></div></section>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}
}

/** Pytania i odpowiedzi podstrony do danych strukturalnych FAQPage: [ [ pytanie, odpowiedź (HTML) ], ... ]. */
function bb_cp_faq_pairs( $p ) {
	$out = array();
	foreach ( $p['blocks'] as $b ) {
		if ( 'faq' === $b['t'] ) {
			foreach ( $b['items'] as $it ) {
				if ( '' !== $it['q'] && '' !== $it['a'] ) {
					$out[] = array( $it['q'], trim( bb_cp_markup( $it['a'] ) ) );
				}
			}
		}
	}
	return $out;
}

/* ---------- linki w menu i stopce wszystkich stron ---------- */

/**
 * Linki do opublikowanych podstron z panelu (wywoływane w szablonach w miejscach wstawionych przy budowie paczki):
 *   subhead  menu podstron (obok Eventy, Studniówki, Wesela), submenu  lista „Oferta” na stronie głównej,
 *   footer   lista podstron w stopce.
 */
function bb_nav_extra( $where ) {
	$cur = bb_current_route();
	$out = '';
	foreach ( bb_custom_pages() as $id => $p ) {
		if ( 'published' !== $p['status'] || null === bb_custom_page( $id ) ) {
			continue;
		}
		$in_menu = 'menu' === $p['place'];
		if ( ( 'footer' === $where && ! $in_menu && 'footer' !== $p['place'] ) || ( 'footer' !== $where && ! $in_menu ) ) {
			continue;
		}
		$label = '' !== $p['menu'] ? $p['menu'] : bb_cp_name( $p );
		$a     = '<a href="' . esc_url( bb_page_url( $id ) ) . '"' . ( $id === $cur && 'subhead' === $where ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
		$out  .= 'submenu' === $where ? '<li>' . $a . '</li>' : $a;
	}
	echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

/** Pasek dla zalogowanego na podstronie z panelu: stan (szkic) i link do edycji. */
function bb_cp_admin_bar() {
	$id = bb_current_route();
	$p  = bb_custom_page( $id );
	if ( null === $p || ! bb_session() ) {
		return;
	}
	$draft = 'published' !== $p['status'];
	echo '<div class="cp-admin' . ( $draft ? ' cp-admin--draft' : '' ) . '" role="status">' . ( $draft ? '<strong>Szkic:</strong> odwiedzający jeszcze nie widzą tej podstrony. ' : '' )
		. '<a href="' . esc_url( home_url( '/admin/podstrony' ) . '?strona=' . rawurlencode( bb_seo_admin_key( $id ) ) ) . '">Edytuj podstronę w panelu</a></div>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
add_action( 'wp_footer', 'bb_cp_admin_bar', 1 );

/* ---------- daty zmian do mapy strony ---------- */

/** Zmienione podstrony z panelu dostają datę zmiany w bb_page_modified (wywoływane z bb_seo_track_changes). */
function bb_cp_track_changes( &$all, $old, $new ) {
	$old = is_array( $old ) ? $old : array();
	$new = is_array( $new ) ? $new : array();
	$mod = isset( $all['bb_page_modified'] ) && is_array( $all['bb_page_modified'] ) ? $all['bb_page_modified'] : array();
	foreach ( array_unique( array_merge( array_keys( $old ), array_keys( $new ) ) ) as $id ) {
		if ( json_encode( isset( $old[ $id ] ) ? $old[ $id ] : null ) !== json_encode( isset( $new[ $id ] ) ? $new[ $id ] : null ) ) {
			$mod[ (string) $id ] = time();
		}
	}
	$all['bb_page_modified'] = $mod;
}
