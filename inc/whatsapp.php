<?php
/**
 * WhatsApp: one place that builds every wa.me link and message.
 * - ecc_wa_message( $fields ) -> the booking message text.
 * - ecc_wa_url( $text )        -> https://wa.me/<digits>?text=<encoded>, or '' while no number is set.
 * - ecc_wa_link( ... )         -> a ready <a> button; without a number it points to the contact page.
 * Placed on: floating button (every page), header button, footer strip, car cards, car pages, request form.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Digits only (wa.me wants the international number without + or spaces). */
function ecc_wa_number() {
	return preg_replace( '/\D/', '', (string) ecc_opt( 'wa_number' ) );
}

/**
 * The booking message. Lines whose value is empty are left out, so a quick
 * "Book via WhatsApp" from a car card only names the car.
 *
 * @param array $f vehicle, pickup_date, return_date, pickup_location, return_location, name, phone, email, comments.
 */
function ecc_wa_message( array $f = array() ) {
	$rows = array(
		'vehicle'         => 'Vehicle',
		'pickup_date'     => 'Pickup Date',
		'return_date'     => 'Return Date',
		'pickup_location' => 'Pickup Location',
		'return_location' => 'Return Location',
		'name'            => 'Customer Name',
		'phone'           => 'Phone',
		'email'           => 'Email',
		'comments'        => 'Comments',
	);
	$lines = array();
	foreach ( $rows as $k => $label ) {
		$v = isset( $f[ $k ] ) ? trim( preg_replace( '/\s+/', ' ', (string) $f[ $k ] ) ) : '';
		if ( '' !== $v ) {
			$lines[] = $label . ': ' . $v;
		}
	}
	$intro = ! empty( $f['vehicle'] ) ? 'Hello! I am interested in renting the following vehicle:' : 'Hello! I would like to rent a car.';
	return $intro . "\n\n" . ( $lines ? implode( "\n", $lines ) . "\n\n" : '' )
		. 'Please confirm availability and provide more information about the reservation.' . "\n\nThank you!";
}

function ecc_wa_url( $text = '' ) {
	$n = ecc_wa_number();
	if ( '' === $n ) {
		return '';
	}
	return 'https://wa.me/' . $n . ( '' !== $text ? '?text=' . rawurlencode( $text ) : '' );
}

function ecc_wa_icon( $size = 20 ) {
	return '<svg class="ecc-wa-ic" width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12.04 2a9.9 9.9 0 0 0-8.5 14.98L2 22l5.16-1.5A9.9 9.9 0 1 0 12.04 2Zm0 18.1a8.2 8.2 0 0 1-4.18-1.14l-.3-.18-3.06.89.9-2.98-.2-.31a8.2 8.2 0 1 1 6.84 3.72Zm4.5-6.14c-.25-.12-1.46-.72-1.69-.8-.23-.08-.39-.12-.55.12-.16.25-.63.8-.78.96-.14.16-.29.18-.53.06a6.7 6.7 0 0 1-3.32-2.9c-.25-.43.25-.4.71-1.33.08-.16.04-.3-.02-.42l-.75-1.82c-.2-.48-.4-.41-.55-.42h-.47a.9.9 0 0 0-.65.3 2.74 2.74 0 0 0-.85 2.03 4.76 4.76 0 0 0 1 2.53 10.9 10.9 0 0 0 4.17 3.68c1.55.67 2.16.73 2.94.61.47-.07 1.46-.6 1.66-1.17.2-.58.2-1.07.14-1.17-.06-.1-.22-.16-.47-.28Z"/></svg>';
}

/**
 * A WhatsApp button. Without a number it becomes a link to the contact page,
 * marked so the script can explain why.
 */
function ecc_wa_link( $text, $label, $class = 'ecc-wa-btn', $extra = '' ) {
	$url = ecc_wa_url( $text );
	if ( '' === $url ) {
		$contact = function_exists( 'orego_purl' ) ? orego_purl( 'contact' ) : home_url( '/' );
		return '<a class="' . esc_attr( $class ) . ' is-off" href="' . esc_url( $contact ) . '" data-ecc-wa-off="1"' . $extra . '>' . ecc_wa_icon() . '<span>' . esc_html( $label ) . '</span></a>';
	}
	// esc_attr, not esc_url: esc_url drops the encoded line breaks (%0A) of the message.
	// Safe here: ecc_wa_url() builds the address itself (fixed https://wa.me host, digits, rawurlencode).
	return '<a class="' . esc_attr( $class ) . '" href="' . esc_attr( $url ) . '" target="_blank" rel="noopener"' . $extra . '>' . ecc_wa_icon() . '<span>' . esc_html( $label ) . '</span></a>';
}

/* Floating button on every page. */
add_action( 'wp_footer', function () {
	if ( ! ecc_opt( 'wa_float' ) ) {
		return;
	}
	echo ecc_wa_link( ecc_wa_message(), 'Chat on WhatsApp', 'ecc-wa-float', ' aria-label="Chat with us on WhatsApp"' ); // phpcs:ignore
}, 5 );

/**
 * Wrap a parent shortcode: run the original, then pass the HTML through $fn.
 * Done on "wp" (front end, after every "init"): some parent shortcodes, like the footer builder's
 * [orego_footer], are registered again late in "init" and would replace an earlier wrapper.
 */
function ecc_wrap_shortcode( $tag, callable $fn ) {
	add_action( 'wp', function () use ( $tag, $fn ) {
		global $shortcode_tags;
		if ( empty( $shortcode_tags[ $tag ] ) ) {
			return;
		}
		$orig = $shortcode_tags[ $tag ];
		add_shortcode( $tag, function ( $atts, $content = null, $t = '' ) use ( $orig, $fn ) {
			return $fn( (string) call_user_func( $orig, $atts, $content, $t ), $atts );
		} );
	}, 1 );
}

/* Header: the call-to-action button ("My booking" in the demo) becomes the WhatsApp button. */
ecc_wrap_shortcode( 'orego_header', function ( $html ) {
	return preg_replace_callback( '#<a class="ogx2-cta([^"]*)" href="[^"]*"[^>]*>.*?</a>#s', function ( $m ) {
		return ecc_wa_link( ecc_wa_message(), 'WhatsApp', 'ogx2-cta ecc-wa-cta' . $m[1] );
	}, $html );
} );

/* Footer: a contact strip with WhatsApp, phone, email and address on top of the parent footer. */
ecc_wrap_shortcode( 'orego_footer', function ( $html ) {
	$bits  = array();
	$phone = ecc_opt( 'phone' );
	$email = ecc_opt( 'email' );
	$addr  = trim( ecc_opt( 'address' ) . ', ' . ecc_opt( 'city' ), ', ' );
	if ( $phone ) {
		$bits[] = '<a href="tel:' . esc_attr( preg_replace( '/[^\d+]/', '', $phone ) ) . '"><span class="ecc-k">Phone</span> <span dir="ltr">' . esc_html( $phone ) . '</span></a>';
	}
	if ( $email ) {
		$bits[] = '<a href="mailto:' . esc_attr( $email ) . '"><span class="ecc-k">Email</span> ' . esc_html( $email ) . '</a>';
	}
	if ( ecc_opt( 'address' ) ) {
		$m      = ecc_opt( 'maps_url' );
		$bits[] = $m ? '<a href="' . esc_url( $m ) . '" target="_blank" rel="noopener"><span class="ecc-k">Address</span> ' . esc_html( $addr ) . '</a>' : '<span><span class="ecc-k">Address</span> ' . esc_html( $addr ) . '</span>';
	}
	$strip = '<div class="ecc-fstrip"><div class="ecc-fstrip-in"><div class="ecc-fstrip-t"><strong>Questions or a booking?</strong><span>Message us on WhatsApp, we reply as soon as we can.</span></div>'
		. ecc_wa_link( ecc_wa_message(), 'Message us on WhatsApp', 'ecc-wa-btn ecc-wa-lg' )
		. ( $bits ? '<div class="ecc-fstrip-c">' . implode( '', $bits ) . '</div>' : ecc_fill( 'phone, email and address' ) )
		. '</div></div>';
	return $strip . $html;
} );
