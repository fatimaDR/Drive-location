<?php
/**
 * SEO for a local agency in Ksar El Kebir:
 * - titles and meta descriptions per page (car pages keep the parent's own tags),
 * - Open Graph / Twitter tags for sharing,
 * - schema.org AutoRental data built only from the details filled in Customize.
 * The parent's orego-speed.php adds a description only when a page has none, so these win.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Page key => [title, description]. {city} and {name} are replaced. */
function ecc_seo_pages() {
	return array(
		'front'      => array( 'Car Rental in {city}, Morocco', 'Rent a car in {city}, Morocco with {name}. Compare cars and daily prices, then book in a few seconds on WhatsApp.' ),
		'cars'       => array( 'Our Cars – Car Rental in {city}', 'All our rental cars in {city}: prices per day, manual or automatic, petrol, diesel or hybrid. Book via WhatsApp.' ),
		'book'       => array( 'Reservation Request', 'Send a car rental request to {name} in {city}: choose your car and dates, we confirm on WhatsApp.' ),
		'about'      => array( 'About Us', 'Learn about {name}, a car rental agency in {city}, Morocco.' ),
		'contact'    => array( 'Contact Us', 'Contact {name} in {city}: WhatsApp, phone, email and address of the agency.' ),
		'faq'        => array( 'Car Rental FAQ', 'Answers about renting a car in {city} with {name}: booking on WhatsApp, documents, deposit, pick-up.' ),
		'services'   => array( 'Our Services', 'Car rental services of {name} in {city}, Morocco.' ),
		'conditions' => array( 'Rental Conditions', 'Rental conditions, required documents, deposit and pick-up information for renting a car in {city} with {name}.' ),
		'map'        => array( 'Pick-up Locations', 'Where to pick up your rental car from {name} in and around {city}.' ),
		'my-booking' => array( 'Your Reservation', 'Questions about your reservation with {name}? Message us on WhatsApp.' ),
	);
}

/** The key of the page being viewed, or ''. */
function ecc_seo_key() {
	if ( is_front_page() ) {
		return 'front';
	}
	if ( ! is_page() ) {
		return '';
	}
	$id = get_queried_object_id();
	if ( function_exists( 'orego_pid' ) && (int) orego_pid( 'home' ) === $id ) {
		return 'front';
	}
	foreach ( array_keys( ecc_seo_pages() ) as $k ) {
		if ( 'front' === $k ) {
			continue;
		}
		$pid = function_exists( 'orego_pid' ) ? (int) orego_pid( $k ) : 0;
		if ( ! $pid ) {
			$p   = get_page_by_path( $k );
			$pid = $p ? (int) $p->ID : 0;
		}
		if ( $pid && $pid === $id ) {
			return $k;
		}
	}
	return '';
}

function ecc_seo_fill( $s ) {
	return strtr( $s, array( '{city}' => ecc_opt( 'city' ), '{name}' => ecc_agency_name() ) );
}

add_filter( 'document_title_parts', function ( $t ) {
	$k = ecc_seo_key();
	if ( $k ) {
		$t['title'] = ecc_seo_fill( ecc_seo_pages()[ $k ][0] );
		$t['site']  = ecc_agency_name();
		unset( $t['tagline'] );
	}
	return $t;
}, 20 );

function ecc_seo_description() {
	$k = ecc_seo_key();
	if ( $k ) {
		return ecc_seo_fill( ecc_seo_pages()[ $k ][1] );
	}
	if ( is_singular( 'post' ) ) {
		$p = get_queried_object();
		return wp_trim_words( wp_strip_all_tags( has_excerpt( $p ) ? $p->post_excerpt : strip_shortcodes( $p->post_content ) ), 28, '…' );
	}
	return '';
}

function ecc_seo_image() {
	if ( is_singular() && has_post_thumbnail() ) {
		return wp_get_attachment_image_src( get_post_thumbnail_id(), 'large' );
	}
	$id = function_exists( 'ecc_hero_image_id' ) ? ecc_hero_image_id() : 0;
	return $id ? wp_get_attachment_image_src( $id, 'large' ) : false;
}

add_action( 'wp_head', function () {
	if ( is_singular( 'orego_car' ) || is_404() ) {
		return; // the parent prints full tags for car pages
	}
	$desc  = ecc_seo_description();
	$title = wp_get_document_title();
	$url   = is_singular() ? get_permalink() : home_url( add_query_arg( array() ) );
	$img   = ecc_seo_image();
	$o     = '';
	if ( $desc ) {
		$o .= '<meta name="description" content="' . esc_attr( $desc ) . '">' . "\n";
	}
	$o .= '<meta property="og:type" content="' . ( is_singular( 'post' ) ? 'article' : 'website' ) . '">' . "\n";
	$o .= '<meta property="og:site_name" content="' . esc_attr( ecc_agency_name() ) . '">' . "\n";
	$o .= '<meta property="og:title" content="' . esc_attr( $title ) . '">' . "\n";
	if ( $desc ) {
		$o .= '<meta property="og:description" content="' . esc_attr( $desc ) . '">' . "\n";
	}
	$o .= '<meta property="og:url" content="' . esc_url( $url ) . '">' . "\n";
	$o .= '<meta property="og:locale" content="en_US">' . "\n";
	if ( $img ) {
		$o .= '<meta property="og:image" content="' . esc_url( $img[0] ) . '">' . "\n";
		$o .= '<meta property="og:image:width" content="' . (int) $img[1] . '"><meta property="og:image:height" content="' . (int) $img[2] . '">' . "\n";
	}
	$o .= '<meta name="twitter:card" content="' . ( $img ? 'summary_large_image' : 'summary' ) . '">' . "\n";
	echo $o; // phpcs:ignore

	$k = ecc_seo_key();
	if ( in_array( $k, array( 'front', 'contact', 'about' ), true ) ) {
		echo '<script type="application/ld+json">' . wp_json_encode( ecc_local_business(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . '</script>' . "\n"; // phpcs:ignore
	}
}, 2 );

/** schema.org data: only real, filled-in details. */
function ecc_local_business() {
	$ld = array(
		'@context'   => 'https://schema.org',
		'@type'      => 'AutoRental',
		'name'       => ecc_agency_name(),
		'url'        => home_url( '/' ),
		'areaServed' => array( '@type' => 'City', 'name' => ecc_opt( 'city' ) ),
		'address'    => array_filter( array(
			'@type'           => 'PostalAddress',
			'streetAddress'   => ecc_opt( 'address' ),
			'postalCode'      => ecc_opt( 'postcode' ),
			'addressLocality' => ecc_opt( 'city' ),
			'addressCountry'  => 'MA',
		) ),
	);
	$img = ecc_seo_image();
	if ( $img ) {
		$ld['image'] = $img[0];
	}
	$logo = get_theme_mod( 'custom_logo' );
	if ( $logo ) {
		$ld['logo'] = wp_get_attachment_image_url( $logo, 'full' );
	}
	if ( ecc_opt( 'phone' ) ) {
		$ld['telephone'] = ecc_opt( 'phone' );
	}
	if ( ecc_opt( 'email' ) ) {
		$ld['email'] = ecc_opt( 'email' );
	}
	if ( ecc_opt( 'maps_url' ) ) {
		$ld['hasMap'] = ecc_opt( 'maps_url' );
	}
	$prices = array_filter( array_map( fn( $id ) => (float) get_post_meta( $id, 'og_price', true ), get_posts( array( 'post_type' => 'orego_car', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids' ) ) ) );
	if ( $prices && function_exists( 'orego_base_cur' ) ) {
		$ld['priceRange'] = 'From ' . min( $prices ) . ' ' . orego_base_cur() . ' per day';
	}
	return $ld;
}

/*
 * The dashboard is in French (WPLANG fr_FR) but the public pages are written in English and
 * translated in the browser by GTranslate: tell browsers and search engines the page language.
 */
add_filter( 'language_attributes', function ( $out ) {
	if ( is_admin() ) {
		return $out;
	}
	$def = 'en';
	$cfg = get_option( 'orego_langs_cfg' );
	if ( is_array( $cfg ) && ! empty( $cfg['default'] ) ) {
		$def = sanitize_key( $cfg['default'] );
	}
	return preg_replace( '/lang="[^"]*"/', 'lang="' . esc_attr( $def ) . '"', $out );
} );
