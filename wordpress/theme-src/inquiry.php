<?php
/**
 * Formularz „Zapytaj o dostępność terminu” (js/inquiry.js): publiczna trasa REST POST djblazej/v1/inquiry.
 *
 * 1. Sprawdza dane według tych samych zasad co przeglądarka (imię, e-mail albo telefon, data albo „jeszcze nie wiem”, rodzaj wydarzenia, zgoda).
 * 2. Odsiewa spam bez utrudniania życia ludziom: ukryte pole-pułapka (wypełniają je tylko automaty), minimalny czas wypełniania
 *    i limit zapytań z jednego adresu IP.
 * 3. Wysyła wiadomość na adres z inc/form.json (domyślnie info@biurkowski.pl), z Reply-To na e-mail pytającego.
 *    W wersji na zwykły hosting kopia trafia też do panelu (/admin/zapytania, cms/inquiry.php), więc zapytanie nie przepada,
 *    gdy poczta zawiedzie.
 * Do Google Tag Managera (zdarzenie generate_lead w js/inquiry.js) nie trafiają żadne dane osobowe.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Ustawienia formularza (wordpress/seo.mjs, eksport form, zapisany przy budowie w inc/form.json). */
function bb_inquiry_config() {
	static $cfg = null;
	if ( null === $cfg ) {
		$cfg  = array(
			'to'         => 'info@biurkowski.pl',
			'from'       => '',
			'fromName'   => 'Formularz ze strony',
			'keepDays'   => 90,
			'minSeconds' => 3,
		);
		$file = get_theme_file_path( 'inc/form.json' );
		if ( is_readable( $file ) ) {
			$data = json_decode( (string) file_get_contents( $file ), true );
			if ( is_array( $data ) ) {
				$cfg = array_merge( $cfg, $data );
			}
		}
	}
	return $cfg;
}

/** Rodzaje wydarzeń: wartość w formularzu (i w zdarzeniu generate_lead) => nazwa w wiadomości. */
function bb_inquiry_types() {
	return array(
		'wesele'           => 'Wesele',
		'event_firmowy'    => 'Event firmowy',
		'konferencja'      => 'Konferencja',
		'studniowka'       => 'Studniówka',
		'impreza_prywatna' => 'Impreza prywatna',
		'inne'             => 'Inne',
	);
}

/** Obcięcie tekstu do $max znaków (z mbstring albo bez niego). */
function bb_inquiry_cut( $text, $max ) {
	if ( function_exists( 'mb_substr' ) ) {
		return mb_substr( $text, 0, $max, 'UTF-8' );
	}
	return preg_match( '/^.{0,' . (int) $max . '}/us', $text, $m ) ? $m[0] : '';
}

/**
 * Tekst z formularza: tylko poprawne UTF-8, bez znaków sterujących, z limitem długości.
 * Znaczników nie usuwamy (ktoś może napisać „<3”), za to wszędzie, gdzie tekst trafia do HTML, jest zabezpieczany przy wypisaniu;
 * wiadomość e-mail jest zwykłym tekstem.
 */
function bb_inquiry_clean( $value, $max, $multiline = false ) {
	$text = is_scalar( $value ) ? (string) $value : '';
	if ( '' === $text || ! preg_match( '//u', $text ) ) {
		return '';
	}
	if ( $multiline ) {
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
		$text = preg_replace( '/[\x00-\x08\x0B-\x1F\x7F]/u', '', $text );
		$text = preg_replace( '/[ \t]+\n/u', "\n", $text );
		$text = preg_replace( '/\n{3,}/u', "\n\n", $text );
	} else {
		$text = preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $text );
		$text = preg_replace( '/\s+/u', ' ', $text );
	}
	return bb_inquiry_cut( trim( (string) $text ), $max );
}

/** Zaznaczone pole wyboru (JSON: true, formularz: "1" albo "on"). */
function bb_inquiry_checked( $value ) {
	return true === $value || 1 === $value || in_array( $value, array( '1', 'on', 'true', 'yes' ), true );
}

/** Dzisiejsza data w Polsce (Y-m-d), przesunięta o $days dni. */
function bb_inquiry_today( $days = 0 ) {
	try {
		$d = new DateTime( 'now', new DateTimeZone( 'Europe/Warsaw' ) );
		if ( $days ) {
			$d->modify( ( $days > 0 ? '+' : '' ) . (int) $days . ' days' );
		}
		return $d->format( 'Y-m-d' );
	} catch ( Exception $e ) {
		return gmdate( 'Y-m-d', time() + 86400 * (int) $days );
	}
}

/**
 * Sprawdza i porządkuje dane. Zwraca dane do wysłania; błędy (pole => komunikat) trafiają do $errors.
 * Pole „contact” oznacza brak i e-maila, i telefonu.
 */
function bb_inquiry_validate( $in, &$errors ) {
	$errors = array();
	$get    = function ( $key ) use ( $in ) {
		return isset( $in[ $key ] ) ? $in[ $key ] : null;
	};
	$d      = array(
		'name'         => bb_inquiry_clean( $get( 'name' ), 100 ),
		'email'        => bb_inquiry_clean( $get( 'email' ), 254 ),
		'phone'        => bb_inquiry_clean( $get( 'phone' ), 30 ),
		'date'         => bb_inquiry_clean( $get( 'date' ), 10 ),
		'date_unknown' => bb_inquiry_checked( $get( 'date_unknown' ) ),
		'type'         => bb_inquiry_clean( $get( 'type' ), 40 ),
		'place'        => bb_inquiry_clean( $get( 'place' ), 150 ),
		'guests'       => bb_inquiry_clean( $get( 'guests' ), 6 ),
		'message'      => bb_inquiry_clean( $get( 'message' ), 3000, true ),
		'consent'      => bb_inquiry_checked( $get( 'consent' ) ),
		'page'         => bb_inquiry_clean( $get( 'page' ), 200 ),
	);

	if ( '' === $d['name'] ) {
		$errors['name'] = 'Podaj imię.';
	}
	if ( '' === $d['email'] && '' === $d['phone'] ) {
		$errors['contact'] = 'Podaj e-mail albo numer telefonu.';
	}
	if ( '' !== $d['email'] && ( ! is_email( $d['email'] ) || preg_match( '/[\s,;<>"]/', $d['email'] ) ) ) {
		$errors['email'] = 'Sprawdź adres e-mail.';
	}
	if ( '' !== $d['phone'] ) {
		$digits = preg_replace( '/\D/', '', $d['phone'] );
		if ( ! preg_match( '/^[0-9 +()\-.\/]+$/', $d['phone'] ) || strlen( $digits ) < 9 || strlen( $digits ) > 15 ) {
			$errors['phone'] = 'Sprawdź numer telefonu.';
		}
	}
	if ( $d['date_unknown'] ) {
		$d['date'] = '';
	} elseif ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $d['date'], $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
		$errors['date'] = 'Wybierz datę albo zaznacz „Jeszcze nie wiem”.';
	} elseif ( $d['date'] < bb_inquiry_today( -1 ) ) {
		$errors['date'] = 'Ta data już minęła.';
	} elseif ( $d['date'] > bb_inquiry_today( 3660 ) ) {
		$errors['date'] = 'Sprawdź datę.';
	}
	if ( ! array_key_exists( $d['type'], bb_inquiry_types() ) ) {
		$errors['type'] = 'Wybierz rodzaj wydarzenia.';
	}
	if ( '' !== $d['guests'] && ( ! ctype_digit( $d['guests'] ) || (int) $d['guests'] < 1 || (int) $d['guests'] > 5000 ) ) {
		$errors['guests'] = 'Podaj liczbę gości (od 1 do 5000).';
	}
	if ( ! $d['consent'] ) {
		$errors['consent'] = 'Zaznacz zgodę, żebyśmy mogli odpowiedzieć.';
	}
	if ( ! preg_match( '#^/[A-Za-z0-9/_\-.~%]*$#', $d['page'] ) ) {
		$d['page'] = '';
	}
	return $d;
}

/** Adres strony (z protokołem i domeną) do treści wiadomości. */
function bb_inquiry_site() {
	if ( function_exists( 'bb_seo_data' ) ) {
		$seo = bb_seo_data();
		if ( ! empty( $seo['site'] ) ) {
			return rtrim( (string) $seo['site'], '/' );
		}
	}
	return rtrim( home_url( '/' ), '/' );
}

/** Data i godzina w Polsce, np. 03.12.2026 21:14. */
function bb_inquiry_when( $ts ) {
	try {
		$d = new DateTime( '@' . (int) $ts );
		$d->setTimezone( new DateTimeZone( 'Europe/Warsaw' ) );
		return $d->format( 'd.m.Y H:i' );
	} catch ( Exception $e ) {
		return gmdate( 'd.m.Y H:i', (int) $ts ) . ' UTC';
	}
}

/** Data wydarzenia do wiadomości i panelu: 12.06.2027 albo „jeszcze nie wiadomo”. */
function bb_inquiry_event_date( $d ) {
	if ( empty( $d['date'] ) ) {
		return 'jeszcze nie wiadomo';
	}
	$p = explode( '-', $d['date'] );
	return 3 === count( $p ) ? $p[2] . '.' . $p[1] . '.' . $p[0] : $d['date'];
}

/** Nadawca wiadomości: adres na domenie strony (inc/form.json albo formularz@domena). */
function bb_inquiry_from() {
	$cfg  = bb_inquiry_config();
	$from = (string) $cfg['from'];
	if ( ! is_email( $from ) ) {
		$host = (string) parse_url( bb_inquiry_site(), PHP_URL_HOST );
		$from = 'formularz@' . preg_replace( '/^www\./', '', $host ? $host : 'localhost' );
	}
	return $from;
}

/** Wysyła wiadomość z zapytaniem. Zwraca true, gdy serwer pocztowy ją przyjął. */
function bb_inquiry_send( $d, $time ) {
	$cfg   = bb_inquiry_config();
	$types = bb_inquiry_types();
	$type  = isset( $types[ $d['type'] ] ) ? $types[ $d['type'] ] : $d['type'];
	$date  = bb_inquiry_event_date( $d );

	$lines = array(
		'Nowe zapytanie z formularza na stronie ' . bb_inquiry_site() . '/',
		'',
		'Imię: ' . $d['name'],
		'E-mail: ' . ( '' !== $d['email'] ? $d['email'] : '(nie podano)' ),
		'Telefon: ' . ( '' !== $d['phone'] ? $d['phone'] : '(nie podano)' ),
		'Data wydarzenia: ' . $date,
		'Rodzaj wydarzenia: ' . $type,
		'Miejscowość / sala: ' . ( '' !== $d['place'] ? $d['place'] : '(nie podano)' ),
		'Liczba gości: ' . ( '' !== $d['guests'] ? $d['guests'] : '(nie podano)' ),
		'',
		'Wiadomość:',
		'' !== $d['message'] ? $d['message'] : '(brak)',
		'',
		'Wysłano ze strony: ' . bb_inquiry_site() . ( '' !== $d['page'] ? $d['page'] : '/' ),
		'Data wysłania: ' . bb_inquiry_when( $time ),
		'Zgoda na przetwarzanie danych w celu odpowiedzi: tak',
		'',
		'' !== $d['email']
			? 'Żeby odpowiedzieć, kliknij „Odpowiedz”: wiadomość trafi na adres pytającego.'
			: 'Pytający nie podał e-maila, odpowiedz telefonicznie: ' . $d['phone'],
	);

	$headers = array( 'From: ' . preg_replace( '/[^\p{L}\p{N} .\-]/u', '', (string) $cfg['fromName'] ) . ' <' . bb_inquiry_from() . '>' );
	if ( '' !== $d['email'] ) {
		$headers[] = 'Reply-To: ' . $d['email'];
	}
	$headers[] = 'Content-Type: text/plain; charset=UTF-8';

	$subject = 'Zapytanie: ' . $type . ', ' . $date . ' (' . bb_inquiry_cut( $d['name'], 40 ) . ')';
	return (bool) wp_mail( $cfg['to'], $subject, implode( "\n", $lines ), $headers );
}

/** Żądanie z obcej strony (nagłówek Origin z inną domeną): formularz działa tylko z tej strony. */
function bb_inquiry_foreign_origin() {
	if ( empty( $_SERVER['HTTP_ORIGIN'] ) || empty( $_SERVER['HTTP_HOST'] ) ) {
		return false;
	}
	$origin = strtolower( (string) parse_url( (string) $_SERVER['HTTP_ORIGIN'], PHP_URL_HOST ) );
	$host   = strtolower( preg_replace( '/:\d+$/', '', (string) $_SERVER['HTTP_HOST'] ) );
	return $origin !== $host;
}

/* Limit zapytań z jednego adresu IP. Wersja na hosting ma własną (plik w data/, cms/inquiry.php), w WordPressie służą do tego transienty. */
if ( ! function_exists( 'bb_inquiry_rate_allowed' ) ) {
	function bb_inquiry_rate_key() {
		return 'bb_inq_' . md5( isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '' );
	}
	function bb_inquiry_rate_allowed() {
		$hits = get_transient( bb_inquiry_rate_key() );
		$hits = is_array( $hits ) ? $hits : array();
		$now  = time();
		$recent = array_filter(
			$hits,
			function ( $t ) use ( $now ) {
				return $now - (int) $t < 600;
			}
		);
		return count( $recent ) < 5 && count( $hits ) < 20;
	}
	function bb_inquiry_rate_add() {
		$hits   = get_transient( bb_inquiry_rate_key() );
		$hits   = is_array( $hits ) ? $hits : array();
		$hits[] = time();
		set_transient( bb_inquiry_rate_key(), $hits, DAY_IN_SECONDS );
	}
}

/**
 * Obsługa wysłanego formularza. Odpowiedź: { ok: true } albo błąd { code, message, data: { status, errors: { pole: komunikat } } }.
 */
function bb_rest_inquiry( $request ) {
	$keys = array( 'name', 'email', 'phone', 'date', 'date_unknown', 'type', 'place', 'guests', 'message', 'consent', 'page', 'website', 'elapsed' );
	$in   = array();
	foreach ( $keys as $k ) {
		$in[ $k ] = $request->get_param( $k );
	}
	$cfg = bb_inquiry_config();

	if ( bb_inquiry_foreign_origin() ) {
		return new WP_Error( 'bb_inquiry_origin', 'Formularz można wysłać tylko ze strony.', array( 'status' => 403 ) );
	}
	/* pole-pułapka wypełnione: automat. Odpowiadamy jak przy sukcesie, żeby nie podpowiadać, co go zdradziło. */
	if ( is_scalar( $in['website'] ) && '' !== trim( (string) $in['website'] ) ) {
		return array( 'ok' => true );
	}
	if ( ! bb_inquiry_rate_allowed() ) {
		return new WP_Error( 'bb_inquiry_limit', 'Wysłano już kilka zapytań. Spróbuj ponownie za kilka minut albo zadzwoń.', array( 'status' => 429 ) );
	}
	$elapsed = is_numeric( $in['elapsed'] ) ? (float) $in['elapsed'] : 0;
	if ( $elapsed < 1000 * (float) $cfg['minSeconds'] ) {
		return new WP_Error( 'bb_inquiry_fast', 'Formularz został wysłany zbyt szybko. Sprawdź dane i wyślij go jeszcze raz.', array( 'status' => 422 ) );
	}

	$errors = array();
	$data   = bb_inquiry_validate( $in, $errors );
	if ( $errors ) {
		return new WP_Error(
			'bb_inquiry_invalid',
			'Popraw zaznaczone pola.',
			array(
				'status' => 422,
				'errors' => $errors,
			)
		);
	}

	bb_inquiry_rate_add();
	$time = time();
	$id   = function_exists( 'bb_inquiry_save' ) ? bb_inquiry_save( $data, $time ) : '';
	$sent = bb_inquiry_send( $data, $time );
	if ( $id && function_exists( 'bb_inquiry_mark' ) ) {
		bb_inquiry_mark( $id, $sent );
	}
	/* zapytanie jest bezpieczne, jeśli doszło e-mailem albo zostało w panelu */
	if ( ! $sent && ! $id ) {
		return new WP_Error( 'bb_inquiry_mail', 'Nie udało się wysłać zapytania.', array( 'status' => 500 ) );
	}
	return array( 'ok' => true );
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'djblazej/v1',
			'/inquiry',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => 'bb_rest_inquiry',
			)
		);
	}
);
