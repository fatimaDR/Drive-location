<?php
/**
 * Cars: what the parent theme's car cards and car pages are missing.
 * - Admin: an "Air conditioning" field on each car.
 * - Cards ([orego_cars]): A/C, availability status, "Book via WhatsApp" next to "View details".
 * - Car page: reservation + WhatsApp buttons, A/C tile, availability, daily / weekly / monthly price,
 *   and the agency's real conditions, documents, deposit and pick-up info in place of the demo
 *   "Rules of the road" (which quoted made-up fees).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ------------------------------------------------------------------ */
/* Admin: air conditioning                                             */
/* ------------------------------------------------------------------ */

add_action( 'add_meta_boxes_orego_car', function () {
	add_meta_box( 'ecc_car_ac', 'Air conditioning', function ( $post ) {
		wp_nonce_field( 'ecc_car_ac', 'ecc_car_ac_nonce' );
		$v = get_post_meta( $post->ID, 'og_ac', true );
		foreach ( array( 'yes' => 'Yes', 'no' => 'No', '' => 'Not specified' ) as $k => $l ) {
			echo '<p><label><input type="radio" name="og_ac" value="' . esc_attr( $k ) . '"' . checked( $v, $k, false ) . '> ' . esc_html( $l ) . '</label></p>';
		}
	}, 'orego_car', 'side', 'high' );
} );

add_action( 'save_post_orego_car', function ( $id ) {
	if ( ! isset( $_POST['ecc_car_ac_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ecc_car_ac_nonce'] ) ), 'ecc_car_ac' ) || ! current_user_can( 'edit_post', $id ) ) {
		return;
	}
	$v = sanitize_key( wp_unslash( $_POST['og_ac'] ?? '' ) );
	if ( in_array( $v, array( 'yes', 'no' ), true ) ) {
		update_post_meta( $id, 'og_ac', $v );
	} else {
		delete_post_meta( $id, 'og_ac' );
	}
} );

/** Make a string safe as a preg_replace() replacement (no $1 / \\1 surprises from prices like "$50"). */
function ecc_rq( $s ) {
	return str_replace( array( '\\', '$' ), array( '\\\\', '\\$' ), (string) $s );
}

function ecc_car_ac( $id ) {
	return (string) get_post_meta( $id, 'og_ac', true ); // 'yes', 'no' or ''
}

/** "Available" or the parent's reserved label ("Reserved", "Reserved on your dates"...). */
function ecc_car_status( $id ) {
	$r = function_exists( 'orego_car_reserved_label' ) ? (string) orego_car_reserved_label( $id ) : '';
	return array( '' === $r, '' === $r ? ecc_t( 'available' ) : $r );
}

/** Trip from the address bar (searched dates / places) for WhatsApp messages and links. */
function ecc_trip_fields() {
	$t = function_exists( 'orego_trip' ) ? orego_trip() : array();
	$f = array();
	if ( ! empty( $t['from'] ) ) {
		$f['pickup_date'] = $t['from'] . ( empty( $t['ptime'] ) ? '' : ' ' . $t['ptime'] );
		$f['return_date'] = $t['to'] . ( empty( $t['rtime'] ) ? '' : ' ' . $t['rtime'] );
	}
	if ( ! empty( $t['pickup'] ) ) {
		$f['pickup_location'] = $t['pickup'];
	}
	if ( ! empty( $t['dropoff'] ) ) {
		$f['return_location'] = $t['dropoff'];
	}
	return $f;
}

/** Reservation request form for a car, carrying the searched trip. */
function ecc_request_url( $car_id = 0 ) {
	$base = function_exists( 'orego_purl' ) ? orego_purl( 'book' ) : home_url( '/book/' );
	$args = function_exists( 'orego_trip_args' ) ? orego_trip_args() : array();
	if ( $car_id ) {
		$args['car'] = (int) $car_id;
	}
	return add_query_arg( $args, $base );
}

function ecc_svg( $name ) {
	$p = array(
		'snow'  => '<path d="M12 2v20M4.9 4.9l14.2 14.2M2 12h20M4.9 19.1 19.1 4.9M9 4l3 3 3-3M9 20l3-3 3 3M4 9l3 3-3 3M20 9l-3 3 3 3"/>',
		'check' => '<path d="M20 6 9 17l-5-5"/>',
		'doc'   => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/>',
		'pin'   => '<path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/>',
		'lock'  => '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
		'list'  => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
		'cal'   => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
	);
	return '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ( $p[ $name ] ?? '' ) . '</svg>';
}

/* ------------------------------------------------------------------ */
/* Car cards                                                           */
/* ------------------------------------------------------------------ */

/** Permalink (without query) => car ID, to recognise each card in the parent's HTML. */
function ecc_car_link_map() {
	static $map = null;
	if ( null === $map ) {
		$map = array();
		foreach ( get_posts( array( 'post_type' => 'orego_car', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $cid ) {
			$map[ untrailingslashit( (string) get_permalink( $cid ) ) ] = (int) $cid;
		}
	}
	return $map;
}

function ecc_enhance_cards( $html ) {
	$map  = ecc_car_link_map();
	$trip = ecc_trip_fields();
	return preg_replace_callback( '#<article class="og-card.*?</article>#s', function ( $m ) use ( $map, $trip ) {
		$a = $m[0];
		if ( ! preg_match( '#<h3 class="og-name"><a href="([^"]+)">#', $a, $l ) ) {
			return $a;
		}
		$url = untrailingslashit( strtok( html_entity_decode( $l[1] ), '?' ) );
		$id  = $map[ $url ] ?? 0;
		if ( ! $id ) {
			return $a;
		}
		$name = get_the_title( $id );
		list( $free, $label ) = ecc_car_status( $id );
		// Availability under the name.
		$a = preg_replace( '#(<h3 class="og-name">.*?</h3>)#s', '$1' . ecc_rq( '<p class="ecc-status ' . ( $free ? 'is-free' : 'is-busy' ) . '"><i></i>' . esc_html( $label ) . '</p>' ), $a, 1 );
		// A/C in the specs row.
		$ac = ecc_car_ac( $id );
		if ( '' !== $ac ) {
			$a = preg_replace( '#</ul>#', ecc_rq( '<li class="ecc-ac' . ( 'yes' === $ac ? '' : ' is-no' ) . '">' . ecc_svg( 'snow' ) . esc_html( 'yes' === $ac ? 'A/C' : ecc_t( 'no_ac' ) ) . '</li></ul>' ), $a, 1 );
		}
		// WhatsApp button under the price row.
		$btn = ecc_wa_link( ecc_wa_message( array( 'vehicle' => $name ) + $trip ), ecc_t( 'book_wa' ), 'ecc-wa-btn ecc-wa-card', ' aria-label="' . esc_attr( 'Book ' . $name . ' via WhatsApp' ) . '"' );
		return preg_replace( '#</div></article>$#', ecc_rq( '<div class="ecc-card-wa">' . $btn . '</div></div></article>' ), $a, 1 );
	}, $html );
}

ecc_wrap_shortcode( 'orego_cars', 'ecc_enhance_cards' );

/* Elementor "Exotic Cars Listing" widget and "similar cars" print the same cards outside the shortcode. */
add_action( 'template_redirect', function () {
	if ( is_admin() || wp_doing_ajax() ) {
		return;
	}
	ob_start( function ( $html ) {
		if ( false === strpos( $html, '<article class="og-card' ) ) {
			return $html;
		}
		// Cards already handled by the shortcode wrapper carry .ecc-card-wa; only touch the others.
		return preg_replace_callback( '#<article class="og-card.*?</article>#s', function ( $m ) {
			return false !== strpos( $m[0], 'ecc-card-wa' ) ? $m[0] : ecc_fix_money( ecc_enhance_cards( $m[0] ) );
		}, $html );
	} );
}, 1 );

/* ------------------------------------------------------------------ */
/* Car page                                                            */
/* ------------------------------------------------------------------ */

/** Price for $days days starting tomorrow, with the long-rental discounts applied. */
function ecc_period_price( $id, $days ) {
	if ( ! function_exists( 'orego_quote' ) ) {
		return null;
	}
	$start = gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' +1 day' ) );
	$end   = gmdate( 'Y-m-d', strtotime( $start . ' +' . (int) $days . ' days' ) );
	$q     = orego_quote( $id, $start, $end );
	return is_wp_error( $q ) ? null : $q;
}

/** An amount the parent's currency switcher converts (data-usd holds the booking-currency value). */
function ecc_money_html( $v, $tag = 'b' ) {
	return '<' . $tag . ' dir="ltr" class="og-money" data-usd="' . esc_attr( round( (float) $v, 2 ) ) . '">' . esc_html( ecc_money( $v ) ) . '</' . $tag . '>';
}

function ecc_money( $v ) {
	return function_exists( 'orego_money' ) ? orego_money( $v, false ) : number_format( (float) $v, 2 );
}

function ecc_car_info_html( $id ) {
	$out = '';
	/* Prices */
	$rows = array();
	foreach ( array( 1 => 'Per day', 7 => 'Per week (7 days)', 30 => 'Per month (30 days)' ) as $days => $label ) {
		$q = ecc_period_price( $id, $days );
		if ( $q ) {
			$note   = $q['discount_pct'] > 0 ? ' <small>(' . esc_html( rtrim( rtrim( number_format( $q['discount_pct'], 1 ), '0' ), '.' ) ) . '% off · ' . ecc_money_html( $q['total'] / $days, 'span' ) . '/day)</small>' : '';
			$rows[] = '<div><dt>' . esc_html( $label ) . '</dt><dd>' . ecc_money_html( $q['total'] ) . $note . '</dd></div>';
		}
	}
	if ( $rows ) {
		$out .= '<section class="ogx-sec ecc-sec"><h2>' . ecc_svg( 'cal' ) . 'Rental prices</h2><dl class="ecc-prices">' . implode( '', $rows ) . '</dl><p class="ogx-small">Prices are for the dates you choose and are confirmed with you on WhatsApp before the rental.</p></section>';
	}

	/* Conditions: the car's own (Your Cars -> car -> rental conditions), then the agency's. */
	$cond = array();
	$cc   = (array) get_post_meta( $id, 'og_cond', true );
	$lab  = array( 'min_age' => 'Minimum age', 'licence' => 'Driving licence', 'km' => 'Mileage', 'fuel' => 'Fuel', 'insurance' => 'Insurance', 'deposit' => 'Deposit', 'extra' => 'Other' );
	foreach ( $lab as $k => $l ) {
		if ( ! empty( $cc[ $k ] ) && is_string( $cc[ $k ] ) ) {
			$cond[] = '<li><b>' . esc_html( $l ) . ':</b> ' . esc_html( $cc[ $k ] ) . '</li>';
		}
	}
	foreach ( ecc_lines( 'conditions' ) as $l ) {
		$cond[] = '<li>' . esc_html( $l ) . '</li>';
	}
	$docs = ecc_lines( 'documents' );
	$dep_amt = (float) get_post_meta( $id, 'og_deposit', true );
	$dep_txt = ecc_opt( 'deposit' );
	$pick    = ecc_opt( 'pickup' );
	$locs    = function_exists( 'orego_locations' ) ? orego_locations() : array();

	$box = function ( $icon, $title, $body, $missing ) {
		$body = '' !== $body ? $body : ecc_fill( $missing ); // empty for visitors when nothing is set
		return '' === $body ? '' : '<div class="ecc-info"><h3>' . ecc_svg( $icon ) . $title . '</h3>' . $body . '</div>';
	};
	$li    = fn( $list ) => $list ? '<ul>' . implode( '', array_map( fn( $d ) => '<li>' . esc_html( $d ) . '</li>', $list ) ) . '</ul>' : '';
	$cards = $box( 'list', 'Rental conditions', $cond ? '<ul>' . implode( '', $cond ) . '</ul>' : '', 'rental conditions' )
		. $box( 'doc', 'Required documents', $li( $docs ), 'required documents' )
		. $box( 'lock', 'Security deposit', ( $dep_amt > 0 ? '<p>' . ecc_money_html( $dep_amt ) . ' for this car.</p>' : '' ) . ( $dep_txt ? '<p>' . nl2br( esc_html( $dep_txt ) ) . '</p>' : '' ), 'deposit amount and rules' )
		. $box( 'pin', 'Pick-up &amp; drop-off', ( $pick ? '<p>' . nl2br( esc_html( $pick ) ) . '</p>' : '' ) . $li( $locs ), 'pick-up and drop-off information' );
	if ( '' === $cards ) {
		return $out;
	}
	return $out . '<section class="ogx-sec ecc-sec"><h2>Before you book</h2><div class="ecc-info-grid">' . $cards . '</div></section>';
}

add_filter( 'orego_car_main_html', function ( $html, $id ) {
	$name = get_the_title( $id );
	list( $free, $label ) = ecc_car_status( $id );

	// Reservation button -> request form; WhatsApp button right next to it.
	$html = preg_replace_callback( '#<a class="ogx-rent" href="[^"]*">(.*?)</a>#s', function ( $m ) use ( $id, $name, $free ) {
		$wa = ecc_wa_link( ecc_wa_message( array( 'vehicle' => $name ) + ecc_trip_fields() ), ecc_t( 'book_wa' ), 'ecc-wa-btn ecc-wa-lg' );
		return '<a class="ogx-rent" href="' . esc_url( ecc_request_url( $id ) ) . '"><span>' . esc_html( $free ? 'Reserve this car' : 'Reserve other dates' ) . '</span></a>' . $wa;
	}, $html, 1 );

	// Availability under the title.
	$html = preg_replace( '#(<h1>.*?</h1>)#s', '$1' . ecc_rq( '<p class="ecc-status ' . ( $free ? 'is-free' : 'is-busy' ) . '"><i></i>' . esc_html( $label ) . '</p>' ), $html, 1 );

	// A/C tile.
	$ac = ecc_car_ac( $id );
	if ( '' !== $ac ) {
		$html = preg_replace( '#(<ul class="ogx-tiles">.*?)(</ul>)#s', '$1' . ecc_rq( '<li>' . ecc_svg( 'snow' ) . '<span><b>' . ( 'yes' === $ac ? 'Yes' : 'No' ) . '</b><small>Air conditioning</small></span></li>' ) . '$2', $html, 1 );
	}

	// Demo promises the agency has not made (free cancellation, 24/7, delivery, miles): removed.
	$html = preg_replace( '#<ul class="ogx-perks">.*?</ul>#s', '', $html, 1 );
	$html = preg_replace( '#<p class="ogx-note">.*?</p>#s', '', $html, 1 );

	// "Rules of the road" with invented fees -> the agency's real information.
	$info  = ecc_car_info_html( $id );
	$count = 0;
	$html  = preg_replace( '#<section class="ogx-sec">\s*<h2>Rules of the road</h2>.*?</section>#s', ecc_rq( $info ), $html, 1, $count );
	if ( ! $count ) {
		$html = preg_replace( '#(<div class="ogx-more">)#', '$1' . ecc_rq( $info ), $html, 1 );
	}
	return $html;
}, 50, 2 );

/* ------------------------------------------------------------------ */
/* Fixes to the parent's car lists                                     */
/* ------------------------------------------------------------------ */

/**
 * The parent prints card prices as "$" + amount whatever the booking currency is
 * (its script rewrites them later). Print them right from the start: no "$506.00" flash,
 * and correct prices for visitors without JavaScript and for search engines.
 */
function ecc_fix_money( $html ) {
	if ( ! function_exists( 'orego_money' ) ) {
		return $html;
	}
	return preg_replace_callback( '#(<span dir="ltr" class="og-money" data-usd="([\d.]+)"[^>]*>)\$[\d.,]+(</span>)#', function ( $m ) {
		return $m[1] . esc_html( orego_money( (float) $m[2], false ) ) . $m[3];
	}, $html );
}

add_filter( 'do_shortcode_tag', function ( $out, $tag ) {
	if ( 'orego_cars' !== $tag || is_admin() ) {
		return $out;
	}
	$out = ecc_fix_money( $out );
	// "Quick picks": not on the homepage (it has its own featured cars), and without "Most popular",
	// which is ranked from online bookings this WhatsApp-only site no longer records.
	if ( is_front_page() ) {
		return preg_replace( '#<section class="ogqp".*?</section>#s', '', $out, 1 );
	}
	$out = preg_replace( '#<a class="ogqp-c is-fire".*?</a>#s', '', $out, 1 );
	return str_replace( '<span>Chosen for you this week</span>', '<span>Picked from our fleet</span>', $out );
}, 40, 2 );
