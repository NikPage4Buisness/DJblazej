<?php
/**
 * Panel /admin/faq: pytania i odpowiedzi pokazywane nad stopką strony (cms/faq.php).
 *
 * Lista pytań z polami do poprawy, przyciskami przesunięcia i usunięcia oraz jednym pustym polem na nowe pytanie.
 * Każde pytanie potrzebuje odpowiedzi (i odwrotnie); puste pole „Nowe pytanie” jest pomijane. Zapis idzie przez update_option,
 * więc poprzedni stan trafia do historii zmian (/admin/history). Formularz działa bez JavaScriptu.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Dane z formularza (jeszcze bez sprawdzania kompletności): widoczność, tytuł i lista pytań w kolejności z formularza. */
function bb_faq_from_post() {
	$form = array(
		'show'  => ! empty( $_POST['show'] ),
		'title' => isset( $_POST['title'] ) ? bb_cp_cut( $_POST['title'], 80 ) : '',
		'items' => array(),
	);
	$raw = isset( $_POST['items'] ) && is_array( $_POST['items'] ) ? array_slice( array_values( $_POST['items'] ), 0, BB_FAQ_MAX + 20 ) : array();
	foreach ( $raw as $it ) {
		if ( is_array( $it ) ) {
			$form['items'][] = array(
				'q' => bb_cp_cut( isset( $it['q'] ) ? $it['q'] : '', 300 ),
				'a' => bb_cp_cut( isset( $it['a'] ) ? $it['a'] : '', 4000, true ),
			);
		}
	}
	return $form;
}

/** Czynność przycisku: przesunięcie albo usunięcie pytania (indeksy z formularza). Wynik: kotwica do przewinięcia po zapisie. */
function bb_faq_apply_op( &$form, $op ) {
	$n = count( $form['items'] );
	if ( preg_match( '/^(up|down|del):(\d{1,3})$/', $op, $m ) && (int) $m[2] < $n ) {
		$i = (int) $m[2];
		if ( 'del' === $m[1] ) {
			array_splice( $form['items'], $i, 1 );
			return '#pytania';
		}
		$j = 'up' === $m[1] ? $i - 1 : $i + 1;
		if ( $j >= 0 && $j < $n ) {
			$tmp                 = $form['items'][ $i ];
			$form['items'][ $i ] = $form['items'][ $j ];
			$form['items'][ $j ] = $tmp;
			return '#pytanie-' . $j;
		}
	}
	return 'save_new' === $op ? '#nowe-pytanie' : '';
}

/** Formularz FAQ. $errors: form (ogólny błąd) i items (numer pytania => komunikat). */
function bb_faq_admin_form( $admin, $form, $errors, $msg ) {
	$items   = $form['items'];
	$items[] = array(
		'q' => '',
		'a' => '',
	);
	$n    = count( $items );
	$rows = '';
	foreach ( $items as $j => $it ) {
		$new   = $j === $n - 1;
		$rows .= '<div class="cp-qa' . ( $new ? ' cp-qa--new' : '' ) . '" id="' . ( $new ? 'nowe-pytanie' : 'pytanie-' . $j ) . '">'
			. '<label for="faq-q-' . $j . '">' . ( $new ? 'Nowe pytanie' : 'Pytanie ' . ( $j + 1 ) ) . '</label>'
			. '<input type="text" id="faq-q-' . $j . '" name="items[' . $j . '][q]" maxlength="300" value="' . bb_h( $it['q'] ) . '">'
			. '<label for="faq-a-' . $j . '">Odpowiedź</label>'
			. '<textarea id="faq-a-' . $j . '" name="items[' . $j . '][a]" rows="4" maxlength="4000">' . bb_h( $it['a'] ) . '</textarea>'
			. ( isset( $errors['items'][ $j ] ) ? '<p class="field-err">' . bb_h( $errors['items'][ $j ] ) . '</p>' : '' );
		if ( ! $new ) {
			$rows .= '<div class="cp-block__ops">'
				. ( $j > 0 ? '<button type="submit" class="btn--light btn--small" name="op" value="up:' . $j . '">↑ Wyżej</button>' : '' )
				. ( $j < $n - 2 ? '<button type="submit" class="btn--light btn--small" name="op" value="down:' . $j . '">↓ Niżej</button>' : '' )
				. '<button type="submit" class="btn--light btn--small cp-del" name="op" value="del:' . $j . '" onclick="return confirm(\'Usunąć to pytanie?\')">Usuń pytanie</button></div>';
		}
		$rows .= '</div>';
	}
	$stored = is_array( get_option( 'bb_faq', false ) );

	return '<h1>FAQ: najczęstsze pytania</h1>'
		. '<p class="muted">Pytania i odpowiedzi pokazują się nad stopką każdej strony. Na stronie rozwijają się po kliknięciu, a odpowiedzi są w kodzie strony, więc widzi je też Google.'
		. ' <a href="' . bb_h( bb_page_url( '/' ) . '#faq' ) . '" target="_blank" rel="noopener">Zobacz na stronie</a></p>'
		. ( $stored ? '' : '<div class="warn"><strong>FAQ jest teraz ukryte: na stronie nie ma żadnych pytań.</strong> Poniżej są pytania przykładowe. Sprawdź odpowiedzi i popraw je albo dopisz własne, zaznacz „Pokazuj sekcję FAQ na stronie” i kliknij „Zapisz”, a sekcja pojawi się nad stopką każdej strony.</div>' )
		. $msg . ( $errors ? '<div class="err">Popraw zaznaczone pola. Nic nie zostało zapisane' . ( ! empty( $errors['form'] ) ? ': ' . bb_h( $errors['form'] ) : '.' ) . '</div>' : '' )
		. '<form method="post" class="seo-form cp-form" novalidate>' . bb_admin_form_nonce()
		. '<button type="submit" name="op" value="save" class="cp-default" tabindex="-1" aria-hidden="true">Zapisz</button>'
		. '<fieldset><legend>Sekcja na stronie</legend>'
		. '<label class="check"><input type="checkbox" name="show" value="1"' . ( $form['show'] ? ' checked' : '' ) . '> Pokazuj sekcję FAQ na stronie</label>'
		. '<label for="faq-title">Nagłówek sekcji</label><input type="text" id="faq-title" name="title" maxlength="80" value="' . bb_h( $form['title'] ) . '" placeholder="Najczęstsze pytania">'
		. '<p class="hint">Odznaczenie ukrywa całą sekcję, pytania zostają zapamiętane.</p></fieldset>'
		. '<h2 id="pytania">Pytania</h2>'
		. '<p class="hint">Na stronie pytania są w takiej kolejności, jak tu. Puste pole „Nowe pytanie” jest pomijane; po zapisie pojawi się kolejne puste. Do usunięcia pytania służy przycisk pod nim (poprzedni stan wraca z historii zmian).</p>'
		. bb_cp_admin_help()
		. $rows
		. '<div class="cp-save"><button type="submit" name="op" value="save">Zapisz</button><button type="submit" name="op" value="save_new" class="btn--light">Zapisz i dodaj kolejne</button></div>'
		. '</form>'
		. '<p><a class="btn btn--light" href="' . bb_h( $admin ) . '">Wróć</a></p>';
}

/** Strona /admin/faq: zapis formularza i wyświetlenie. Zwraca treść do wstawienia w kartę panelu. */
function bb_faq_admin( $admin, $method ) {
	$self   = $admin . '/faq';
	$msg    = isset( $_GET['ok'] ) && 'saved' === $_GET['ok'] ? '<div class="ok">Zapisano. Zmiany są już na stronie.</div>' : '';
	$form   = bb_faq();
	$errors = array();
	if ( 'POST' === $method ) {
		if ( ! bb_admin_nonce_ok() ) {
			$errors['form'] = 'sesja wygasła. Odśwież stronę i spróbuj ponownie.';
		} else {
			$form   = bb_faq_from_post();
			$op     = isset( $_POST['op'] ) && is_string( $_POST['op'] ) ? $_POST['op'] : 'save';
			$anchor = bb_faq_apply_op( $form, $op );
			/* puste pola (nowe pytanie, którego nikt nie wypełnił) pomijamy dopiero po przesunięciu, bo numery pytań są z formularza */
			$form['items'] = array_values(
				array_filter(
					$form['items'],
					function ( $it ) {
						return '' !== $it['q'] || '' !== $it['a'];
					}
				)
			);
			foreach ( $form['items'] as $j => $it ) {
				if ( '' === $it['q'] || '' === $it['a'] ) {
					$errors['items'][ $j ] = '' === $it['q'] ? 'Dopisz pytanie albo wyczyść odpowiedź.' : 'Dopisz odpowiedź albo wyczyść pytanie.';
				}
			}
			if ( count( $form['items'] ) > BB_FAQ_MAX ) {
				$errors['form'] = 'pytań może być najwyżej ' . BB_FAQ_MAX . '.';
			}
			if ( ! $errors ) {
				$new = bb_faq_norm( $form );
				$old = get_option( 'bb_faq', false );
				if ( ( ! is_array( $old ) || json_encode( bb_faq_norm( $old ) ) !== json_encode( $new ) ) && ! update_option( 'bb_faq', $new ) ) {
					$errors['form'] = 'nie udało się zapisać (sprawdź uprawnienia zapisu do folderu data).';
				} else {
					bb_redirect( $self . '?ok=saved' . $anchor );
				}
			}
		}
	}
	return bb_faq_admin_form( $admin, $form, $errors, $msg );
}
