<?php
/**
 * Panel SEO (/admin/seo) i przekierowań (/admin/przekierowania).
 *
 * /admin/seo: dla każdej strony tytuł (title), opis (meta description), osobny nagłówek H1, adres strony, adres kanoniczny,
 * ukrycie przed wyszukiwarkami (noindex) i obrazek podglądu linku (Open Graph, przycinany do 1200 x 630 px). Puste pole = wartość z projektu.
 * Zmiana adresu strony dopisuje przekierowanie 301 ze starego adresu, a linki w szablonach idą za nowym adresem (cms/pages.php).
 *
 * /admin/przekierowania: lista „stary adres => nowy adres” (dodawanie, zmiana, usuwanie), wpisy ze starej strony na WordPressie
 * (zmiana celu albo wyłączenie) i reguły dla grup adresów (tylko do wglądu). Cel przekierowania jest sprawdzany przy zapisie:
 * musi prowadzić do istniejącej strony i nie może tworzyć pętli. Łańcuchów nie ma, bo cel jest zawsze rozwiązywany do końca (cms/redirect.php).
 *
 * Dane: opcje bb_seo_pages i bb_redirects (data/options.php, z historią zmian jak treści z edytora).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------- pomocnicze ---------- */

/** Klucz strony w adresie panelu (?strona=wedding; strona główna: glowna). */
function bb_seo_admin_key( $id ) {
	return '/' === $id ? 'glowna' : trim( (string) $id, '/' );
}

function bb_seo_admin_find( $key ) {
	foreach ( array_keys( bb_routes() ) as $id ) {
		if ( bb_seo_admin_key( $id ) === (string) $key ) {
			return $id;
		}
	}
	return null;
}

/** Nazwa strony w panelu (np. „Wesela”). */
function bb_seo_page_name( $id ) {
	$meta = bb_page_meta( $id );
	return ! empty( $meta['name'] ) ? (string) $meta['name'] : (string) $id;
}

/** Wartość z projektu (title, description, h1) dla strony; dla podstrony z panelu: z jej treści. */
function bb_seo_page_default( $id, $key ) {
	$meta = bb_page_meta( $id );
	return isset( $meta[ $key ] ) ? (string) $meta[ $key ] : '';
}

/** Liczba znaków (z polskimi literami). */
function bb_seo_len( $text ) {
	return function_exists( 'mb_strlen' ) ? mb_strlen( (string) $text, 'UTF-8' ) : (int) preg_match_all( '/./us', (string) $text );
}

/** Tekst jednowierszowy z pola formularza: bez znaków sterujących i podwójnych spacji, najwyżej $max znaków. */
function bb_seo_clean( $value, $max ) {
	$text = is_scalar( $value ) ? (string) $value : '';
	if ( '' === $text || ! preg_match( '//u', $text ) ) {
		return '';
	}
	$text = trim( (string) preg_replace( '/\s+/u', ' ', (string) preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $text ) ) );
	if ( function_exists( 'mb_substr' ) ) {
		return mb_substr( $text, 0, $max, 'UTF-8' );
	}
	return preg_match( '/^.{0,' . (int) $max . '}/us', $text, $m ) ? $m[0] : '';
}

/** Adres podstrony z tego, co wpisano: bez domeny, małe litery, polskie znaki na łacińskie, spacje na myślniki, ukośniki na początku i końcu. */
function bb_slug_normalize( $raw ) {
	$s = trim( (string) $raw );
	if ( preg_match( '#^https?://#i', $s ) ) {
		$s = (string) parse_url( $s, PHP_URL_PATH );
	}
	$s = strtr(
		$s,
		array(
			'ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n', 'ó' => 'o', 'ś' => 's', 'ź' => 'z', 'ż' => 'z',
			'Ą' => 'a', 'Ć' => 'c', 'Ę' => 'e', 'Ł' => 'l', 'Ń' => 'n', 'Ó' => 'o', 'Ś' => 's', 'Ź' => 'z', 'Ż' => 'z',
		)
	);
	$s = strtolower( $s );
	$s = (string) preg_replace( '/[\s_]+/', '-', $s );
	$s = (string) preg_replace( '#/+#', '/', $s );
	$s = trim( $s, '/' );
	return '' === $s ? '' : '/' . $s . '/';
}

/** Zapisuje ustawienia jednej strony (puste pola nie są zapisywane). */
function bb_seo_store_page( $id, $p ) {
	$raw  = get_option( 'bb_seo_pages', array() );
	$raw  = is_array( $raw ) ? $raw : array();
	$keep = array();
	foreach ( $p as $k => $v ) {
		if ( '' !== $v && false !== $v && 0 !== $v && null !== $v ) {
			$keep[ $k ] = $v;
		}
	}
	if ( $keep ) {
		$raw[ $id ] = $keep;
	} else {
		unset( $raw[ $id ] );
	}
	$ok = update_option( 'bb_seo_pages', $raw );
	bb_page_settings( true );
	return $ok;
}

/** Zapisuje przekierowania z panelu: [ items => [ klucz => wpis ], off => [ klucz => true ] ]. */
function bb_redirects_store( $cfg ) {
	$items = array_values( isset( $cfg['items'] ) ? (array) $cfg['items'] : array() );
	$off   = array_keys( isset( $cfg['off'] ) ? (array) $cfg['off'] : array() );
	$ok    = update_option(
		'bb_redirects',
		array(
			'items' => $items,
			'off'   => $off,
		)
	);
	bb_redirects_reset();
	return $ok;
}

/**
 * Obrazek podglądu linku ze zdjęcia z biblioteki: kopia przycięta do proporcji 1200 x 630 (środek kadru, trochę wyżej niż środek,
 * żeby nie ucinać głów) i zmniejszona do 1200 px szerokości, zapisana jako JPG w uploads/og/. Wynik: [ f, w, h ] albo komunikat błędu.
 */
function bb_seo_og_make( $media_id ) {
	$all = bb_data_read( 'media' );
	$id  = (int) $media_id;
	if ( empty( $all[ $id ]['sizes']['full']['f'] ) ) {
		return 'Nie ma takiego zdjęcia w bibliotece.';
	}
	$sizes = $all[ $id ]['sizes'];
	$full  = $sizes['full'];
	$large = isset( $sizes['large']['f'] ) ? $sizes['large'] : $full;
	$plain = array(
		'f' => (string) $large['f'],
		'w' => (int) $large['w'],
		'h' => (int) $large['h'],
	);
	if ( ! function_exists( 'imagecreatefromstring' ) || ! function_exists( 'imagejpeg' ) || ! bb_memory_ok( (int) $full['w'], (int) $full['h'] ) ) {
		return $plain;   // bez GD: zdjęcie bez przycięcia (Facebook przytnie je sam)
	}
	$bytes = @file_get_contents( bb_root() . '/uploads/' . $full['f'] );
	$im    = is_string( $bytes ) ? @imagecreatefromstring( $bytes ) : false;
	if ( ! $im ) {
		return 'Nie udało się odczytać zdjęcia z biblioteki.';
	}
	$w     = imagesx( $im );
	$h     = imagesy( $im );
	$ratio = 1200 / 630;
	if ( $w / $h > $ratio ) {
		$ch = $h;
		$cw = (int) round( $h * $ratio );
		$cx = (int) floor( ( $w - $cw ) / 2 );
		$cy = 0;
	} else {
		$cw = $w;
		$ch = (int) round( $w / $ratio );
		$cx = 0;
		$cy = (int) floor( ( $h - $ch ) * 0.4 );
	}
	$ow  = min( 1200, $cw );
	$oh  = max( 1, (int) round( $ow / $ratio ) );
	$dst = imagecreatetruecolor( $ow, $oh );
	imagefilledrectangle( $dst, 0, 0, $ow, $oh, imagecolorallocate( $dst, 255, 255, 255 ) );   // przezroczyste tło PNG: białe
	imagecopyresampled( $dst, $im, 0, 0, $cx, $cy, $ow, $oh, $cw, $ch );
	bb_gd_free( $im );
	$dir = bb_root() . '/uploads/og';
	if ( ! is_dir( $dir ) && ! @mkdir( $dir, 0755, true ) ) {
		bb_gd_free( $dst );
		return 'Nie udało się utworzyć folderu uploads/og (sprawdź uprawnienia zapisu do folderu uploads).';
	}
	// nazwa od zdjęcia źródłowego (np. og/wesela-sala-1200x630.jpg); starsze zdjęcia z losową nazwą dostają nazwę firmy
	$src  = bb_media_slug( pathinfo( (string) $full['f'], PATHINFO_FILENAME ) );
	$src  = preg_match( '/^[a-f0-9]{12}-full$/', $src ) || '' === $src ? 'dj-blazej-biurkowski' : $src;
	$name = 'og/' . bb_media_reserve( $dir, $src . '-' . $ow . 'x' . $oh, 'jpg' ) . '.jpg';
	$ok   = @imagejpeg( $dst, bb_root() . '/uploads/' . $name, 85 );
	bb_gd_free( $dst );
	if ( ! $ok ) {
		@unlink( bb_root() . '/uploads/' . $name );
		return 'Nie udało się zapisać obrazka podglądu.';
	}
	return array(
		'f' => $name,
		'w' => $ow,
		'h' => $oh,
	);
}

/** Adres obrazka podglądu do pokazania w panelu (bez domeny, działa też przed przeniesieniem domeny). */
function bb_seo_image_preview( $id ) {
	$og = bb_page_setting( $id, 'og' );
	if ( is_array( $og ) && ! empty( $og['f'] ) ) {
		return bb_uploads_url( $og['f'] );
	}
	$custom = bb_custom_page( $id );
	if ( null !== $custom && $custom['image'] ) {
		$src = wp_get_attachment_image_src( $custom['image'], 'large' );
		if ( $src ) {
			return $src[0];   // podstrona z panelu: jej zdjęcie główne
		}
	}
	$data = bb_seo_data();
	$page = isset( $data['pages'][ $id ] ) ? $data['pages'][ $id ] : array();
	return get_theme_file_uri( ! empty( $page['image'] ) ? $page['image'] : $data['defaultImage'] );
}

function bb_seo_admin_msg( $code ) {
	$all = array(
		'saved'    => 'Zapisano. Zmiany są już na stronie.',
		'reset'    => 'Przywrócono ustawienia z projektu.',
		'added'    => 'Dodano przekierowanie.',
		'changed'  => 'Zapisano zmianę przekierowania.',
		'deleted'  => 'Usunięto przekierowanie.',
		'off'      => 'Wyłączono przekierowanie ze starej strony. Ten adres pokaże teraz stronę „nie znaleziono” (404).',
		'on'       => 'Włączono z powrotem przekierowanie ze starej strony.',
	);
	return isset( $all[ $code ] ) ? '<div class="ok">' . bb_h( $all[ $code ] ) . '</div>' : '';
}

function bb_admin_nonce_ok() {
	return bb_check_nonce( isset( $_POST['_n'] ) ? $_POST['_n'] : '' );
}

/* ---------- /admin/seo ---------- */

function bb_seo_admin( $admin, $method ) {
	$self = $admin . '/seo';
	$key  = isset( $_GET['strona'] ) ? (string) $_GET['strona'] : '';
	$id   = '' !== $key ? bb_seo_admin_find( $key ) : null;
	$msg  = isset( $_GET['ok'] ) ? bb_seo_admin_msg( (string) $_GET['ok'] ) : '';
	if ( null === $id ) {
		return bb_seo_admin_list( $admin, $msg );
	}
	$values = bb_page_settings()[ $id ];
	$errors = array();
	if ( 'POST' === $method ) {
		if ( ! bb_admin_nonce_ok() ) {
			$errors['form'] = 'Sesja wygasła. Odśwież stronę i spróbuj ponownie.';
		} elseif ( isset( $_POST['action'] ) && 'reset' === $_POST['action'] ) {
			bb_seo_apply( $id, bb_page_blank() );
			bb_redirect( $self . '?strona=' . rawurlencode( $key ) . '&ok=reset' );
		} else {
			$notice = '';
			if ( bb_seo_admin_save( $id, $values, $errors, $notice ) ) {
				bb_redirect( $self . '?strona=' . rawurlencode( $key ) . '&ok=saved' . ( '' !== $notice ? '&uwaga=maly' : '' ) );
			}
		}
	}
	if ( isset( $_GET['uwaga'] ) && 'maly' === $_GET['uwaga'] ) {
		$msg .= '<div class="err">Obrazek podglądu jest mały. Facebook pokazuje duży podgląd od 600 px szerokości, najlepiej wgraj zdjęcie co najmniej 1200 × 630 px.</div>';
	}
	return bb_seo_admin_form( $admin, $id, $values, $errors, $msg );
}

/** Lista stron z najważniejszymi ustawieniami. */
function bb_seo_admin_list( $admin, $msg ) {
	$rows = '';
	foreach ( array_keys( bb_routes() ) as $id ) {
		$s     = bb_page_settings()[ $id ];
		$title = '' !== $s['title'] ? $s['title'] : bb_seo_page_default( $id, 'title' );
		$desc  = '' !== $s['description'] ? $s['description'] : bb_seo_page_default( $id, 'description' );
		$tags  = '';
		if ( $s['noindex'] ) {
			$tags .= '<span class="tag tag--err">ukryta (noindex)</span>';
		}
		if ( '' !== $s['canonical'] ) {
			$tags .= '<span class="tag">inny canonical</span>';
		}
		if ( '' !== $s['h1'] ) {
			$tags .= '<span class="tag tag--ok">własny H1</span>';
		}
		if ( $s['og'] ) {
			$tags .= '<span class="tag tag--ok">własny obrazek</span>';
		}
		if ( bb_page_slug( $id ) !== bb_page_slug_default( $id ) ) {
			$tags .= '<span class="tag tag--ok">zmieniony adres</span>';
		}
		$custom = bb_custom_page( $id );
		if ( null !== $custom ) {
			$tags .= 'published' === $custom['status'] ? '<span class="tag">podstrona z panelu</span>' : '<span class="tag tag--err">szkic</span>';
		}
		$rows .= '<li><span><strong>' . bb_h( bb_seo_page_name( $id ) ) . '</strong> <span class="muted">' . bb_h( bb_page_slug( $id ) ) . '</span>' . $tags
			. '<br><span class="muted">' . bb_h( $title ) . ' (' . bb_seo_len( $title ) . ' zn.) · opis: ' . bb_seo_len( $desc ) . ' zn.</span></span>'
			. '<a class="btn btn--light btn--small" href="' . bb_h( $admin . '/seo?strona=' . rawurlencode( bb_seo_admin_key( $id ) ) ) . '">Edytuj</a></li>';
	}
	return '<h1>SEO stron</h1>'
		. '<p class="muted">Tytuł i opis to tekst, który Google pokazuje w wynikach wyszukiwania. Puste pola oznaczają tekst z projektu strony.'
		. ' Teksty na samej stronie zmienia się dalej w edytorze (czerwony przycisk na stronie).</p>'
		. $msg . '<ul class="list list--seo">' . $rows . '</ul>'
		. '<p><a href="' . bb_h( $admin . '/przekierowania' ) . '">Przekierowania</a></p>'
		. '<p><a class="btn btn--light" href="' . bb_h( $admin ) . '">Wróć</a></p>';
}

/** Sprawdza wysłany formularz strony; zapisuje, gdy wszystko jest poprawne. $values: wartości do ponownego pokazania. */
function bb_seo_admin_save( $id, &$values, &$errors, &$notice ) {
	$cur = bb_page_settings()[ $id ];
	$new = $cur;

	$new['title'] = bb_seo_clean( isset( $_POST['title'] ) ? $_POST['title'] : '', 200 );
	if ( $new['title'] === bb_seo_page_default( $id, 'title' ) ) {
		$new['title'] = '';
	}
	$new['description'] = bb_seo_clean( isset( $_POST['description'] ) ? $_POST['description'] : '', 400 );
	if ( $new['description'] === bb_seo_page_default( $id, 'description' ) ) {
		$new['description'] = '';
	}
	$new['h1'] = bb_seo_clean( isset( $_POST['h1'] ) ? $_POST['h1'] : '', 150 );
	if ( $new['h1'] === bb_seo_page_default( $id, 'h1' ) || null !== bb_custom_page( $id ) ) {
		$new['h1'] = '';   // podstrona z panelu ma nagłówek H1 w swojej edycji (/admin/podstrony)
	}

	/* adres strony */
	if ( '/' !== $id ) {
		$slug = bb_slug_normalize( isset( $_POST['slug'] ) ? $_POST['slug'] : '' );
		$new['slug'] = ( '' === $slug || $slug === bb_page_slug_default( $id ) ) ? '' : $slug;   // adres z projektu: bez zapisu
		if ( '' !== $new['slug'] ) {
			if ( bb_path_reserved( $new['slug'] ) ) {
				$errors['slug'] = 'Ten adres jest zarezerwowany dla panelu i plików strony. Wybierz inny.';
			} elseif ( ! bb_page_slug_valid( $new['slug'] ) ) {
				$errors['slug'] = 'Adres może mieć tylko małe litery, cyfry i pojedyncze myślniki między słowami, np. /wesela/ albo /dj-na-wesele/.';
			} else {
				foreach ( bb_page_slugs() as $other => $other_slug ) {
					if ( $other !== $id && ( $other_slug === $new['slug'] || $other === $new['slug'] ) ) {
						$errors['slug'] = 'Pod tym adresem jest już strona „' . bb_seo_page_name( $other ) . '”.';
					}
				}
			}
		}
	}

	/* adres kanoniczny */
	$canonical        = trim( (string) ( isset( $_POST['canonical'] ) ? $_POST['canonical'] : '' ) );
	$new['canonical'] = '';
	if ( '' !== $canonical ) {
		if ( strlen( $canonical ) > 500 || ! preg_match( '#^https?://#i', $canonical ) || preg_match( '/[\s<>"\']/', $canonical ) || ! filter_var( $canonical, FILTER_VALIDATE_URL ) ) {
			$errors['canonical'] = 'Wpisz pełny adres strony, np. https://djblazej.pl/wesela/, albo zostaw pole puste.';
		} elseif ( $canonical !== bb_seo_url( '' !== $new['slug'] ? $new['slug'] : bb_page_slug_default( $id ) ) ) {
			$new['canonical'] = $canonical;
		}
	}

	$new['noindex'] = ! empty( $_POST['noindex'] );

	/* pokazujemy z powrotem to, co wpisano (także przy błędach) */
	$values = array_merge(
		$new,
		array(
			'slug' => '/' !== $id && isset( $_POST['slug'] ) ? bb_seo_clean( $_POST['slug'], 200 ) : $new['slug'],
			'canonical' => bb_seo_clean( $canonical, 500 ),
		)
	);
	if ( $errors ) {
		$errors['form'] = 'Popraw zaznaczone pola. Nic nie zostało zapisane' . ( ! empty( $_FILES['image_file']['name'] ) ? ', a plik obrazka trzeba wybrać jeszcze raz.' : '.' );
		return false;
	}

	/* obrazek podglądu */
	$choice = isset( $_POST['image'] ) ? (string) $_POST['image'] : 'keep';
	if ( 'default' === $choice ) {
		$new['image'] = 0;
		$new['og']    = null;
	} elseif ( 'upload' === $choice ) {
		$file = isset( $_FILES['image_file'] ) && is_array( $_FILES['image_file'] ) ? $_FILES['image_file'] : null;
		if ( ! $file || UPLOAD_ERR_NO_FILE === (int) $file['error'] ) {
			$errors['image'] = 'Wybierz plik obrazka albo zaznacz inną opcję.';
		} elseif ( UPLOAD_ERR_OK !== (int) $file['error'] || ! is_uploaded_file( (string) $file['tmp_name'] ) ) {
			$errors['image'] = 'Nie udało się odebrać pliku (może jest za duży dla tego hostingu, limit: ' . ini_get( 'upload_max_filesize' ) . ').';
		} else {
			$added = bb_media_add( (string) file_get_contents( (string) $file['tmp_name'] ), (string) $file['name'], '/' === $id ? '' : bb_page_slug( $id ) );
			if ( is_string( $added[1] ) ) {
				$errors['image'] = $added[1];
			} else {
				$choice = (string) $added[0];
			}
		}
	}
	if ( ctype_digit( $choice ) ) {
		$og = bb_seo_og_make( (int) $choice );
		if ( is_string( $og ) ) {
			$errors['image'] = $og;
		} else {
			$new['image'] = (int) $choice;
			$new['og']    = $og;
			if ( $og['w'] < 600 ) {
				$notice = 'small';
			}
		}
	}
	if ( $errors ) {
		$errors['form'] = 'Nic nie zostało zapisane: ' . $errors['image'];
		return false;
	}

	if ( ! bb_seo_apply( $id, $new ) ) {
		$errors['form'] = 'Nie udało się zapisać (sprawdź uprawnienia zapisu do folderu data).';
		return false;
	}
	return true;
}

/**
 * Zapisuje ustawienia strony i porządkuje przekierowania po zmianie adresu: poprzedni adres (gdy był zmieniony wcześniej)
 * przekierowuje na stronę, a wpisy z panelu pod nowym adresem znikają (strona ma pierwszeństwo).
 */
function bb_seo_apply( $id, $new ) {
	$old_slug = bb_page_slug( $id );
	if ( ! bb_seo_store_page( $id, $new ) ) {
		return false;
	}
	$new_slug = bb_page_slug( $id );
	if ( $old_slug === $new_slug ) {
		return true;
	}
	$cfg = bb_redirects_custom();
	unset( $cfg['items'][ bb_redirect_key( $new_slug ) ] );
	if ( $old_slug !== $id ) {
		$cfg['items'][ bb_redirect_key( $old_slug ) ] = array(
			'from' => bb_redirect_key( $old_slug ),
			'to'   => $id,
			'auto' => true,
			'time' => time(),
		);
	}
	return bb_redirects_store( $cfg );
}

/** Formularz ustawień jednej strony. */
function bb_seo_admin_form( $admin, $id, $v, $errors, $msg ) {
	$name     = bb_seo_page_name( $id );
	$url      = bb_page_full_url( $id );
	$site     = rtrim( (string) bb_seo_data()['site'], '/' );
	$def_t    = bb_seo_page_default( $id, 'title' );
	$def_d    = bb_seo_page_default( $id, 'description' );
	$def_h1   = bb_seo_page_default( $id, 'h1' );
	$err      = function ( $k ) use ( $errors ) {
		return isset( $errors[ $k ] ) ? '<p class="field-err">' . bb_h( $errors[ $k ] ) . '</p>' : '';
	};
	$is_home  = '/' === $id;
	$slug_val = $is_home ? '/' : ( '' !== $v['slug'] ? $v['slug'] : bb_page_slug_default( $id ) );
	$custom   = bb_custom_page( $id );

	/* biblioteka zdjęć (najnowsze 48) */
	$lib = '';
	$all = bb_data_read( 'media' );
	krsort( $all, SORT_NUMERIC );
	foreach ( array_slice( $all, 0, 48, true ) as $mid => $rec ) {
		$thumb = isset( $rec['sizes']['medium']['f'] ) ? $rec['sizes']['medium']['f'] : ( isset( $rec['sizes']['full']['f'] ) ? $rec['sizes']['full']['f'] : '' );
		if ( '' === $thumb ) {
			continue;
		}
		$lib .= '<label class="lib__item"><input type="radio" name="image" value="' . (int) $mid . '" aria-label="Zdjęcie nr ' . (int) $mid . '">'
			. '<img src="' . bb_h( bb_uploads_url( $thumb ) ) . '" alt="" loading="lazy"></label>';
	}

	$body = '<h1>SEO: ' . bb_h( $name ) . '</h1>'
		. '<p class="muted">Adres strony: <a href="' . bb_h( bb_page_url( $id ) ) . '" target="_blank" rel="noopener">' . bb_h( $url ) . '</a></p>'
		. $msg . ( isset( $errors['form'] ) ? '<div class="err">' . bb_h( $errors['form'] ) . '</div>' : '' )
		. '<form method="post" enctype="multipart/form-data" class="seo-form" novalidate>' . bb_admin_form_nonce()
		. '<input type="hidden" name="action" value="save">'

		. '<label for="seo-title">Tytuł strony (title)</label>'
		. '<input type="text" id="seo-title" name="title" maxlength="200" value="' . bb_h( $v['title'] ) . '" placeholder="' . bb_h( $def_t ) . '" data-default="' . bb_h( $def_t ) . '">'
		. '<p class="hint"><span data-count="seo-title" data-max="60"></span> Tytuł w wynikach Google i na karcie przeglądarki, zwykle do ok. 60 znaków. Puste: „' . bb_h( $def_t ) . '”.</p>'

		. '<label for="seo-desc">Opis (meta description)</label>'
		. '<textarea id="seo-desc" name="description" rows="3" maxlength="400" placeholder="' . bb_h( $def_d ) . '" data-default="' . bb_h( $def_d ) . '">' . bb_h( $v['description'] ) . '</textarea>'
		. '<p class="hint"><span data-count="seo-desc" data-max="155"></span> Opis pod tytułem w wynikach Google, zwykle do ok. 155 znaków. Puste: tekst z projektu.</p>'

		. '<div class="snippet" aria-hidden="true"><span class="snippet__url">' . bb_h( preg_replace( '#^https?://#', '', $url ) ) . '</span>'
		. '<span class="snippet__title" data-snippet="seo-title"></span><span class="snippet__desc" data-snippet="seo-desc"></span></div>'

		. ( null !== $custom
			? '<label>Nagłówek H1</label><p class="hint">„' . bb_h( $def_h1 ) . '”. Nagłówek H1 tej podstrony zmieniasz w <a href="' . bb_h( $admin . '/podstrony?strona=' . rawurlencode( bb_seo_admin_key( $id ) ) ) . '">jej edycji</a>.</p>'
			: '<label for="seo-h1">Nagłówek H1</label>'
			. '<input type="text" id="seo-h1" name="h1" maxlength="150" value="' . bb_h( $v['h1'] ) . '" placeholder="' . bb_h( $def_h1 ) . '">'
			. '<p class="hint">Puste: nagłówkiem H1 jest duży napis na górze strony („' . bb_h( $def_h1 ) . '”). Wpisany tekst pojawi się nad tym napisem małymi literami'
			. ' jako nagłówek H1, a duży napis zostanie ozdobnym tytułem. Na stronie jest zawsze dokładnie jeden H1.</p>' )

		. '<label for="seo-slug">Adres strony</label>'
		. '<div class="prefix"><span>' . bb_h( $site ) . '</span><input type="text" id="seo-slug" name="slug" maxlength="200" value="' . bb_h( $slug_val ) . '"' . ( $is_home ? ' disabled' : '' ) . '></div>'
		. $err( 'slug' )
		. '<p class="hint">' . ( $is_home ? 'Adresu strony głównej nie można zmienić.' : 'Małe litery, cyfry i myślniki, np. /wesela/. Po zmianie stary adres sam przekieruje (301) na nowy, a linki w menu, stopce i przyciskach'
			. ' zmienią się same. Nazwa w menu zostaje taka sama. Zmieniaj adres rzadko: Google potrzebuje kilku tygodni, żeby przenieść pozycję na nowy adres.' ) . '</p>'

		. '<label for="seo-canonical">Adres kanoniczny (canonical)</label>'
		. '<input type="url" id="seo-canonical" name="canonical" maxlength="500" value="' . bb_h( $v['canonical'] ) . '" placeholder="' . bb_h( $url ) . '">'
		. $err( 'canonical' )
		. '<p class="hint">Zostaw puste (zalecane): strona wskazuje samą siebie. Inny adres wpisz tylko wtedy, gdy ta strona jest kopią innej. Strona z innym adresem kanonicznym nie trafia do mapy strony.</p>'

		. '<label class="check"><input type="checkbox" name="noindex" value="1"' . ( $v['noindex'] ? ' checked' : '' ) . '> Ukryj stronę przed wyszukiwarkami (noindex)</label>'
		. '<p class="hint">Strona dalej działa pod swoim adresem, ale Google przestanie ją pokazywać, a mapa strony ją pominie.</p>'

		. '<fieldset><legend>Obrazek podglądu linku (Facebook, Messenger, WhatsApp)</legend>'
		. '<img class="og-preview" src="' . bb_h( bb_seo_image_preview( $id ) ) . '" alt="Obecny obrazek podglądu" width="300" height="158">'
		. $err( 'image' )
		. '<label class="check"><input type="radio" name="image" value="keep" checked> Bez zmian</label>'
		. '<label class="check"><input type="radio" name="image" value="default"> Obrazek z projektu strony</label>'
		. '<label class="check"><input type="radio" name="image" value="upload" id="seo-upload"> Nowy plik: <input type="file" name="image_file" accept="image/jpeg,image/png,image/webp"></label>'
		. ( '' !== $lib ? '<p class="hint" style="margin-top:12px">albo zdjęcie wgrane wcześniej na stronę:</p><div class="lib">' . $lib . '</div>' : '' )
		. '<p class="hint">Wybrane zdjęcie zostanie przycięte do 1200 × 630 px (środek kadru). Najlepiej poziome zdjęcie z ważnym elementem pośrodku.</p>'
		. '</fieldset>'

		. '<button type="submit">Zapisz</button></form>'
		. '<form method="post" onsubmit="return confirm(\'Przywrócić tytuł, opis, H1, adres, canonical i obrazek z projektu? Jeśli adres był zmieniony, strona wróci pod adres ' . bb_h( bb_page_slug_default( $id ) ) . '.\')">'
		. bb_admin_form_nonce() . '<input type="hidden" name="action" value="reset"><button type="submit" class="btn--light">Przywróć ustawienia z projektu</button></form>'
		. '<p><a class="btn btn--light" href="' . bb_h( $admin . '/seo' ) . '">Wróć do listy stron</a></p>'
		. '<script>' . bb_seo_admin_js() . '</script>';
	return $body;
}

/** Liczniki znaków, podgląd wyniku w Google i wybór obrazka (zaznaczenie opcji po wybraniu pliku). */
function bb_seo_admin_js() {
	return <<<'JS'
(function () {
  function val(el) { return el.value.trim() || el.getAttribute('data-default') || el.getAttribute('placeholder') || ''; }
  function len(s) { return Array.from(s).length; }
  document.querySelectorAll('[data-count]').forEach(function (out) {
    var el = document.getElementById(out.getAttribute('data-count'));
    var max = +out.getAttribute('data-max');
    var snip = document.querySelector('[data-snippet="' + el.id + '"]');
    function upd() {
      var v = val(el), n = len(v);
      out.textContent = n + ' znaków' + (el.value.trim() ? '' : ' (tekst z projektu)') + '.';
      out.className = n > max ? 'over' : '';
      if (snip) { snip.textContent = n > max + 5 ? Array.from(v).slice(0, max).join('') + '…' : v; }
    }
    el.addEventListener('input', upd);
    upd();
  });
  var file = document.querySelector('input[name="image_file"]');
  var up = document.getElementById('seo-upload');
  if (file && up) { file.addEventListener('change', function () { if (file.files.length) { up.checked = true; } }); }
})();
JS;
}

/* ---------- /admin/przekierowania ---------- */

/** Stary adres z formularza: ścieżka na tej stronie (bez domeny, parametrów i kotwicy) w postaci do porównań, albo null z komunikatem. */
function bb_redirect_from_normalize( $raw, &$err ) {
	$s = trim( (string) $raw );
	if ( '' === $s ) {
		$err = 'Wpisz stary adres.';
		return null;
	}
	if ( preg_match( '#^https?://#i', $s ) ) {
		$local = bb_redirect_local( $s );
		if ( null === $local ) {
			$err = 'Stary adres musi być adresem tej strony, np. /stara-podstrona/.';
			return null;
		}
		$s = $local;
	}
	$s = rawurldecode( (string) preg_replace( '/[?#].*$/s', '', $s ) );
	if ( preg_match( '/[\x00-\x20\x7f<>"\'\\\\]/', $s ) ) {
		$err = 'Stary adres nie może zawierać spacji ani cudzysłowów.';
		return null;
	}
	$key = bb_redirect_key( $s );
	if ( '/' === $key ) {
		$err = 'Strony głównej nie można przekierować.';
		return null;
	}
	if ( bb_path_reserved( $key ) ) {
		$err = 'Ten adres jest zarezerwowany dla panelu i plików strony.';
		return null;
	}
	$page = bb_page_by_slug( $key );
	if ( null !== $page ) {
		$err = 'Pod adresem ' . $key . ' jest strona „' . bb_seo_page_name( $page ) . '”. Strona ma pierwszeństwo, więc takie przekierowanie by nie działało.';
		return null;
	}
	if ( isset( bb_routes()[ $key ] ) ) {
		$err = 'To dawny adres strony „' . bb_seo_page_name( $key ) . '”: przekierowuje sam na jej obecny adres.';
		return null;
	}
	return $key;
}

/**
 * Nowy adres z formularza: ścieżka na tej stronie (z kotwicą, np. /#kontakt) albo pełny adres innej strony.
 * Adres strony serwisu zapisujemy jako jej identyfikator, żeby przekierowanie szło za stroną, gdy zmieni się jej adres.
 */
function bb_redirect_to_normalize( $raw, &$err ) {
	$s = trim( (string) $raw );
	if ( '' === $s ) {
		$err = 'Wpisz nowy adres.';
		return null;
	}
	if ( preg_match( '#^https?://#i', $s ) ) {
		$local = bb_redirect_local( $s );
		if ( null === $local ) {
			if ( strlen( $s ) > 500 || preg_match( '/[\s<>"\'\\\\]/', $s ) || ! filter_var( $s, FILTER_VALIDATE_URL ) ) {
				$err = 'Nowy adres jest nieprawidłowy.';
				return null;
			}
			return $s;   // inna strona internetowa
		}
		$s = $local;
	}
	if ( '/' !== $s[0] ) {
		$s = '/' . $s;
	}
	if ( preg_match( '/[\x00-\x20\x7f<>"\'\\\\]/', $s ) || false !== strpos( $s, '?' ) ) {
		$err = 'Nowy adres może mieć tylko ścieżkę i ewentualnie kotwicę (np. /wesela/ albo /#kontakt), bez spacji i parametrów.';
		return null;
	}
	$hash = '';
	$pos  = strpos( $s, '#' );
	if ( false !== $pos ) {
		$hash = substr( $s, $pos );
		$s    = substr( $s, 0, $pos );
	}
	$s    = (string) preg_replace( '#/{2,}#', '/', '' === $s ? '/' : $s );
	$last = substr( $s, (int) strrpos( $s, '/' ) + 1 );
	if ( '' !== $last && false === strpos( $last, '.' ) ) {
		$s .= '/';
	}
	$id = bb_page_by_slug( $s );
	return ( null !== $id ? $id : $s ) . $hash;
}

/** Czy rozwiązany cel prowadzi do czegoś, co istnieje (strona, mapa strony, plik na serwerze albo inna strona internetowa). */
function bb_redirect_target_exists( $final ) {
	if ( preg_match( '#^https?://#i', (string) $final ) ) {
		return true;
	}
	$path = (string) preg_replace( '/#.*$/s', '', (string) $final );
	if ( '' === $path ) {
		$path = '/';
	}
	if ( null !== bb_page_by_slug( $path ) || '/sitemap.xml' === $path ) {
		return true;
	}
	$first = strtolower( (string) strtok( ltrim( $path, '/' ), '/' ) );
	return in_array( $first, array( 'theme', 'uploads' ), true ) && false === strpos( $path, '..' ) && is_file( bb_root() . $path );
}

/** Do pokazania w panelu: dokąd przekierowanie prowadzi naprawdę (po rozwiązaniu). */
function bb_redirect_show( $to ) {
	$final = bb_redirect_resolve( $to );
	return null === $final ? '(pętla)' : $final;
}

/** Oznaczenie wpisu, który prowadzi donikąd (np. do usuniętego wpisu albo pliku) albo w pętlę. */
function bb_redirect_broken_tag( $to ) {
	$final = bb_redirect_resolve( $to );
	if ( null === $final ) {
		return '<span class="tag tag--err">pętla: popraw albo usuń</span>';
	}
	return bb_redirect_target_exists( $final ) ? '' : '<span class="tag tag--err">cel nie istnieje</span>';
}

/** Dodanie albo zmiana wpisu: zwraca nową konfigurację albo null z komunikatem. $replace: dotychczasowy stary adres przy zmianie wpisu. */
function bb_redirects_put( $from_raw, $to_raw, $replace, &$err ) {
	$from = bb_redirect_from_normalize( $from_raw, $err );
	if ( null === $from ) {
		return null;
	}
	$to = bb_redirect_to_normalize( $to_raw, $err );
	if ( null === $to ) {
		return null;
	}
	$cfg = bb_redirects_custom();
	if ( '' !== $replace && $from !== bb_redirect_key( $replace ) && isset( $cfg['items'][ $from ] ) ) {
		$err = 'Adres ' . $from . ' ma już osobne przekierowanie na liście. Zmień tamten wpis albo go usuń.';
		return null;
	}
	if ( '' !== $replace ) {
		unset( $cfg['items'][ bb_redirect_key( $replace ) ] );
	} elseif ( isset( $cfg['items'][ $from ] ) ) {
		$err = 'Adres ' . $from . ' jest już na liście. Zmień istniejący wpis (przycisk „Zmień”).';
		return null;
	}
	$cfg['items'][ $from ] = array(
		'from' => $from,
		'to'   => $to,
		'auto' => false,
		'time' => time(),
	);
	unset( $cfg['off'][ $from ] );

	/* sprawdzenie na nowej liście: bez pętli i do istniejącej strony */
	$saved = bb_redirects_custom();
	bb_redirects_custom( $cfg );
	$final = bb_redirect_resolve( $to );
	$back  = null !== $final && ! preg_match( '#^https?://#i', $final ) && bb_redirect_key( (string) preg_replace( '/#.*$/s', '', $final ) ) === $from;
	bb_redirects_custom( $saved );
	if ( null === $final || $back ) {
		$err = 'To przekierowanie tworzy pętlę (nowy adres prowadzi z powrotem na stary). Wpisz adres strony docelowej.';
		return null;
	}
	if ( ! bb_redirect_target_exists( $final ) ) {
		$err = 'Pod adresem ' . $final . ' nie ma strony. Przekierowanie musi prowadzić do istniejącej strony.';
		return null;
	}
	return $cfg;
}

function bb_redirects_admin( $admin, $method ) {
	$self   = $admin . '/przekierowania';
	$msg    = isset( $_GET['ok'] ) ? bb_seo_admin_msg( (string) $_GET['ok'] ) : '';
	$error  = '';
	$form   = array(
		'from'    => '',
		'to'      => '',
		'replace' => '',
	);
	if ( 'POST' === $method ) {
		$action = isset( $_POST['action'] ) ? (string) $_POST['action'] : '';
		$cfg    = bb_redirects_custom();
		$code   = '';
		if ( ! bb_admin_nonce_ok() ) {
			$error = 'Sesja wygasła. Odśwież stronę i spróbuj ponownie.';
		} elseif ( 'put' === $action ) {
			$form = array(
				'from'    => bb_seo_clean( isset( $_POST['from'] ) ? $_POST['from'] : '', 500 ),
				'to'      => bb_seo_clean( isset( $_POST['to'] ) ? $_POST['to'] : '', 500 ),
				'replace' => bb_seo_clean( isset( $_POST['replace'] ) ? $_POST['replace'] : '', 500 ),
			);
			$new  = bb_redirects_put( $form['from'], $form['to'], $form['replace'], $error );
			if ( null !== $new ) {
				$cfg  = $new;
				$code = '' !== $form['replace'] ? 'changed' : 'added';
			}
		} elseif ( 'delete' === $action ) {
			$key = bb_redirect_key( isset( $_POST['from'] ) ? (string) $_POST['from'] : '' );
			if ( isset( $cfg['items'][ $key ] ) ) {
				unset( $cfg['items'][ $key ] );
				$code = 'deleted';
			}
		} elseif ( 'off' === $action || 'on' === $action ) {
			$key   = bb_redirect_key( isset( $_POST['from'] ) ? (string) $_POST['from'] : '' );
			$exact = bb_redirect_config();
			if ( isset( $exact['exact'][ $key ] ) ) {
				if ( 'off' === $action ) {
					$cfg['off'][ $key ] = true;
				} else {
					unset( $cfg['off'][ $key ] );
				}
				$code = $action;
			}
		}
		if ( '' !== $code ) {
			if ( bb_redirects_store( $cfg ) ) {
				bb_redirect( $self . '?ok=' . $code );
			}
			$error = 'Nie udało się zapisać (sprawdź uprawnienia zapisu do folderu data).';
		} elseif ( '' === $error ) {
			$error = 'Nie ma takiego wpisu (może został już zmieniony). Odśwież stronę.';
		}
	} elseif ( isset( $_GET['zmien'] ) ) {
		$key   = bb_redirect_key( (string) $_GET['zmien'] );
		$cfg   = bb_redirects_custom();
		$exact = bb_redirect_config();
		$to    = isset( $cfg['items'][ $key ] ) ? $cfg['items'][ $key ]['to'] : ( isset( $exact['exact'][ $key ] ) ? $exact['exact'][ $key ] : null );
		if ( null !== $to ) {
			$form = array(
				'from'    => $key,
				'to'      => bb_redirect_show( $to ),
				'replace' => isset( $cfg['items'][ $key ] ) ? $key : '',
			);
		}
	}
	return bb_redirects_admin_body( $admin, $form, $error, $msg );
}

function bb_redirects_admin_body( $admin, $form, $error, $msg ) {
	$self   = $admin . '/przekierowania';
	$cfg    = bb_redirects_custom();
	$exact  = bb_redirect_config();
	$editing = '' !== $form['from'];

	$options = '';
	foreach ( array_keys( bb_routes() ) as $id ) {
		$options .= '<option value="' . bb_h( bb_page_slug( $id ) ) . '">' . bb_h( bb_seo_page_name( $id ) ) . '</option>';
	}
	foreach ( array( '/#oferta' => 'Strona główna: Oferta', '/#portfolio' => 'Strona główna: Portfolio', '/#kontakt' => 'Strona główna: Kontakt' ) as $p => $label ) {
		$options .= '<option value="' . bb_h( $p ) . '">' . bb_h( $label ) . '</option>';
	}
	$button = function ( $action, $from, $label, $confirm = '' ) {
		return '<form method="post"' . ( '' !== $confirm ? ' onsubmit="return confirm(\'' . bb_h( $confirm ) . '\')"' : '' ) . '>' . bb_admin_form_nonce()
			. '<input type="hidden" name="action" value="' . bb_h( $action ) . '"><input type="hidden" name="from" value="' . bb_h( $from ) . '">'
			. '<button type="submit" class="btn--light btn--small">' . bb_h( $label ) . '</button></form>';
	};
	$edit_link = function ( $from ) use ( $self ) {
		return '<a class="btn btn--light btn--small" href="' . bb_h( $self . '?zmien=' . rawurlencode( $from ) ) . '#dodaj">Zmień</a>';
	};

	/* przekierowania z panelu (najnowsze pierwsze) */
	$items = array_values( $cfg['items'] );
	usort(
		$items,
		function ( $a, $b ) {
			return $b['time'] - $a['time'];
		}
	);
	$rows = '';
	foreach ( $items as $it ) {
		$tags = bb_redirect_broken_tag( $it['to'] );
		if ( $it['auto'] ) {
			$tags .= '<span class="tag">po zmianie adresu strony</span>';
		}
		if ( isset( $exact['exact'][ $it['from'] ] ) ) {
			$tags .= '<span class="tag">zastępuje wpis ze starej strony</span>';
		}
		if ( null !== bb_page_by_slug( $it['from'] ) ) {
			$tags .= '<span class="tag tag--err">nie działa: pod tym adresem jest strona</span>';
		}
		$rows .= '<li><span class="redir"><code>' . bb_h( $it['from'] ) . '</code> → <code>' . bb_h( bb_redirect_show( $it['to'] ) ) . '</code>' . $tags . '</span>'
			. '<span class="actions">' . $edit_link( $it['from'] ) . $button( 'delete', $it['from'], 'Usuń', 'Usunąć przekierowanie z ' . $it['from'] . '?' ) . '</span></li>';
	}

	/* lista ze starej strony */
	$old = '';
	foreach ( isset( $exact['exact'] ) ? (array) $exact['exact'] : array() as $from => $to ) {
		$off  = isset( $cfg['off'][ $from ] );
		$tags = $off ? '' : bb_redirect_broken_tag( $to );
		if ( $off ) {
			$tags .= '<span class="tag tag--err">wyłączone</span>';
		}
		if ( isset( $cfg['items'][ $from ] ) ) {
			$tags .= '<span class="tag">zastąpione Twoim wpisem</span>';
		}
		if ( null !== bb_page_by_slug( $from ) ) {
			$tags .= '<span class="tag tag--err">nie działa: pod tym adresem jest strona</span>';
		}
		$old .= '<li' . ( $off ? ' class="is-off"' : '' ) . '><span class="redir"><code>' . bb_h( $from ) . '</code> → <code>' . bb_h( bb_redirect_show( $to ) ) . '</code>' . $tags . '</span>'
			. '<span class="actions">' . ( isset( $cfg['items'][ $from ] ) ? '' : $edit_link( $from ) )
			. ( $off ? $button( 'on', $from, 'Włącz' ) : $button( 'off', $from, 'Wyłącz', 'Wyłączyć przekierowanie z ' . $from . '? Ten adres pokaże stronę „nie znaleziono”.' ) ) . '</span></li>';
	}
	$rules = '';
	foreach ( isset( $exact['rules'] ) ? (array) $exact['rules'] : array() as $rule ) {
		$rules .= '<li><span class="redir">' . bb_h( isset( $rule[2] ) ? $rule[2] : $rule[0] ) . ' → <code>' . bb_h( bb_redirect_show( $rule[1] ) ) . '</code></span></li>';
	}

	return '<h1>Przekierowania</h1>'
		. '<p class="muted">Przekierowanie (301) kieruje stary adres na nowy, a Google przenosi na nowy adres pozycję starego. Przekierowanie prowadzi zawsze od razu do strony docelowej,'
		. ' także gdy jej adres się zmieni. Gdy pod starym adresem powstanie strona, strona ma pierwszeństwo.</p>'
		. $msg . ( '' !== $error ? '<div class="err">' . bb_h( $error ) . '</div>' : '' )
		. '<h2 id="dodaj">' . ( $editing ? 'Zmień przekierowanie' : 'Dodaj przekierowanie' ) . '</h2>'
		. '<form method="post" class="redir-form">' . bb_admin_form_nonce() . '<input type="hidden" name="action" value="put">'
		. '<input type="hidden" name="replace" value="' . bb_h( $form['replace'] ) . '">'
		. '<label for="r-from">Stary adres</label><input type="text" id="r-from" name="from" value="' . bb_h( $form['from'] ) . '" placeholder="/stara-podstrona/" required>'
		. '<label for="r-to">Nowy adres</label><input type="text" id="r-to" name="to" list="r-pages" value="' . bb_h( $form['to'] ) . '" placeholder="/wedding/ albo /#kontakt" required>'
		. '<datalist id="r-pages">' . $options . '</datalist>'
		. '<p class="hint">Adres strony serwisu (np. /eventy/, /#kontakt) albo pełny adres innej strony (https://...). Wystarczy część po domenie.</p>'
		. '<button type="submit">' . ( $editing ? 'Zapisz zmianę' : 'Dodaj przekierowanie' ) . '</button>'
		. ( $editing ? ' <a class="btn btn--light" href="' . bb_h( $self ) . '">Anuluj</a>' : '' ) . '</form>'
		. '<h2>Twoje przekierowania (' . count( $items ) . ')</h2>'
		. ( '' !== $rows ? '<ul class="list list--redir">' . $rows . '</ul>' : '<p class="muted">Nie ma jeszcze żadnych.</p>' )
		. '<h2>Ze starej strony (' . count( isset( $exact['exact'] ) ? (array) $exact['exact'] : array() ) . ')</h2>'
		. '<p class="muted">Adresy poprzedniej strony na WordPressie, przygotowane przy przenosinach. Możesz zmienić cel (powstaje wtedy Twoje przekierowanie o tym samym starym adresie) albo wyłączyć wpis.</p>'
		. '<ul class="list list--redir">' . $old . '</ul>'
		. '<h2>Reguły dla grup adresów</h2><p class="muted">Działają, gdy żaden wpis wyżej nie pasuje. Zmienia się je w projekcie (wordpress/redirects.mjs).</p>'
		. '<ul class="list list--redir">' . $rules . '</ul>'
		. '<p><a href="' . bb_h( $admin . '/seo' ) . '">SEO stron</a></p>'
		. '<p><a class="btn btn--light" href="' . bb_h( $admin ) . '">Wróć</a></p>';
}
