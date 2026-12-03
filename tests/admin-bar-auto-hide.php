<?php
/**
 * Regression test for the auto-hide front-end admin bar.
 *
 * Pins the hover-intent timing. In browser full screen, or with a browser
 * toolbar set to auto-hide, the top of the viewport is also the top of the
 * screen, so the pointer move that reveals the browser's toolbar also reveals
 * this one. Without a reveal delay, every trip to the browser tabs pops the bar;
 * without a hide delay, the bar vanishes while the browser's toolbar is still
 * sliding away over it. Keyboard focus must skip both waits.
 *
 * Pins the page-top reveal too. Chrome in full screen with its toolbar hidden
 * covers the page as soon as the pointer reaches the top edge, so the hover
 * strip can never be reached there; scrolling to the top of the page must show
 * the bar without any pointer.
 *
 * Run: php tests/admin-bar-auto-hide.php
 *
 * @package keel
 */

$GLOBALS['keel_is_admin']          = false;
$GLOBALS['keel_admin_bar_showing'] = true;

function add_action( ...$args ) {}
function add_filter( ...$args ) {}
function register_activation_hook( ...$args ) {}
function register_deactivation_hook( ...$args ) {}
function __( $s, $d = null ) { return $s; }
function apply_filters( $hook, $value ) { return $value; }
function get_option( $key, $default = false ) { return $default; }
function is_multisite() { return false; }
function is_admin() { return $GLOBALS['keel_is_admin']; }
function is_admin_bar_showing() { return $GLOBALS['keel_admin_bar_showing']; }
function wp_print_inline_script_tag( $js ) { echo $js; }

define( 'ABSPATH', __DIR__ . '/' );

require dirname( __DIR__ ) . '/keel.php';

function keel_assert( $cond, $msg ) {
	if ( ! $cond ) {
		fwrite( STDERR, "Assertion failed: {$msg}\n" );
		exit( 1 );
	}
}

$css = keel_defaults_auto_hide_admin_bar_css();
// The comments explain the CSS in prose (the word "transform" included), so check the rules only.
$flat = preg_replace( '/\s+/', ' ', preg_replace( '#/\*.*?\*/#s', '', $css ) );

keel_assert( false !== strpos( $flat, '@media (hover: hover) and (pointer: fine)' ), 'Auto-hide is scoped to hover-capable, fine-pointer devices.' );
keel_assert( false !== strpos( $flat, 'html:not(.keel-page-top) #wpadminbar { top: -50px !important;' ), 'Scrolled down, the bar is moved fully off-screen.' );
keel_assert( false === strpos( $flat, 'margin-top' ), 'Core keeps the space above the page, so the bar fills it at the top and the page never jumps.' );
keel_assert( false === strpos( $flat, 'transform' ), 'The bar carries no transform, so the fixed reveal strip resolves against the viewport.' );
keel_assert( false !== strpos( $flat, '#wpadminbar::before' ), 'A reveal strip exists, or the bar could never come back.' );
keel_assert( 1 === preg_match( '/html:not\(\.keel-page-top\) #wpadminbar \{[^}]*transition: top \d+ms ease-in-out 600ms;/', $flat ), 'Hiding waits a 600ms grace period.' );
keel_assert( 1 === preg_match( '/html\.keel-page-top #wpadminbar \{ transition: top \d+ms ease-in-out 0s; \}/', $flat ), 'Reaching the top of the page reveals the bar without waiting.' );
keel_assert( 1 === preg_match( '/html #wpadminbar:hover, html #wpadminbar:focus-within \{[^}]*transition-delay: 250ms;/', $flat ), 'Hover reveal waits a 250ms dwell.' );
keel_assert( 1 === preg_match( '/html #wpadminbar:focus-within \{ transition-delay: 0s; \}/', $flat ), 'Keyboard focus reveals the bar without waiting.' );
keel_assert( strrpos( $flat, '#wpadminbar:focus-within {' ) > strpos( $flat, '#wpadminbar:hover,' ), 'The focus override comes after the hover rule, so it wins when both match.' );
keel_assert( strpos( $flat, 'html #wpadminbar:hover' ) > strpos( $flat, 'html:not(.keel-page-top) #wpadminbar {' ), 'Hover comes after the hide rule it must beat at equal specificity.' );

ob_start();
keel_defaults_auto_hide_admin_bar_script();
$js = ob_get_clean();
keel_assert( false !== strpos( $js, 'keel-page-top' ) && false !== strpos( $js, 'scrollY' ), 'The script marks the page while it is scrolled to the top.' );
keel_assert( false !== strpos( $js, '"scroll"' ) && false !== strpos( $js, 'passive:true' ), 'The script rechecks on a passive scroll listener.' );
keel_assert( false !== strpos( $js, 'keel-bar-near' ) && false !== strpos( $js, 'clientY<=64' ) && false !== strpos( $js, 'clientY>100' ), 'The pointer reveals the bar from 64px below the top and hides it below 100px.' );
keel_assert( false !== strpos( $js, '(hover: hover) and (pointer: fine)' ), 'Only devices the CSS auto-hides for listen for pointer moves.' );
keel_assert( 1 === preg_match( '/html\.keel-bar-near #wpadminbar \{ top: 0 !important; transition-delay: \d+ms; \}/', $flat ), 'Approaching the top reveals the bar after a short dwell.' );
keel_assert( strpos( $flat, 'html.keel-bar-near #wpadminbar' ) > strpos( $flat, 'html:not(.keel-page-top) #wpadminbar {' ), 'The approach rule comes after the hide rule it must beat at equal specificity.' );

$GLOBALS['keel_is_admin'] = true;
keel_assert( '' === keel_defaults_auto_hide_admin_bar_css(), 'Nothing is emitted in wp-admin.' );
$GLOBALS['keel_is_admin']          = false;
$GLOBALS['keel_admin_bar_showing'] = false;
keel_assert( '' === keel_defaults_auto_hide_admin_bar_css(), 'Nothing is emitted when the admin bar is not showing.' );
ob_start();
keel_defaults_auto_hide_admin_bar_script();
keel_assert( '' === ob_get_clean(), 'No script is printed when the admin bar is not showing.' );

echo "admin-bar-auto-hide: OK\n";
