<?php
/**
 * One-time setup after the demo import (command line only):
 *   C:/xampp/php/php.exe wp-content/themes/exotic-cars-child/tools/configure-site.php
 *
 * - activates the child theme, keeping the parent's Customizer settings;
 * - booking currency MAD, pick-up place Ksar El Kebir;
 * - removes demo claims that are not the agency's (star ratings, "free delivery / 24/7" perks);
 * - homepage, About, Contact, Services, Rental conditions built from the child theme's shortcodes
 *   (still Elementor pages, so sections can be added around them);
 * - welcome / language intro screens off, the homepage is the site address;
 * - menus: Services, Rental conditions, FAQ added; My booking removed;
 * - demo blog posts moved to the trash.
 * Safe to run again.
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}
$_SERVER['HTTP_HOST']   = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
define( 'AUTOMATIC_UPDATER_DISABLED', true );
define( 'DISABLE_WP_CRON', true );
require dirname( __DIR__, 4 ) . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/theme.php';
wp_set_current_user( 1 );

function say( $s ) {
	echo $s . "\n";
}

/* 1. Child theme, with the parent's Customizer settings. */
$parent_mods = get_option( 'theme_mods_exotic-cars', array() );
if ( 'exotic-cars-child' !== get_stylesheet() ) {
	$child_mods = get_option( 'theme_mods_exotic-cars-child', array() );
	update_option( 'theme_mods_exotic-cars-child', array_merge( (array) $parent_mods, (array) $child_mods ) );
	switch_theme( 'exotic-cars-child' );
	say( 'Child theme active.' );
}
// Intro screens off: the site address opens the homepage directly.
foreach ( array( 'og_welcome_on_d', 'og_welcome_on_m', 'og_lang_on_d', 'og_lang_on_m', 'og_welcome_on', 'og_lang_on' ) as $m ) {
	set_theme_mod( $m, false );
}
set_theme_mod( 'og_home_page', orego_pid( 'home' ) );
update_option( 'show_on_front', 'page' );
update_option( 'page_on_front', orego_pid( 'home' ) );
// Hero photo.
$hero = get_posts( array( 'post_type' => 'attachment', 'name' => 'hero-dacia-sandero-arabic', 'numberposts' => 1, 'fields' => 'ids' ) );
if ( $hero && ! get_theme_mod( 'ecc_hero_image' ) ) {
	set_theme_mod( 'ecc_hero_image', $hero[0] );
}
// Car cards: no made-up perks ("Free delivery", "24/7 support"...).
foreach ( array( 'perk1', 'perk2', 'perk3' ) as $k ) {
	set_theme_mod( 'orego_card_' . $k, '' );
}
// The demo import renames the site "Exotic Cars" and uses the theme's demo logo: back to the agency's own name, as text.
if ( 'Exotic Cars' === get_option( 'blogname' ) ) {
	update_option( 'blogname', 'Drive location' );
}
update_option( 'blogdescription', 'Car rental in Ksar El Kebir' );
set_theme_mod( 'orego_logo_image', 0 );
remove_theme_mod( 'custom_logo' );
set_theme_mod( 'orego_logo_icon', true );
set_theme_mod( 'orego_logo_tagline', 'Ksar El Kebir' );
say( 'Customizer settings done.' );

/* 2. Currency and places. */
if ( function_exists( 'orego_base_cur_switch' ) && 'MAD' !== orego_base_cur() ) {
	orego_base_cur_switch( 'MAD' );
	say( 'Booking currency: MAD (saved prices converted).' );
}
$list = json_decode( (string) get_option( 'orego_currency_list' ), true );
if ( is_array( $list ) ) {
	// Prices are confirmed in dirhams: Arabic, French and English visitors see MAD; euros for the other
	// site languages; dollars only when chosen; Algerian dinar off.
	$langs = array( 'MAD' => array( 'ar', 'ary', 'fr', 'en' ), 'EUR' => array( 'es', 'de', 'it', 'pt' ), 'USD' => array() );
	foreach ( $list as &$c ) {
		$c['def'] = ( 'MAD' === $c['code'] );
		if ( isset( $langs[ $c['code'] ] ) ) {
			$c['langs'] = $langs[ $c['code'] ];
		}
		if ( 'DZD' === $c['code'] ) {
			$c['on'] = false;
		}
	}
	unset( $c );
	update_option( 'orego_currency_list', wp_json_encode( $list ) );
}
update_option( 'orego_locations', array( 'Ksar El Kebir' ) );
delete_option( 'orego_loc_geo' );

/* 3. Demo cars: no invented ratings or far-away locations. */
foreach ( get_posts( array( 'post_type' => 'orego_car', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $cid ) {
	delete_post_meta( $cid, 'og_rating' );
	delete_post_meta( $cid, 'og_reviews' );
	update_post_meta( $cid, 'og_location', 'Ksar El Kebir' );
}
say( 'Demo ratings removed, cars located in Ksar El Kebir.' );

/* 4. Pages. */
function ecc_set_page( $slug, $title, $shortcode, $id = 0 ) {
	if ( ! $id ) {
		$p  = get_page_by_path( $slug );
		$id = $p ? $p->ID : 0;
	}
	$data = array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => $title,
		'post_name'    => $slug,
		'post_content' => $shortcode,
	);
	if ( $id ) {
		$data['ID'] = $id;
		// Keep the old Elementor layout, in case it is wanted back.
		$old = get_post_meta( $id, '_elementor_data', true );
		if ( $old && ! get_post_meta( $id, '_ecc_old_elementor_data', true ) ) {
			update_post_meta( $id, '_ecc_old_elementor_data', wp_slash( $old ) );
		}
		wp_update_post( $data );
	} else {
		$id = wp_insert_post( $data );
	}
	$el = array( array(
		'id'       => substr( md5( $slug ), 0, 7 ),
		'elType'   => 'container',
		'settings' => array( 'content_width' => 'full', 'padding' => array( 'unit' => 'px', 'top' => '0', 'right' => '0', 'bottom' => '0', 'left' => '0', 'isLinked' => true ) ),
		'elements' => array( array( 'id' => substr( md5( $slug . 'w' ), 0, 7 ), 'elType' => 'widget', 'settings' => array( 'shortcode' => $shortcode ), 'elements' => array(), 'widgetType' => 'shortcode' ) ),
		'isInner'  => false,
	) );
	update_post_meta( $id, '_elementor_data', wp_slash( wp_json_encode( $el ) ) );
	update_post_meta( $id, '_elementor_edit_mode', 'builder' );
	update_post_meta( $id, '_wp_page_template', 'elementor_canvas' );
	delete_post_meta( $id, '_elementor_css' );
	delete_post_meta( $id, '_elementor_element_cache' );
	return (int) $id;
}
ecc_set_page( 'car-rental', 'Home', '[ecc_home]', orego_pid( 'home' ) );
ecc_set_page( 'about-us', 'About us', '[ecc_about]', orego_pid( 'about' ) );
ecc_set_page( 'contact-us', 'Contact us', '[ecc_contact]', orego_pid( 'contact' ) );
$services   = ecc_set_page( 'services', 'Services', '[ecc_services]' );
$conditions = ecc_set_page( 'rental-conditions', 'Rental conditions', '[ecc_conditions]' );
// WhatsApp-only: no booking number to look up any more.
ecc_set_page( 'my-booking', 'My booking', '[orego_my_booking]', orego_pid( 'my-booking' ) );
// The parent theme's page header / spacing for the FAQ page stays; its content is [orego_faq] -> [ecc_faq].
if ( class_exists( '\Elementor\Plugin' ) ) {
	\Elementor\Plugin::$instance->files_manager->clear_cache();
}
say( 'Pages done.' );

/* 5. Menus. */
$locs = get_nav_menu_locations();
foreach ( array( 'orego_main', 'orego_footer' ) as $loc ) {
	if ( empty( $locs[ $loc ] ) ) {
		continue;
	}
	$menu  = (int) $locs[ $loc ];
	$items = wp_get_nav_menu_items( $menu );
	$have  = array();
	foreach ( $items as $it ) {
		if ( 'page' === $it->object && (int) $it->object_id === orego_pid( 'my-booking' ) ) {
			wp_delete_post( $it->ID, true ); // a menu link, not content
			continue;
		}
		if ( 'page' === $it->object && (int) $it->object_id === orego_pid( 'map' ) && 'orego_main' === $loc ) {
			wp_delete_post( $it->ID, true );
			continue;
		}
		$have[] = (int) $it->object_id;
	}
	$add = 'orego_main' === $loc ? array( $services, orego_pid( 'faq' ) ) : array( $services, $conditions );
	foreach ( $add as $pid ) {
		if ( $pid && ! in_array( $pid, $have, true ) ) {
			wp_update_nav_menu_item( $menu, 0, array( 'menu-item-object-id' => $pid, 'menu-item-object' => 'page', 'menu-item-type' => 'post_type', 'menu-item-status' => 'publish' ) );
		}
	}
}
say( 'Menus done.' );

/* 6. Demo blog posts -> trash (restorable from Posts -> Trash). */
foreach ( get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'numberposts' => -1 ) ) as $p ) {
	wp_trash_post( $p->ID );
	say( 'Trashed post: ' . $p->post_title );
}

flush_rewrite_rules( true );
say( 'Finished.' );
