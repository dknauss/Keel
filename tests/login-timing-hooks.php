<?php
/**
 * Login Answers timing (#383): the hooks are registered where they have to be.
 *
 * The file tests/login-timing.php calls the timing callbacks directly, so it can't see
 * how they are wired. An independent review moved the dummy check's priority
 * from 21 to 10, and deleted each registration in turn, and the whole suite
 * still passed. This runs keel_defaults_bootstrap() itself, once with Login
 * Answers on and once off, records every registration, and pins:
 *
 * - the dummy check runs on authenticate at 21: after core's username and
 *   email callbacks (both 20), so it sees their invalid_username and
 *   invalid_email errors, and before every other authenticate callback Keel
 *   adds that could change the result;
 * - the per-request reset runs first on authenticate (0), the floor for older,
 *   cheaper hashes runs late on check_password (999), and the repeat-check skip
 *   runs last on wp_authenticate_user;
 * - each is registered exactly once with the right argument count, and none
 *   of them when the setting is off.
 *
 * Each state runs in its own PHP process, because bootstrap is meant to run
 * once per request.
 *
 * Written by the separate tester for #404; the builder doesn't edit it.
 *
 * Run: php tests/login-timing-hooks.php
 *
 * @package Keel
 */

// Child process: run bootstrap in one state and print its registrations.
if ( isset( $argv[1] ) && in_array( $argv[1], array( 'on', 'off' ), true ) ) {
	$GLOBALS['keel_hooks']   = array();
	$GLOBALS['keel_options'] = 'off' === $argv[1] ? array( 'uniform_login_answers' => 'no' ) : array( 'uniform_login_answers' => 'yes' );

	function get_option( $name, $default_value = false ) {
		return ( defined( 'KEEL_DEFAULTS_OPTION' ) && KEEL_DEFAULTS_OPTION === $name ) ? $GLOBALS['keel_options'] : $default_value;
	}
	function get_site_option( $name, $default_value = false ) {
		return $default_value;
	}
	function add_action( $hook, $cb = null, $priority = 10, $accepted = 1 ) {
		$GLOBALS['keel_hooks'][] = array( $hook, is_string( $cb ) ? $cb : '(closure)', $priority, $accepted );
		return true;
	}
	function add_filter( $hook, $cb = null, $priority = 10, $accepted = 1 ) {
		return add_action( $hook, $cb, $priority, $accepted );
	}
	function remove_action( ...$args ) {
		return true;
	}
	function register_activation_hook( ...$args ) {}
	function register_deactivation_hook( ...$args ) {}
	function register_uninstall_hook( ...$args ) {}
	function __( $s, $d = null ) {
		return $s;
	}
	function esc_html__( $s, $d = null ) {
		return $s;
	}
	function apply_filters( $hook, $value ) {
		return $value;
	}
	function is_multisite() {
		return false;
	}
	function is_admin() {
		return false;
	}
	function is_user_logged_in() {
		return false;
	}
	function wp_doing_ajax() {
		return false;
	}
	function wp_doing_cron() {
		return false;
	}
	function get_current_blog_id() {
		return 1;
	}
	function wp_get_environment_type() {
		return 'production';
	}
	function wp_parse_url( $url, $component = -1 ) {
		return parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- stub in a CLI test.
	}
	function home_url( $path = '' ) {
		return 'https://example.test' . $path;
	}

	define( 'DAY_IN_SECONDS', 86400 );
	define( 'ABSPATH', __DIR__ . '/' );

	require dirname( __DIR__ ) . '/keel.php';

	keel_defaults_bootstrap();

	echo wp_json_encode_stub(
		array(
			'enabled' => keel_defaults_enabled( 'uniform_login_answers' ),
			'hooks'   => $GLOBALS['keel_hooks'],
		)
	);
	exit( 0 );
}

/**
 * JSON for the parent process (PHP_INT_MAX survives as an integer).
 *
 * @param mixed $data Data.
 * @return string
 */
function wp_json_encode_stub( $data ) {
	return json_encode( $data ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- CLI test, no WordPress loaded.
}

$fail = 0;

/**
 * Assert helper.
 *
 * @param bool   $cond Condition.
 * @param string $msg  Description.
 */
function keel_assert( $cond, $msg ) {
	global $fail;
	if ( ! $cond ) {
		++$fail;
		fwrite( STDERR, "Assertion failed: {$msg}\n" );
	}
}

/**
 * Bootstrap's registrations in one state.
 *
 * @param string $state "on" or "off".
 * @return array{enabled: bool, hooks: array}
 */
function keel_lth_run( $state ) {
	$cmd = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . $state . ' 2>&1';
	$out = shell_exec( $cmd ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_shell_exec -- runs this test in a child process.
	$got = json_decode( (string) $out, true );
	if ( ! is_array( $got ) ) {
		fwrite( STDERR, "Bootstrap ({$state}) did not run:\n{$out}\n" );
		exit( 1 );
	}
	return $got;
}

// Core's own authenticate callbacks (wp-includes/default-filters.php): username
// and email at 20, the spam check at 99, cookie auth at 30.
const KEEL_LTH_CORE_LOOKUP = 20;

$expected = array(
	'keel_defaults_login_dummy_check'       => array( 'authenticate', 21, 3 ),
	'keel_defaults_login_failed_reset'      => array( 'authenticate', 0, 1 ),
	'keel_defaults_login_dummy_floor'       => array( 'check_password', 999, 4 ),
	'keel_defaults_login_skip_repeat_check' => array( 'wp_authenticate_user', PHP_INT_MAX, 2 ),
);

$on  = keel_lth_run( 'on' );
$off = keel_lth_run( 'off' );

keel_assert( true === $on['enabled'], 'Precondition: Login Answers resolves on in the "on" run.' );
keel_assert( false === $off['enabled'], 'Precondition: Login Answers resolves off in the "off" run.' );

foreach ( $expected as $callback => $want ) {
	$found = array_values( array_filter( $on['hooks'], static fn( $h ) => $h[1] === $callback ) );
	keel_assert( 1 === count( $found ), "{$callback} is registered exactly once with the setting on (found " . count( $found ) . ').' );
	if ( $found ) {
		list( $hook, , $priority, $args ) = $found[0];
		keel_assert( $want[0] === $hook, "{$callback} is on {$want[0]} (got {$hook})." );
		keel_assert( $want[1] === $priority, "{$callback} runs at priority {$want[1]} (got {$priority})." );
		keel_assert( $want[2] === $args, "{$callback} takes {$want[2]} argument(s) (got {$args})." );
	}

	$found_off = array_filter( $off['hooks'], static fn( $h ) => $h[1] === $callback );
	keel_assert( ! $found_off, "{$callback} is not registered with the setting off." );
}

// The dummy check must see core's lookup errors: strictly after 20.
keel_assert( $expected['keel_defaults_login_dummy_check'][1] > KEEL_LTH_CORE_LOOKUP, 'The dummy check runs after core\'s username and email callbacks (20).' );

// And before anything else Keel puts on authenticate, so another Keel callback
// can't stop or replace the result before the dummy check has run. The reset is
// the one deliberate exception: it has to run first.
$dummy_priority = $expected['keel_defaults_login_dummy_check'][1];
foreach ( array( $on, $off ) as $run ) {
	foreach ( $run['hooks'] as $h ) {
		if ( 'authenticate' !== $h[0] || isset( $expected[ $h[1] ] ) ) {
			continue;
		}
		keel_assert( $h[2] > $dummy_priority, "Keel's authenticate callback {$h[1]} runs after the dummy check (priority {$h[2]}, dummy {$dummy_priority})." );
	}
}

// The reset runs before core's lookup.
keel_assert( $expected['keel_defaults_login_failed_reset'][1] < KEEL_LTH_CORE_LOOKUP, 'The per-request reset runs before core\'s lookup.' );

if ( $fail ) {
	fwrite( STDERR, "{$fail} assertion(s) failed.\n" );
	exit( 1 );
}

echo "Login timing hooks: all assertions passed.\n";
