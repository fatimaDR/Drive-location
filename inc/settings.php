<?php
/**
 * Appearance -> Customize -> Agency & WhatsApp.
 * Every piece of real business information lives here. Nothing is invented: an empty field is
 * hidden from visitors and shown to signed-in admins as a dashed "To fill in" marker.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Field key => [label, type, default]. Types: text, textarea, url, email, checkbox. */
function ecc_fields() {
	return array(
		'wa_number'    => array( 'WhatsApp number (with country code, e.g. +212 6XX XX XX XX)', 'text', '' ),
		'wa_float'     => array( 'Show the floating WhatsApp button on every page', 'checkbox', true ),
		'agency_name'  => array( 'Agency name (leave empty to use Settings -> General -> Site Title)', 'text', '' ),
		'city'         => array( 'City', 'text', 'Ksar El Kebir' ),
		'address'      => array( 'Street address', 'text', '' ),
		'postcode'     => array( 'Postal code', 'text', '' ),
		'phone'        => array( 'Phone number', 'text', '' ),
		'email'        => array( 'Email', 'email', '' ),
		'hours'        => array( 'Opening hours (one line per day range, e.g. "Mon-Sat: 09:00-19:00")', 'textarea', '' ),
		'maps_url'     => array( 'Google Maps link to the agency', 'url', '' ),
		'hero_title'   => array( 'Homepage headline', 'text', 'Find Your Perfect Car for Your Next Journey' ),
		'hero_text'    => array( 'Homepage intro text', 'textarea', 'Choose a car, pick your dates and send your request on WhatsApp. We confirm availability and the price directly with you.' ),
		'documents'    => array( 'Required documents (one per line)', 'textarea', '' ),
		'deposit'      => array( 'Security deposit (how much, how it is paid and returned)', 'textarea', '' ),
		'pickup'       => array( 'Pick-up and drop-off (where, when, delivery options)', 'textarea', '' ),
		'conditions'   => array( 'Rental conditions (one per line: minimum age, licence, fuel, mileage, insurance...)', 'textarea', '' ),
		'why'          => array( 'Why choose us (one per line: "Title | short text")', 'textarea', '' ),
		'services'     => array( 'Services (one per line: "Title | short text")', 'textarea', '' ),
		'about_text'   => array( 'About the agency (a few sentences, shown on About us)', 'textarea', '' ),
	);
}

function ecc_opt( $key ) {
	$f = ecc_fields();
	$v = get_theme_mod( 'ecc_' . $key, $f[ $key ][2] ?? '' );
	return is_string( $v ) ? trim( $v ) : $v;
}

function ecc_agency_name() {
	$n = ecc_opt( 'agency_name' );
	return '' !== $n ? $n : ( function_exists( 'orego_brand' ) ? orego_brand() : get_bloginfo( 'name' ) );
}

/** Non-empty lines of a textarea option. */
function ecc_lines( $key ) {
	return array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) ecc_opt( $key ) ) ) ) );
}

/** "Title | text" lines -> [[title, text], ...]. */
function ecc_pairs( $key ) {
	$out = array();
	foreach ( ecc_lines( $key ) as $l ) {
		$p     = array_map( 'trim', explode( '|', $l, 2 ) );
		$out[] = array( $p[0], $p[1] ?? '' );
	}
	return $out;
}

/** Marker for a missing value: visible to admins only, nothing for visitors. */
function ecc_fill( $what ) {
	if ( ! current_user_can( 'edit_theme_options' ) ) {
		return '';
	}
	$url = admin_url( 'customize.php?autofocus[section]=ecc_agency' );
	return '<a class="ecc-fill" href="' . esc_url( $url ) . '">To fill in: ' . esc_html( $what ) . ' <small>(only admins see this)</small></a>';
}

/** Short UI strings in one place (the public site is translated in the browser by GTranslate). */
function ecc_t( $k ) {
	$s = array(
		'wa_missing' => 'WhatsApp booking is not set up yet. Please call or email us.',
		'book_wa'    => 'Book via WhatsApp',
		'details'    => 'View details',
		'available'  => 'Available',
		'reserved'   => 'Reserved today',
		'ac'         => 'Air conditioning',
		'no_ac'      => 'No A/C',
	);
	return $s[ $k ] ?? $k;
}

add_action( 'customize_register', function ( $wp ) {
	$wp->add_section( 'ecc_agency', array(
		'title'       => 'Agency & WhatsApp',
		'priority'    => 21,
		'description' => 'Your real agency details. Empty fields are hidden from visitors.',
	) );
	foreach ( ecc_fields() as $k => $f ) {
		list( $label, $type, $def ) = $f;
		$san = array(
			'text'     => 'sanitize_text_field',
			'textarea' => 'sanitize_textarea_field',
			'url'      => 'esc_url_raw',
			'email'    => 'sanitize_email',
			'checkbox' => fn( $v ) => (bool) $v,
		)[ $type ];
		if ( 'wa_number' === $k ) {
			$san = fn( $v ) => preg_replace( '/[^\d+ ]/', '', (string) $v );
		}
		$wp->add_setting( 'ecc_' . $k, array( 'default' => $def, 'sanitize_callback' => $san ) );
		$wp->add_control( 'ecc_' . $k, array( 'label' => $label, 'section' => 'ecc_agency', 'type' => $type ) );
	}
} );

/* Reminder in the dashboard while the WhatsApp number is missing. */
add_action( 'admin_notices', function () {
	if ( '' !== ecc_wa_number() || ! current_user_can( 'edit_theme_options' ) ) {
		return;
	}
	echo '<div class="notice notice-warning"><p><strong>WhatsApp booking is not active:</strong> add your WhatsApp number in <a href="' . esc_url( admin_url( 'customize.php?autofocus[section]=ecc_agency' ) ) . '">Appearance → Customize → Agency &amp; WhatsApp</a>. Until then the booking buttons ask visitors to call or email you.</p></div>';
} );
