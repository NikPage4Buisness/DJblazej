<?php
/**
 * SEO strony na hostingu (bez WordPressa).
 *
 * W <head> każdej strony (akcja wp_head):
 *   - adres kanoniczny (canonical): pełny adres strony, bez parametrów (utm_source, fbclid itp.),
 *   - Open Graph i Twitter: tytuł, opis i obrazek do podglądu linku (Facebook, Messenger, WhatsApp),
 *   - dane strukturalne JSON-LD: firma (EntertainmentBusiness), strona, a na podstronach usług także usługa (Service),
 *   - Google Tag Manager z trybem zgody (Consent Mode v2): domyślnie „odmowa”, zmiana po wyborze w pasku cookies (js/consent.js),
 *     oraz zdarzenia kliknięcia w telefon i e-mail (click_phone, click_email) bez danych osobowych.
 * Zaraz po <body> (akcja wp_body_open): GTM dla przeglądarek bez JavaScriptu.
 * Mapa strony /sitemap.xml z datą ostatniej zmiany każdej strony (lastmod): późniejsza z dat zmiany pliku strony
 * i zapisu w edytorze (bb_page_modified, patrz bb_seo_track_changes).
 *
 * Dane: cms/seo-data.php (z wordpress/seo.mjs i plików stron; tworzy go skrypt budujący paczkę).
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

function bb_seo_head() {
	$data  = bb_seo_data();
	$route = bb_current_route();
	if ( '' === $route || empty( $data['pages'][ $route ] ) ) {
		return;
	}
	$page  = $data['pages'][ $route ];
	$biz   = isset( $data['business'] ) ? (array) $data['business'] : array();
	$url   = bb_seo_url( $route );
	$image = bb_seo_asset( ! empty( $page['image'] ) ? $page['image'] : $data['defaultImage'] );
	$title = isset( $page['title'] ) ? (string) $page['title'] : '';
	$desc  = isset( $page['description'] ) ? (string) $page['description'] : '';

	echo '<link rel="canonical" href="' . esc_url( $url ) . '">' . "\n";
	$meta = array(
		array( 'property', 'og:type', 'website' ),
		array( 'property', 'og:locale', 'pl_PL' ),
		array( 'property', 'og:site_name', isset( $biz['name'] ) ? $biz['name'] : '' ),
		array( 'property', 'og:url', $url ),
		array( 'property', 'og:title', $title ),
		array( 'property', 'og:description', $desc ),
		array( 'property', 'og:image', $image ),
		array( 'property', 'og:image:width', '1200' ),
		array( 'property', 'og:image:height', '630' ),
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
	echo '<script type="application/ld+json">' . bb_seo_json( array( '@context' => 'https://schema.org', '@graph' => $graph ) ) . "</script>\n";

	bb_seo_gtm_head();
}

/** Identyfikator kontenera GTM, gdy pomiar ma działać (nie dla zalogowanego, żeby własne wizyty i edycje nie trafiały do statystyk). */
function bb_seo_gtm_id() {
	$data = bb_seo_data();
	$id   = isset( $data['gtm'] ) ? (string) $data['gtm'] : '';
	if ( ! preg_match( '/^GTM-[A-Z0-9]+$/', $id ) || bb_session() ) {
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
  /* kliknięcia w telefon i e-mail (bez numeru i adresu w danych); link otwierający okno kontaktu to nie wysłanie e-maila */
  document.addEventListener('click', function (e) {
    var a = e.target && e.target.closest ? e.target.closest('a[href^="tel:"], a[href^="mailto:"]') : null;
    if (!a || a.hasAttribute('data-drawer-open')) { return; }
    dataLayer.push({ event: /^tel:/i.test(a.getAttribute('href')) ? 'click_phone' : 'click_email' });
  }, true);
})();
</script>
<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer',<?php echo bb_seo_json( $id ); ?>);</script>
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
	foreach ( isset( $data['sitemap'] ) ? (array) $data['sitemap'] : array() as $route => $source_time ) {
		$time = max( (int) $source_time, isset( $modified[ $route ] ) ? (int) $modified[ $route ] : 0 );
		echo '  <url><loc>' . esc_html( bb_seo_url( $route ) ) . '</loc>' . ( $time ? '<lastmod>' . gmdate( 'Y-m-d\TH:i:s+00:00', $time ) . '</lastmod>' : '' ) . "</url>\n";
	}
	echo "</urlset>\n";
}

/**
 * Zapis z edytora (update_option w store.php): strony, na których zmieniły się teksty, zdjęcia, linki albo galeria,
 * dostają datę zmiany w opcji bb_page_modified. Mapa elementów na strony: theme/inc/pages.json (z budowy motywu).
 */
function bb_seo_track_changes( &$all, $key, $old, $new ) {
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
