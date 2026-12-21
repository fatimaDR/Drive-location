<?php
/**
 * Exotic Cars child theme.
 * A child theme's functions.php runs BEFORE the parent's, so every file here only registers
 * hooks; anything that calls a parent function (orego_*) must run inside a hook.
 *
 * - inc/settings.php : Customize -> Agency & WhatsApp (number, address, hours, conditions) + helpers.
 * - inc/whatsapp.php : wa.me links, floating / header / footer buttons.
 * - inc/cars.php     : car cards and car pages (A/C, availability, WhatsApp, real conditions).
 * - inc/request.php  : reservation request form (replaces online booking) -> saved + sent to WhatsApp.
 * - inc/content.php  : promotions, testimonials, homepage sections, Services / Conditions pages.
 * - inc/seo.php      : meta descriptions, Open Graph, local business data.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ECC_VERSION', '1.0.0' );
define( 'ECC_DIR', __DIR__ );

foreach ( array( 'settings', 'whatsapp', 'cars', 'request', 'content', 'seo' ) as $ecc_file ) {
	require_once ECC_DIR . '/inc/' . $ecc_file . '.php';
}
unset( $ecc_file );

add_action( 'wp_enqueue_scripts', function () {
	$uri = get_stylesheet_directory_uri();
	wp_enqueue_style( 'ecc', $uri . '/assets/ecc.css', array( 'exotic-cars-main' ), ECC_VERSION );
	wp_enqueue_script( 'ecc', $uri . '/assets/ecc.js', array(), ECC_VERSION, true );
	wp_localize_script( 'ecc', 'eccCfg', array(
		'wa'      => ecc_wa_number(),
		'missing' => ecc_t( 'wa_missing' ),
	) );
}, 30 );
