<?php
/**
 * Reservation requests (WhatsApp-only booking).
 * - [ecc_request_form] (also replaces the parent's [orego_booking] on the "Book" page):
 *   name, phone, email (optional), car, pick-up / return date, pick-up / return place, comments.
 * - On submit: checked on the server, saved as a "Reservation request" (Your Cars -> Reservation requests),
 *   the agency is emailed, then the visitor is sent to WhatsApp with every detail in the message.
 * - The parent's online booking / "My booking" pages are switched off: [orego_my_booking] points to WhatsApp.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'init', function () {
	register_post_type( 'ecc_request', array(
		'labels'          => array(
			'name'          => 'Reservation requests',
			'singular_name' => 'Reservation request',
			'menu_name'     => 'Reservation requests',
			'all_items'     => 'Reservation requests',
			'edit_item'     => 'Reservation request',
			'search_items'  => 'Search requests',
			'not_found'     => 'No requests yet.',
		),
		'public'          => false,
		'show_ui'         => true,
		'show_in_menu'    => 'edit.php?post_type=orego_car',
		'supports'        => array( 'title' ),
		'capability_type' => 'post',
		'capabilities'    => array( 'create_posts' => 'do_not_allow' ), // created by the form only
		'map_meta_cap'    => true,
	) );
}, 5 );

/** Request fields: key => [label, required]. */
function ecc_request_fields() {
	return array(
		'name'            => array( 'Full name', true ),
		'phone'           => array( 'Phone number', true ),
		'email'           => array( 'Email (optional)', false ),
		'car'             => array( 'Vehicle', true ),
		'pickup_date'     => array( 'Pick-up date', true ),
		'return_date'     => array( 'Return date', true ),
		'pickup_location' => array( 'Pick-up location', true ),
		'return_location' => array( 'Return location', false ),
		'comments'        => array( 'Additional comments', false ),
	);
}

function ecc_request_statuses() {
	return array( 'new' => 'New', 'contacted' => 'Contacted', 'confirmed' => 'Confirmed', 'cancelled' => 'Cancelled' );
}

/** Places offered in the form: the booking locations (Your Cars -> Settings), else the agency city. */
function ecc_places() {
	$l = function_exists( 'orego_locations' ) ? orego_locations() : array();
	return $l ? $l : array_filter( array( ecc_opt( 'city' ) ) );
}

/**
 * Check submitted values. Returns [clean values, errors by field].
 */
function ecc_request_validate( array $in ) {
	$v = array();
	foreach ( ecc_request_fields() as $k => $f ) {
		$raw   = isset( $in[ $k ] ) ? wp_unslash( $in[ $k ] ) : '';
		$v[ $k ] = 'comments' === $k ? sanitize_textarea_field( $raw ) : sanitize_text_field( $raw );
	}
	$v['email'] = sanitize_email( $v['email'] );
	$e          = array();
	foreach ( ecc_request_fields() as $k => $f ) {
		if ( $f[1] && '' === $v[ $k ] ) {
			$e[ $k ] = 'Please fill in this field.';
		}
	}
	if ( '' !== $v['name'] && mb_strlen( $v['name'] ) < 3 ) {
		$e['name'] = 'Please enter your full name.';
	}
	$digits = preg_replace( '/\D/', '', $v['phone'] );
	if ( '' !== $v['phone'] && ( strlen( $digits ) < 8 || strlen( $digits ) > 15 || preg_match( '/[^\d\s+().-]/', $v['phone'] ) ) ) {
		$e['phone'] = 'Please enter a valid phone number (8 to 15 digits).';
	}
	if ( '' !== (string) ( $in['email'] ?? '' ) && ! is_email( $v['email'] ) ) {
		$e['email'] = 'This email address does not look right.';
	}
	$car = (int) $v['car'];
	if ( $v['car'] && ( 'orego_car' !== get_post_type( $car ) || 'publish' !== get_post_status( $car ) ) ) {
		$e['car'] = 'Please choose a car from the list.';
	}
	$ymd   = '/^\d{4}-\d{2}-\d{2}$/';
	$today = current_time( 'Y-m-d' );
	if ( $v['pickup_date'] && ( ! preg_match( $ymd, $v['pickup_date'] ) || $v['pickup_date'] < $today ) ) {
		$e['pickup_date'] = 'Choose a pick-up date from today on.';
	}
	if ( $v['return_date'] && ( ! preg_match( $ymd, $v['return_date'] ) || ( $v['pickup_date'] && $v['return_date'] <= $v['pickup_date'] ) ) ) {
		$e['return_date'] = 'The return date must be after the pick-up date.';
	}
	foreach ( array( 'name' => 80, 'phone' => 30, 'email' => 100, 'pickup_location' => 120, 'return_location' => 120, 'comments' => 1000 ) as $k => $max ) {
		$v[ $k ] = mb_substr( $v[ $k ], 0, $max );
	}
	return array( $v, $e );
}

/** WhatsApp message for a validated request. */
function ecc_request_message( array $v ) {
	// English, like the rest of the message (date_i18n would follow the French dashboard language).
	$fmt = fn( $d ) => $d ? gmdate( 'D j M Y', strtotime( $d . ' 12:00:00 UTC' ) ) : '';
	return ecc_wa_message( array(
		'vehicle'         => $v['car'] ? get_the_title( (int) $v['car'] ) : '',
		'pickup_date'     => $fmt( $v['pickup_date'] ),
		'return_date'     => $fmt( $v['return_date'] ),
		'pickup_location' => $v['pickup_location'],
		'return_location' => $v['return_location'] && $v['return_location'] !== $v['pickup_location'] ? $v['return_location'] : '',
		'name'            => $v['name'],
		'phone'           => $v['phone'],
		'email'           => $v['email'],
		'comments'        => $v['comments'],
	) );
}

/* ------------------------------------------------------------------ */
/* Submit                                                              */
/* ------------------------------------------------------------------ */

function ecc_request_submit() {
	$back = wp_get_referer() ? wp_get_referer() : ( function_exists( 'orego_purl' ) ? orego_purl( 'book' ) : home_url( '/' ) );
	$back = remove_query_arg( array( 'ecc_f', 'ecc_ok' ), $back );
	if ( ! isset( $_POST['ecc_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ecc_nonce'] ) ), 'ecc_request' ) ) {
		wp_safe_redirect( add_query_arg( 'ecc_ok', 'expired', $back ) . '#ecc-form' );
		exit;
	}
	// Bots fill the hidden field.
	if ( ! empty( $_POST['ecc_website'] ) ) {
		wp_safe_redirect( add_query_arg( 'ecc_ok', '1', $back ) );
		exit;
	}
	list( $v, $e ) = ecc_request_validate( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification
	// At most 8 requests an hour from one address.
	$ip   = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );
	$rkey = 'ecc_rl_' . md5( $ip );
	$hits = (int) get_transient( $rkey );
	if ( $hits >= 8 ) {
		$e['_form'] = 'Too many requests. Please message us on WhatsApp directly.';
	}
	if ( $e ) {
		// Values go back through a short-lived transient, never through the address bar.
		$key = wp_generate_password( 12, false );
		set_transient( 'ecc_f_' . $key, array( $v, $e ), 15 * MINUTE_IN_SECONDS );
		wp_safe_redirect( add_query_arg( 'ecc_f', $key, $back ) . '#ecc-form' );
		exit;
	}
	set_transient( $rkey, $hits + 1, HOUR_IN_SECONDS );

	$msg  = ecc_request_message( $v );
	$car  = $v['car'] ? get_the_title( (int) $v['car'] ) : '';
	$rid  = wp_insert_post( array(
		'post_type'   => 'ecc_request',
		'post_status' => 'publish',
		'post_title'  => $v['name'] . ( $car ? ' · ' . $car : '' ) . ' · ' . $v['pickup_date'],
	), true );
	if ( ! is_wp_error( $rid ) ) {
		foreach ( $v as $k => $val ) {
			update_post_meta( $rid, 'ecc_' . $k, $val );
		}
		update_post_meta( $rid, 'ecc_status', 'new' );
		update_post_meta( $rid, 'ecc_message', $msg );
	}

	$to = ecc_opt( 'email' ) ? ecc_opt( 'email' ) : get_option( 'admin_email' );
	if ( is_email( $to ) ) {
		wp_mail( $to, 'New reservation request: ' . $v['name'] . ( $car ? ' – ' . $car : '' ), $msg . "\n\n" . admin_url( 'edit.php?post_type=ecc_request' ), $v['email'] ? array( 'Reply-To: ' . $v['email'] ) : array() );
	}

	$wa = ecc_wa_url( $msg );
	if ( $wa ) {
		// Not wp_redirect(): it strips %0A, which would put the whole message on one line.
		// The address is built by ecc_wa_url() (fixed host, every value rawurlencoded), so no header injection.
		nocache_headers();
		header( 'Location: ' . $wa, true, 303 );
		exit;
	}
	wp_safe_redirect( add_query_arg( 'ecc_ok', 'saved', $back ) . '#ecc-form' );
	exit;
}
add_action( 'admin_post_ecc_request', 'ecc_request_submit' );
add_action( 'admin_post_nopriv_ecc_request', 'ecc_request_submit' );

/* ------------------------------------------------------------------ */
/* Form                                                                */
/* ------------------------------------------------------------------ */

function ecc_request_form() {
	$v = array_fill_keys( array_keys( ecc_request_fields() ), '' );
	$e = array();
	if ( ! empty( $_GET['ecc_f'] ) ) { // phpcs:ignore
		$saved = get_transient( 'ecc_f_' . sanitize_key( wp_unslash( $_GET['ecc_f'] ) ) ); // phpcs:ignore
		if ( is_array( $saved ) ) {
			list( $v, $e ) = $saved;
		}
	} else {
		// Pre-fill from the car page / search: ?car=ID&from=&to=&pickup=&dropoff=
		$t                    = function_exists( 'orego_trip' ) ? orego_trip() : array();
		$v['car']             = isset( $_GET['car'] ) ? (string) absint( $_GET['car'] ) : ''; // phpcs:ignore
		$v['pickup_date']     = $t['from'] ?? '';
		$v['return_date']     = $t['to'] ?? '';
		$v['pickup_location'] = $t['pickup'] ?? '';
		$v['return_location'] = $t['dropoff'] ?? '';
	}
	$ok    = isset( $_GET['ecc_ok'] ) ? sanitize_key( wp_unslash( $_GET['ecc_ok'] ) ) : ''; // phpcs:ignore
	$cars  = get_posts( array( 'post_type' => 'orego_car', 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC' ) );
	$places = ecc_places();
	$today = current_time( 'Y-m-d' );
	$err   = fn( $k ) => isset( $e[ $k ] ) ? '<span class="ecc-err" id="ecc-e-' . esc_attr( $k ) . '">' . esc_html( $e[ $k ] ) . '</span>' : '';
	$aria  = fn( $k ) => isset( $e[ $k ] ) ? ' aria-invalid="true" aria-describedby="ecc-e-' . esc_attr( $k ) . '"' : '';
	$lab   = fn( $k ) => esc_html( ecc_request_fields()[ $k ][0] ) . ( ecc_request_fields()[ $k ][1] ? ' <b aria-hidden="true">*</b>' : '' );
	$sel   = function ( $k, $options, $placeholder ) use ( $v, $aria ) {
		$h = '<select id="ecc-' . $k . '" name="' . $k . '"' . ( ecc_request_fields()[ $k ][1] ? ' required' : '' ) . $aria( $k ) . '><option value="">' . esc_html( $placeholder ) . '</option>';
		foreach ( $options as $val => $text ) {
			$h .= '<option value="' . esc_attr( $val ) . '"' . selected( (string) $v[ $k ], (string) $val, false ) . '>' . esc_html( $text ) . '</option>';
		}
		return $h . '</select>';
	};
	$car_opts = array();
	foreach ( $cars as $c ) {
		$p                    = get_post_meta( $c->ID, 'og_price', true );
		$car_opts[ $c->ID ] = $c->post_title . ( '' !== $p ? ' · ' . wp_strip_all_tags( ecc_money( $p ) ) . '/day' : '' );
	}
	$place_opts = array_combine( $places, $places );
	if ( 1 === count( $places ) && '' === $v['pickup_location'] ) {
		$v['pickup_location'] = $places[0]; // one place only: nothing to choose
	}
	foreach ( array( 'pickup_location', 'return_location' ) as $pk ) {
		if ( $v[ $pk ] && ! isset( $place_opts[ $v[ $pk ] ] ) ) {
			$place_opts[ $v[ $pk ] ] = $v[ $pk ];
		}
	}

	ob_start();
	?>
<div class="ecc-req" id="ecc-form">
	<div class="ecc-req-head">
		<h2>Reservation request</h2>
		<p>Fill in the form and press the button: WhatsApp opens with your request ready to send. We confirm availability and the final price with you there. No payment online.</p>
	</div>
	<?php if ( 'saved' === $ok ) : ?>
		<div class="ecc-note is-ok" role="status"><strong>Thank you, your request is saved.</strong> <?php echo esc_html( ecc_wa_number() ? '' : 'We will contact you by phone as soon as possible.' ); ?></div>
	<?php elseif ( 'expired' === $ok ) : ?>
		<div class="ecc-note is-err" role="alert">The page was open for too long. Please send the form again.</div>
	<?php endif; ?>
	<?php if ( isset( $e['_form'] ) ) : ?><div class="ecc-note is-err" role="alert"><?php echo esc_html( $e['_form'] ); ?></div><?php endif; ?>
	<?php if ( $e && ! isset( $e['_form'] ) ) : ?><div class="ecc-note is-err" role="alert">Please check the fields marked in red.</div><?php endif; ?>
	<?php if ( ! ecc_wa_number() ) : ?><?php echo ecc_fill( 'WhatsApp number – until then requests are only saved in Your Cars → Reservation requests' ); // phpcs:ignore ?><?php endif; ?>

	<form class="ecc-req-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" novalidate data-ecc-req>
		<input type="hidden" name="action" value="ecc_request">
		<?php wp_nonce_field( 'ecc_request', 'ecc_nonce', false ); ?>
		<div class="ecc-hp" aria-hidden="true"><label>Website <input type="text" name="ecc_website" tabindex="-1" autocomplete="off"></label></div>

		<fieldset>
			<legend>Your details</legend>
			<div class="ecc-row">
				<p class="ecc-f"><label for="ecc-name"><?php echo $lab( 'name' ); // phpcs:ignore ?></label><input id="ecc-name" name="name" type="text" autocomplete="name" required minlength="3" maxlength="80" value="<?php echo esc_attr( $v['name'] ); ?>"<?php echo $aria( 'name' ); // phpcs:ignore ?>><?php echo $err( 'name' ); // phpcs:ignore ?></p>
				<p class="ecc-f"><label for="ecc-phone"><?php echo $lab( 'phone' ); // phpcs:ignore ?></label><input id="ecc-phone" name="phone" type="tel" dir="ltr" autocomplete="tel" inputmode="tel" required maxlength="30" placeholder="+212 6XX XX XX XX" pattern="[0-9+()\s.\-]{8,30}" value="<?php echo esc_attr( $v['phone'] ); ?>"<?php echo $aria( 'phone' ); // phpcs:ignore ?>><?php echo $err( 'phone' ); // phpcs:ignore ?></p>
			</div>
			<p class="ecc-f"><label for="ecc-email"><?php echo $lab( 'email' ); // phpcs:ignore ?></label><input id="ecc-email" name="email" type="email" autocomplete="email" maxlength="100" value="<?php echo esc_attr( $v['email'] ); ?>"<?php echo $aria( 'email' ); // phpcs:ignore ?>><?php echo $err( 'email' ); // phpcs:ignore ?></p>
		</fieldset>

		<fieldset>
			<legend>Your trip</legend>
			<p class="ecc-f"><label for="ecc-car"><?php echo $lab( 'car' ); // phpcs:ignore ?></label><?php echo $sel( 'car', $car_opts, 'Choose a car' ); // phpcs:ignore ?><?php echo $err( 'car' ); // phpcs:ignore ?></p>
			<div class="ecc-row">
				<p class="ecc-f"><label for="ecc-pickup_date"><?php echo $lab( 'pickup_date' ); // phpcs:ignore ?></label><input id="ecc-pickup_date" name="pickup_date" type="date" required min="<?php echo esc_attr( $today ); ?>" value="<?php echo esc_attr( $v['pickup_date'] ); ?>"<?php echo $aria( 'pickup_date' ); // phpcs:ignore ?>><?php echo $err( 'pickup_date' ); // phpcs:ignore ?></p>
				<p class="ecc-f"><label for="ecc-return_date"><?php echo $lab( 'return_date' ); // phpcs:ignore ?></label><input id="ecc-return_date" name="return_date" type="date" required min="<?php echo esc_attr( $today ); ?>" value="<?php echo esc_attr( $v['return_date'] ); ?>"<?php echo $aria( 'return_date' ); // phpcs:ignore ?>><?php echo $err( 'return_date' ); // phpcs:ignore ?></p>
			</div>
			<div class="ecc-row">
				<p class="ecc-f"><label for="ecc-pickup_location"><?php echo $lab( 'pickup_location' ); // phpcs:ignore ?></label><?php echo $sel( 'pickup_location', $place_opts, 'Choose a place' ); // phpcs:ignore ?><?php echo $err( 'pickup_location' ); // phpcs:ignore ?></p>
				<p class="ecc-f"><label for="ecc-return_location"><?php echo $lab( 'return_location' ); // phpcs:ignore ?></label><?php echo $sel( 'return_location', $place_opts, 'Same as pick-up' ); // phpcs:ignore ?><?php echo $err( 'return_location' ); // phpcs:ignore ?></p>
			</div>
			<p class="ecc-f"><label for="ecc-comments"><?php echo $lab( 'comments' ); // phpcs:ignore ?></label><textarea id="ecc-comments" name="comments" rows="3" maxlength="1000" placeholder="Pick-up time, child seat, flight number..."><?php echo esc_textarea( $v['comments'] ); ?></textarea></p>
		</fieldset>

		<button type="submit" class="ecc-wa-btn ecc-wa-lg ecc-submit"><?php echo ecc_wa_icon(); // phpcs:ignore ?><span><?php echo esc_html( ecc_wa_number() ? 'Send my request on WhatsApp' : 'Send my request' ); ?></span></button>
		<p class="ecc-small">Your details are only used to answer this request.</p>
	</form>
</div>
	<?php
	return ob_get_clean();
}

add_action( 'init', function () {
	add_shortcode( 'ecc_request_form', 'ecc_request_form' );
	// WhatsApp-only: the parent's online booking and "My booking" pages give way to the request form.
	remove_shortcode( 'orego_booking' );
	add_shortcode( 'orego_booking', 'ecc_request_form' );
	remove_shortcode( 'orego_my_booking' );
	add_shortcode( 'orego_my_booking', function () {
		return '<div class="ecc-req"><div class="ecc-req-head"><h2>Your reservation</h2><p>Reservations are handled on WhatsApp. Message us to check, change or cancel your reservation.</p></div>'
			. ecc_wa_link( ecc_wa_message( array( 'comments' => 'Question about my reservation' ) ), 'Message us on WhatsApp', 'ecc-wa-btn ecc-wa-lg' ) . '</div>';
	} );
}, 100 );

/* ------------------------------------------------------------------ */
/* Admin list and screen                                               */
/* ------------------------------------------------------------------ */

add_filter( 'manage_ecc_request_posts_columns', function () {
	return array( 'cb' => '<input type="checkbox">', 'title' => 'Request', 'ecc_phone' => 'Phone', 'ecc_dates' => 'Dates', 'ecc_status' => 'Status', 'date' => 'Received' );
} );

add_action( 'manage_ecc_request_posts_custom_column', function ( $col, $id ) {
	$m = fn( $k ) => (string) get_post_meta( $id, 'ecc_' . $k, true );
	if ( 'ecc_phone' === $col ) {
		$d = preg_replace( '/\D/', '', $m( 'phone' ) );
		echo '<span dir="ltr">' . esc_html( $m( 'phone' ) ) . '</span>' . ( $d ? ' · <a href="https://wa.me/' . esc_attr( $d ) . '" target="_blank" rel="noopener">WhatsApp</a>' : '' );
	}
	if ( 'ecc_dates' === $col ) {
		echo esc_html( $m( 'pickup_date' ) . ' → ' . $m( 'return_date' ) );
		echo '<br><small>' . esc_html( $m( 'pickup_location' ) ) . '</small>';
	}
	if ( 'ecc_status' === $col ) {
		$s = $m( 'status' );
		echo esc_html( ecc_request_statuses()[ $s ] ?? 'New' );
	}
}, 10, 2 );

add_action( 'add_meta_boxes_ecc_request', function () {
	remove_meta_box( 'submitdiv', 'ecc_request', 'side' );
	add_meta_box( 'ecc_req_details', 'Request details', function ( $post ) {
		$m = fn( $k ) => (string) get_post_meta( $post->ID, 'ecc_' . $k, true );
		echo '<table class="widefat striped"><tbody>';
		foreach ( ecc_request_fields() as $k => $f ) {
			$val = 'car' === $k && $m( 'car' ) ? get_the_title( (int) $m( 'car' ) ) : $m( $k );
			echo '<tr><th style="width:180px">' . esc_html( str_replace( ' (optional)', '', $f[0] ) ) . '</th><td>' . nl2br( esc_html( $val ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		$d = preg_replace( '/\D/', '', $m( 'phone' ) );
		if ( $d ) {
			echo '<p><a class="button button-primary" href="https://wa.me/' . esc_attr( $d ) . '" target="_blank" rel="noopener">Reply on WhatsApp</a> <a class="button" href="tel:' . esc_attr( $d ) . '">Call</a></p>';
		}
	}, 'ecc_request', 'normal', 'high' );
	add_meta_box( 'ecc_req_status', 'Status', function ( $post ) {
		wp_nonce_field( 'ecc_req_status', 'ecc_req_status_nonce' );
		$cur = (string) get_post_meta( $post->ID, 'ecc_status', true );
		echo '<select name="ecc_status" style="width:100%">';
		foreach ( ecc_request_statuses() as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $cur, $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select><p><button class="button button-primary" type="submit">Save</button></p>';
		echo '<p><a class="submitdelete" style="color:#b32d2e" href="' . esc_url( get_delete_post_link( $post->ID ) ) . '">Move to Trash</a></p>';
	}, 'ecc_request', 'side', 'high' );
} );

add_action( 'save_post_ecc_request', function ( $id ) {
	if ( ! isset( $_POST['ecc_req_status_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ecc_req_status_nonce'] ) ), 'ecc_req_status' ) || ! current_user_can( 'edit_post', $id ) ) {
		return;
	}
	$s = sanitize_key( wp_unslash( $_POST['ecc_status'] ?? '' ) );
	if ( isset( ecc_request_statuses()[ $s ] ) ) {
		update_post_meta( $id, 'ecc_status', $s );
	}
} );

/*
 * WhatsApp-only: the parent's online booking and card-payment endpoints stay registered even though
 * no page uses them any more. Close them, so no booking or payment can be started by calling them
 * directly. Quotes (prices) and the contact form keep working.
 */
add_action( 'init', function () {
	foreach ( array( 'wp_ajax_orego_book', 'wp_ajax_nopriv_orego_book', 'wp_ajax_orego_pay_start', 'wp_ajax_nopriv_orego_pay_start', 'admin_post_orego_pay_go', 'admin_post_nopriv_orego_pay_go' ) as $hook ) {
		remove_all_actions( $hook );
		add_action( $hook, function () {
			wp_send_json_error( array( 'message' => 'Online booking is closed. Please send your request on WhatsApp.' ), 410 );
		} );
	}
}, 100 );
