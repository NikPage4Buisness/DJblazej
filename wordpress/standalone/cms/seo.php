<?php
/**
 * SEO strony na hostingu (bez WordPressa).
 *
 * W <head> każdej strony (akcja wp_head):
 *   - adres kanoniczny (canonical): pełny adres strony, bez parametrów (utm_source, fbclid itp.), albo adres wpisany w panelu,
 *   - noindex, gdy stronę ukryto w panelu przed wyszukiwarkami,
 *   - Open Graph i Twitter: tytuł, opis i obrazek do podglądu linku (Facebook, Messenger, WhatsApp; obrazek z panelu albo z wordpress/seo.mjs),
 *   - dane strukturalne JSON-LD: firma (EntertainmentBusiness), strona, na podstronach usług także usługa (Service),
 *     a na podstronach okruszki (BreadcrumbList),
 * Tytuł, opis, adres strony i pozostałe pola z panelu: cms/pages.php (opcja bb_seo_pages, panel /admin/seo).
 *   - Google Tag Manager z trybem zgody (Consent Mode v2): domyślnie „odmowa”, zmiana po wyborze w pasku cookies (js/consent.js),
 *     oraz zdarzenia kliknięcia w telefon i e-mail (click_phone, click_email) bez danych osobowych.
 * Zaraz po <body> (akcja wp_body_open): GTM dla przeglądarek bez JavaScriptu.
 * Mapa strony /sitemap.xml z datą ostatniej zmiany każdej strony (lastmod): późniejsza z dat zmiany pliku strony
 * i zapisu w edytorze (bb_page_modified, patrz bb_seo_track_changes).
 *
 * Dane: cms/seo-data.php (z wordpress/seo.mjs i plików stron; tworzy go skrypt budujący paczkę); podstrony z panelu:
 * bb_page_meta (cms/pages.php), a dla nich także FAQPage (blok pytań) i Article (poradnik).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function bb_seo_data() {
	static $data = null;
	if ( null === $data ) {
		$file = __DIR__ . '/seo-data.php';
		$data = is_file( $file ) ? (array) include $file : array();
	}
	return $data;
}

/** Adres bieżącej strony (np. /wedding/), ustawiany w index.php przed wyświetleniem szablonu. */
function bb_current_route() {
	return isset( $GLOBALS['bb_route'] ) ? (string) $GLOBALS['bb_route'] : '';
}

/** Pełny adres (https://domena/...) dla ścieżki strony. */
function bb_seo_url( $path ) {
	$data = bb_seo_data();
	return rtrim( isset( $data['site'] ) ? (string) $data['site'] : '', '/' ) . home_url( $path );
}

/** Pełny adres pliku motywu (np. assets/og/home.jpg). */
function bb_seo_asset( $relative ) {
	$data = bb_seo_data();
	return rtrim( isset( $data['site'] ) ? (string) $data['site'] : '', '/' ) . get_theme_file_uri( $relative );
}

function bb_seo_json( $value ) {
	return json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP );
}

/** Obrazek podglądu linku strony: [ pełny adres, szerokość, wysokość ] (z panelu albo z wordpress/seo.mjs). */
function bb_seo_image( $route ) {
	$data = bb_seo_data();
	$og   = function_exists( 'bb_page_setting' ) ? bb_page_setting( $route, 'og' ) : null;
	if ( is_array( $og ) && ! empty( $og['f'] ) && is_file( bb_root() . '/uploads/' . $og['f'] ) ) {
		return array( rtrim( (string) $data['site'], '/' ) . bb_uploads_url( $og['f'] ), (int) $og['w'], (int) $og['h'] );
	}
	/* podstrona z panelu: jej zdjęcie główne (rozmiar large, do 1024 px) */
	$custom = function_exists( 'bb_custom_page' ) ? bb_custom_page( $route ) : null;
	if ( null !== $custom && $custom['image'] ) {
		$src = wp_get_attachment_image_src( $custom['image'], 'large' );
		if ( $src ) {
			return array( rtrim( (string) $data['site'], '/' ) . $src[0], (int) $src[1], (int) $src[2] );
		}
	}
	$page = isset( $data['pages'][ $route ] ) ? $data['pages'][ $route ] : array();
	return array( bb_seo_asset( ! empty( $page['image'] ) ? $page['image'] : $data['defaultImage'] ), 1200, 630 );
}

function bb_seo_head() {
	$data  = bb_seo_data();
	$route = bb_current_route();
	$page  = '' !== $route ? bb_page_meta( $route ) : array();
	if ( ! $page ) {
		return;
	}
	$custom    = ! empty( $page['custom'] ) ? bb_custom_page( $route ) : null;
	$biz       = isset( $data['business'] ) ? (array) $data['business'] : array();
	$url       = bb_page_full_url( $route );
	$canonical = bb_page_canonical( $route );
	list( $image, $image_w, $image_h ) = bb_seo_image( $route );
	$title = bb_page_title( isset( $page['title'] ) ? (string) $page['title'] : '' );
	$desc  = bb_page_description( isset( $page['description'] ) ? (string) $page['description'] : '' );

	if ( bb_staging() ) {
		echo '<meta name="robots" content="noindex, nofollow">' . "\n";   // wersja testowa: żadna strona w Google
	} elseif ( bb_page_setting( $route, 'noindex' ) || ( null !== $custom && 'published' !== $custom['status'] ) ) {
		echo '<meta name="robots" content="noindex, follow">' . "\n";   // ukryta w panelu przed wyszukiwarkami albo szkic (pominięte w mapie strony)
	}
	echo '<link rel="canonical" href="' . esc_url( $canonical ) . '">' . "\n";
	$meta = array(
		array( 'property', 'og:type', 'website' ),
		array( 'property', 'og:locale', 'pl_PL' ),
		array( 'property', 'og:site_name', isset( $biz['name'] ) ? $biz['name'] : '' ),
		array( 'property', 'og:url', $canonical ),
		array( 'property', 'og:title', $title ),
		array( 'property', 'og:description', $desc ),
		array( 'property', 'og:image', $image ),
		array( 'property', 'og:image:width', $image_w ? (string) $image_w : '' ),
		array( 'property', 'og:image:height', $image_h ? (string) $image_h : '' ),
		array( 'property', 'og:image:alt', $title ),
		array( 'name', 'twitter:card', 'summary_large_image' ),
	);
	foreach ( $meta as $m ) {
		if ( '' !== (string) $m[2] ) {
			echo '<meta ' . $m[0] . '="' . esc_attr( $m[1] ) . '" content="' . esc_attr( $m[2] ) . '">' . "\n";
		}
	}

	/* dane strukturalne: jeden blok z firmą, stroną i (na podstronach usług) usługą */
	$home  = bb_seo_url( '/' );
	$firm  = array(
		'@type'      => 'EntertainmentBusiness',
		'@id'        => $home . '#firma',
		'name'       => $biz['name'],
		'legalName'  => $biz['legalName'],
		'url'        => $home,
		'logo'       => bb_seo_asset( $biz['logo'] ),
		'image'      => bb_seo_asset( $biz['image'] ),
		'telephone'  => $biz['telephone'],
		'email'      => $biz['email'],
		'address'    => array_merge( array( '@type' => 'PostalAddress' ), (array) $biz['address'] ),
		'areaServed' => $biz['areaServed'],
		'sameAs'     => $biz['sameAs'],
	);
	$graph = array( $firm );
	if ( '/' === $route ) {
		$graph[] = array(
			'@type'      => 'WebSite',
			'@id'        => $home . '#strona',
			'url'        => $home,
			'name'       => $biz['name'],
			'inLanguage' => 'pl-PL',
			'publisher'  => array( '@id' => $home . '#firma' ),
		);
	}
	$graph[] = array(
		'@type'       => 'WebPage',
		'@id'         => $url . '#webpage',
		'url'         => $url,
		'name'        => $title,
		'description' => $desc,
		'inLanguage'  => 'pl-PL',
		'about'       => array( '@id' => $home . '#firma' ),
	);
	if ( ! empty( $page['service'] ) ) {
		$graph[] = array(
			'@type'       => 'Service',
			'@id'         => $url . '#usluga',
			'name'        => $page['service'],
			'description' => $desc,
			'url'         => $url,
			'provider'    => array( '@id' => $home . '#firma' ),
			'areaServed'  => $biz['areaServed'],
		);
	}
	/* okruszki (te same, które widać nad nagłówkiem podstrony): strona główna > (strona nadrzędna podstrony z panelu) > podstrona */
	if ( '/' !== $route && ! empty( $page['name'] ) ) {
		$crumbs = array( array( 'Strona główna', $home ) );
		$parent = null !== $custom ? bb_cp_parent( $route ) : null;
		if ( null !== $parent ) {
			$crumbs[] = array( (string) bb_page_meta( $parent )['name'], bb_page_full_url( $parent ) );
		}
		$crumbs[] = array( (string) $page['name'], $url );
		$items    = array();
		foreach ( $crumbs as $i => $c ) {
			$items[] = array(
				'@type'    => 'ListItem',
				'position' => $i + 1,
				'name'     => $c[0],
				'item'     => $c[1],
			);
		}
		$graph[] = array(
			'@type'           => 'BreadcrumbList',
			'@id'             => $url . '#okruszki',
			'itemListElement' => $items,
		);
	}
	if ( null !== $custom ) {
		/* poradnik: artykuł z datą publikacji i ostatniej zmiany */
		if ( 'poradnik' === $custom['kind'] ) {
			$graph[] = array(
				'@type'            => 'Article',
				'@id'              => $url . '#artykul',
				'headline'         => (string) $page['h1'],
				'description'      => $desc,
				'image'            => $image,
				'datePublished'    => gmdate( 'c', $custom['pub'] ? $custom['pub'] : ( $custom['created'] ? $custom['created'] : time() ) ),
				'dateModified'     => gmdate( 'c', max( $custom['modified'], $custom['pub'], $custom['created'] ) ),
				'author'           => array( '@id' => $home . '#firma' ),
				'publisher'        => array( '@id' => $home . '#firma' ),
				'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
				'inLanguage'       => 'pl-PL',
			);
		}
		/* pytania i odpowiedzi z bloku FAQ (te same, które są w treści strony) */
		$faq = bb_cp_faq_pairs( $custom );
		if ( $faq ) {
			$graph[] = array(
				'@type'      => 'FAQPage',
				'@id'        => $url . '#faq',
				'mainEntity' => array_map(
					function ( $qa ) {
						return array(
							'@type'          => 'Question',
							'name'           => $qa[0],
							'acceptedAnswer' => array(
								'@type' => 'Answer',
								'text'  => $qa[1],
							),
						);
					},
					$faq
				),
			);
		}
	}
	echo '<script type="application/ld+json">' . bb_seo_json( array( '@context' => 'https://schema.org', '@graph' => $graph ) ) . "</script>\n";

	bb_seo_gtm_head();
}

/** Identyfikator kontenera GTM, gdy pomiar ma działać (nie dla zalogowanego, żeby własne wizyty i edycje nie trafiały do statystyk). */
function bb_seo_gtm_id() {
	$data = bb_seo_data();
	$id   = isset( $data['gtm'] ) ? (string) $data['gtm'] : '';
	if ( ! preg_match( '/^GTM-[A-Z0-9]+$/', $id ) || bb_session() || bb_staging() ) {
		return '';
	}
	return $id;
}

function bb_seo_gtm_head() {
	$id = bb_seo_gtm_id();
	if ( '' === $id ) {
		return;
	}
	?>
<script>
window.dataLayer = window.dataLayer || [];
function gtag(){dataLayer.push(arguments);}
gtag('consent', 'default', { ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied', analytics_storage: 'denied', functionality_storage: 'granted', security_storage: 'granted', wait_for_update: 500 });
(function () {
  var GRANTED = { ad_storage: 'granted', ad_user_data: 'granted', ad_personalization: 'granted', analytics_storage: 'granted' };
  var DENIED = { ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied', analytics_storage: 'denied' };
  var m = /(?:^|;\s*)bb_consent=([^;]*)/.exec(document.cookie || '');
  if (m && decodeURIComponent(m[1]) === 'accepted') { gtag('consent', 'update', GRANTED); }
  document.addEventListener('bb:consent', function (e) {
    var ok = !!(e.detail && e.detail.choice === 'accepted');
    gtag('consent', 'update', ok ? GRANTED : DENIED);
    dataLayer.push({ event: 'bb_consent_update', bb_consent: ok ? 'accepted' : 'rejected' });
  });
  /* kliknięcia w telefon i e-mail (bez numeru i adresu w danych); wysłanie formularza to osobne zdarzenie generate_lead (js/inquiry.js) */
  document.addEventListener('click', function (e) {
    var a = e.target && e.target.closest ? e.target.closest('a[href^="tel:"], a[href^="mailto:"]') : null;
    if (!a) { return; }
    dataLayer.push({ event: /^tel:/i.test(a.getAttribute('href')) ? 'click_phone' : 'click_email' });
  }, true);
})();
</script>
<script>
/* GTM (ok. 200 KB) pobiera się 3 s po wczytaniu strony albo wcześniej, przy pierwszym przewinięciu, dotknięciu, kliknięciu lub klawiszu,
   więc nie zabiera łącza pierwszemu ekranowi. Zgody i zdarzenia wyżej czekają w dataLayer i GTM przetwarza je po wczytaniu w tej samej kolejności.
   Wizyta krótsza niż ok. 3 s bez żadnego ruchu nie trafia do statystyk. */
(function (w, d, i) {
  var done = false, EV = ['scroll', 'wheel', 'pointerdown', 'touchstart', 'keydown'];
  function load() {
    if (done) { return; }
    done = true;
    EV.forEach(function (e) { w.removeEventListener(e, load, { passive: true }); });
    w.dataLayer.push({ 'gtm.start': new Date().getTime(), event: 'gtm.js' });
    var j = d.createElement('script'), f = d.getElementsByTagName('script')[0];
    j.async = true;
    j.src = 'https://www.googletagmanager.com/gtm.js?id=' + i;
    f.parentNode.insertBefore(j, f);
  }
  EV.forEach(function (e) { w.addEventListener(e, load, { passive: true }); });
  function later() { setTimeout(load, 3000); }
  if (d.readyState === 'complete') { later(); } else { w.addEventListener('load', later); }
})(window, document, <?php echo bb_seo_json( $id ); ?>);
</script>
	<?php
}

function bb_seo_gtm_body() {
	$id = bb_seo_gtm_id();
	if ( '' !== $id ) {
		echo '<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=' . esc_attr( rawurlencode( $id ) ) . '" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>' . "\n";
	}
}

/* ---------- mapa strony ---------- */

/** Mapa strony: tylko strony do indeksowania (bez noindex), adres taki sam jak canonical, data ostatniej zmiany. */
function bb_seo_sitemap() {
	$data     = bb_seo_data();
	$modified = get_option( 'bb_page_modified', array() );
	$modified = is_array( $modified ) ? $modified : array();
	header( 'Content-Type: application/xml; charset=UTF-8' );
	header( 'Cache-Control: public, max-age=3600' );
	echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
	$list = isset( $data['sitemap'] ) ? (array) $data['sitemap'] : array();
	foreach ( function_exists( 'bb_custom_pages' ) ? bb_custom_pages() : array() as $id => $p ) {
		if ( ! isset( $list[ $id ] ) && bb_cp_published( $id ) ) {
			$list[ $id ] = max( $p['modified'], $p['pub'] );   // opublikowane podstrony z panelu
		}
	}
	foreach ( $list as $route => $source_time ) {
		if ( ! bb_page_indexable( $route ) ) {
			continue;   // noindex albo inny adres kanoniczny ustawione w panelu
		}
		$time = max( (int) $source_time, isset( $modified[ $route ] ) ? (int) $modified[ $route ] : 0 );
		echo '  <url><loc>' . esc_html( bb_page_full_url( $route ) ) . '</loc>' . ( $time ? '<lastmod>' . gmdate( 'Y-m-d\TH:i:s+00:00', $time ) . '</lastmod>' : '' ) . "</url>\n";
	}
	echo "</urlset>\n";
}

/**
 * Zapis z edytora (update_option w store.php): strony, na których zmieniły się teksty, zdjęcia, linki albo galeria,
 * dostają datę zmiany w opcji bb_page_modified. Mapa elementów na strony: theme/inc/pages.json (z budowy motywu).
 */
function bb_seo_track_changes( &$all, $key, $old, $new ) {
	/* ustawienia SEO z panelu (/admin/seo): zmieniona strona dostaje datę zmiany */
	if ( 'bb_seo_pages' === $key ) {
		$old = is_array( $old ) ? $old : array();
		$new = is_array( $new ) ? $new : array();
		$mod = isset( $all['bb_page_modified'] ) && is_array( $all['bb_page_modified'] ) ? $all['bb_page_modified'] : array();
		foreach ( array_unique( array_merge( array_keys( $old ), array_keys( $new ) ) ) as $route ) {
			if ( json_encode( isset( $old[ $route ] ) ? $old[ $route ] : null ) !== json_encode( isset( $new[ $route ] ) ? $new[ $route ] : null ) ) {
				$mod[ (string) $route ] = time();
			}
		}
		$all['bb_page_modified'] = $mod;
		return;
	}
	/* podstrony z panelu (/admin/podstrony): zmieniona podstrona dostaje datę zmiany */
	if ( 'bb_custom_pages' === $key ) {
		bb_cp_track_changes( $all, $old, $new );
		return;
	}
	$kinds = array(
		'bb_text_overrides' => 'texts',
		'bb_img_overrides'  => 'images',
		'bb_link_overrides' => 'links',
		'bb_galleries'      => 'galleries',
	);
	if ( ! isset( $kinds[ $key ] ) ) {
		return;
	}
	static $map = null;
	if ( null === $map ) {
		$file = get_theme_file_path( 'inc/pages.json' );
		$map  = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : array();
		$map  = is_array( $map ) ? $map : array();
	}
	$kind = $kinds[ $key ];
	$old  = is_array( $old ) ? $old : array();
	$new  = is_array( $new ) ? $new : array();
	$now  = time();
	$mod  = isset( $all['bb_page_modified'] ) && is_array( $all['bb_page_modified'] ) ? $all['bb_page_modified'] : array();
	$hit  = false;
	foreach ( array_unique( array_merge( array_keys( $old ), array_keys( $new ) ) ) as $k ) {
		$same = array_key_exists( $k, $old ) && array_key_exists( $k, $new ) && json_encode( $old[ $k ] ) === json_encode( $new[ $k ] );
		if ( $same || empty( $map[ $kind ][ $k ] ) ) {
			continue;
		}
		foreach ( (array) $map[ $kind ][ $k ] as $route ) {
			$mod[ (string) $route ] = $now;
			$hit                    = true;
		}
	}
	if ( $hit ) {
		$all['bb_page_modified'] = $mod;
	}
}

add_action( 'wp_head', 'bb_seo_head', 1 );
add_action( 'wp_body_open', 'bb_seo_gtm_body', 1 );
