<?php
/**
 * Formularz „Zapytaj o dostępność terminu” w wersji na zwykły hosting: kopia zapytań w panelu i limit zapytań z jednego adresu IP.
 *
 * Samo sprawdzanie danych i wysyłka e-maila są we wspólnym pliku motywu (theme/inc/inquiry.php), tak samo jak w WordPressie.
 * Tutaj:
 *  - data/inquiries.php: zapytania z ostatnich dni (inc/form.json, keepDays; domyślnie 90), widoczne w panelu /admin/zapytania,
 *    razem z informacją, czy e-mail wyszedł. Starsze usuwają się same. Adresów IP nie zapisujemy.
 *  - data/inquiry-rate.php: skróty adresów IP z czasem wysłania (najwyżej 5 zapytań w 10 minut i 20 na dobę z jednego adresu),
 *    usuwane po dobie.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Ile dni trzymamy kopię zapytania (0 = bez kopii). */
function bb_inquiry_keep_days() {
	return function_exists( 'bb_inquiry_config' ) ? max( 0, (int) bb_inquiry_config()['keepDays'] ) : 90;
}

/** Usuwa zapytania starsze niż limit dni. */
function bb_inquiry_prune( $list ) {
	$limit = time() - 86400 * bb_inquiry_keep_days();
	return array_values(
		array_filter(
			is_array( $list ) ? $list : array(),
			function ( $e ) use ( $limit ) {
				return is_array( $e ) && isset( $e['time'] ) && (int) $e['time'] >= $limit;
			}
		)
	);
}

/** Zapisuje kopię zapytania (najnowsze na początku). Zwraca identyfikator albo pusty tekst. */
function bb_inquiry_save( $data, $time ) {
	if ( ! bb_inquiry_keep_days() ) {
		return '';
	}
	$id    = bin2hex( random_bytes( 6 ) );
	$entry = array(
		'id'   => $id,
		'time' => (int) $time,
		'mail' => null,
	);
	foreach ( array( 'name', 'email', 'phone', 'date', 'type', 'place', 'guests', 'message', 'page' ) as $k ) {
		$entry[ $k ] = isset( $data[ $k ] ) ? (string) $data[ $k ] : '';
	}
	$ok = bb_lock(
		function () use ( $entry ) {
			$list = bb_inquiry_prune( bb_data_read( 'inquiries' ) );
			array_unshift( $list, $entry );
			return bb_data_write( 'inquiries', $list );
		}
	);
	return $ok ? $id : '';
}

/** Zapisuje, czy e-mail z zapytaniem wyszedł. */
function bb_inquiry_mark( $id, $sent ) {
	bb_lock(
		function () use ( $id, $sent ) {
			$list = bb_data_read( 'inquiries' );
			foreach ( $list as $i => $e ) {
				if ( isset( $e['id'] ) && $e['id'] === $id ) {
					$list[ $i ]['mail'] = (bool) $sent;
					bb_data_write( 'inquiries', $list );
					return;
				}
			}
		}
	);
}

/** Zapytania do panelu (najnowsze pierwsze), po usunięciu przeterminowanych. */
function bb_inquiries() {
	return bb_lock(
		function () {
			$all  = bb_data_read( 'inquiries' );
			$list = bb_inquiry_prune( $all );
			if ( count( $list ) !== count( $all ) ) {
				bb_data_write( 'inquiries', $list );
			}
			return $list;
		}
	);
}

/** Usuwa jedno zapytanie (np. na prośbę osoby, która je wysłała). */
function bb_inquiry_delete( $id ) {
	return bb_lock(
		function () use ( $id ) {
			$list = bb_data_read( 'inquiries' );
			$left = array_values(
				array_filter(
					$list,
					function ( $e ) use ( $id ) {
						return ! isset( $e['id'] ) || $e['id'] !== $id;
					}
				)
			);
			return count( $left ) !== count( $list ) && bb_data_write( 'inquiries', $left );
		}
	);
}

/* ---------- limit zapytań z jednego adresu IP ---------- */

function bb_inquiry_rate_key() {
	return hash( 'sha256', 'bb-inquiry|' . bb_client_ip() );
}

/** Czy z tego adresu można jeszcze wysłać zapytanie (najwyżej 5 w 10 minut i 20 na dobę). */
function bb_inquiry_rate_allowed() {
	$all  = bb_data_read( 'inquiry-rate' );
	$hits = isset( $all[ bb_inquiry_rate_key() ] ) && is_array( $all[ bb_inquiry_rate_key() ] ) ? $all[ bb_inquiry_rate_key() ] : array();
	$now  = time();
	$day  = 0;
	$ten  = 0;
	foreach ( $hits as $t ) {
		if ( $now - (int) $t < 86400 ) {
			$day++;
		}
		if ( $now - (int) $t < 600 ) {
			$ten++;
		}
	}
	return $ten < 5 && $day < 20;
}

function bb_inquiry_rate_add() {
	bb_lock(
		function () {
			$all = bb_data_read( 'inquiry-rate' );
			$now = time();
			foreach ( $all as $k => $hits ) {
				$all[ $k ] = array_values(
					array_filter(
						is_array( $hits ) ? $hits : array(),
						function ( $t ) use ( $now ) {
							return $now - (int) $t < 86400;
						}
					)
				);
				if ( ! $all[ $k ] ) {
					unset( $all[ $k ] );
				}
			}
			$all[ bb_inquiry_rate_key() ][] = $now;
			bb_data_write( 'inquiry-rate', $all );
		}
	);
}

/* ---------- panel: /admin/zapytania ---------- */

/** Treść strony panelu z listą zapytań. $msg: komunikat po akcji (HTML). */
function bb_inquiry_admin_body( $admin, $msg ) {
	$cfg   = bb_inquiry_config();
	$types = bb_inquiry_types();
	$list  = bb_inquiries();
	$days  = bb_inquiry_keep_days();
	$site  = bb_inquiry_site();

	$rows = '';
	foreach ( $list as $e ) {
		$e     = array_merge( array_fill_keys( array( 'id', 'name', 'email', 'phone', 'date', 'type', 'place', 'guests', 'message', 'page' ), '' ), array( 'mail' => null ), $e );
		$type  = isset( $types[ $e['type'] ] ) ? $types[ $e['type'] ] : $e['type'];
		$state = true === $e['mail'] ? '<span class="tag tag--ok">e-mail wysłany</span>'
			: ( false === $e['mail'] ? '<span class="tag tag--err">e-mail nie wyszedł, odpowiedz stąd</span>' : '<span class="tag">e-mail: brak informacji</span>' );
		$email = '' !== $e['email'] ? '<a href="mailto:' . bb_h( $e['email'] ) . '">' . bb_h( $e['email'] ) . '</a>' : '(nie podano)';
		$phone = '' !== $e['phone'] ? '<a href="tel:' . bb_h( preg_replace( '/[^0-9+]/', '', $e['phone'] ) ) . '">' . bb_h( $e['phone'] ) . '</a>' : '(nie podano)';
		$rows .= '<article class="inq"><h2>' . bb_h( $type ) . ', ' . bb_h( bb_inquiry_event_date( $e ) ) . '</h2>'
			. '<p class="muted">Wysłano ' . bb_h( bb_inquiry_when( $e['time'] ) ) . ' ze strony ' . bb_h( '' !== $e['page'] ? $e['page'] : '/' ) . ' ' . $state . '</p>'
			. '<dl><dt>Imię</dt><dd>' . bb_h( $e['name'] ) . '</dd><dt>E-mail</dt><dd>' . $email . '</dd><dt>Telefon</dt><dd>' . $phone . '</dd>'
			. '<dt>Miejscowość / sala</dt><dd>' . bb_h( '' !== $e['place'] ? $e['place'] : '(nie podano)' ) . '</dd>'
			. '<dt>Liczba gości</dt><dd>' . bb_h( '' !== $e['guests'] ? $e['guests'] : '(nie podano)' ) . '</dd>'
			. '<dt>Wiadomość</dt><dd class="msg">' . ( '' !== $e['message'] ? nl2br( bb_h( $e['message'] ), false ) : '(brak)' ) . '</dd></dl>'
			. '<form method="post" onsubmit="return confirm(\'Usunąć to zapytanie z panelu? Tego nie da się cofnąć.\')">' . bb_admin_form_nonce()
			. '<input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="' . bb_h( $e['id'] ) . '">'
			. '<button type="submit" class="btn--small btn--light">Usuń z panelu</button></form></article>';
	}

	return '<h1>Zapytania z formularza</h1>'
		. '<p class="muted">Każde zapytanie z formularza „Zapytaj o dostępność terminu” przychodzi e-mailem na <strong>' . bb_h( $cfg['to'] ) . '</strong>'
		. ' (nadawca ' . bb_h( bb_inquiry_from() ) . ', „Odpowiedz” pisze do pytającego). '
		. ( $days ? 'Kopia zostaje tutaj przez ' . (int) $days . ' dni, potem usuwa się sama.' : 'Kopie w panelu są wyłączone.' ) . '</p>'
		. $msg
		. '<form method="post">' . bb_admin_form_nonce() . '<input type="hidden" name="action" value="test">'
		. '<button type="submit" class="btn--light">Wyślij e-mail testowy na ' . bb_h( $cfg['to'] ) . '</button></form>'
		. ( $rows ? $rows : '<p style="margin-top:20px">Nie ma jeszcze żadnych zapytań' . ( $days ? ' z ostatnich ' . (int) $days . ' dni' : '' ) . '.</p>' )
		. '<p><a class="btn btn--light" href="' . bb_h( $admin ) . '">Wróć</a> <a class="btn btn--light" href="' . bb_h( $site . '/' ) . '">Strona</a></p>';
}

/** Akcje na stronie zapytań (POST): e-mail testowy i usunięcie zapytania. Zwraca komunikat (HTML). */
function bb_inquiry_admin_action() {
	if ( ! bb_check_nonce( isset( $_POST['_n'] ) ? $_POST['_n'] : '' ) ) {
		return '<div class="err">Sesja wygasła. Odśwież stronę i spróbuj ponownie.</div>';
	}
	$action = isset( $_POST['action'] ) ? (string) $_POST['action'] : '';
	if ( 'delete' === $action ) {
		return bb_inquiry_delete( isset( $_POST['id'] ) ? (string) $_POST['id'] : '' )
			? '<div class="ok">Zapytanie zostało usunięte.</div>'
			: '<div class="err">Nie udało się usunąć zapytania (może zostało już usunięte).</div>';
	}
	if ( 'test' === $action ) {
		$cfg  = bb_inquiry_config();
		$sent = wp_mail(
			$cfg['to'],
			'Test formularza na stronie ' . preg_replace( '#^https?://#', '', bb_inquiry_site() ),
			"To jest wiadomość testowa z panelu strony " . bb_inquiry_site() . "/admin/zapytania.\n\nJeśli ją widzisz, zapytania z formularza dochodzą na ten adres.\nWysłano: " . bb_inquiry_when( time() ),
			array( 'From: ' . preg_replace( '/[^\p{L}\p{N} .\-]/u', '', (string) $cfg['fromName'] ) . ' <' . bb_inquiry_from() . '>', 'Content-Type: text/plain; charset=UTF-8' )
		);
		return $sent
			? '<div class="ok">Serwer przyjął wiadomość testową. Sprawdź skrzynkę ' . bb_h( $cfg['to'] ) . ' (także folder spam) w ciągu kilku minut.</div>'
			: '<div class="err">Serwer nie przyjął wiadomości (funkcja mail() jest wyłączona albo zablokowana). Zapytania i tak zapisują się tutaj, ale trzeba sprawdzić pocztę w panelu hostingu.</div>';
	}
	return '';
}
