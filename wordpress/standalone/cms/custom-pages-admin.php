<?php
/**
 * Panel podstron (/admin/podstrony): lista, tworzenie, edycja i usuwanie podstron z szablonu (dane i wyświetlanie: cms/custom-pages.php).
 *
 * Tworzenie: nazwa i adres (np. /dj-na-weselu/), rodzaj (usługa, poradnik, inna). Powstaje szkic z gotowym układem sekcji.
 * Edycja: nazwa w menu i okruszkach, strona nadrzędna, miejsce linku (menu i stopka, sama stopka, bez linku), H1, wstęp, zdjęcie
 * główne z opisem ALT, rodzaj wydarzenia wybrany w formularzu i sekcje (szkic strony, tekst, galeria, opinie, FAQ) z przyciskami do
 * dodawania (na końcu i w wycięciach „Wstaw sekcję tutaj” między sekcjami), przesuwania i usuwania. Szkic strony: cms/sketch-admin.php. Działa bez JavaScriptu: każdy przycisk zapisuje cały formularz i wykonuje swoją czynność.
 * Usunięcie opublikowanej podstrony dopisuje przekierowanie 301 z jej adresu na stronę nadrzędną albo główną
 * (gdy pod tym adresem nie ma innego przekierowania, np. ze starej strony).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Układ sekcji nowej podstrony według rodzaju (szablon z wytycznych: szkic strony z miejscem na tekst i zdjęcie, galeria, opinie, FAQ). */
function bb_cp_starter_blocks( $kind ) {
	$text = array(
		't'     => 'sketch',
		'h2'    => '',
		'cells' => bb_sk_starter_cells(),
	);
	if ( 'usluga' === $kind ) {
		return array(
			$text,
			array(
				't'     => 'gallery',
				'h2'    => 'Zdjęcia',
				'items' => array(),
			),
			array(
				't'   => 'opinions',
				'h2'  => 'Opinie',
				'ids' => array(),
			),
			array(
				't'     => 'faq',
				'h2'    => 'Najczęstsze pytania',
				'items' => array(),
			),
		);
	}
	if ( 'poradnik' === $kind ) {
		return array(
			$text,
			array(
				't'     => 'faq',
				'h2'    => 'Najczęstsze pytania',
				'items' => array(),
			),
		);
	}
	return array( $text );
}

function bb_cp_admin_find( $key ) {
	foreach ( array_keys( bb_custom_pages() ) as $id ) {
		if ( bb_seo_admin_key( $id ) === (string) $key && null !== bb_custom_page( $id ) ) {
			return $id;
		}
	}
	return null;
}

function bb_cp_admin_msg( $code ) {
	$all = array(
		'created' => 'Utworzono szkic podstrony. Uzupełnij treść, a gdy będzie gotowa, zmień stan na „Opublikowana”.',
		'saved'   => 'Zapisano.',
		'deleted' => 'Usunięto podstronę.',
	);
	return isset( $all[ $code ] ) ? '<div class="ok">' . bb_h( $all[ $code ] ) . '</div>' : '';
}

/** Sprawdza adres nowej podstrony. Wynik: adres albo null z komunikatem. */
function bb_cp_slug_check( $raw, $name, &$error ) {
	$slug = bb_slug_normalize( '' !== trim( (string) $raw ) ? $raw : $name );
	if ( '' === $slug ) {
		$error = 'Wpisz adres podstrony, np. /dj-na-wesele/.';
		return null;
	}
	if ( bb_path_reserved( $slug ) ) {
		$error = 'Ten adres jest zarezerwowany dla panelu i plików strony. Wybierz inny.';
		return null;
	}
	if ( ! bb_page_slug_valid( $slug ) ) {
		$error = 'Adres może mieć tylko małe litery, cyfry i pojedyncze myślniki między słowami, np. /dj-na-wesele/.';
		return null;
	}
	$page = bb_page_by_slug( $slug );
	if ( null !== $page ) {
		$error = 'Pod tym adresem jest już strona „' . bb_seo_page_name( $page ) . '”.';
		return null;
	}
	if ( isset( bb_routes()[ $slug ] ) ) {
		$error = 'To dawny adres strony „' . bb_seo_page_name( $slug ) . '” (przekierowuje na jej obecny adres). Wybierz inny.';
		return null;
	}
	return $slug;
}

/** Tworzy szkic podstrony. Wynik: identyfikator albo null z komunikatem. */
function bb_cp_create( $form, &$error ) {
	$name = bb_cp_cut( $form['name'], 80 );
	if ( '' === $name ) {
		$error = 'Wpisz nazwę podstrony.';
		return null;
	}
	$slug = bb_cp_slug_check( $form['slug'], $name, $error );
	if ( null === $slug ) {
		return null;
	}
	$all = bb_custom_pages();
	if ( count( $all ) >= 100 ) {
		$error = 'Na stronie jest już 100 podstron z panelu. Usuń niepotrzebne, żeby dodać nową.';
		return null;
	}
	$kind            = isset( bb_cp_kinds()[ $form['kind'] ] ) ? $form['kind'] : 'usluga';
	$p               = bb_cp_blank();
	$p['name']       = $name;
	$p['kind']       = $kind;
	$p['created']    = time();
	$p['modified']   = time();
	$p['blocks']     = bb_cp_starter_blocks( $kind );
	$p['type']       = '';
	$all[ $slug ]    = $p;
	if ( ! bb_custom_pages_store( $all ) ) {
		$error = 'Nie udało się zapisać (sprawdź uprawnienia zapisu do folderu data).';
		return null;
	}
	return $slug;
}

/** Usuwa podstronę: jej ustawienia SEO, odnośniki do niej jako strony nadrzędnej i (gdy była opublikowana) przekierowuje jej adres. */
function bb_cp_delete( $id ) {
	$all = bb_custom_pages();
	if ( ! isset( $all[ $id ] ) ) {
		return false;
	}
	$p      = $all[ $id ];
	$slug   = bb_page_slug( $id );
	$parent = bb_cp_parent( $id );
	$target = null !== $parent ? $parent : '/';
	unset( $all[ $id ] );
	foreach ( $all as $other => $o ) {
		if ( $o['parent'] === $id ) {
			$all[ $other ]['parent'] = '';
		}
	}
	if ( ! bb_custom_pages_store( $all ) ) {
		return false;
	}
	$seo = get_option( 'bb_seo_pages', array() );
	if ( is_array( $seo ) && isset( $seo[ $id ] ) ) {
		unset( $seo[ $id ] );
		update_option( 'bb_seo_pages', $seo );
		bb_page_settings( true );
	}
	/* przekierowania z panelu na tę podstronę prowadzą teraz tam, dokąd jej adres */
	$cfg     = bb_redirects_custom();
	$changed = false;
	foreach ( $cfg['items'] as $k => $it ) {
		$to = (string) preg_replace( '/#.*$/s', '', $it['to'] );
		if ( $to === $id || $to === $slug ) {
			$cfg['items'][ $k ]['to'] = $target;
			$changed                  = true;
		}
	}
	if ( $p['pub'] ) {
		foreach ( array_unique( array( $slug, $id ) ) as $addr ) {
			$key = bb_redirect_key( $addr );
			if ( ! isset( $cfg['items'][ $key ] ) && null === bb_redirect_lookup( $key ) ) {
				$cfg['items'][ $key ] = array(
					'from' => $key,
					'to'   => $target,
					'auto' => true,
					'time' => time(),
				);
				$changed              = true;
			}
		}
	}
	return $changed ? bb_redirects_store( $cfg ) : true;
}

/** Strony, które mogą być nadrzędne dla podstrony (bez niej samej, jej podstron i podstron, które same mają nadrzędną). */
function bb_cp_parent_options( $id ) {
	$out = array();
	foreach ( array_keys( bb_routes() ) as $r ) {
		if ( '/' === $r || $r === $id || '/polityka-prywatnosci-i-plikow-cookies/' === $r ) {
			continue;
		}
		$c = bb_custom_page( $r );
		if ( null !== $c && '' !== $c['parent'] ) {
			continue;   // nadrzędną może być tylko podstrona bez własnej nadrzędnej (okruszki do trzech poziomów)
		}
		$out[ $r ] = bb_seo_page_name( $r ) . ( null !== $c && 'published' !== $c['status'] ? ' (szkic)' : '' );
	}
	return $out;
}

/** Czy podstrona ma podstrony (wtedy sama nie może mieć nadrzędnej: okruszki mają najwyżej trzy poziomy). */
function bb_cp_has_children( $id ) {
	foreach ( bb_custom_pages() as $o ) {
		if ( $o['parent'] === $id ) {
			return true;
		}
	}
	return false;
}

/**
 * Zdjęcie z formularza: dodaje wgrane pliki do biblioteki. Wynik: lista identyfikatorów; błędy w $errors[ $field ].
 * $context (adres podstrony) daje nazwę plikom z aparatu, np. IMG_1234.jpg zapisze się jako „dj-na-wesele-dj-blazej.webp”.
 */
function bb_cp_uploads( $field, &$errors, $context = '' ) {
	$ids = array();
	if ( empty( $_FILES[ $field ] ) || ! is_array( $_FILES[ $field ] ) ) {
		return $ids;
	}
	$f     = $_FILES[ $field ];
	$names = is_array( $f['name'] ) ? array_keys( $f['name'] ) : array( null );
	foreach ( $names as $i ) {
		$err = (int) ( null === $i ? $f['error'] : $f['error'][ $i ] );
		$tmp = (string) ( null === $i ? $f['tmp_name'] : $f['tmp_name'][ $i ] );
		if ( UPLOAD_ERR_NO_FILE === $err ) {
			continue;
		}
		if ( UPLOAD_ERR_OK !== $err || ! is_uploaded_file( $tmp ) ) {
			$errors[ $field ] = 'Nie udało się odebrać pliku (może jest za duży dla tego hostingu, limit: ' . ini_get( 'upload_max_filesize' ) . ').';
			continue;
		}
		$name  = (string) ( null === $i ? $f['name'] : $f['name'][ $i ] );
		$added = bb_media_add( (string) file_get_contents( $tmp ), $name, $context );
		if ( is_string( $added[1] ) ) {
			$errors[ $field ] = $added[1];
		} else {
			$ids[] = (int) $added[0];
		}
	}
	return $ids;
}

/** Podstrona z wysłanego formularza (bez zapisu). Błędy w $errors. */
function bb_cp_from_post( $id, $cur, &$errors ) {
	$in  = $_POST;
	$get = function ( $k ) use ( $in ) {
		return isset( $in[ $k ] ) && is_scalar( $in[ $k ] ) ? (string) $in[ $k ] : '';
	};
	$new         = $cur;
	$new['name'] = bb_cp_cut( $get( 'name' ), 80 );
	if ( '' === $new['name'] ) {
		$errors['name'] = 'Wpisz nazwę podstrony.';
	}
	$new['menu']      = bb_cp_cut( $get( 'menu' ), 40 );
	$new['kind']      = isset( bb_cp_kinds()[ $get( 'kind' ) ] ) ? $get( 'kind' ) : $cur['kind'];
	$new['place']     = isset( bb_cp_places()[ $get( 'place' ) ] ) ? $get( 'place' ) : $cur['place'];
	$new['status']    = 'published' === $get( 'status' ) ? 'published' : 'draft';
	$new['h1']        = bb_cp_cut( $get( 'h1' ), 150 );
	$new['lead']      = bb_cp_cut( $get( 'lead' ), 600, true );
	$new['image_alt'] = bb_cp_cut( $get( 'image_alt' ), 200 );
	$new['type']      = isset( bb_inquiry_types()[ $get( 'type' ) ] ) ? $get( 'type' ) : '';
	$parent           = $get( 'parent' );
	$new['parent']    = '';
	if ( '' !== $parent ) {
		if ( isset( bb_cp_parent_options( $id )[ $parent ] ) && ! bb_cp_has_children( $id ) ) {
			$new['parent'] = $parent;
		} elseif ( bb_cp_has_children( $id ) ) {
			$errors['parent'] = 'Ta podstrona ma swoje podstrony, więc sama nie może mieć strony nadrzędnej.';
		}
	}

	/* zdjęcie główne */
	$choice = $get( 'image' );
	if ( 'none' === $choice ) {
		$new['image'] = 0;
	} elseif ( 'upload' === $choice ) {
		$up = bb_cp_uploads( 'image_file', $errors, bb_page_slug( $id ) );
		if ( $up ) {
			$new['image'] = $up[0];
		} elseif ( empty( $errors['image_file'] ) ) {
			$errors['image_file'] = 'Wybierz plik zdjęcia albo zaznacz inną opcję.';
		}
	} elseif ( ctype_digit( $choice ) && wp_attachment_is_image( (int) $choice ) ) {
		$new['image'] = (int) $choice;
	}

	/* sekcje */
	$blocks = array();
	$posted = isset( $in['blocks'] ) && is_array( $in['blocks'] ) ? $in['blocks'] : array();
	ksort( $posted, SORT_NUMERIC );
	foreach ( $posted as $i => $b ) {
		if ( ! is_array( $b ) || ! isset( $b['t'] ) ) {
			continue;
		}
		$t   = (string) $b['t'];
		$row = array(
			't'  => $t,
			'h2' => isset( $b['h2'] ) ? $b['h2'] : '',
		);
		if ( 'sketch' === $t ) {
			$row['cells'] = bb_sk_from_post( $i, isset( $b['cells'] ) && is_array( $b['cells'] ) ? $b['cells'] : array(), $id, $errors );
		} elseif ( 'text' === $t ) {
			$row['body'] = isset( $b['body'] ) ? $b['body'] : '';
		} elseif ( 'gallery' === $t ) {
			$row['items'] = array();
			$have         = array();
			foreach ( isset( $b['items'] ) && is_array( $b['items'] ) ? $b['items'] : array() as $it ) {
				if ( is_array( $it ) && ! empty( $it['id'] ) && empty( $it['del'] ) && wp_attachment_is_image( (int) $it['id'] ) ) {
					$row['items'][]           = array(
						'id'  => (int) $it['id'],
						'alt' => isset( $it['alt'] ) ? $it['alt'] : '',
					);
					$have[ (int) $it['id'] ] = true;
				}
			}
			$add = isset( $b['lib'] ) && is_array( $b['lib'] ) ? $b['lib'] : array();
			foreach ( $add as $mid ) {
				if ( ctype_digit( (string) $mid ) && ! isset( $have[ (int) $mid ] ) && wp_attachment_is_image( (int) $mid ) ) {
					$row['items'][]          = array(
						'id'  => (int) $mid,
						'alt' => '',
					);
					$have[ (int) $mid ] = true;
				}
			}
			foreach ( bb_cp_uploads( 'gal_files', $errors, bb_page_slug( $id ) ) as $mid ) {
				$row['items'][] = array(
					'id'  => $mid,
					'alt' => '',
				);
			}
		} elseif ( 'opinions' === $t ) {
			$row['ids'] = isset( $b['ids'] ) && is_array( $b['ids'] ) ? array_values( array_filter( $b['ids'], 'is_string' ) ) : array();
		} elseif ( 'faq' === $t ) {
			$row['items'] = array();
			foreach ( isset( $b['faq'] ) && is_array( $b['faq'] ) ? $b['faq'] : array() as $it ) {
				if ( is_array( $it ) && empty( $it['del'] ) ) {
					$row['items'][] = array(
						'q' => isset( $it['q'] ) ? $it['q'] : '',
						'a' => isset( $it['a'] ) ? $it['a'] : '',
					);
				}
			}
		}
		$blocks[] = $row;
	}
	$new['blocks'] = $blocks;
	$new           = bb_cp_norm( $new );
	foreach ( $new['blocks'] as $b ) {
		if ( 'faq' === $b['t'] ) {
			foreach ( $b['items'] as $it ) {
				if ( '' === $it['q'] || '' === $it['a'] ) {
					$errors['faq'] = 'Każde pytanie potrzebuje odpowiedzi (i odwrotnie). Uzupełnij albo zaznacz „usuń”.';
				}
			}
		}
	}
	return $new;
}

/** Nowa, pusta sekcja podanego rodzaju (szkic dostaje dwa puste okna: tekst i zdjęcie). */
function bb_cp_blank_block( $type ) {
	$new = array(
		't'  => $type,
		'h2' => '',
	);
	if ( 'sketch' === $type ) {
		$new['cells'] = bb_sk_starter_cells();
	} elseif ( 'text' === $type ) {
		$new['body'] = '';
	} elseif ( 'opinions' === $type ) {
		$new['ids'] = array();
	} else {
		$new['items'] = array();
	}
	return $new;
}

/** Czynność przycisku (dodanie, wstawienie, przesunięcie, usunięcie sekcji, zdjęcia albo obszaru szkicu). Wynik: kotwica do przewinięcia po zapisie. */
function bb_cp_apply_op( &$p, $op ) {
	$blocks = $p['blocks'];
	$n      = count( $blocks );
	if ( preg_match( '/^(add|ins):(?:(\d+):)?(sketch|text|gallery|opinions|faq)$/', $op, $m ) ) {
		$type = $m[3];
		$at   = 'ins' === $m[1] && '' !== $m[2] ? min( (int) $m[2], $n ) : $n;   // add: na końcu, ins:N: przed sekcją o numerze N
		if ( 'gallery' === $type ) {
			foreach ( $blocks as $i => $b ) {
				if ( 'gallery' === $b['t'] ) {
					return '#blok-' . $i;   // jedna galeria na podstronę
				}
			}
		}
		if ( $n >= 30 ) {
			return '';
		}
		array_splice( $p['blocks'], $at, 0, array( bb_cp_blank_block( $type ) ) );
		return '#blok-' . $at;
	}
	if ( preg_match( '/^skadd:(\d+):(text|photo)$/', $op, $m ) && (int) $m[1] < $n && 'sketch' === $blocks[ (int) $m[1] ]['t'] ) {
		$b    = (int) $m[1];
		$cell = bb_sk_new_cell( $p['blocks'][ $b ]['cells'], $m[2] );
		if ( null !== $cell ) {
			$p['blocks'][ $b ]['cells'][] = $cell;
		}
		return '#blok-' . $b;
	}
	if ( preg_match( '/^(up|down|del):(\d+)$/', $op, $m ) && (int) $m[2] < $n ) {
		$i = (int) $m[2];
		if ( 'del' === $m[1] ) {
			array_splice( $p['blocks'], $i, 1 );
			return $i > 0 ? '#blok-' . ( $i - 1 ) : '#sekcje';
		}
		$j = 'up' === $m[1] ? $i - 1 : $i + 1;
		if ( $j < 0 || $j >= $n ) {
			return '#blok-' . $i;
		}
		$tmp             = $p['blocks'][ $i ];
		$p['blocks'][ $i ] = $p['blocks'][ $j ];
		$p['blocks'][ $j ] = $tmp;
		return '#blok-' . $j;
	}
	if ( preg_match( '/^(gup|gdown):(\d+):(\d+)$/', $op, $m ) && (int) $m[2] < $n && 'gallery' === $blocks[ (int) $m[2] ]['t'] ) {
		$b     = (int) $m[2];
		$i     = (int) $m[3];
		$items = $p['blocks'][ $b ]['items'];
		$j     = 'gup' === $m[1] ? $i - 1 : $i + 1;
		if ( $i < count( $items ) && $j >= 0 && $j < count( $items ) ) {
			$tmp                            = $items[ $i ];
			$items[ $i ]                    = $items[ $j ];
			$items[ $j ]                    = $tmp;
			$p['blocks'][ $b ]['items'] = $items;
		}
		return '#blok-' . $b;
	}
	return '';
}

/* ---------- widoki ---------- */

/** Biblioteka zdjęć do wyboru (najnowsze 60): $type radio (jedno zdjęcie) albo checkbox (kilka). */
function bb_cp_admin_library( $name, $type, $label ) {
	$all = bb_data_read( 'media' );
	krsort( $all, SORT_NUMERIC );
	$out = '';
	foreach ( array_slice( $all, 0, 60, true ) as $mid => $rec ) {
		$thumb = isset( $rec['sizes']['medium']['f'] ) ? $rec['sizes']['medium']['f'] : ( isset( $rec['sizes']['full']['f'] ) ? $rec['sizes']['full']['f'] : '' );
		if ( '' !== $thumb ) {
			$out .= '<label class="lib__item"><input type="' . $type . '" name="' . bb_h( $name ) . '" value="' . (int) $mid . '" aria-label="' . bb_h( $label ) . ' nr ' . (int) $mid . '">'
				. '<img src="' . bb_h( bb_uploads_url( $thumb ) ) . '" alt="" loading="lazy"></label>';
		}
	}
	return '' !== $out ? '<div class="lib">' . $out . '</div>' : '';
}

/** Miniatura zdjęcia z biblioteki do panelu. */
function bb_cp_admin_thumb( $id ) {
	$src = wp_get_attachment_image_src( $id, 'medium' );
	return $src ? '<img class="cp-thumb" src="' . bb_h( $src[0] ) . '" alt="" loading="lazy">' : '';
}

/** Ściąga formatowania tekstu. */
function bb_cp_admin_help() {
	return '<details class="cp-help"><summary>Jak formatować tekst</summary>'
		. '<p>Pusty wiersz zaczyna nowy akapit. Pozostałe oznaczenia:</p><ul>'
		. '<li><code>### Podtytuł</code> podtytuł (nagłówek H3) w sekcji</li>'
		. '<li><code>- pozycja</code> lista punktowana, <code>1. pozycja</code> lista numerowana (każda pozycja w osobnym wierszu)</li>'
		. '<li><code>**ważne słowa**</code> pogrubienie</li>'
		. '<li><code>[DJ na wesele](/dj-na-wesele/)</code> link do podstrony (adres z ukośnikami), <code>[zadzwoń](tel:+48502169499)</code>, <code>[napisz](mailto:info@biurkowski.pl)</code>,'
		. ' <code>[Instagram](https://www.instagram.com/djblazejb/)</code> (inna strona otworzy się w nowej karcie)</li>'
		. '</ul><p>Link do podstrony, której adres później się zmieni, sam poprowadzi pod nowy adres.</p></details>';
}

/** Lista podstron i formularz nowej podstrony. */
function bb_cp_admin_list( $admin, $form, $error, $msg ) {
	$rows = '';
	foreach ( bb_custom_pages() as $id => $p ) {
		if ( null === bb_custom_page( $id ) ) {
			continue;
		}
		$key   = rawurlencode( bb_seo_admin_key( $id ) );
		$tags  = 'published' === $p['status'] ? '<span class="tag tag--ok">opublikowana</span>' : '<span class="tag tag--err">szkic</span>';
		$tags .= '<span class="tag">' . bb_h( bb_cp_kinds()[ $p['kind'] ] ) . '</span>';
		$tags .= '<span class="tag">' . bb_h( array( 'menu' => 'menu i stopka', 'footer' => 'stopka', 'none' => 'bez linku w menu' )[ $p['place'] ] ) . '</span>';
		$rows .= '<li><span><strong>' . bb_h( bb_cp_name( $p ) ) . '</strong> <span class="muted">' . bb_h( bb_page_slug( $id ) ) . '</span>' . $tags . '</span>'
			. '<span class="actions"><a class="btn btn--small" href="' . bb_h( $admin . '/podstrony?strona=' . $key ) . '">Edytuj</a>'
			. '<a class="btn btn--light btn--small" href="' . bb_h( bb_page_url( $id ) ) . '" target="_blank" rel="noopener">Zobacz</a></span></li>';
	}
	$kinds = '';
	foreach ( bb_cp_kinds() as $k => $label ) {
		$kinds .= '<option value="' . bb_h( $k ) . '"' . ( $k === $form['kind'] ? ' selected' : '' ) . '>' . bb_h( $label ) . '</option>';
	}
	$site = rtrim( (string) bb_seo_data()['site'], '/' );
	return '<h1>Podstrony</h1>'
		. '<p class="muted">Nowe podstrony usług i poradniki z gotowego szablonu podstrony (wygląd, menu, formularz zapytania i stopka jak na podstronie Wesela).'
		. ' Treść układasz z sekcji: szkic strony (zaznaczasz obszary na tekst i zdjęcia, każdy można przesunąć i zmienić), tekst, galeria, opinie z Referencji, pytania i odpowiedzi. Tytuł, opis i obrazek podglądu ustawiasz w <a href="' . bb_h( $admin . '/seo' ) . '">SEO stron</a>.</p>'
		. $msg
		. ( '' !== $rows ? '<ul class="list list--seo">' . $rows . '</ul>' : '<p>Nie ma jeszcze podstron utworzonych w panelu.</p>' )
		. '<h2 id="nowa">Nowa podstrona</h2>'
		. ( '' !== $error ? '<div class="err">' . bb_h( $error ) . '</div>' : '' )
		. '<form method="post" class="seo-form" novalidate>' . bb_admin_form_nonce()
		. '<label for="cp-new-name">Nazwa (w menu i okruszkach)</label><input type="text" id="cp-new-name" name="name" maxlength="80" required value="' . bb_h( $form['name'] ) . '" placeholder="np. DJ na wesele">'
		. '<label for="cp-new-slug">Adres</label><div class="prefix"><span>' . bb_h( $site ) . '</span><input type="text" id="cp-new-slug" name="slug" maxlength="200" value="' . bb_h( $form['slug'] ) . '" placeholder="/dj-na-wesele/"></div>'
		. '<p class="hint">Puste: z nazwy. Po polsku, małe litery bez polskich znaków, myślniki między słowami, np. /dj-na-weselu/. Możesz użyć dawnego adresu, który dziś przekierowuje'
		. ' gdzie indziej (np. ze starej strony): po opublikowaniu podstrona ma pierwszeństwo, a do tego czasu przekierowanie działa jak dotąd.</p>'
		. '<label for="cp-new-kind">Rodzaj</label><select id="cp-new-kind" name="kind">' . $kinds . '</select>'
		. '<p class="hint">Usługa: oferta z galerią, opiniami i pytaniami (w danych dla Google: usługa). Poradnik: artykuł z pytaniami (w danych dla Google: artykuł z datą). Inna: sam tekst.</p>'
		. '<button type="submit">Utwórz szkic</button></form>'
		. '<p class="hint">Szkic widzisz tylko Ty (po zalogowaniu). Odwiedzający i Google zobaczą podstronę po zmianie stanu na „Opublikowana”.</p>'
		. '<p><a class="btn btn--light" href="' . bb_h( $admin ) . '">Wróć</a></p>'
		. '<script>(function(){var n=document.getElementById("cp-new-name"),s=document.getElementById("cp-new-slug");if(!n||!s){return;}'
		. 'var map={"ą":"a","ć":"c","ę":"e","ł":"l","ń":"n","ó":"o","ś":"s","ź":"z","ż":"z"};'
		. 'n.addEventListener("input",function(){var v=n.value.toLowerCase().replace(/[ąćęłńóśźż]/g,function(c){return map[c];}).replace(/[^a-z0-9]+/g,"-").replace(/^-+|-+$/g,"");s.placeholder=v?"/"+v+"/":"/dj-na-wesele/";});})();</script>';
}

/** Pola jednej sekcji w formularzu edycji. */
function bb_cp_admin_block( $i, $b, $n ) {
	$types = bb_cp_block_types();
	$f     = 'blocks[' . $i . ']';
	$out   = '<fieldset class="cp-block" id="blok-' . $i . '"><legend>' . ( $i + 1 ) . '. ' . bb_h( $types[ $b['t'] ] ) . '</legend>'
		. '<input type="hidden" name="' . $f . '[t]" value="' . bb_h( $b['t'] ) . '">'
		. '<label for="cp-h2-' . $i . '">Nagłówek sekcji (H2)</label>'
		. '<input type="text" id="cp-h2-' . $i . '" name="' . $f . '[h2]" maxlength="150" value="' . bb_h( $b['h2'] ) . '">';
	if ( 'sketch' === $b['t'] ) {
		$out .= '<p class="hint">Nagłówek jest opcjonalny: napis nad szkicem, np. „Dlaczego warto?”. Puste: sekcja bez nagłówka.</p>' . bb_sk_admin_block( $i, $b );
	} elseif ( 'text' === $b['t'] ) {
		$out .= '<p class="hint">Nagłówek z ważnymi słowami, np. „Ile kosztuje DJ na wesele?”. Puste: sekcja bez nagłówka.</p>'
			. '<label for="cp-body-' . $i . '">Tekst</label><textarea id="cp-body-' . $i . '" name="' . $f . '[body]" rows="12">' . bb_h( $b['body'] ) . '</textarea>';
	} elseif ( 'gallery' === $b['t'] ) {
		$items = '';
		foreach ( $b['items'] as $j => $it ) {
			$g      = $f . '[items][' . $j . ']';
			$items .= '<li class="cp-photo">' . bb_cp_admin_thumb( $it['id'] )
				. '<div class="cp-photo__fields"><input type="hidden" name="' . $g . '[id]" value="' . (int) $it['id'] . '">'
				. '<label for="cp-alt-' . $i . '-' . $j . '">Opis zdjęcia (ALT)' . ( '' === $it['alt'] ? ' <span class="tag tag--err">brak</span>' : '' ) . '</label>'
				. '<input type="text" id="cp-alt-' . $i . '-' . $j . '" name="' . $g . '[alt]" maxlength="200" value="' . bb_h( $it['alt'] ) . '" placeholder="np. Pierwszy taniec Młodej Pary w ciężkim dymie">'
				. '<div class="cp-photo__ops"><label class="check"><input type="checkbox" name="' . $g . '[del]" value="1"> usuń z galerii</label>'
				. ( $j > 0 ? '<button type="submit" class="btn--light btn--small" name="op" value="gup:' . $i . ':' . $j . '" aria-label="Zdjęcie ' . ( $j + 1 ) . ' wcześniej">↑</button>' : '' )
				. ( $j < count( $b['items'] ) - 1 ? '<button type="submit" class="btn--light btn--small" name="op" value="gdown:' . $i . ':' . $j . '" aria-label="Zdjęcie ' . ( $j + 1 ) . ' później">↓</button>' : '' )
				. '</div></div></li>';
		}
		$out .= ( '' !== $items ? '<ol class="cp-photos">' . $items . '</ol>' : '<p class="hint">Galeria jest pusta: dodaj zdjęcia poniżej. Pusta galeria nie pokazuje się na stronie.</p>' )
			. '<p class="hint">Opis ALT mówi Google i osobom niewidomym, co jest na zdjęciu (kilka słów, bez „zdjęcie przedstawia”). Bez opisu zdjęcie dostanie nazwę podstrony z numerem.</p>'
			. '<label for="cp-gal-files">Dodaj zdjęcia z komputera</label><input type="file" id="cp-gal-files" name="gal_files[]" accept="image/jpeg,image/png,image/webp" multiple>'
			. '<p class="hint">Kilka zdjęć naraz (do 20 w jednym zapisie). Zdjęcia zmniejszają się same.</p>';
		$lib  = bb_cp_admin_library( $f . '[lib][]', 'checkbox', 'Dodaj zdjęcie' );
		$out .= '' !== $lib ? '<details class="cp-lib"><summary>albo wybierz zdjęcia wgrane wcześniej na stronę</summary>' . $lib . '</details>' : '';
	} elseif ( 'opinions' === $b['t'] ) {
		$list = '';
		foreach ( bb_cp_opinion_defs() as $k => $o ) {
			$text   = '';
			foreach ( $o['p'] as $pk ) {
				$text .= ' ' . wp_strip_all_tags( bb_get( $pk ) );
			}
			$author = '' !== $o['a'] ? wp_strip_all_tags( bb_get( $o['a'] ) ) : '';
			$list  .= '<label class="check cp-op"><input type="checkbox" name="' . $f . '[ids][]" value="' . bb_h( $k ) . '"' . ( in_array( $k, $b['ids'], true ) ? ' checked' : '' ) . '>'
				. '<span><strong>' . bb_h( '' !== $author ? $author : 'Bez podpisu' ) . '</strong> ' . bb_h( bb_cp_cut( trim( $text ), 150 ) ) . '…</span></label>';
		}
		$out .= '<p class="hint">Zaznacz opinie z Referencji, najlepiej 2 do 4 pasujące do tematu podstrony (zaznaczone: ' . count( $b['ids'] ) . '). Poprawki opinii na stronie Referencje pojawią się też tutaj.</p>'
			. '<div class="cp-ops">' . $list . '</div>';
	} elseif ( 'faq' === $b['t'] ) {
		$rows  = '';
		$items = $b['items'];
		$extra = $items ? 1 : 3;
		for ( $k = 0; $k < $extra; $k++ ) {
			$items[] = array(
				'q' => '',
				'a' => '',
			);
		}
		foreach ( $items as $j => $it ) {
			$g     = $f . '[faq][' . $j . ']';
			$empty = '' === $it['q'] && '' === $it['a'];
			$rows .= '<div class="cp-qa' . ( $empty ? ' cp-qa--new' : '' ) . '"><label for="cp-q-' . $i . '-' . $j . '">' . ( $empty ? 'Nowe pytanie' : 'Pytanie ' . ( $j + 1 ) ) . '</label>'
				. '<input type="text" id="cp-q-' . $i . '-' . $j . '" name="' . $g . '[q]" maxlength="300" value="' . bb_h( $it['q'] ) . '">'
				. '<label for="cp-a-' . $i . '-' . $j . '">Odpowiedź</label><textarea id="cp-a-' . $i . '-' . $j . '" name="' . $g . '[a]" rows="4">' . bb_h( $it['a'] ) . '</textarea>'
				. ( $empty ? '' : '<label class="check"><input type="checkbox" name="' . $g . '[del]" value="1"> usuń to pytanie</label>' ) . '</div>';
		}
		$out .= '<p class="hint">Pytania, które klienci zadają najczęściej. Na stronie rozwijają się po kliknięciu, a odpowiedzi są w kodzie strony (widzi je Google).'
			. ' Puste pola „Nowe pytanie” są pomijane; po zapisie pojawi się kolejne puste.</p>' . $rows;
	}
	$out .= '<div class="cp-block__ops">'
		. ( $i > 0 ? '<button type="submit" class="btn--light btn--small" name="op" value="up:' . $i . '">↑ Wyżej</button>' : '' )
		. ( $i < $n - 1 ? '<button type="submit" class="btn--light btn--small" name="op" value="down:' . $i . '">↓ Niżej</button>' : '' )
		. '<button type="submit" class="btn--light btn--small cp-del" name="op" value="del:' . $i . '" onclick="return confirm(\'Usunąć tę sekcję z podstrony?\')">Usuń sekcję</button>'
		. '</div></fieldset>';
	return $out;
}

/** Formularz edycji podstrony. */
function bb_cp_admin_form( $admin, $id, $p, $errors, $msg ) {
	$key  = rawurlencode( bb_seo_admin_key( $id ) );
	$self = $admin . '/podstrony?strona=' . $key;
	$err  = function ( $k ) use ( $errors ) {
		return isset( $errors[ $k ] ) ? '<p class="field-err">' . bb_h( $errors[ $k ] ) . '</p>' : '';
	};
	$opt  = function ( $list, $cur ) {
		$o = '';
		foreach ( $list as $v => $label ) {
			$o .= '<option value="' . bb_h( $v ) . '"' . ( (string) $v === (string) $cur ? ' selected' : '' ) . '>' . bb_h( $label ) . '</option>';
		}
		return $o;
	};
	$radio = function ( $name, $list, $cur ) {
		$o = '';
		foreach ( $list as $v => $label ) {
			$o .= '<label class="check"><input type="radio" name="' . $name . '" value="' . bb_h( $v ) . '"' . ( (string) $v === (string) $cur ? ' checked' : '' ) . '> ' . bb_h( $label ) . '</label>';
		}
		return $o;
	};
	$meta    = bb_page_meta( $id );
	$url     = bb_page_full_url( $id );
	$draft   = 'published' !== $p['status'];
	$before  = $draft ? bb_redirect_lookup( bb_page_slug( $id ) ) : null;
	$before  = null !== $before ? bb_redirect_resolve( $before ) : null;
	$types   = array( '' => 'Bez wyboru (klient wybiera sam)' ) + bb_inquiry_types();
	$parents = array( '' => 'Brak (okruszki: Strona główna / ta podstrona)' ) + bb_cp_parent_options( $id );
	$has_gallery = false;
	foreach ( $p['blocks'] as $b ) {
		$has_gallery = $has_gallery || 'gallery' === $b['t'];
	}
	$add = '';
	foreach ( bb_cp_block_types() as $t => $label ) {
		if ( 'gallery' !== $t || ! $has_gallery ) {
			$add .= '<button type="submit" class="btn--light btn--small" name="op" value="add:' . $t . '">+ ' . bb_h( $label ) . '</button>';
		}
	}
	/* wycięcie między sekcjami: przycisk „Wstaw sekcję tutaj” rozwija wybór rodzaju nowej sekcji w tym miejscu */
	$slot   = function ( $at ) use ( $p, $has_gallery ) {
		if ( count( $p['blocks'] ) >= 30 ) {
			return '';
		}
		$btns = '';
		foreach ( bb_cp_block_types() as $t => $label ) {
			if ( 'gallery' !== $t || ! $has_gallery ) {
				$btns .= '<button type="submit" class="btn--light btn--small" name="op" value="ins:' . $at . ':' . $t . '">' . bb_h( $label ) . '</button>';
			}
		}
		return '<details class="cp-ins" id="wstaw-' . $at . '"><summary><span>+ Wstaw sekcję tutaj</span></summary><div class="cp-ins__types">' . $btns . '</div></details>';
	};
	$blocks = '';
	$has_sk = false;
	foreach ( $p['blocks'] as $i => $b ) {
		$blocks .= $slot( $i ) . bb_cp_admin_block( $i, $b, count( $p['blocks'] ) );
		$has_sk  = $has_sk || 'sketch' === $b['t'];
	}
	$blocks .= $slot( count( $p['blocks'] ) );
	$skerr   = '';
	foreach ( $errors as $k => $v ) {
		if ( 0 === strpos( (string) $k, 'sk_file_' ) ) {
			$skerr .= '<p class="field-err">' . bb_h( $v ) . '</p>';
		}
	}
	$image = (int) $p['image'];
	$lib   = bb_cp_admin_library( 'image', 'radio', 'Zdjęcie główne' );

	return '<h1>' . bb_h( bb_cp_name( $p ) ) . '</h1>'
		. '<p class="muted">Adres: <a href="' . bb_h( bb_page_url( $id ) ) . '" target="_blank" rel="noopener">' . bb_h( $url ) . '</a>'
		. ( $draft ? ' <span class="tag tag--err">szkic</span>' : ' <span class="tag tag--ok">opublikowana</span>' )
		. '<br><a href="' . bb_h( $admin . '/seo?strona=' . $key ) . '">SEO: tytuł, opis, adres i obrazek podglądu tej podstrony</a>'
		. ' (domyślnie tytuł „' . bb_h( $meta['title'] ) . '”, opis ze wstępu).</p>'
		. ( null !== $before ? '<p class="hint">Dziś odwiedzający pod tym adresem trafiają przekierowaniem na ' . bb_h( $before ) . '. Po opublikowaniu zobaczą tę podstronę.</p>' : '' )
		. $msg . ( $errors ? '<div class="err">Popraw zaznaczone pola. Nic nie zostało zapisane' . ( ! empty( $errors['form'] ) ? ': ' . bb_h( $errors['form'] ) : '.' ) . '</div>' : '' )
		. '<form method="post" enctype="multipart/form-data" class="seo-form cp-form" novalidate>' . bb_admin_form_nonce()
		. '<button type="submit" name="op" value="save" class="cp-default" tabindex="-1" aria-hidden="true">Zapisz</button>'

		. '<fieldset><legend>Stan i miejsce w menu</legend>'
		. '<div class="cp-status">' . $radio( 'status', array( 'draft' => 'Szkic (widzisz tylko Ty)', 'published' => 'Opublikowana (widzą wszyscy, trafia do mapy strony)' ), $p['status'] ) . '</div>'
		. '<label for="cp-name">Nazwa (w okruszkach i na liście)</label><input type="text" id="cp-name" name="name" maxlength="80" required value="' . bb_h( $p['name'] ) . '">' . $err( 'name' )
		. '<label for="cp-menu">Krótka nazwa w menu i stopce</label><input type="text" id="cp-menu" name="menu" maxlength="40" value="' . bb_h( $p['menu'] ) . '" placeholder="' . bb_h( bb_cp_name( $p ) ) . '">'
		. '<p class="hint">Puste: nazwa wyżej. W menu mieści się jedno, dwa słowa.</p>'
		. '<p class="cp-label">Link do podstrony</p>' . $radio( 'place', bb_cp_places(), $p['place'] )
		. '<p class="hint">W menu „Oferta” najlepiej najwyżej dwie, trzy podstrony; pozostałe w stopce. Każdą podstronę warto też podlinkować w tekście innej podstrony.</p>'
		. '<label for="cp-parent">Strona nadrzędna (okruszki)</label><select id="cp-parent" name="parent">' . $opt( $parents, $p['parent'] ) . '</select>' . $err( 'parent' )
		. '<p class="hint">Np. dla „DJ na wesele” strona Wesela: okruszki pokażą Strona główna / Wesela / DJ na wesele.</p>'
		. '<label for="cp-kind">Rodzaj</label><select id="cp-kind" name="kind">' . $opt( bb_cp_kinds(), $p['kind'] ) . '</select>'
		. '</fieldset>'

		. '<fieldset><legend>Nagłówek strony</legend>'
		. '<label for="cp-h1">Nagłówek H1</label><input type="text" id="cp-h1" name="h1" maxlength="150" value="' . bb_h( $p['h1'] ) . '" placeholder="' . bb_h( bb_cp_name( $p ) ) . '">'
		. '<p class="hint">Najważniejszy napis strony, z frazą, której szukają klienci, np. „DJ na wesele Warszawa i Mazowsze”. Puste: nazwa podstrony.</p>'
		. '<label for="cp-lead">Wstęp</label><textarea id="cp-lead" name="lead" rows="3" maxlength="600">' . bb_h( $p['lead'] ) . '</textarea>'
		. '<p class="hint">Dwa, trzy zdania pod nagłówkiem. Z niego powstaje też opis strony w Google (można go zmienić w SEO).</p>'
		. '<p class="cp-label">Zdjęcie główne (tło nagłówka)</p>'
		. ( $image ? bb_cp_admin_thumb( $image ) : '<p class="hint">Bez zdjęcia nagłówek jest niższy, na ciemnym tle.</p>' ) . $err( 'image_file' )
		. '<label class="check"><input type="radio" name="image" value="keep" checked> Bez zmian</label>'
		. ( $image ? '<label class="check"><input type="radio" name="image" value="none"> Bez zdjęcia</label>' : '' )
		. '<label class="check"><input type="radio" name="image" value="upload" id="cp-upload"> Nowy plik: <input type="file" name="image_file" accept="image/jpeg,image/png,image/webp"></label>'
		. ( '' !== $lib ? '<details class="cp-lib"><summary>albo wybierz zdjęcie wgrane wcześniej na stronę</summary>' . $lib . '</details>' : '' )
		. '<p class="hint">Poziome zdjęcie, najlepiej co najmniej 1920 px szerokości, z ważnym elementem pośrodku (napisy leżą na dole po lewej).</p>'
		. '<label for="cp-alt">Opis zdjęcia głównego (ALT)</label><input type="text" id="cp-alt" name="image_alt" maxlength="200" value="' . bb_h( $p['image_alt'] ) . '">'
		. '<label for="cp-type">Rodzaj wydarzenia wybrany w formularzu zapytania</label><select id="cp-type" name="type">' . $opt( $types, $p['type'] ) . '</select>'
		. '</fieldset>'

		. '<h2 id="sekcje">Sekcje</h2>'
		. '<p class="hint">Sekcje pokazują się w tej kolejności między nagłówkiem a formularzem zapytania (formularz, telefon i e-mail są na dole każdej podstrony). Puste sekcje są pomijane.'
		. ' Nową sekcję wstawisz w dowolnym miejscu przyciskiem „Wstaw sekcję tutaj” między sekcjami.</p>'
		. bb_cp_admin_help() . $err( 'faq' ) . $err( 'gal_files' ) . $skerr
		. $blocks
		. '<div class="cp-add"><span>Dodaj sekcję:</span>' . $add . '</div>'
		. '<div class="cp-save"><button type="submit" name="op" value="save">Zapisz</button><button type="submit" name="op" value="view" class="btn--light">Zapisz i zobacz</button></div>'
		. '</form>'
		. '<form method="post" onsubmit="return confirm(\'Usunąć podstronę „' . bb_h( str_replace( array( "'", '\\' ), '', bb_cp_name( $p ) ) ) . '”? Tego nie da się cofnąć poza historią zmian.' . ( $p['pub'] ? ' Jej adres przekieruje na stronę nadrzędną albo główną.' : '' ) . '\')">'
		. bb_admin_form_nonce() . '<input type="hidden" name="action" value="delete"><button type="submit" class="btn--light">Usuń podstronę</button></form>'
		. '<p><a class="btn btn--light" href="' . bb_h( $admin . '/podstrony' ) . '">Wróć do listy podstron</a></p>'
		. '<script>(function(){var f=document.querySelector(\'input[name="image_file"]\'),u=document.getElementById("cp-upload");if(f&&u){f.addEventListener("change",function(){if(f.files.length){u.checked=true;}});}})();</script>'
		. ( $has_sk ? '<script>' . bb_sk_admin_script() . '</script>' : '' );
}

/* ---------- /admin/podstrony ---------- */

function bb_cp_admin( $admin, $method ) {
	$self = $admin . '/podstrony';
	$key  = isset( $_GET['strona'] ) ? (string) $_GET['strona'] : '';
	$msg  = isset( $_GET['ok'] ) ? bb_cp_admin_msg( (string) $_GET['ok'] ) : '';

	/* za duże pliki: serwer odrzuca całe żądanie (puste $_POST), więc mówimy o tym wprost zamiast o wygasłej sesji */
	$too_big = 'POST' === $method && empty( $_POST ) && isset( $_SERVER['CONTENT_LENGTH'] ) && (int) $_SERVER['CONTENT_LENGTH'] > 0;

	if ( '' === $key ) {
		$form  = array(
			'name' => '',
			'slug' => '',
			'kind' => 'usluga',
		);
		$error = '';
		if ( 'POST' === $method ) {
			if ( ! bb_admin_nonce_ok() ) {
				$error = 'Sesja wygasła. Odśwież stronę i spróbuj ponownie.';
			} else {
				foreach ( array_keys( $form ) as $k ) {
					$form[ $k ] = isset( $_POST[ $k ] ) && is_scalar( $_POST[ $k ] ) ? (string) $_POST[ $k ] : $form[ $k ];
				}
				$id = bb_cp_create( $form, $error );
				if ( null !== $id ) {
					bb_redirect( $self . '?strona=' . rawurlencode( bb_seo_admin_key( $id ) ) . '&ok=created' );
				}
			}
		}
		return bb_cp_admin_list( $admin, $form, $error, $msg );
	}

	$id = bb_cp_admin_find( $key );
	if ( null === $id ) {
		return '<h1>Nie ma takiej podstrony</h1><p><a class="btn btn--light" href="' . bb_h( $self ) . '">Wróć do listy podstron</a></p>';
	}
	$page   = bb_custom_pages()[ $id ];
	$errors = array();
	if ( 'POST' === $method ) {
		if ( $too_big ) {
			$errors['form'] = 'pliki są razem za duże dla tego hostingu (limit: ' . ini_get( 'post_max_size' ) . '). Wgraj mniej zdjęć naraz.';
		} elseif ( ! bb_admin_nonce_ok() ) {
			$errors['form'] = 'sesja wygasła. Odśwież stronę i spróbuj ponownie.';
		} elseif ( isset( $_POST['action'] ) && 'delete' === $_POST['action'] ) {
			if ( bb_cp_delete( $id ) ) {
				bb_redirect( $self . '?ok=deleted' );
			}
			$errors['form'] = 'nie udało się usunąć (sprawdź uprawnienia zapisu do folderu data).';
		} else {
			$op     = isset( $_POST['op'] ) && is_string( $_POST['op'] ) ? $_POST['op'] : 'save';
			$new    = bb_cp_from_post( $id, $page, $errors );
			$anchor = bb_cp_apply_op( $new, $op );
			if ( ! $errors ) {
				if ( json_encode( $new ) !== json_encode( $page ) ) {
					$new['modified'] = time();
					if ( 'published' === $new['status'] && ! $new['pub'] ) {
						$new['pub'] = time();
					}
					$all        = bb_custom_pages();
					$all[ $id ] = $new;
					if ( ! bb_custom_pages_store( $all ) ) {
						$errors['form'] = 'nie udało się zapisać (sprawdź uprawnienia zapisu do folderu data).';
					}
				}
				if ( ! $errors ) {
					if ( 'view' === $op ) {
						bb_redirect( bb_page_url( $id ) );
					}
					bb_redirect( $self . '?strona=' . rawurlencode( $key ) . '&ok=saved' . $anchor );
				}
			}
			$page = $new;
		}
	}
	return bb_cp_admin_form( $admin, $id, $page, $errors, $msg );
}
