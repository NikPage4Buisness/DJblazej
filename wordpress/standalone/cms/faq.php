<?php
/**
 * Sekcja FAQ (najczęstsze pytania) nad stopką każdej strony (główna, podstrony, polityka prywatności i podstrony z panelu).
 *
 * Pytania i odpowiedzi edytuje się w panelu /admin/faq (cms/faq-admin.php). Dane są w opcji bb_faq, więc podlegają tej samej
 * historii zmian co reszta treści (/admin/history). Dopóki opcja nie istnieje (nikt nie zapisał FAQ w panelu), sekcja jest UKRYTA:
 * w panelu czekają cztery pytania przykładowe z bb_faq_defaults(), które klient przegląda, poprawia, zaznacza „Pokazuj sekcję FAQ”
 * i zapisuje. Zapis pustej listy albo wyłączenie sekcji chowa FAQ na wszystkich stronach.
 *
 * Miejsce w szablonach wstawia budowa paczki (wordpress/build-standalone.mjs, navHooks): na stronie głównej przed stopką
 * w sekcji Kontakt, na podstronach na końcu <main> (po formularzu zapytania).
 * Odpowiedzi mają to samo lekkie formatowanie co sekcje podstron z panelu (akapity, listy, **pogrubienie**, [linki](adres)).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Ile pytań może być na liście (i ile pól z panelu przetwarzamy). */
define( 'BB_FAQ_MAX', 40 );

/** Pytania przykładowe: tylko to, co strona już mówi (formularz, telefon, rodzaje wydarzeń, obszar działania, sprzęt).
 *  Sekcja jest ukryta, dopóki klient nie sprawdzi odpowiedzi i jej nie włączy w panelu. */
function bb_faq_defaults() {
	return array(
		'show'  => false,
		'title' => 'Najczęstsze pytania',
		'items' => array(
			array(
				'q' => 'Jak sprawdzić, czy mój termin jest wolny?',
				'a' => "Wypełnij formularz „Zapytaj o dostępność terminu” albo zadzwoń: [+48 502 169 499](tel:+48502169499). Wystarczy e-mail albo telefon.\n\nOdezwę się najszybciej, jak to możliwe.",
			),
			array(
				'q' => 'Na jakie wydarzenia grasz?',
				'a' => 'Na weselach, eventach firmowych, konferencjach, studniówkach i imprezach prywatnych. Jeśli Twoje wydarzenie jest innego rodzaju, napisz, a ustalimy szczegóły.',
			),
			array(
				'q' => 'Gdzie występujesz?',
				'a' => 'Działam w Warszawie i województwie mazowieckim. W sprawie innej lokalizacji napisz na [info@biurkowski.pl](mailto:info@biurkowski.pl) albo zadzwoń.',
			),
			array(
				'q' => 'Czy zapewniasz nagłośnienie i oświetlenie?',
				'a' => 'Tak, w ofercie jest nagłośnienie, oświetlenie i sprzęt audiowizualny. Zakres dopasowuję do rodzaju i wielkości wydarzenia, dlatego opisz je w zapytaniu.',
			),
		),
	);
}

/** Dane FAQ po sprawdzeniu: tytuł, widoczność i tylko kompletne pary pytanie + odpowiedź (z limitami długości). */
function bb_faq_norm( $raw ) {
	$raw = is_array( $raw ) ? $raw : array();
	$out = array(
		'show'  => ! array_key_exists( 'show', $raw ) || ! empty( $raw['show'] ),
		'title' => bb_cp_cut( isset( $raw['title'] ) ? $raw['title'] : '', 80 ),
		'items' => array(),
	);
	if ( '' === $out['title'] ) {
		$out['title'] = 'Najczęstsze pytania';
	}
	foreach ( isset( $raw['items'] ) && is_array( $raw['items'] ) ? $raw['items'] : array() as $it ) {
		if ( is_array( $it ) && count( $out['items'] ) < BB_FAQ_MAX ) {
			$q = bb_cp_cut( isset( $it['q'] ) ? $it['q'] : '', 300 );
			$a = bb_cp_cut( isset( $it['a'] ) ? $it['a'] : '', 4000, true );
			if ( '' !== $q && '' !== $a ) {
				$out['items'][] = array(
					'q' => $q,
					'a' => $a,
				);
			}
		}
	}
	return $out;
}

/** Bieżące FAQ: zapisane w panelu albo przykładowe (ukryte), gdy nikt jeszcze niczego nie zapisał. */
function bb_faq() {
	$raw = get_option( 'bb_faq', false );
	return is_array( $raw ) ? bb_faq_norm( $raw ) : bb_faq_defaults();
}

/** Sekcja FAQ (wywoływana z szablonów w miejscu wstawionym przy budowie paczki), taka sama na każdej stronie. */
function bb_faq_render() {
	$faq = bb_faq();
	if ( ! $faq['show'] || ! $faq['items'] ) {
		return;
	}
	$items = '';
	foreach ( $faq['items'] as $it ) {
		$items .= '<details class="faq__item"><summary>' . esc_html( $it['q'] ) . '</summary><div class="faq__a">' . bb_cp_markup( $it['a'] ) . "</div></details>\n";
	}
	$edit = bb_session() ? '<p class="faq__edit"><a href="' . esc_url( home_url( '/admin/faq' ) ) . '">Edytuj pytania i odpowiedzi w panelu</a></p>' : '';
	echo '<section class="faq" id="faq" aria-labelledby="faq-title"><div class="faq__inner"><h2 class="faq__title" id="faq-title">' . esc_html( $faq['title'] ) . '</h2>'
		. '<div class="faq__list">' . $items . '</div>' . $edit . "</div></section>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
