<?php
/**
 * Content: promotions, testimonials, homepage sections and the info pages.
 * - Your Cars -> Promotions    (ecc_promo): shown on the homepage while valid.
 * - Your Cars -> Testimonials  (ecc_testimonial): only real reviews, shown only when "customer agreed" is ticked.
 * - [ecc_home]       homepage: hero + search, featured cars, categories, why us, offers, reviews, FAQ, contact.
 * - [ecc_services] [ecc_conditions] [ecc_about] [ecc_contact] [ecc_faq] info pages (content from Customize -> Agency & WhatsApp).
 * - [orego_faq] is replaced by [ecc_faq]: the demo FAQ promised free cancellation, airport pick-up and
 *   opening hours the agency has not set.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ------------------------------------------------------------------ */
/* Promotions and testimonials                                         */
/* ------------------------------------------------------------------ */

add_action( 'init', function () {
	$base = array( 'public' => false, 'show_ui' => true, 'show_in_menu' => 'edit.php?post_type=orego_car', 'map_meta_cap' => true );
	register_post_type( 'ecc_promo', $base + array(
		'labels'   => array( 'name' => 'Promotions', 'singular_name' => 'Promotion', 'add_new_item' => 'Add promotion', 'edit_item' => 'Edit promotion', 'all_items' => 'Promotions', 'not_found' => 'No promotions yet.' ),
		'supports' => array( 'title', 'editor', 'thumbnail' ),
	) );
	register_post_type( 'ecc_testimonial', $base + array(
		'labels'   => array( 'name' => 'Testimonials', 'singular_name' => 'Testimonial', 'add_new_item' => 'Add testimonial', 'edit_item' => 'Edit testimonial', 'all_items' => 'Testimonials', 'not_found' => 'No testimonials yet.' ),
		'supports' => array( 'title', 'editor' ),
	) );
}, 5 );

/** Meta fields: post type => key => [label, type]. */
function ecc_meta_fields() {
	return array(
		'ecc_promo'       => array(
			'badge' => array( 'Badge (e.g. "-15%" or "Weekend offer")', 'text' ),
			'until' => array( 'Valid until (leave empty for no end date)', 'date' ),
			'car'   => array( 'Car (optional: the button opens this car)', 'car' ),
		),
		'ecc_testimonial' => array(
			'city'    => array( 'City (optional)', 'text' ),
			'rating'  => array( 'Rating given by the customer (1-5, optional)', 'number' ),
			'consent' => array( 'This is a real review and the customer agreed to publish it', 'checkbox' ),
		),
	);
}

add_action( 'add_meta_boxes', function ( $type ) {
	$all = ecc_meta_fields();
	if ( ! isset( $all[ $type ] ) ) {
		return;
	}
	add_meta_box( 'ecc_meta', 'Details', function ( $post ) use ( $all, $type ) {
		wp_nonce_field( 'ecc_meta', 'ecc_meta_nonce' );
		if ( 'ecc_testimonial' === $type ) {
			echo '<p>Title = the customer\'s name (first name is enough). Text = their review, word for word.</p>';
		}
		foreach ( $all[ $type ] as $k => $f ) {
			$v  = (string) get_post_meta( $post->ID, 'ecc_' . $k, true );
			$id = 'ecc_' . $k;
			echo '<p>';
			if ( 'checkbox' === $f[1] ) {
				echo '<label><input type="checkbox" name="' . esc_attr( $id ) . '" value="1"' . checked( $v, '1', false ) . '> ' . esc_html( $f[0] ) . '</label>';
			} elseif ( 'car' === $f[1] ) {
				echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $f[0] ) . '</label><br><select id="' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '"><option value="">—</option>';
				foreach ( get_posts( array( 'post_type' => 'orego_car', 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC' ) ) as $c ) {
					echo '<option value="' . (int) $c->ID . '"' . selected( $v, (string) $c->ID, false ) . '>' . esc_html( $c->post_title ) . '</option>';
				}
				echo '</select>';
			} else {
				$extra = 'number' === $f[1] ? ' min="1" max="5" step="1"' : '';
				echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $f[0] ) . '</label><br><input type="' . esc_attr( $f[1] ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '" value="' . esc_attr( $v ) . '"' . $extra . ' class="regular-text">'; // phpcs:ignore
			}
			echo '</p>';
		}
	}, $type, 'normal', 'high' );
} );

add_action( 'save_post', function ( $id, $post ) {
	$all = ecc_meta_fields();
	if ( ! isset( $all[ $post->post_type ] ) || ! isset( $_POST['ecc_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ecc_meta_nonce'] ) ), 'ecc_meta' ) || ! current_user_can( 'edit_post', $id ) ) {
		return;
	}
	foreach ( $all[ $post->post_type ] as $k => $f ) {
		$raw = isset( $_POST[ 'ecc_' . $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'ecc_' . $k ] ) ) : '';
		$val = array(
			'checkbox' => $raw ? '1' : '',
			'number'   => '' === $raw ? '' : (string) max( 1, min( 5, (int) $raw ) ),
			'date'     => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ? $raw : '',
			'car'      => $raw ? (string) absint( $raw ) : '',
			'text'     => $raw,
		)[ $f[1] ];
		'' === $val ? delete_post_meta( $id, 'ecc_' . $k ) : update_post_meta( $id, 'ecc_' . $k, $val );
	}
}, 10, 2 );

function ecc_active_promos() {
	return array_values( array_filter( get_posts( array( 'post_type' => 'ecc_promo', 'post_status' => 'publish', 'numberposts' => 6 ) ), function ( $p ) {
		$u = (string) get_post_meta( $p->ID, 'ecc_until', true );
		return '' === $u || $u >= current_time( 'Y-m-d' );
	} ) );
}

function ecc_testimonials() {
	return get_posts( array(
		'post_type'   => 'ecc_testimonial',
		'post_status' => 'publish',
		'numberposts' => 6,
		'meta_query'  => array( array( 'key' => 'ecc_consent', 'value' => '1' ) ), // phpcs:ignore
	) );
}

/* ------------------------------------------------------------------ */
/* Customizer: hero image and extra FAQ                                */
/* ------------------------------------------------------------------ */

add_action( 'customize_register', function ( $wp ) {
	$wp->add_setting( 'ecc_hero_image', array( 'default' => 0, 'sanitize_callback' => 'absint' ) );
	$wp->add_control( new WP_Customize_Media_Control( $wp, 'ecc_hero_image', array( 'label' => 'Homepage background photo', 'section' => 'ecc_agency', 'mime_type' => 'image', 'priority' => 12 ) ) );
	$wp->add_setting( 'ecc_faq_extra', array( 'default' => '', 'sanitize_callback' => 'sanitize_textarea_field' ) );
	$wp->add_control( 'ecc_faq_extra', array( 'label' => 'Extra FAQ (one per line: "Question | Answer")', 'section' => 'ecc_agency', 'type' => 'textarea', 'priority' => 200 ) );
}, 20 );

function ecc_hero_image_id() {
	$id = absint( get_theme_mod( 'ecc_hero_image', 0 ) );
	if ( ! $id && function_exists( 'orego_aid' ) ) {
		$id = (int) orego_aid( 'car' );
	}
	return $id;
}

/* ------------------------------------------------------------------ */
/* Building blocks                                                     */
/* ------------------------------------------------------------------ */

function ecc_section( $id, $eyebrow, $title, $body, $more = '' ) {
	return '<section class="ecc-sec2" id="' . esc_attr( $id ) . '" aria-labelledby="' . esc_attr( $id ) . '-t"><div class="ecc-wrap"><header class="ecc-sh"><div>'
		. ( $eyebrow ? '<p class="ecc-eye">' . esc_html( $eyebrow ) . '</p>' : '' )
		. '<h2 id="' . esc_attr( $id ) . '-t">' . esc_html( $title ) . '</h2></div>' . $more . '</header>' . $body . '</div></section>';
}

/** Search: dates + place -> Cars page (the parent filters out cars booked on those dates). */
function ecc_search_form() {
	$today  = current_time( 'Y-m-d' );
	$places = ecc_places();
	$o      = '<form class="ecc-search" method="get" action="' . esc_url( function_exists( 'orego_purl' ) ? orego_purl( 'cars' ) : home_url( '/cars/' ) ) . '" role="search" aria-label="Find a car">';
	if ( $places ) {
		$o .= '<label class="ecc-sf"><span>Pick-up location</span><select name="pickup">';
		foreach ( $places as $p ) {
			$o .= '<option value="' . esc_attr( $p ) . '">' . esc_html( $p ) . '</option>';
		}
		$o .= '</select></label>';
	}
	$o .= '<label class="ecc-sf"><span>Pick-up date</span><input type="date" name="from" min="' . esc_attr( $today ) . '" required></label>';
	$o .= '<label class="ecc-sf"><span>Return date</span><input type="date" name="to" min="' . esc_attr( $today ) . '" required></label>';
	$o .= '<button type="submit" class="ecc-btn ecc-btn-p">Find a car</button></form>';
	return $o;
}

function ecc_categories_html() {
	$terms = get_terms( array( 'taxonomy' => 'car_type', 'hide_empty' => true ) );
	if ( is_wp_error( $terms ) || ! $terms ) {
		return '';
	}
	$o = '<ul class="ecc-cats">';
	foreach ( $terms as $t ) {
		$car = get_posts( array( 'post_type' => 'orego_car', 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids', 'tax_query' => array( array( 'taxonomy' => 'car_type', 'terms' => $t->term_id ) ) ) ); // phpcs:ignore
		$img = $car && has_post_thumbnail( $car[0] ) ? get_the_post_thumbnail( $car[0], 'medium', array( 'loading' => 'lazy', 'alt' => '' ) ) : '';
		$url = add_query_arg( 'type', $t->slug, function_exists( 'orego_purl' ) ? orego_purl( 'cars' ) : home_url( '/cars/' ) );
		$o  .= '<li><a href="' . esc_url( $url ) . '"><span class="ecc-cat-img">' . $img . '</span><span class="ecc-cat-t"><b>' . esc_html( $t->name ) . '</b><small>' . esc_html( $t->count . ( 1 === (int) $t->count ? ' car' : ' cars' ) ) . '</small></span></a></li>';
	}
	return $o . '</ul>';
}

function ecc_cards_html( $pairs, $icons = true ) {
	$ic = array( 'check', 'cal', 'pin', 'lock', 'doc', 'list' );
	$o  = '<ul class="ecc-why">';
	foreach ( $pairs as $i => $p ) {
		$o .= '<li>' . ( $icons ? '<span class="ecc-why-ic">' . ecc_svg( $ic[ $i % count( $ic ) ] ) . '</span>' : '' ) . '<h3>' . esc_html( $p[0] ) . '</h3>' . ( '' !== $p[1] ? '<p>' . esc_html( $p[1] ) . '</p>' : '' ) . '</li>';
	}
	return $o . '</ul>';
}

function ecc_promos_html() {
	$promos = ecc_active_promos();
	if ( ! $promos ) {
		return '';
	}
	$o = '<div class="ecc-promos">';
	foreach ( $promos as $p ) {
		$badge = (string) get_post_meta( $p->ID, 'ecc_badge', true );
		$until = (string) get_post_meta( $p->ID, 'ecc_until', true );
		$car   = (int) get_post_meta( $p->ID, 'ecc_car', true );
		$msg   = ecc_wa_message( array( 'vehicle' => $car ? get_the_title( $car ) : '', 'comments' => 'Offer: ' . $p->post_title ) );
		$o    .= '<article class="ecc-promo">' . ( has_post_thumbnail( $p ) ? '<div class="ecc-promo-img">' . get_the_post_thumbnail( $p, 'medium_large', array( 'loading' => 'lazy', 'alt' => '' ) ) . '</div>' : '' )
			. '<div class="ecc-promo-b">' . ( $badge ? '<span class="ecc-badge">' . esc_html( $badge ) . '</span>' : '' ) . '<h3>' . esc_html( $p->post_title ) . '</h3>'
			. wpautop( wp_kses_post( $p->post_content ) )
			. ( $until ? '<p class="ecc-small">Valid until ' . esc_html( date_i18n( 'j F Y', strtotime( $until . ' 12:00:00' ) ) ) . '</p>' : '' )
			. '<div class="ecc-acts">' . ( $car ? '<a class="ecc-btn ecc-btn-o" href="' . esc_url( get_permalink( $car ) ) . '">' . esc_html( ecc_t( 'details' ) ) . '</a>' : '' ) . ecc_wa_link( $msg, 'Ask on WhatsApp', 'ecc-wa-btn' ) . '</div></div></article>';
	}
	return $o . '</div>';
}

function ecc_testimonials_html() {
	$list = ecc_testimonials();
	if ( ! $list ) {
		return '';
	}
	$o = '<ul class="ecc-reviews">';
	foreach ( $list as $t ) {
		$r    = (int) get_post_meta( $t->ID, 'ecc_rating', true );
		$city = (string) get_post_meta( $t->ID, 'ecc_city', true );
		$o   .= '<li><figure>' . ( $r ? '<p class="ecc-stars" aria-label="' . esc_attr( $r . ' out of 5' ) . '">' . str_repeat( '★', $r ) . '<span>' . str_repeat( '★', 5 - $r ) . '</span></p>' : '' )
			. '<blockquote>' . wpautop( esc_html( wp_strip_all_tags( $t->post_content ) ) ) . '</blockquote><figcaption><b>' . esc_html( $t->post_title ) . '</b>' . ( $city ? ' · ' . esc_html( $city ) : '' ) . '</figcaption></figure></li>';
	}
	return $o . '</ul>';
}

/** FAQ built only from what the agency has set. [question, answer html]. */
function ecc_faq_items() {
	$q     = array();
	$cars  = function_exists( 'orego_purl' ) ? orego_purl( 'cars' ) : home_url( '/cars/' );
	$q[]   = array( 'How do I book a car?', '<p>Choose a car on the <a href="' . esc_url( $cars ) . '">Cars page</a> and press <b>Book via WhatsApp</b>, or fill in the <a href="' . esc_url( ecc_request_url() ) . '">reservation request</a>. WhatsApp opens with your request ready to send, and we confirm availability and the price with you.</p>' );
	$q[]   = array( 'Do I pay online?', '<p>No. There is no online payment on this website. The payment is agreed with you directly when we confirm your reservation.</p>' );
	$docs  = ecc_lines( 'documents' );
	if ( $docs ) {
		$q[] = array( 'Which documents do I need?', '<ul>' . implode( '', array_map( fn( $d ) => '<li>' . esc_html( $d ) . '</li>', $docs ) ) . '</ul>' );
	}
	if ( ecc_opt( 'deposit' ) ) {
		$q[] = array( 'Is there a security deposit?', '<p>' . nl2br( esc_html( ecc_opt( 'deposit' ) ) ) . '</p>' );
	}
	if ( ecc_opt( 'pickup' ) ) {
		$q[] = array( 'Where do I pick up and return the car?', '<p>' . nl2br( esc_html( ecc_opt( 'pickup' ) ) ) . '</p>' );
	}
	if ( ecc_lines( 'hours' ) ) {
		$q[] = array( 'What are your opening hours?', '<p>' . implode( '<br>', array_map( 'esc_html', ecc_lines( 'hours' ) ) ) . '</p>' );
	}
	$rules = function_exists( 'orego_rules' ) ? orego_rules() : array( 'discounts' => array() );
	$disc  = array_filter( (array) $rules['discounts'], fn( $d ) => ! empty( $d['days'] ) && ! empty( $d['pct'] ) && empty( $d['cars'] ) );
	if ( $disc ) {
		usort( $disc, fn( $a, $b ) => (int) $a['days'] - (int) $b['days'] );
		$l   = array_map( fn( $d ) => 'Rentals of ' . (int) $d['days'] . ' days or more: ' . rtrim( rtrim( number_format( (float) $d['pct'], 1 ), '0' ), '.' ) . '% off the daily price.', $disc );
		$q[] = array( 'Is there a discount for long rentals?', '<p>' . esc_html( implode( ' ', $l ) ) . '</p>' );
	}
	foreach ( ecc_pairs( 'faq_extra' ) as $p ) {
		if ( '' !== $p[1] ) {
			$q[] = array( $p[0], '<p>' . esc_html( $p[1] ) . '</p>' );
		}
	}
	return $q;
}

function ecc_faq_html( $limit = 0 ) {
	$items = ecc_faq_items();
	if ( $limit ) {
		$items = array_slice( $items, 0, $limit );
	}
	$o  = '<div class="ecc-faq">';
	$ld = array();
	foreach ( $items as $i => $qa ) {
		$o   .= '<details' . ( 0 === $i ? ' open' : '' ) . '><summary>' . esc_html( $qa[0] ) . '</summary><div class="ecc-faq-a">' . $qa[1] . '</div></details>';
		$ld[] = array( '@type' => 'Question', 'name' => $qa[0], 'acceptedAnswer' => array( '@type' => 'Answer', 'text' => trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $qa[1] ) ) ) ) );
	}
	$o .= '</div>';
	if ( ! $limit ) {
		$o .= '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $ld ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . '</script>';
	}
	return $o;
}

/** Address, hours, phone, email, WhatsApp, map link: only what is filled in. */
function ecc_contact_html() {
	$rows  = array();
	$phone = ecc_opt( 'phone' );
	$addr  = ecc_opt( 'address' );
	if ( $addr ) {
		$full   = trim( $addr . ', ' . trim( ecc_opt( 'postcode' ) . ' ' . ecc_opt( 'city' ) ) . ', Morocco', ', ' );
		$rows[] = array( 'Address', esc_html( $full ) . ( ecc_opt( 'maps_url' ) ? '<br><a href="' . esc_url( ecc_opt( 'maps_url' ) ) . '" target="_blank" rel="noopener">Open in Google Maps</a>' : '' ) );
	}
	if ( ecc_lines( 'hours' ) ) {
		$rows[] = array( 'Opening hours', implode( '<br>', array_map( 'esc_html', ecc_lines( 'hours' ) ) ) );
	}
	if ( $phone ) {
		$rows[] = array( 'Phone', '<a dir="ltr" href="tel:' . esc_attr( preg_replace( '/[^\d+]/', '', $phone ) ) . '">' . esc_html( $phone ) . '</a>' );
	}
	if ( ecc_opt( 'email' ) ) {
		$rows[] = array( 'Email', '<a href="mailto:' . esc_attr( ecc_opt( 'email' ) ) . '">' . esc_html( ecc_opt( 'email' ) ) . '</a>' );
	}
	if ( ecc_wa_number() ) {
		$rows[] = array( 'WhatsApp', '<a dir="ltr" href="' . esc_url( ecc_wa_url() ) . '" target="_blank" rel="noopener">' . esc_html( ecc_opt( 'wa_number' ) ) . '</a>' );
	}
	$o = '<div class="ecc-contact"><div class="ecc-contact-card">';
	$o .= $rows ? '<dl>' . implode( '', array_map( fn( $r ) => '<div><dt>' . esc_html( $r[0] ) . '</dt><dd>' . $r[1] . '</dd></div>', $rows ) ) . '</dl>' : ecc_fill( 'address, opening hours, phone and email' );
	$o .= '<div class="ecc-acts">' . ecc_wa_link( ecc_wa_message(), 'Message us on WhatsApp', 'ecc-wa-btn ecc-wa-lg' ) . ( $phone ? '<a class="ecc-btn ecc-btn-o" href="tel:' . esc_attr( preg_replace( '/[^\d+]/', '', $phone ) ) . '">Call us</a>' : '' ) . '</div>';
	$o .= '</div></div>';
	return $o;
}

function ecc_page_hero( $title, $text = '' ) {
	return '<header class="ecc-phero"><div class="ecc-wrap"><h1>' . esc_html( $title ) . '</h1>' . ( $text ? '<p>' . esc_html( $text ) . '</p>' : '' ) . '</div></header>';
}

/* ------------------------------------------------------------------ */
/* Shortcodes                                                          */
/* ------------------------------------------------------------------ */

add_action( 'init', function () {

	add_shortcode( 'ecc_home', function () {
		$img  = ecc_hero_image_id();
		$cars = function_exists( 'orego_purl' ) ? orego_purl( 'cars' ) : home_url( '/cars/' );
		$o    = '<div class="ecc-home">';

		/* Hero + search */
		$o .= '<section class="ecc-hero" aria-labelledby="ecc-hero-t">'
			. ( $img ? wp_get_attachment_image( $img, 'full', false, array( 'class' => 'ecc-hero-bg', 'alt' => '', 'loading' => 'eager', 'fetchpriority' => 'high', 'decoding' => 'async', 'sizes' => '100vw' ) ) : '' )
			. '<div class="ecc-hero-in ecc-wrap"><p class="ecc-eye">Car rental in ' . esc_html( ecc_opt( 'city' ) ) . ', Morocco</p>'
			. '<h1 id="ecc-hero-t">' . esc_html( ecc_opt( 'hero_title' ) ) . '</h1>'
			. ( ecc_opt( 'hero_text' ) ? '<p class="ecc-hero-p">' . esc_html( ecc_opt( 'hero_text' ) ) . '</p>' : '' )
			. '<div class="ecc-acts"><a class="ecc-btn ecc-btn-p" href="' . esc_url( $cars ) . '">See our cars</a>' . ecc_wa_link( ecc_wa_message(), 'Book via WhatsApp', 'ecc-wa-btn ecc-wa-lg' ) . '</div>'
			. ecc_search_form() . '</div></section>';

		/* Featured cars */
		$o .= ecc_section( 'ecc-fleet', 'Our cars', 'Featured vehicles', do_shortcode( '[orego_cars limit="6"]' ), '<a class="ecc-link" href="' . esc_url( $cars ) . '">View all cars →</a>' );

		/* Categories */
		$cats = ecc_categories_html();
		if ( $cats ) {
			$o .= ecc_section( 'ecc-cats', 'Categories', 'Popular car categories', $cats );
		}

		/* Offers */
		$promos = ecc_promos_html();
		if ( $promos ) {
			$o .= ecc_section( 'ecc-offers', 'Offers', 'Special offers', $promos );
		}

		/* Why us */
		$why = ecc_pairs( 'why' );
		$o  .= $why ? ecc_section( 'ecc-why', 'Why us', 'Why choose ' . ecc_agency_name(), ecc_cards_html( $why ) )
			: ( current_user_can( 'edit_theme_options' ) ? ecc_section( 'ecc-why', 'Why us', 'Why choose us', ecc_fill( 'your real reasons, in Customize → Agency & WhatsApp → Why choose us' ) ) : '' );

		/* How it works: true of the website itself. */
		$o .= ecc_section( 'ecc-how', 'Simple booking', 'Book in three steps', ecc_cards_html( array(
			array( 'Choose your car', 'Compare prices, transmission, fuel and seats, then open the car you like.' ),
			array( 'Send your request', 'Press Book via WhatsApp, or fill in the short request form with your dates.' ),
			array( 'Get our confirmation', 'We confirm availability and the price with you on WhatsApp.' ),
		) ) );

		/* Reviews: only real ones. */
		$rev = ecc_testimonials_html();
		if ( $rev ) {
			$o .= ecc_section( 'ecc-reviews', 'Reviews', 'What our customers say', $rev );
		}

		/* FAQ */
		$o .= ecc_section( 'ecc-faq', 'FAQ', 'Questions before you rent', ecc_faq_html( 5 ), '<a class="ecc-link" href="' . esc_url( function_exists( 'orego_purl' ) ? orego_purl( 'faq' ) : home_url( '/faq/' ) ) . '">All questions →</a>' );

		/* Contact */
		$o .= ecc_section( 'ecc-contact', 'Contact', 'Find us in ' . ecc_opt( 'city' ), ecc_contact_html() );

		return $o . '</div>';
	} );

	add_shortcode( 'ecc_services', function () {
		$s = ecc_pairs( 'services' );
		return ecc_page_hero( 'Our services', 'Car rental in ' . ecc_opt( 'city' ) . ' and the surrounding area.' )
			. '<div class="ecc-wrap ecc-page">' . ( $s ? ecc_cards_html( $s ) : ecc_fill( 'your services, in Customize → Agency & WhatsApp → Services' ) )
			. '<div class="ecc-cta-box"><div><b>Need a car?</b><p>Tell us your dates, we reply on WhatsApp.</p></div>' . ecc_wa_link( ecc_wa_message(), 'Book via WhatsApp', 'ecc-wa-btn ecc-wa-lg' ) . '</div></div>';
	} );

	add_shortcode( 'ecc_conditions', function () {
		$blocks = array(
			'Rental conditions'   => ecc_lines( 'conditions' ),
			'Required documents'  => ecc_lines( 'documents' ),
		);
		$o = ecc_page_hero( 'Rental conditions', 'Everything to know before you rent a car with ' . ecc_agency_name() . '.' ) . '<div class="ecc-wrap ecc-page"><div class="ecc-info-grid">';
		foreach ( $blocks as $t => $lines ) {
			$b  = $lines ? '<ul>' . implode( '', array_map( fn( $l ) => '<li>' . esc_html( $l ) . '</li>', $lines ) ) . '</ul>' : ecc_fill( strtolower( $t ) );
			$o .= '' === $b ? '' : '<div class="ecc-info"><h2>' . esc_html( $t ) . '</h2>' . $b . '</div>';
		}
		foreach ( array( 'Security deposit' => 'deposit', 'Pick-up & drop-off' => 'pickup' ) as $t => $k ) {
			$b  = ecc_opt( $k ) ? '<p>' . nl2br( esc_html( ecc_opt( $k ) ) ) . '</p>' : ecc_fill( strtolower( $t ) );
			$o .= '' === $b ? '' : '<div class="ecc-info"><h2>' . esc_html( $t ) . '</h2>' . $b . '</div>';
		}
		$terms = function_exists( 'orego_purl' ) ? orego_purl( 'terms' ) : '';
		return $o . '</div>' . ( $terms ? '<p class="ecc-small">See also our <a href="' . esc_url( $terms ) . '">terms &amp; conditions</a>.</p>' : '' )
			. '<div class="ecc-cta-box"><div><b>A question about the conditions?</b><p>Ask us on WhatsApp before you book.</p></div>' . ecc_wa_link( ecc_wa_message( array( 'comments' => 'Question about the rental conditions' ) ), 'Ask on WhatsApp', 'ecc-wa-btn ecc-wa-lg' ) . '</div></div>';
	} );

	add_shortcode( 'ecc_about', function () {
		$about = ecc_opt( 'about_text' );
		$why   = ecc_pairs( 'why' );
		return ecc_page_hero( 'About ' . ecc_agency_name(), 'Car rental in ' . ecc_opt( 'city' ) . ', Morocco.' )
			. '<div class="ecc-wrap ecc-page">' . ( $about ? '<div class="ecc-prose">' . wpautop( esc_html( $about ) ) . '</div>' : ecc_fill( 'a few sentences about your agency' ) )
			. ( $why ? '<h2 class="ecc-h2">Why choose us</h2>' . ecc_cards_html( $why ) : '' )
			. '<h2 class="ecc-h2">Contact</h2>' . ecc_contact_html() . '</div>';
	} );

	add_shortcode( 'ecc_contact', function () {
		return ecc_page_hero( 'Contact us', 'The fastest way to reach us is WhatsApp.' ) . '<div class="ecc-wrap ecc-page">' . ecc_contact_html()
			. '<h2 class="ecc-h2">Send a reservation request</h2>' . ecc_request_form() . '</div>';
	} );

	add_shortcode( 'ecc_faq', function () {
		return '<div class="ecc-wrap ecc-page">' . ecc_faq_html() . '<div class="ecc-cta-box"><div><b>Still have a question?</b><p>Ask us on WhatsApp.</p></div>' . ecc_wa_link( ecc_wa_message(), 'Ask on WhatsApp', 'ecc-wa-btn ecc-wa-lg' ) . '</div></div>';
	} );

	remove_shortcode( 'orego_faq' );
	add_shortcode( 'orego_faq', fn() => do_shortcode( '[ecc_faq]' ) );
}, 100 );

/* Pages whose header floats over the top photo (the parent makes it transparent there). */
add_filter( 'body_class', function ( $c ) {
	if ( is_front_page() || is_page( array( 'about-us', 'contact-us' ) ) ) {
		$c[] = 'ecc-overlay';
	}
	return $c;
} );
