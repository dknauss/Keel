<?php
/**
 * Uniform Login Answers: the login and lost-password forms give one answer
 * whether or not an account exists (#378).
 *
 * Declaration-only: bootstrap.php registers the two callbacks when the setting
 * is on.
 *
 * Core answers an unknown username, an unknown email address and a wrong
 * password for a real account with three different messages, refills the
 * username field only for a real account, and names the account in the
 * wrong-password message. Its lost-password form redirects to "Check your
 * email" for a real account and re-renders with "There is no account with that
 * username or email address" for an unknown one. Either form tells an
 * anonymous visitor which logins exist.
 *
 * Both callbacks act on what wp-login.php is about to show, never on what
 * authentication returns. `wp_signon()` callers (WooCommerce's My Account form,
 * REST Basic auth, XML-RPC) keep core's answers, and `wp_login_failed` still
 * fires once per failure with the submitted username, so a host's or another
 * plugin's limiter counts exactly what it counted before.
 *
 * Response time is covered for sign-in (#383): an unknown account pays for one
 * password-hash check against a stored dummy hash, as a real one does. That
 * callback is on `authenticate`, so unlike the two message callbacks it also
 * evens out `wp_signon()` callers and XML-RPC, whose own messages are left
 * alone.
 *
 * Not covered, and said so in the setting's help and in Site Health:
 * registration, the profile and user-edit screens, the reset-link screens,
 * lost-password response time, attempt limiting, REST application-password
 * auth (it doesn't go through `authenticate`; XML-RPC's does) and third-party
 * login forms' messages.
 *
 * @package Keel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Login error codes that tell an anonymous visitor whether an account exists.
 *
 * `invalid_username` and `invalid_email` say it doesn't; `incorrect_password`
 * says it does and names it. Everything else is left alone: empty fields say
 * nothing about any account, and a lockout, CAPTCHA or two-factor error belongs
 * to the plugin that added it.
 *
 * @return string[]
 */
function keel_defaults_login_account_error_codes() {
	return array( 'invalid_username', 'invalid_email', 'incorrect_password' );
}

/**
 * Lost-password error codes that tell an anonymous visitor whether an account exists.
 *
 * `invalid_email` and `invalidcombo` say it doesn't. `no_password_reset` and
 * `retrieve_password_email_failure` can only happen for a real account, so they
 * say it does.
 *
 * @return string[]
 */
function keel_defaults_lostpassword_account_error_codes() {
	return array( 'invalid_email', 'invalidcombo', 'no_password_reset', 'retrieve_password_email_failure' );
}

/**
 * The one message every failed sign-in gets.
 *
 * Never repeats what was typed. Links to the lost-password form, as core's
 * wrong-password message does.
 *
 * @return string HTML.
 */
function keel_defaults_uniform_login_message() {
	return __( '<strong>Error:</strong> The username, email address or password is incorrect.', 'keel-defaults' ) .
		' <a href="' . esc_url( wp_lostpassword_url() ) . '">' .
		__( 'Lost your password?', 'keel-defaults' ) .
		'</a>';
}

/**
 * Give an unknown account and a wrong password the same login answer.
 *
 * Hooked to `wp_login_errors`, which only wp-login.php applies, just before it
 * renders the form. Each account-revealing error is replaced, in place, by one
 * generic error under core's `incorrect_password` code. The code matters as
 * much as the words: wp-login.php refills the username field, moves focus to
 * the password field and shakes the form by error code, so the shared code
 * makes those the same for every input too.
 *
 * Errors with other codes keep their position, messages and data. A plugin
 * that adds a CAPTCHA error beside core's `invalid_username` still has its own
 * error shown, and the core one beside it no longer differs by account.
 *
 * @param WP_Error|mixed $errors      The errors wp-login.php is about to show.
 * @param string         $redirect_to Unused.
 * @return WP_Error|mixed
 */
function keel_defaults_uniform_login_errors( $errors, $redirect_to = '' ) {
	unset( $redirect_to );

	if ( ! ( $errors instanceof WP_Error ) ) {
		return $errors;
	}

	$codes = $errors->get_error_codes();
	if ( array() === array_intersect( $codes, keel_defaults_login_account_error_codes() ) ) {
		return $errors;
	}

	$uniform = new WP_Error();
	$added   = false;

	foreach ( $codes as $code ) {
		if ( in_array( $code, keel_defaults_login_account_error_codes(), true ) ) {
			if ( ! $added ) {
				$uniform->add( 'incorrect_password', keel_defaults_uniform_login_message() );
				$added = true;
			}
			continue;
		}

		foreach ( $errors->get_error_messages( $code ) as $message ) {
			$uniform->add( $code, $message );
		}

		$data = $errors->get_all_error_data( $code );
		foreach ( $data as $item ) {
			$uniform->add_data( $item, $code );
		}
	}

	return $uniform;
}

/**
 * Strip account-revealing errors from a failed lost-password request.
 *
 * Every account-revealing error is removed from `$errors`, in place. When
 * nothing else is left, the request is answered as a success. When another
 * plugin's error remains (a CAPTCHA, say), the form re-renders with only that
 * error, which an unknown account would have got just the same. An empty field
 * keeps core's "enter a username or email address" error.
 *
 * @param WP_Error $errors The errors wp-login.php is about to show. Modified in place.
 * @return string 'success' to answer as a sent reset link, 'show' to render
 *                what is left, or 'unchanged' when nothing revealed an account.
 */
function keel_defaults_uniform_lostpassword_outcome( WP_Error $errors ) {
	$revealing = array_intersect( $errors->get_error_codes(), keel_defaults_lostpassword_account_error_codes() );
	if ( array() === $revealing ) {
		return 'unchanged';
	}

	foreach ( $revealing as $code ) {
		$errors->remove( $code );
	}

	return $errors->has_errors() ? 'show' : 'success';
}

/**
 * Give an unknown account the same lost-password answer as a real one.
 *
 * Hooked to `lost_password`, which wp-login.php fires after `retrieve_password()`
 * has failed and before it renders the form. Nothing runs twice: the request
 * has already been handled once, by core, and mailed a reset link if there was
 * an account to mail. On a success outcome the visitor is sent where a
 * successful request goes, through the same `redirect_to` handling and
 * `wp_safe_redirect()` core uses there.
 *
 * A GET request (the form itself, or a reset-link error) is left alone.
 *
 * @param WP_Error|mixed $errors The errors wp-login.php is about to show.
 * @return void
 */
function keel_defaults_uniform_lostpassword( $errors ) {
	if ( ! ( $errors instanceof WP_Error ) || ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
		return;
	}

	if ( 'success' !== keel_defaults_uniform_lostpassword_outcome( $errors ) ) {
		return;
	}

	// Core's success branch, word for word, so every input lands in the same place.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- read exactly as core's success branch reads it, so the two cannot differ; wp_safe_redirect() validates it.
	$redirect_to = ! empty( $_REQUEST['redirect_to'] ) ? $_REQUEST['redirect_to'] : 'wp-login.php?checkemail=confirm';
	wp_safe_redirect( $redirect_to );
	exit;
}
/**
 * The name of the option that holds the dummy password hashes.
 *
 * Stored as a network (site) option on multisite, because the users table, and
 * so every login, is shared by the whole network; as a plain option, not
 * autoloaded, on a single site. It is read only on failed sign-ins, so it stays
 * out of every other page load.
 *
 * @return string
 */
function keel_defaults_login_dummy_hash_option() {
	return 'keel_login_dummy_hash';
}

/**
 * How many dummies, one per way of hashing, are kept at once.
 *
 * More than one, because the way of hashing can differ inside one install at
 * the same moment: a plugin active on some sites of a network and not others
 * can replace `wp_hash_password()` or filter its cost, and before 6.8 core sets
 * `$wp_hasher` the first time a request checks a password. With one stored
 * value, failed sign-ins alternating between two of those would remake the hash
 * and rewrite the option on every request. With a few, each finds its own.
 *
 * @return int
 */
function keel_defaults_login_dummy_hash_slots() {
	return 4;
}

/**
 * What the dummy hash depends on: how this request hashes passwords.
 *
 * Every input is cheap to read, so this runs on every failed sign-in without
 * making a hash itself: the WordPress version (an update or downgrade can move
 * between phpass and bcrypt), the file that defines the pluggable
 * `wp_hash_password()` (a plugin that replaces it), relative to the install so
 * a release-directory deploy or a second server doesn't count as a change, the
 * 6.8+ algorithm and cost filters, a legacy `$wp_hasher`, and PHP's own
 * version and default costs (PHP 8.4 raised bcrypt's default from 10 to 12).
 *
 * Deliberately not `wp_password_needs_rehash()`: a plugin that replaces
 * `wp_hash_password()` without replacing it gets "needs rehash" for every hash,
 * which would remake the dummy on every failed sign-in.
 *
 * Not seen: a replacement that reads its cost from its own setting. Its dummy
 * keeps the cost it was made with until one of the inputs above changes.
 *
 * @return string
 */
function keel_defaults_login_dummy_hash_fingerprint() {
	global $wp_version, $wp_hasher;

	$algorithm = apply_filters( 'wp_hash_password_algorithm', defined( 'PASSWORD_BCRYPT' ) ? PASSWORD_BCRYPT : '2y' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's own filter (6.8+), read to follow the site's hashing.
	$options   = apply_filters( 'wp_hash_password_options', array(), $algorithm ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's own filter (6.8+).

	$source = '';
	if ( function_exists( 'wp_hash_password' ) ) {
		$reflection = new ReflectionFunction( 'wp_hash_password' );
		$source     = str_replace( '\\', '/', (string) $reflection->getFileName() );
		foreach ( array( defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR : '', defined( 'ABSPATH' ) ? ABSPATH : '' ) as $root ) {
			$root = rtrim( str_replace( '\\', '/', (string) $root ), '/' );
			if ( '' !== $root && 0 === strpos( $source, $root . '/' ) ) {
				$source = substr( $source, strlen( $root ) );
				break;
			}
		}
	}

	return md5(
		wp_json_encode(
			array(
				(string) $wp_version,
				$source,
				$algorithm,
				$options,
				is_object( $wp_hasher ) ? get_class( $wp_hasher ) : '',
				// PHP's own defaults: PHP 8.4 raised bcrypt's default cost from 10
				// to 12, and servers sharing one database can run different PHPs.
				PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
				defined( 'PASSWORD_BCRYPT_DEFAULT_COST' ) ? (int) constant( 'PASSWORD_BCRYPT_DEFAULT_COST' ) : 0,
				defined( 'PASSWORD_ARGON2_DEFAULT_MEMORY_COST' ) ? (int) PASSWORD_ARGON2_DEFAULT_MEMORY_COST : 0,
				defined( 'PASSWORD_ARGON2_DEFAULT_TIME_COST' ) ? (int) PASSWORD_ARGON2_DEFAULT_TIME_COST : 0,
			)
		)
	);
}

/**
 * A keyed checksum over one stored dummy, so a damaged one is noticed.
 *
 * The fingerprint says whether a dummy matches how the site hashes; this says
 * whether the stored hash is the one Keel made. A truncated or hand-edited value
 * (say, the word "garbage") would otherwise be checked as is and cost nothing,
 * bringing the gap back. `wp_hash()` is an HMAC keyed with the site's salts:
 * cheap, and not something a database edit can reproduce. If the salts change,
 * the dummy is simply made once more.
 *
 * @param string $hash        The stored dummy hash.
 * @param string $fingerprint Its fingerprint.
 * @return string
 */
function keel_defaults_login_dummy_hash_sum( $hash, $fingerprint ) {
	return wp_hash( $hash . '|' . $fingerprint );
}

/**
 * The dummy password hash for how this request hashes passwords.
 *
 * Made with the site's own `wp_hash_password()` from a random password nobody
 * knows, once per way of hashing, and stored, so it costs what a real account's
 * hash costs on this site: phpass before 6.8, bcrypt from 6.8, or whatever a
 * plugin's replacement makes. It is never written into the code, where it would
 * be a hash of a password anyone could read.
 *
 * Stored as up to keel_defaults_login_dummy_hash_slots() entries keyed by
 * fingerprint. Making one drops every entry made under another WordPress
 * version (an update never flips back and forth) and then the oldest, beyond
 * the limit. An entry that is malformed or fails its checksum is remade.
 *
 * @return string
 */
function keel_defaults_login_dummy_hash() {
	global $wp_version;

	$option      = keel_defaults_login_dummy_hash_option();
	$fingerprint = keel_defaults_login_dummy_hash_fingerprint();
	$stored      = is_multisite() ? get_site_option( $option ) : get_option( $option );
	$entries     = ( is_array( $stored ) && isset( $stored['hashes'] ) && is_array( $stored['hashes'] ) ) ? $stored['hashes'] : array();
	$entry       = $entries[ $fingerprint ] ?? null;

	if (
		is_array( $entry )
		&& isset( $entry['hash'], $entry['sum'] )
		&& is_string( $entry['hash'] ) && '' !== $entry['hash']
		&& is_string( $entry['sum'] )
		&& hash_equals( keel_defaults_login_dummy_hash_sum( $entry['hash'], $fingerprint ), $entry['sum'] )
	) {
		return $entry['hash'];
	}

	$hash = wp_hash_password( wp_generate_password( 64, true, true ) );

	$kept = array();
	foreach ( $entries as $key => $other ) {
		if ( $key !== $fingerprint && is_array( $other ) && ( $other['wp'] ?? null ) === (string) $wp_version ) {
			$kept[ $key ] = $other;
		}
	}
	$kept[ $fingerprint ] = array(
		'hash' => $hash,
		'wp'   => (string) $wp_version,
		'sum'  => keel_defaults_login_dummy_hash_sum( $hash, $fingerprint ),
	);
	$kept                 = array_slice( $kept, -keel_defaults_login_dummy_hash_slots(), null, true );

	$value = array( 'hashes' => $kept );
	if ( is_multisite() ) {
		update_site_option( $option, $value );
	} else {
		update_option( $option, $value, false );
	}

	return $hash;
}

/**
 * Make an unknown account cost one password check, as a real one does.
 *
 * Hooked to `authenticate` after core's username and email callbacks
 * (priority 20). Acts only when they found no account and a password was
 * submitted: it checks that password against the dummy hash, ignores the
 * outcome, and returns core's error untouched, so the answer, the
 * `wp_login_failed` call and any limiter's count are exactly what they were.
 *
 * A real account with a wrong password has already paid for its check, and
 * gets nothing extra here (see keel_defaults_login_dummy_floor() for accounts
 * whose stored hash is cheaper). So does every success, every empty field (core
 * answers those before hashing, for real and unknown accounts alike), and every
 * error another plugin returned.
 *
 * Nor does a real account whose check already failed in this sign-in. A login
 * that is an email address no account holds as its email (someone signed up as
 * old@example.test and later changed their email) is found by login, fails its
 * check, and is then looked up by email, which finds nothing and replaces the
 * error with `invalid_email`. That account has already paid; a dummy check on
 * top would make it take twice as long as an unknown account.
 *
 * The first failed sign-in after the way of hashing changes also makes and
 * stores the dummy, once (see keel_defaults_login_dummy_hash()).
 *
 * @param WP_User|WP_Error|null $user     What authentication has decided so far.
 * @param string                $username Submitted username or email. Unused.
 * @param string|mixed          $password Submitted password.
 * @return WP_User|WP_Error|null `$user`, unchanged.
 */
function keel_defaults_login_dummy_check( $user, $username = '', $password = '' ) {
	unset( $username );

	if ( ! ( $user instanceof WP_Error ) || ! is_string( $password ) || '' === $password ) {
		return $user;
	}

	if ( ! in_array( $user->get_error_code(), array( 'invalid_username', 'invalid_email' ), true ) ) {
		return $user;
	}

	if ( array() !== keel_defaults_login_failed_users() ) {
		return $user;
	}

	wp_check_password( $password, keel_defaults_login_dummy_hash() );

	return $user;
}

/**
 * What a stored hash costs to check, as far as can be told from the hash.
 *
 * Core's 6.8+ hashes carry a `$wp` prefix in front of a standard bcrypt hash;
 * it is set aside first. Every bcrypt variant (`$2a$`, `$2b$`, `$2x$`, `$2y$`)
 * is read as bcrypt with its cost, because PHP's password_get_info() knows only
 * `$2y$` and would call an imported `$2b$` hash unknown. Argon2 goes through
 * password_get_info(). phpass (`$P$`) and plain MD5 hashes read as null.
 *
 * @param string $hash A stored password hash.
 * @return array{algo: string|null, options: array<string, int>}
 */
function keel_defaults_login_hash_cost( $hash ) {
	$hash = (string) $hash;
	if ( 0 === strpos( $hash, '$wp$' ) ) {
		$hash = substr( $hash, 3 );
	}

	if ( preg_match( '/^\$2[abxy]\$(\d{2})\$/', $hash, $m ) ) {
		return array(
			'algo'    => '2y',
			'options' => array( 'cost' => (int) $m[1] ),
		);
	}

	$info = password_get_info( $hash );

	return array(
		'algo'    => isset( $info['algo'] ) && '' !== (string) $info['algo'] && 0 !== $info['algo'] ? (string) $info['algo'] : null,
		'options' => isset( $info['options'] ) && is_array( $info['options'] ) ? $info['options'] : array(),
	);
}

/**
 * The extra work that brings a failed check of a real account up to the
 * dummy's cost.
 *
 * - `array( 'dummy' )`: a phpass or MD5 hash when the dummy is a PHP password
 *   hash. One dummy check on top of the cheap real one; it overshoots by the
 *   real check's millisecond or so.
 * - a list of bcrypt costs: a bcrypt hash at cost c under a bcrypt dummy at
 *   cost d > c. One bcrypt hash at each cost c … d−1 adds 2^d − 2^c rounds, so
 *   the total is exactly the dummy's 2^d.
 * - `array()`: nothing to add. The same kind and cost; a hash that costs more
 *   than the dummy (nothing on the unknown side can even that out); or two
 *   different PHP algorithms, whose costs can't be compared from the hash.
 *
 * @param string $stored The account's stored hash.
 * @param string $dummy  The dummy hash.
 * @return array<int, int|string>
 */
function keel_defaults_login_hash_padding( $stored, $dummy ) {
	$real = keel_defaults_login_hash_cost( $stored );
	$fake = keel_defaults_login_hash_cost( $dummy );

	if ( null === $fake['algo'] ) {
		return array();
	}
	if ( null === $real['algo'] ) {
		return array( 'dummy' );
	}
	if ( $real['algo'] !== $fake['algo'] ) {
		return array();
	}

	if ( '2y' === $fake['algo'] && isset( $real['options']['cost'], $fake['options']['cost'] ) ) {
		$from = max( 4, (int) $real['options']['cost'] );
		$to   = (int) $fake['options']['cost'];
		return $from < $to ? range( $from, $to - 1 ) : array();
	}

	return array();
}

/**
 * Whether a real account's stored hash is cheaper to check than the dummy.
 *
 * @param string $stored The account's stored hash.
 * @param string $dummy  The dummy hash.
 * @return bool
 */
function keel_defaults_login_hash_is_cheaper( $stored, $dummy ) {
	return array() !== keel_defaults_login_hash_padding( $stored, $dummy );
}

/**
 * The accounts whose password check has already failed in this sign-in.
 *
 * Kept only for the length of one `authenticate` run: cleared at its start by
 * keel_defaults_login_failed_reset(), so a second sign-in in the same request
 * (a plugin calling wp_authenticate() twice) starts clean.
 *
 * @param int|null $add   An account ID to record, or null to only read.
 * @param bool     $reset True to forget every recorded ID.
 * @return array<int, true>
 */
function keel_defaults_login_failed_users( $add = null, $reset = false ) {
	static $failed = array();

	if ( $reset ) {
		$failed = array();
	}
	if ( null !== $add ) {
		$failed[ (int) $add ] = true;
	}

	return $failed;
}

/**
 * Forget the accounts recorded by the last sign-in.
 *
 * Hooked to `authenticate` at priority 0, before any account is looked up.
 *
 * @param WP_User|WP_Error|null $user Passed through.
 * @return WP_User|WP_Error|null `$user`, unchanged.
 */
function keel_defaults_login_failed_reset( $user ) {
	keel_defaults_login_failed_users( null, true );
	return $user;
}

/**
 * Make a failed sign-in to an account with an older, cheaper hash cost what
 * the dummy costs.
 *
 * Core rehashes a password only when its owner signs in. So after the 6.8
 * update every account nobody has signed in to since still holds a phpass
 * hash, checked in about a millisecond, while an unknown account now pays for
 * a bcrypt check. Without this, the dummy would make dormant accounts, the ones
 * an attacker most wants to find, stand out. The same goes for a bcrypt hash
 * made before the site, or PHP, raised its cost: it gets exactly the missing
 * rounds (keel_defaults_login_hash_padding()).
 *
 * Hooked to `check_password` and acts only while `authenticate` runs, only on a
 * failed check of a real account (core passes its user ID; the dummy's own
 * check passes none, so this can't recurse). It also records the account, so
 * keel_defaults_login_skip_repeat_check() can spare it a second check. It
 * returns the result it was given.
 *
 * @param bool       $check    Whether the password matched.
 * @param string     $password The submitted password.
 * @param string     $hash     The account's stored hash.
 * @param string|int $user_id  The account's ID, or '' for no account.
 * @return bool `$check`, unchanged.
 */
function keel_defaults_login_dummy_floor( $check, $password = '', $hash = '', $user_id = '' ) {
	if ( $check || empty( $user_id ) || ! is_string( $password ) || '' === $password || ! doing_filter( 'authenticate' ) ) {
		return $check;
	}

	keel_defaults_login_failed_users( (int) $user_id );

	$dummy = keel_defaults_login_dummy_hash();
	foreach ( keel_defaults_login_hash_padding( (string) $hash, $dummy ) as $pad ) {
		if ( 'dummy' === $pad ) {
			wp_check_password( $password, $dummy );
		} else {
			password_hash( bin2hex( random_bytes( 16 ) ), PASSWORD_BCRYPT, array( 'cost' => (int) $pad ) );
		}
	}

	return $check;
}

/**
 * Don't check the same account's password twice in one sign-in.
 *
 * When a login is itself an email address, core looks it up twice: first by
 * login, which finds the account and fails the password, then by email, which
 * finds the same account and checks the same password again. Such an account
 * cost two hash checks while an unknown email cost one, so sites with
 * email-address logins could still be told apart.
 *
 * Hooked to `wp_authenticate_user`, which both of core's callbacks apply just
 * before they check the password. When this sign-in has already failed a check
 * for this account, it answers with the same `incorrect_password` error code
 * straight away, and Keel's one message. On a `wp_signon()` form
 * (WooCommerce's, say), that message replaces core's "The password you entered
 * for the email address … is incorrect", which would have named the address.
 *
 * @param WP_User|WP_Error $user     The account found, or an error.
 * @param string           $password Unused.
 * @return WP_User|WP_Error
 */
function keel_defaults_login_skip_repeat_check( $user, $password = '' ) {
	unset( $password );

	if ( ! ( $user instanceof WP_User ) || ! doing_filter( 'authenticate' ) ) {
		return $user;
	}

	if ( isset( keel_defaults_login_failed_users()[ (int) $user->ID ] ) ) {
		return new WP_Error( 'incorrect_password', keel_defaults_uniform_login_message() );
	}

	return $user;
}
