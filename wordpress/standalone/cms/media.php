<?php
/**
 * Wgrywanie zdjęć przez edytor (odpowiednik biblioteki mediów WordPressa).
 *
 * Edytor wysyła plik jako surowe dane (POST /cms-api/wp/v2/media). Zdjęcie jest sprawdzane (tylko JPG, PNG, WebP),
 * obracane zgodnie z EXIF (zdjęcia z telefonu) i zapisywane od nowa w trzech rozmiarach (full do 2560 px, large do 1024 px,
 * medium do 400 px), najchętniej jako WebP. Nazwy plików są losowe, więc nic z nazwy wgrywanego pliku nie trafia na serwer.
 * Rejestr zdjęć: data/media.php ( id => [ sizes, alt, created ] ).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function bb_json( $data, $status = 200 ) {
	http_response_code( $status );
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'Cache-Control: no-store' );
	echo wp_json_encode( $data );
	exit;
}

function bb_json_error( $message, $status = 400 ) {
	bb_json(
		array(
			'code'    => 'bb_error',
			'message' => $message,
			'data'    => array( 'status' => $status ),
		),
		$status
	);
}

/** Wartość z php.ini (np. 128M) w bajtach; -1 = bez limitu. */
function bb_ini_bytes( $value ) {
	$value = trim( (string) $value );
	if ( '' === $value || '-1' === $value ) {
		return -1;
	}
	$n    = (float) $value;
	$unit = strtolower( substr( $value, -1 ) );
	if ( 'g' === $unit ) {
		$n *= 1024 * 1024 * 1024;
	} elseif ( 'm' === $unit ) {
		$n *= 1024 * 1024;
	} elseif ( 'k' === $unit ) {
		$n *= 1024;
	}
	return (int) $n;
}

/** Czy da się wczytać obraz o danych wymiarach (GD potrzebuje ok. 5 bajtów na piksel). */
function bb_memory_ok( $w, $h ) {
	$limit = bb_ini_bytes( ini_get( 'memory_limit' ) );
	if ( $limit < 0 ) {
		return true;
	}
	$need = (int) ( $w * $h * 5.5 ) + memory_get_usage() + 8 * 1024 * 1024;
	if ( $need <= $limit ) {
		return true;
	}
	@ini_set( 'memory_limit', '512M' );
	$limit = bb_ini_bytes( ini_get( 'memory_limit' ) );
	return $limit < 0 || $need <= $limit;
}

/** Odczyt orientacji EXIF zdjęcia JPEG (1 = bez obrotu). */
function bb_exif_orientation( $bytes ) {
	if ( ! function_exists( 'exif_read_data' ) ) {
		return 1;
	}
	$dir = bb_data_dir();
	if ( ! is_dir( $dir ) ) {
		@mkdir( $dir, 0755, true );
	}
	$tmp = $dir . '/' . bin2hex( random_bytes( 6 ) ) . '.tmp';
	if ( false === @file_put_contents( $tmp, $bytes ) ) {
		return 1;
	}
	$exif = @exif_read_data( $tmp );
	@unlink( $tmp );
	return ( is_array( $exif ) && ! empty( $exif['Orientation'] ) ) ? (int) $exif['Orientation'] : 1;
}

/** Kopia obrazu zmniejszona tak, żeby dłuższy bok miał najwyżej $max px (albo ten sam obraz, gdy jest mniejszy). */
function bb_gd_scaled( $im, $max ) {
	$w = imagesx( $im );
	$h = imagesy( $im );
	if ( max( $w, $h ) <= $max ) {
		return array( $im, $w, $h );
	}
	$scale = $max / max( $w, $h );
	$nw    = max( 1, (int) round( $w * $scale ) );
	$nh    = max( 1, (int) round( $h * $scale ) );
	$dst   = imagecreatetruecolor( $nw, $nh );
	imagealphablending( $dst, false );
	imagesavealpha( $dst, true );
	imagefilledrectangle( $dst, 0, 0, $nw, $nh, imagecolorallocatealpha( $dst, 0, 0, 0, 127 ) );
	imagecopyresampled( $dst, $im, 0, 0, 0, 0, $nw, $nh, $w, $h );
	return array( $dst, $nw, $nh );
}

function bb_gd_free( $im ) {
	if ( PHP_VERSION_ID < 80000 && is_resource( $im ) ) {
		imagedestroy( $im );
	}
}

/**
 * Adres-podobna postać tekstu: bez polskich znaków, małe litery, cyfry i myślniki, najwyżej $max znaków (cięcie na myślniku).
 * Używana do nazw wgrywanych plików (wytyczne SEO, punkt 11: opisowa nazwa pliku zamiast losowej).
 */
function bb_media_slug( $text, $max = 60 ) {
	$text = (string) $text;
	if ( ! preg_match( '//u', $text ) ) {
		return '';
	}
	$map  = array(
		'ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n', 'ó' => 'o', 'ś' => 's', 'ź' => 'z', 'ż' => 'z',
		'Ą' => 'a', 'Ć' => 'c', 'Ę' => 'e', 'Ł' => 'l', 'Ń' => 'n', 'Ó' => 'o', 'Ś' => 's', 'Ź' => 'z', 'Ż' => 'z',
		'ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'ß' => 'ss', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'á' => 'a', 'à' => 'a',
		'í' => 'i', 'ú' => 'u', 'č' => 'c', 'š' => 's', 'ž' => 'z', 'ř' => 'r', 'ý' => 'y', 'ě' => 'e', 'ů' => 'u',
		'Ä' => 'a', 'Ö' => 'o', 'Ü' => 'u', 'É' => 'e', 'Č' => 'c', 'Š' => 's', 'Ž' => 'z',
	);
	$text = strtolower( strtr( $text, $map ) );
	$text = trim( (string) preg_replace( '/[^a-z0-9]+/', '-', $text ), '-' );
	if ( strlen( $text ) > $max ) {
		$cut  = substr( $text, 0, $max + 1 );
		$pos  = strrpos( $cut, '-' );
		$text = rtrim( false !== $pos && $pos > 10 ? substr( $cut, 0, $pos ) : substr( $text, 0, $max ), '-' );
	}
	return $text;
}

/**
 * Podstawa nazwy pliku z nazwy wgranego pliku. Nazwy z aparatu i telefonu (IMG_1234, DSC01234, PXL_20240512_123456,
 * „WhatsApp Image 2024-05-12 at 12.34.56”) nic nie mówią, więc wtedy podstawą jest $context (np. adres podstrony), a bez niego nazwa firmy.
 */
function bb_media_basename( $filename, $context = '' ) {
	$name = (string) $filename;
	$name = (string) preg_replace( '#^.*[/\\\\]#', '', $name );          // bez ścieżki
	$name = (string) preg_replace( '/\.[A-Za-z0-9]{1,5}$/', '', $name );  // bez rozszerzenia
	$slug = bb_media_slug( $name );
	$noise = array( 'img', 'image', 'images', 'dsc', 'dscn', 'dscf', 'pxl', 'mvimg', 'gopr', 'dji', 'photo', 'foto', 'zdjecie', 'screenshot',
		'zrzut', 'ekranu', 'whatsapp', 'signal', 'fb', 'received', 'at', 'edit', 'edited', 'copy', 'kopia', 'scaled', 'min', 'portrait', 'burst', 'cover',
		'unnamed', 'untitled', 'download', 'pobrane', 'bez', 'tytulu', 'nienazwany', 'plik', 'file', 'new', 'nowy', 'jpg', 'jpeg', 'png', 'webp', 'heic' );
	$words = 0;
	foreach ( '' === $slug ? array() : explode( '-', $slug ) as $part ) {
		if ( preg_match( '/[a-z]{2,}/', $part ) && ! in_array( $part, $noise, true )
			&& ! preg_match( '/^[a-f0-9]{8,}$/', $part )            // skrót (hash, UUID)
			&& ! preg_match( '/^[a-z]{0,5}\d{3,}[a-z]?$/', $part )  // numer z aparatu: dsc01234, gopr0123, wa0001, p1010123
			&& ! preg_match( '/^[a-z]?\d+[a-z]?$/', $part ) ) {
			$words++;
		}
	}
	if ( $words > 0 ) {
		return $slug;
	}
	$ctx = bb_media_slug( $context, 40 );
	return '' !== $ctx ? $ctx . '-dj-blazej' : 'dj-blazej-biurkowski';
}

/** Kontekst nazwy dla zdjęcia wgranego w edytorze: ostatni człon adresu strony, z której wgrano (nagłówek Referer); pusty dla strony głównej. */
function bb_media_referer_context() {
	$ref  = isset( $_SERVER['HTTP_REFERER'] ) ? (string) $_SERVER['HTTP_REFERER'] : '';
	$path = (string) parse_url( $ref, PHP_URL_PATH );
	$base = function_exists( 'bb_base_path' ) ? bb_base_path() : '';
	if ( '' !== $base && 0 === strpos( $path, $base . '/' ) ) {
		$path = substr( $path, strlen( $base ) );
	}
	$path = trim( $path, '/' );
	if ( '' === $path || 'admin' === $path ) {
		return '';
	}
	$parts = explode( '/', $path );
	return rawurldecode( (string) end( $parts ) );
}

/** Nazwa pliku z nagłówka Content-Disposition (edytor wysyła filename="..."). */
function bb_media_disposition_name() {
	$h = isset( $_SERVER['HTTP_CONTENT_DISPOSITION'] ) ? (string) $_SERVER['HTTP_CONTENT_DISPOSITION'] : '';
	if ( preg_match( '/filename\*\s*=\s*UTF-8\'\'([^;]+)/i', $h, $m ) ) {
		return rawurldecode( trim( $m[1] ) );
	}
	if ( preg_match( '/filename\s*=\s*"([^"]*)"/i', $h, $m ) || preg_match( '/filename\s*=\s*([^;]+)/i', $h, $m ) ) {
		return trim( $m[1] );
	}
	return '';
}

/**
 * Wolna nazwa pliku w folderze: $base.$ext, a gdy zajęta: $base-2.$ext, $base-3.$ext...
 * Plik jest od razu zakładany (fopen 'x'), więc dwa równoczesne wgrania nie dostaną tej samej nazwy.
 */
function bb_media_reserve( $dir, $base, $ext ) {
	for ( $n = 1; $n < 1000; $n++ ) {
		$name = ( 1 === $n ? $base : $base . '-' . $n );
		if ( file_exists( $dir . '/' . $name . '-1024.' . $ext ) || file_exists( $dir . '/' . $name . '-400.' . $ext ) ) {
			continue;
		}
		$fh = @fopen( $dir . '/' . $name . '.' . $ext, 'x' );
		if ( $fh ) {
			fclose( $fh );
			return $name;
		}
	}
	return $base . '-' . bin2hex( random_bytes( 4 ) );
}

/**
 * Przetwarza wgrane dane zdjęcia i zapisuje rozmiary w uploads/RRRR/MM/ pod opisową nazwą ($base z bb_media_basename()):
 * pełny rozmiar „nazwa.webp”, mniejsze „nazwa-1024.webp” i „nazwa-400.webp”.
 * Wynik: [ nazwa => [ f (ścieżka względem uploads), w, h ] ] albo komunikat błędu (string).
 */
function bb_media_process( $bytes, $info, $base = '' ) {
	$type = $info[2];
	$w    = (int) $info[0];
	$h    = (int) $info[1];
	$sub  = gmdate( 'Y' ) . '/' . gmdate( 'm' );
	$dir  = bb_root() . '/uploads/' . $sub;
	if ( ! is_dir( $dir ) && ! @mkdir( $dir, 0755, true ) ) {
		return 'Nie udało się utworzyć folderu na zdjęcia (sprawdź uprawnienia zapisu do folderu uploads).';
	}
	$base = bb_media_slug( $base );
	if ( '' === $base ) {
		$base = 'dj-blazej-biurkowski';
	}
	$label = array( 'full' => '', 'large' => '-1024', 'medium' => '-400' );

	// Bez GD (rzadkie): zapisujemy zdjęcie bez zmian i używamy go w każdym rozmiarze.
	if ( ! function_exists( 'imagecreatefromstring' ) ) {
		$ext  = IMAGETYPE_PNG === $type ? 'png' : ( IMAGETYPE_WEBP === $type ? 'webp' : 'jpg' );
		$base = bb_media_reserve( $dir, $base, $ext );
		$f    = $sub . '/' . $base . '.' . $ext;
		if ( false === @file_put_contents( bb_root() . '/uploads/' . $f, $bytes ) ) {
			@unlink( bb_root() . '/uploads/' . $f );
			return 'Nie udało się zapisać zdjęcia.';
		}
		$one = array( 'f' => $f, 'w' => $w, 'h' => $h );
		return array( 'full' => $one, 'large' => $one, 'medium' => $one );
	}

	if ( ! bb_memory_ok( $w, $h ) ) {
		return 'Zdjęcie ma za dużo pikseli jak na ten hosting (' . round( $w * $h / 1000000 ) . ' Mpx). Zmniejsz je do ok. 4000 px z dłuższego boku i spróbuj ponownie.';
	}
	$im = @imagecreatefromstring( $bytes );
	if ( ! $im ) {
		return 'Nie udało się odczytać zdjęcia (plik jest uszkodzony lub w nieobsługiwanym formacie).';
	}
	if ( IMAGETYPE_JPEG === $type ) {
		$angle = array( 3 => 180, 6 => -90, 8 => 90 );
		$o     = bb_exif_orientation( $bytes );
		if ( isset( $angle[ $o ] ) && function_exists( 'imagerotate' ) ) {
			$rot = @imagerotate( $im, $angle[ $o ], 0 );
			if ( $rot ) {
				bb_gd_free( $im );
				$im = $rot;
			}
		}
	}
	if ( ! imageistruecolor( $im ) && function_exists( 'imagepalettetotruecolor' ) ) {
		imagepalettetotruecolor( $im );
	}
	imagealphablending( $im, true );
	imagesavealpha( $im, true );

	$use_webp = function_exists( 'imagewebp' );
	$ext      = $use_webp ? 'webp' : ( IMAGETYPE_PNG === $type ? 'png' : 'jpg' );
	$out      = array();
	$base     = bb_media_reserve( $dir, $base, $ext );
	foreach ( array( 'full' => 2560, 'large' => 1024, 'medium' => 400 ) as $name => $max ) {
		list( $img, $iw, $ih ) = bb_gd_scaled( $im, $max );
		$f    = $sub . '/' . $base . $label[ $name ] . '.' . $ext;
		$path = bb_root() . '/uploads/' . $f;
		$ok   = false;
		if ( $use_webp ) {
			$ok = @imagewebp( $img, $path, 84 );
		} elseif ( 'png' === $ext ) {
			$ok = @imagepng( $img, $path, 6 );
		} else {
			$ok = @imagejpeg( $img, $path, 85 );
		}
		if ( $img !== $im ) {
			bb_gd_free( $img );
		}
		if ( ! $ok ) {
			bb_gd_free( $im );
			@unlink( $dir . '/' . $base . '.' . $ext );
			foreach ( $out as $done ) {
				@unlink( bb_root() . '/uploads/' . $done['f'] );
			}
			return 'Nie udało się zapisać zdjęcia (sprawdź uprawnienia zapisu do folderu uploads).';
		}
		$out[ $name ] = array( 'f' => $f, 'w' => $iw, 'h' => $ih );
	}
	bb_gd_free( $im );
	return $out;
}

/** Zdjęcie w postaci zbliżonej do odpowiedzi REST WordPressa (z niej korzysta edytor). */
function bb_media_item( $id, $rec ) {
	$sizes = array();
	foreach ( $rec['sizes'] as $name => $s ) {
		$sizes[ $name ] = array(
			'source_url' => bb_uploads_url( $s['f'] ),
			'width'      => (int) $s['w'],
			'height'     => (int) $s['h'],
		);
	}
	return array(
		'id'            => (int) $id,
		'alt_text'      => isset( $rec['alt'] ) ? (string) $rec['alt'] : '',
		'source_url'    => bb_uploads_url( $rec['sizes']['full']['f'] ),
		'media_type'    => 'image',
		'media_details' => array(
			'width'  => (int) $rec['sizes']['full']['w'],
			'height' => (int) $rec['sizes']['full']['h'],
			'sizes'  => $sizes,
		),
	);
}

/**
 * Sprawdza, przetwarza i dopisuje do biblioteki wgrane zdjęcie (edytor, podstrony i panel SEO).
 * $filename to nazwa pliku z komputera (z niej powstaje nazwa w uploads), $context to tekst zastępczy dla nazw z aparatu (np. adres podstrony).
 * Wynik: [ id, rekord ] albo [ kod HTTP, komunikat błędu ] (gdy pierwszy element jest napisem, to błąd).
 */
function bb_media_add( $body, $filename = '', $context = '' ) {
	if ( ! is_string( $body ) || '' === $body ) {
		return array( 413, 'Nie udało się odebrać pliku: jest pusty albo za duży dla tego hostingu (limit żądania: ' . ini_get( 'post_max_size' ) . ').' );
	}
	if ( strlen( $body ) > 30 * 1024 * 1024 ) {
		return array( 413, 'Plik jest za duży (najwyżej 30 MB). Zmniejsz zdjęcie i spróbuj ponownie.' );
	}
	$info = @getimagesizefromstring( $body );
	if ( ! $info || ! in_array( $info[2], array( IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP ), true ) ) {
		return array( 415, 'Dozwolone są zdjęcia w formacie JPG, PNG lub WebP.' );
	}
	if ( $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 120000000 ) {
		return array( 400, 'Zdjęcie ma nieprawidłowe wymiary.' );
	}
	$sizes = bb_media_process( $body, $info, bb_media_basename( $filename, $context ) );
	if ( is_string( $sizes ) ) {
		return array( 400, $sizes );
	}
	return bb_lock(
		function () use ( $sizes ) {
			$all = bb_data_read( 'media' );
			$id  = $all ? max( array_map( 'intval', array_keys( $all ) ) ) + 1 : 1001;
			$rec = array(
				'sizes'   => $sizes,
				'alt'     => '',
				'created' => time(),
			);
			$all[ $id ] = $rec;
			bb_data_write( 'media', $all );
			return array( $id, $rec );
		}
	);
}

function bb_media_upload() {
	$added = bb_media_add( (string) file_get_contents( 'php://input' ), bb_media_disposition_name(), bb_media_referer_context() );
	if ( is_string( $added[1] ) ) {
		bb_json_error( $added[1], (int) $added[0] );
	}
	bb_json( bb_media_item( $added[0], $added[1] ), 201 );
}

/** Lista wgranych zdjęć (najnowsze pierwsze), dla okna „Wybierz z biblioteki”. */
function bb_media_list() {
	$all = bb_data_read( 'media' );
	krsort( $all, SORT_NUMERIC );
	$out = array();
	foreach ( array_slice( $all, 0, 300, true ) as $id => $rec ) {
		$out[] = bb_media_item( $id, $rec );
	}
	bb_json( $out );
}
