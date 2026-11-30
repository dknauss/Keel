<?php
/**
 * Login Answers timing (#383): the dummy password check, without WordPress.
 *
 * Core checks a password hash only when it finds an account, so an unknown
 * username answered in a fifth of the time a real one did, and the uniform
 * message alone could not hide which accounts exist. This pins the decisions
 * the fix rests on:
 *
 * - an unknown username or email with a password costs exactly one hash check,
 *   against a stored dummy hash, and gets the error core built, unchanged;
 * - a real account, a signed-in user, an empty field, another plugin's error
 *   and a missing password cost nothing extra;
 * - the dummy is made once with the site's own wp_hash_password() and stored,
 *   never written into the code, and is made again only when how the site
 *   hashes passwords changes (WordPress version, a replaced wp_hash_password(),
 *   or the algorithm and cost filters), so it can never loop;
 * - on multisite it is one network value, because the users table is shared.
 *
 * The lab (docs/review/login-answers-*.md) measures the timing itself over HTTP.
 *
 * Run: php tests/login-timing.php
 *
 * @package Keel
 */

define( 'ABSPATH', __DIR__ );

require __DIR__ . '/stubs/wp-error.php';
require __DIR__ . '/stubs/wp-user.php';

$GLOBALS['wp_version']     = '7.1.3';
$GLOBALS['keel_lt_store']  = array();
$GLOBALS['keel_lt_calls']  = array(
	'hash'   => 0,
	'check'  => array(),
	'writes' => array(),
);
$GLOBALS['keel_lt_ms']     = false;
$GLOBALS['keel_lt_filter'] = array();

function __( $s, $d = null ) {
	return $s;
}
function esc_url( $s ) {
	return $s;
}
function wp_lostpassword_url() {
	return 'https://example.test/wp-login.php?action=lostpassword';
}
function is_multisite() {
	return $GLOBALS['keel_lt_ms'];
}
function get_option( $key, $default = false ) {
	return $GLOBALS['keel_lt_store'][ 'site:' . $key ] ?? $default;
}
function update_option( $key, $value, $autoload = null ) {
	$GLOBALS['keel_lt_calls']['writes'][]       = array( 'option', $key, $autoload );
	$GLOBALS['keel_lt_store'][ 'site:' . $key ] = $value;
	return true;
}
function get_site_option( $key, $default = false ) {
	return $GLOBALS['keel_lt_store'][ 'network:' . $key ] ?? $default;
}
function update_site_option( $key, $value ) {
	$GLOBALS['keel_lt_calls']['writes'][]          = array( 'site_option', $key, null );
	$GLOBALS['keel_lt_store'][ 'network:' . $key ] = $value;
	return true;
}
function apply_filters( $hook, $value, ...$args ) {
	return array_key_exists( $hook, $GLOBALS['keel_lt_filter'] ) ? $GLOBALS['keel_lt_filter'][ $hook ] : $value;
}
function wp_json_encode( $value ) {
	return json_encode( $value ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- this stub is what stands in for wp_json_encode().
}
function doing_filter( $hook = null ) {
	return 'authenticate' === $hook && ! empty( $GLOBALS['keel_lt_doing'] );
}
function wp_hash( $data ) {
	return hash_hmac( 'md5', $data, 'lab-salt' );
}
function wp_generate_password( $length = 12, $special = true, $extra = false ) {
	return bin2hex( random_bytes( (int) ( $length / 2 ) ) );
}
function wp_hash_password( $password ) {
	++$GLOBALS['keel_lt_calls']['hash'];
	return '$wp$2y$10$' . substr( hash( 'sha256', $password ), 0, 53 );
}
function wp_check_password( $password, $hash, $user_id = '' ) {
	$GLOBALS['keel_lt_calls']['check'][] = array( $password, $hash, $user_id );
	return false;
}

require dirname( __DIR__ ) . '/includes/login-answers.php';

$GLOBALS['keel_lt_failures'] = 0;
$GLOBALS['keel_lt_count']    = 0;

/**
 * Record one assertion.
 *
 * @param bool   $ok      Outcome.
 * @param string $message What it proves.
 */
function keel_lt_assert( $ok, $message ) {
	++$GLOBALS['keel_lt_count'];
	if ( ! $ok ) {
		++$GLOBALS['keel_lt_failures'];
		fwrite( STDERR, "Assertion failed: {$message}\n" );
	}
}

/**
 * Forget every call counted so far.
 */
function keel_lt_reset_calls() {
	$GLOBALS['keel_lt_calls'] = array(
		'hash'   => 0,
		'check'  => array(),
		'writes' => array(),
	);
}

keel_lt_assert( function_exists( 'keel_defaults_login_dummy_check' ), 'The authenticate callback exists.' );
keel_lt_assert( function_exists( 'keel_defaults_login_dummy_hash' ), 'The dummy-hash accessor exists.' );
if ( ! function_exists( 'keel_defaults_login_dummy_check' ) || ! function_exists( 'keel_defaults_login_dummy_hash' ) ) {
	fwrite( STDERR, "login-timing: {$GLOBALS['keel_lt_failures']} of {$GLOBALS['keel_lt_count']} assertions failed\n" );
	exit( 1 );
}

// --- Unknown accounts pay for one hash check, and keep core's error ---

foreach ( array(
	'invalid_username' => 'nobody',
	'invalid_email'    => 'nobody@example.test',
) as $code => $login ) {
	keel_lt_reset_calls();
	$error  = new WP_Error( $code, 'core message' );
	$result = keel_defaults_login_dummy_check( $error, $login, 'a guess' );

	keel_lt_assert( $result === $error, "{$code}: the error core built is returned, the same object." );
	keel_lt_assert( 'core message' === $result->get_error_message(), "{$code}: its message is untouched." );
	keel_lt_assert( 1 === count( $GLOBALS['keel_lt_calls']['check'] ), "{$code}: exactly one password check runs." );
	keel_lt_assert( 'a guess' === ( $GLOBALS['keel_lt_calls']['check'][0][0] ?? null ), "{$code}: the submitted password is the one checked." );
	$stored_hash = current( get_option( 'keel_login_dummy_hash' )['hashes'] )['hash'];
	$checked     = $GLOBALS['keel_lt_calls']['check'][0][1] ?? null;
	keel_lt_assert( $stored_hash === $checked, "{$code}: it is checked against the stored dummy hash." );
}

// --- Everything else costs nothing extra ---

$user  = new WP_User( 7 );
$cases = array(
	'a real account with a wrong password' => array( new WP_Error( 'incorrect_password', 'x' ), 'riley', 'guess' ),
	'a signed-in user'                     => array( $user, 'riley', 'right' ),
	'an empty username'                    => array( new WP_Error( 'empty_username', 'x' ), '', 'guess' ),
	'an empty password'                    => array( new WP_Error( 'empty_password', 'x' ), 'nobody', '' ),
	'an unknown name with no password'     => array( new WP_Error( 'invalid_username', 'x' ), 'nobody', '' ),
	'a non-string password'                => array( new WP_Error( 'invalid_username', 'x' ), 'nobody', array( 'x' ) ),
	'another plugin\'s lockout'            => array( new WP_Error( 'too_many_retries', 'x' ), 'nobody', 'guess' ),
	'no answer yet'                        => array( null, 'nobody', 'guess' ),
);

foreach ( $cases as $label => $case ) {
	keel_lt_reset_calls();
	$result = keel_defaults_login_dummy_check( $case[0], $case[1], $case[2] );
	keel_lt_assert( $result === $case[0], "{$label}: the result passes through unchanged." );
	keel_lt_assert( 0 === count( $GLOBALS['keel_lt_calls']['check'] ), "{$label}: no extra password check." );
	keel_lt_assert( 0 === $GLOBALS['keel_lt_calls']['hash'], "{$label}: no hash is made." );
}

// --- The dummy is made once, stored, and reused ---

$GLOBALS['keel_lt_store'] = array();
keel_lt_reset_calls();
$first = keel_defaults_login_dummy_hash();
keel_lt_assert( 1 === $GLOBALS['keel_lt_calls']['hash'], 'The first use makes one hash with wp_hash_password().' );
keel_lt_assert( 1 === count( $GLOBALS['keel_lt_calls']['writes'] ), 'The first use stores it once.' );
keel_lt_assert( 'option' === ( $GLOBALS['keel_lt_calls']['writes'][0][0] ?? null ), 'A single site stores it as a plain option.' );
keel_lt_assert( false === ( $GLOBALS['keel_lt_calls']['writes'][0][2] ?? null ), 'The single-site option is not autoloaded: only failed sign-ins read it.' );

keel_lt_reset_calls();
for ( $i = 0; $i < 5; $i++ ) {
	$again = keel_defaults_login_dummy_hash();
	keel_lt_assert( $first === $again, 'Later uses return the same stored hash.' );
}
keel_lt_assert( 0 === $GLOBALS['keel_lt_calls']['hash'] && array() === $GLOBALS['keel_lt_calls']['writes'], 'Later uses make no hash and write nothing.' );

// --- It is made again only when the site's hashing changes ---

$changes = array(
	'a WordPress update'         => function () {
		$GLOBALS['wp_version'] = '7.2';
	},
	'a different algorithm'      => function () {
		$GLOBALS['keel_lt_filter']['wp_hash_password_algorithm'] = 'argon2id';
	},
	'a different cost'           => function () {
		$GLOBALS['keel_lt_filter']['wp_hash_password_options'] = array( 'cost' => 12 );
	},
	'a legacy $wp_hasher in use' => function () {
		$GLOBALS['wp_hasher'] = new stdClass();
	},
);

foreach ( $changes as $label => $change ) {
	$before = keel_defaults_login_dummy_hash();
	$change();
	keel_lt_reset_calls();
	keel_defaults_login_dummy_hash();
	keel_lt_assert( 1 === $GLOBALS['keel_lt_calls']['hash'] && 1 === count( $GLOBALS['keel_lt_calls']['writes'] ), "After {$label}, the dummy is made again, once." );
	keel_lt_reset_calls();
	keel_defaults_login_dummy_hash();
	keel_lt_assert( 0 === $GLOBALS['keel_lt_calls']['hash'] && array() === $GLOBALS['keel_lt_calls']['writes'], "After {$label}, the new dummy is reused, not remade on every request." );
	unset( $before );
}

// --- Two ways of hashing at once (a plugin on some sites, $wp_hasher set mid-request) stop writing ---

$GLOBALS['keel_lt_store']  = array();
$GLOBALS['keel_lt_filter'] = array();
unset( $GLOBALS['wp_hasher'] );
$a = keel_defaults_login_dummy_hash();
$GLOBALS['keel_lt_filter']['wp_hash_password_options'] = array( 'cost' => 11 );
$b = keel_defaults_login_dummy_hash();
keel_lt_reset_calls();
for ( $i = 0; $i < 6; $i++ ) {
	$GLOBALS['keel_lt_filter']['wp_hash_password_options'] = ( 0 === $i % 2 ) ? array() : array( 'cost' => 11 );
	$got = keel_defaults_login_dummy_hash();
	keel_lt_assert( ( 0 === $i % 2 ? $a : $b ) === $got, 'Alternating ways of hashing each find their own stored dummy.' );
}
keel_lt_assert( 0 === $GLOBALS['keel_lt_calls']['hash'] && array() === $GLOBALS['keel_lt_calls']['writes'], 'Alternating ways of hashing make no hash and write nothing once both are stored.' );

// At most a few are kept, and a WordPress update drops the old version's.
for ( $cost = 13; $cost <= 20; $cost++ ) {
	$GLOBALS['keel_lt_filter']['wp_hash_password_options'] = array( 'cost' => $cost );
	keel_defaults_login_dummy_hash();
}
keel_lt_assert( keel_defaults_login_dummy_hash_slots() === count( get_option( 'keel_login_dummy_hash' )['hashes'] ), 'No more than the slot limit of dummies is stored.' );
$GLOBALS['wp_version'] = '7.3';
keel_defaults_login_dummy_hash();
keel_lt_assert( 1 === count( get_option( 'keel_login_dummy_hash' )['hashes'] ), 'A WordPress update leaves only the new version\'s dummy stored.' );
$GLOBALS['keel_lt_filter'] = array();

// A stored value of the wrong shape (hand-edited, truncated) is replaced.
$good    = keel_defaults_login_dummy_hash_fingerprint();
$damaged = array(
	'not an array',
	array(),
	array( 'hashes' => 'x' ),
	array( 'hashes' => array( $good => 'x' ) ),
	array( 'hashes' => array( $good => array( 'hash' => '' ) ) ),
	array( 'hashes' => array( 'stale' => array( 'hash' => 'x' ) ) ),
	// The right shape and fingerprint, but the hash itself edited: only the checksum catches it.
	array(
		'hashes' => array(
			$good => array(
				'hash' => 'garbage',
				'sum'  => 'not-the-sum',
			),
		),
	),
	array( 'hashes' => array( $good => array( 'hash' => 'garbage' ) ) ),
);
foreach ( $damaged as $bad ) {
	$GLOBALS['keel_lt_store'] = array( 'site:keel_login_dummy_hash' => $bad );
	keel_lt_reset_calls();
	$hash = keel_defaults_login_dummy_hash();
	keel_lt_assert( 1 === $GLOBALS['keel_lt_calls']['hash'] && ! in_array( $hash, array( '', 'x', 'garbage' ), true ), 'A malformed or stale stored value is replaced with a fresh hash.' );
}

// --- Multisite: one network value ---

$GLOBALS['keel_lt_ms']    = true;
$GLOBALS['keel_lt_store'] = array();
keel_lt_reset_calls();
keel_defaults_login_dummy_hash();
keel_lt_assert( array( 'site_option' ) === array_column( $GLOBALS['keel_lt_calls']['writes'], 0 ), 'On multisite the dummy is one network (site) option, not one per site.' );
keel_lt_assert( ! isset( $GLOBALS['keel_lt_store']['site:keel_login_dummy_hash'] ), 'On multisite nothing is written to the current site\'s options.' );
$GLOBALS['keel_lt_ms'] = false;

// --- Accounts whose stored hash is cheaper than the dummy pay for one check more ---

keel_lt_assert( function_exists( 'keel_defaults_login_dummy_floor' ), 'The check_password floor exists.' );

$bcrypt10 = '$wp' . password_hash( 'x', PASSWORD_BCRYPT, array( 'cost' => 4 ) );
$bcrypt10 = str_replace( '$2y$04$', '$2y$10$', $bcrypt10 );
$bcrypt12 = str_replace( '$2y$10$', '$2y$12$', $bcrypt10 );
$bcrypt08 = str_replace( '$2y$10$', '$2y$08$', $bcrypt10 );
$phpass   = '$P$B' . str_repeat( 'a', 30 );
$md5      = md5( 'x' );

keel_lt_assert( true === keel_defaults_login_hash_is_cheaper( $phpass, $bcrypt10 ), 'A phpass hash is cheaper than a bcrypt dummy.' );
keel_lt_assert( true === keel_defaults_login_hash_is_cheaper( $md5, $bcrypt10 ), 'An MD5 hash is cheaper than a bcrypt dummy.' );
keel_lt_assert( true === keel_defaults_login_hash_is_cheaper( $bcrypt08, $bcrypt10 ), 'A lower-cost bcrypt hash is cheaper.' );
keel_lt_assert( false === keel_defaults_login_hash_is_cheaper( $bcrypt10, $bcrypt10 ), 'The same algorithm and cost is not cheaper.' );
keel_lt_assert( false === keel_defaults_login_hash_is_cheaper( $bcrypt12, $bcrypt10 ), 'A costlier hash is not cheaper (nothing on the unknown side can even that out).' );
keel_lt_assert( false === keel_defaults_login_hash_is_cheaper( $phpass, $phpass ), 'Before 6.8, phpass against a phpass dummy is not cheaper.' );

$GLOBALS['keel_lt_store'] = array(
	'site:keel_login_dummy_hash' => array(
		'hashes' => array(
			keel_defaults_login_dummy_hash_fingerprint() => array(
				'hash' => $bcrypt10,
				'wp'   => $GLOBALS['wp_version'],
				'sum'  => keel_defaults_login_dummy_hash_sum( $bcrypt10, keel_defaults_login_dummy_hash_fingerprint() ),
			),
		),
	),
);

$GLOBALS['keel_lt_doing'] = true;
keel_lt_reset_calls();
keel_lt_assert( false === keel_defaults_login_dummy_floor( false, 'guess', $phpass, 7 ), 'The floor returns the result it was given.' );
keel_lt_assert( 1 === count( $GLOBALS['keel_lt_calls']['check'] ) && $bcrypt10 === $GLOBALS['keel_lt_calls']['check'][0][1], 'A failed sign-in to a phpass account on a bcrypt site pays for one dummy check.' );

$floor_cases = array(
	'a successful check'               => array( true, 'guess', $phpass, 7 ),
	'the dummy\'s own check (no user)' => array( false, 'guess', $phpass, '' ),
	'an account with a current hash'   => array( false, 'guess', $bcrypt10, 7 ),
	'an account with a costlier hash'  => array( false, 'guess', $bcrypt12, 7 ),
	'an empty password'                => array( false, '', $phpass, 7 ),
);
foreach ( $floor_cases as $label => $case ) {
	keel_lt_reset_calls();
	$out = keel_defaults_login_dummy_floor( $case[0], $case[1], $case[2], $case[3] );
	keel_lt_assert( $case[0] === $out && 0 === count( $GLOBALS['keel_lt_calls']['check'] ), "Floor, {$label}: result unchanged, no extra check." );
}

// Lower-cost bcrypt gets exactly the missing rounds; imported $2b$ hashes are bcrypt, not legacy.
$b2b10 = str_replace( '$wp$2y$', '$2b$', $bcrypt10 );
$b2b12 = str_replace( '$wp$2y$', '$2b$', $bcrypt12 );
keel_lt_assert( array( 10, 11 ) === keel_defaults_login_hash_padding( $bcrypt10, $bcrypt12 ), 'Cost 10 under a cost-12 dummy gets one hash at cost 10 and one at 11: 2^10 + 2^10 + 2^11 = 2^12.' );
keel_lt_assert( array( 8, 9 ) === keel_defaults_login_hash_padding( $bcrypt08, $bcrypt10 ), 'Cost 8 under a cost-10 dummy gets hashes at costs 8 and 9.' );
keel_lt_assert( array() === keel_defaults_login_hash_padding( $b2b10, $bcrypt10 ), 'An imported $2b$ hash at the dummy\'s cost needs nothing: it is bcrypt, not legacy.' );
keel_lt_assert( array( 10, 11 ) === keel_defaults_login_hash_padding( $b2b10, $bcrypt12 ), 'An imported $2b$ hash at a lower cost gets the missing rounds, not a whole dummy.' );
keel_lt_assert( array() === keel_defaults_login_hash_padding( $b2b12, $bcrypt10 ), 'A costlier $2b$ hash needs nothing.' );
keel_lt_assert( array( 'dummy' ) === keel_defaults_login_hash_padding( $phpass, $bcrypt10 ), 'phpass gets one whole dummy check.' );

// --- An account checked once in a sign-in isn't checked again (logins that are email addresses) ---

$riley = new WP_User( 9 );
keel_defaults_login_failed_reset( null );
$first_pass = keel_defaults_login_skip_repeat_check( $riley, 'guess' );
keel_lt_assert( $riley === $first_pass, 'Before any failed check, the account goes on to its password check.' );
keel_defaults_login_dummy_floor( false, 'guess', $bcrypt10, 9 );
$second = keel_defaults_login_skip_repeat_check( $riley, 'guess' );
keel_lt_assert( $second instanceof WP_Error && 'incorrect_password' === $second->get_error_code(), 'After a failed check, the same account in the same sign-in gets incorrect_password without a second check.' );
keel_lt_assert( false === strpos( $second->get_error_message(), 'riley' ), 'That answer names no account.' );
$u10     = new WP_User( 10 );
$u10_out = keel_defaults_login_skip_repeat_check( $u10, 'guess' );
keel_lt_assert( $u10 === $u10_out, 'A different account is not affected.' );
keel_lt_assert( 'x' === keel_defaults_login_failed_reset( 'x' ), 'The reset passes authenticate\'s value through.' );
$fresh = keel_defaults_login_skip_repeat_check( $riley, 'guess' );
keel_lt_assert( $riley === $fresh, 'A new sign-in starts clean.' );

// A login that is an old email address: found by login, its check fails, then
// core's email lookup finds nobody and returns invalid_email. It has paid already.
keel_defaults_login_failed_reset( null );
keel_defaults_login_dummy_floor( false, 'guess', $bcrypt10, 11 );
keel_lt_reset_calls();
$moved     = new WP_Error( 'invalid_email', 'core message' );
$moved_out = keel_defaults_login_dummy_check( $moved, 'old@example.test', 'guess' );
keel_lt_assert( $moved === $moved_out, 'A login that is an old email address keeps core\'s error.' );
keel_lt_assert( 0 === count( $GLOBALS['keel_lt_calls']['check'] ), 'A real account whose check already failed in this sign-in pays no dummy check on top.' );
keel_defaults_login_failed_reset( null );
keel_lt_reset_calls();
keel_defaults_login_dummy_check( new WP_Error( 'invalid_username', 'x' ), 'nobody', 'guess' );
keel_lt_assert( 1 === count( $GLOBALS['keel_lt_calls']['check'] ), 'The next sign-in in the same request starts clean: an unknown account pays its dummy check.' );

$GLOBALS['keel_lt_doing'] = false;
keel_defaults_login_dummy_floor( false, 'guess', $bcrypt10, 9 );
$outside = keel_defaults_login_skip_repeat_check( $riley, 'guess' );
keel_lt_assert( $riley === $outside, 'Outside authentication, nothing is recorded or skipped.' );
keel_lt_reset_calls();
keel_defaults_login_dummy_floor( false, 'guess', $phpass, 7 );
keel_lt_assert( 0 === count( $GLOBALS['keel_lt_calls']['check'] ), 'Outside authentication (a profile screen, say), the floor does nothing.' );

// --- No hash lives in the code ---

$source = file_get_contents( dirname( __DIR__ ) . '/includes/login-answers.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
keel_lt_assert( 0 === preg_match( '/\$(?:P|H|2[abxy]|wp|argon2i?d?)\$[.\/A-Za-z0-9$=,]{8,}/', $source ), 'No password hash is written into the source: a hard-coded one would be a hash of a password someone knows.' );

if ( $GLOBALS['keel_lt_failures'] > 0 ) {
	fwrite( STDERR, "login-timing: {$GLOBALS['keel_lt_failures']} of {$GLOBALS['keel_lt_count']} assertions failed\n" );
	exit( 1 );
}

echo "login-timing: {$GLOBALS['keel_lt_count']} assertions passed\n";
