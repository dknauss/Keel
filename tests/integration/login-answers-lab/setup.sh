#!/bin/bash
set -e
. "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/env.sh"
mkdir -p $LAB/sites $LAB/state
# Instruments are written here, not committed as PHP, so they stay out of the plugin's lint scope.
cat > $LAB/lab-mu.php <<'PHPMU'
<?php
/**
 * Lab instruments for the #378 Login Answers lab. Not shipped.
 * Records counts only: no message bodies, keys, passwords or cookies.
 */
define( 'KEEL_LAB_DIR', getenv( 'KEEL_LA_STATE' ) . '/' . ( defined( 'KEEL_LAB_SITE' ) ? KEEL_LAB_SITE : 'x' ) );
if ( ! is_dir( KEEL_LAB_DIR ) ) { @mkdir( KEEL_LAB_DIR, 0777, true ); }
function keel_lab_flag( $f ) { return file_exists( KEEL_LAB_DIR . '/' . $f ); }
function keel_lab_log( $f, $row ) { file_put_contents( KEEL_LAB_DIR . '/' . $f, wp_json_encode( $row ) . "\n", FILE_APPEND ); }

// Mail capture: recipient count per request; optional failure.
add_filter( 'pre_wp_mail', function ( $return, $atts ) {
	$to = is_array( $atts['to'] ) ? $atts['to'] : explode( ',', (string) $atts['to'] );
	keel_lab_log( 'mail.log', array( 'rid' => isset( $_SERVER['HTTP_X_LAB_RID'] ) ? $_SERVER['HTTP_X_LAB_RID'] : '', 'recipients' => count( array_filter( $to ) ), 'fail' => keel_lab_flag( 'mail-fail' ) ) );
	return keel_lab_flag( 'mail-fail' ) ? false : true;
}, PHP_INT_MAX, 2 );

// P13: what a limiter sees.
add_action( 'wp_login_failed', function ( $username ) {
	keel_lab_log( 'login-failed.log', array( 'rid' => isset( $_SERVER['HTTP_X_LAB_RID'] ) ? $_SERVER['HTTP_X_LAB_RID'] : '', 'username' => $username ) );
} );

// P14: another plugin's lockout from authenticate.
add_filter( 'authenticate', function ( $user ) {
	if ( keel_lab_flag( 'lockout' ) ) {
		return new WP_Error( 'too_many_retries', 'Locked out for 20 minutes.' );
	}
	return $user;
}, 30 );

// P19: reset not allowed for one real account.
add_filter( 'allow_password_reset', function ( $allow, $user_id ) {
	$u = get_userdata( $user_id );
	return ( $u && 'noreset' === $u->user_login ) ? false : $allow;
}, 10, 2 );

// P24: let the timing runner know mail would have gone (no-op otherwise).
// P25 fallback: a third-party form that calls wp_signon() itself.
add_action( 'init', function () {
	if ( isset( $_POST['lab_signon'] ) ) {
		$r = wp_signon( array( 'user_login' => wp_unslash( $_POST['log'] ), 'user_password' => wp_unslash( $_POST['pwd'] ) ) );
		status_header( 200 );
		echo is_wp_error( $r ) ? 'ERR:' . $r->get_error_code() . ':' . wp_strip_all_tags( $r->get_error_message() ) : 'OK';
		exit;
	}
} );

// P30: a nonce minted for the signed-in user, so a denied save can only be the capability check.
add_action( 'init', function () {
	if ( isset( $_GET['lab_nonce'] ) && is_user_logged_in() ) {
		status_header( 200 );
		echo 'NONCE:' . wp_create_nonce( wp_unslash( $_GET['lab_nonce'] ) );
		exit;
	}
} );

// P23: application passwords need HTTPS outside a local environment; the lab is plain HTTP.
add_filter( 'wp_is_application_passwords_available', '__return_true', 5 );
// php -S does not fill PHP_AUTH_USER from a Basic Authorization header; Apache and nginx+FPM setups do.
if ( empty( $_SERVER['PHP_AUTH_USER'] ) && ! empty( $_SERVER['HTTP_AUTHORIZATION'] ) && 0 === stripos( $_SERVER['HTTP_AUTHORIZATION'], 'basic ' ) ) {
	list( $_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'] ) = array_pad( explode( ':', base64_decode( substr( $_SERVER['HTTP_AUTHORIZATION'], 6 ) ), 2 ), 2, '' );
}

// ---- #383 timing lab (docs/review/probes/383-login-timing.md). Counts, statement types and hash
// prefixes only: never a password, a full hash or a query's values.
function keel_lab_rid() { return isset( $_SERVER['HTTP_X_LAB_RID'] ) ? $_SERVER['HTTP_X_LAB_RID'] : ''; }
// The algorithm and cost part of a hash, e.g. "$wp$2y$10$", "$P$B", "$lab$".
function keel_lab_hash_prefix( $hash ) {
	$hash = (string) $hash;
	foreach ( array( '/^\$lab\$/', '/^(\$wp)?\$2[aby]\$\d\d\$/', '/^\$P\$./', '/^\$argon2[a-z]*\$v=\d+\$[^$]*\$/' ) as $re ) {
		if ( preg_match( $re, $hash, $m ) ) { return $m[0]; }
	}
	return 'other:' . strlen( $hash );
}
function keel_lab_fp( $hash ) { return substr( hash( 'sha256', (string) $hash ), 0, 8 ); }

// Hash counter: every password check core (or a replacement below) runs. Switch "check-yes" makes every check pass.
add_filter( 'check_password', function ( $check, $password, $hash, $user_id = '' ) {
	keel_lab_log( 'hash.log', array( 'rid' => keel_lab_rid(), 'kind' => 'check', 'prefix' => keel_lab_hash_prefix( $hash ), 'fp' => keel_lab_fp( $hash ), 'user' => (string) $user_id, 'result' => (bool) $check ) );
	return keel_lab_flag( 'check-yes' ) ? true : $check;
}, PHP_INT_MAX, 4 );

// 6.8+: wp_hash_password() and wp_password_needs_rehash() read these options. Switch "cost12" raises bcrypt's cost.
add_filter( 'wp_hash_password_options', function ( $options ) {
	keel_lab_log( 'hash.log', array( 'rid' => keel_lab_rid(), 'kind' => 'options' ) );
	if ( keel_lab_flag( 'cost12' ) ) { $options['cost'] = 12; }
	return $options;
}, PHP_INT_MAX );

// Write counter: statement type and table of each write, per request.
add_filter( 'query', function ( $q ) {
	if ( preg_match( '/^\s*(INSERT|UPDATE|DELETE|REPLACE)\s+(?:LOW_PRIORITY\s+|IGNORE\s+)*(?:INTO\s+|FROM\s+)?`?([A-Za-z0-9_]+)`?/i', $q, $m ) ) {
		keel_lab_log( 'writes.log', array( 'rid' => keel_lab_rid(), 'op' => strtoupper( $m[1] ), 'table' => $m[2] ) );
	}
	return $q;
} );

// Switch "pluggable": a plugin that replaces both password functions (bcrypt cost 11 behind a "$lab$" prefix).
// Mu-plugins load before pluggable.php, so these win when the switch file exists at load time.
if ( keel_lab_flag( 'pluggable' ) && ! function_exists( 'wp_hash_password' ) ) {
	function wp_hash_password( $password ) {
		keel_lab_log( 'hash.log', array( 'rid' => keel_lab_rid(), 'kind' => 'generate' ) );
		return '$lab$' . password_hash( (string) $password, PASSWORD_BCRYPT, array( 'cost' => 11 ) );
	}
	function wp_check_password( $password, $hash, $user_id = '' ) {
		$password = (string) $password;
		if ( 0 === strpos( $hash, '$lab$' ) ) {
			$check = password_verify( $password, substr( $hash, 5 ) );
		} elseif ( 0 === strpos( $hash, '$wp' ) ) {
			$check = password_verify( base64_encode( hash_hmac( 'sha384', $password, 'wp-sha384', true ) ), substr( $hash, 3 ) );
		} elseif ( 0 === strpos( $hash, '$P$' ) ) {
			require_once ABSPATH . WPINC . '/class-phpass.php';
			$check = ( new PasswordHash( 8, true ) )->CheckPassword( $password, $hash );
		} else {
			$check = password_verify( $password, $hash );
		}
		return apply_filters( 'check_password', $check, $password, $hash, $user_id );
	}
}

// #383 old-email follow-up: several sign-ins in one request. POST lab_multi=1 with log[] and pwd[]; answers, per
// wp_authenticate() call, its error code (or OK) and the checks that ran during it (user ID passed or not, prefix).
add_action( 'init', function () {
	if ( ! isset( $_POST['lab_multi'] ) ) { return; }
	$GLOBALS['keel_lab_multi'] = array();
	add_filter( 'check_password', function ( $check, $password, $hash, $user_id = '' ) {
		$GLOBALS['keel_lab_multi'][] = array( 'user' => '' !== (string) $user_id && '0' !== (string) $user_id, 'prefix' => keel_lab_hash_prefix( $hash ) );
		return $check;
	}, PHP_INT_MAX - 1, 4 );
	$out  = array();
	$logs = (array) wp_unslash( $_POST['log'] );
	$pwds = (array) wp_unslash( $_POST['pwd'] );
	foreach ( $logs as $i => $log ) {
		$GLOBALS['keel_lab_multi'] = array();
		$r     = wp_authenticate( (string) $log, (string) $pwds[ $i ] );
		$out[] = array( 'code' => is_wp_error( $r ) ? $r->get_error_code() : 'OK', 'checks' => $GLOBALS['keel_lab_multi'] );
	}
	status_header( 200 );
	echo wp_json_encode( $out );
	exit;
} );

// The server's own settings, so a timing run can say whether opcache was really on.
add_action( 'init', function () {
	if ( isset( $_GET['lab_ini'] ) ) {
		$st = function_exists( 'opcache_get_status' ) ? @opcache_get_status( false ) : false;
		status_header( 200 );
		echo wp_json_encode( array( 'opcache_enable' => ini_get( 'opcache.enable' ), 'opcache_running' => is_array( $st ) && ! empty( $st['opcache_enabled'] ),
			'php' => PHP_VERSION, 'wp' => get_bloginfo( 'version' ) ) );
		exit;
	}
} );
PHPMU
cat > $LAB/hash-rows.php <<'PHPHR'
<?php
// wp eval-file hash-rows.php [values] -> JSON list of password-hash-shaped strings stored in options tables and sitemeta.
// Users and usermeta are not scanned. "values" adds the hash itself (lab-only, for P7).
global $wpdb;
$re     = '/\$lab\$\$2[aby]\$\d\d\$[.\/A-Za-z0-9]{53}|(\$wp)?\$2[aby]\$\d\d\$[.\/A-Za-z0-9]{53}|\$P\$[.\/A-Za-z0-9]{31}|\$argon2[a-z]*\$v=\d+\$[^$"]*\$[A-Za-z0-9+\/]+\$[A-Za-z0-9+\/]+/';
$tables = array();
if ( is_multisite() ) {
	$tables[] = array( $wpdb->sitemeta, 'meta_key', 'meta_value' );
	foreach ( get_sites( array( 'number' => 0 ) ) as $s ) {
		$tables[] = array( $wpdb->get_blog_prefix( $s->blog_id ) . 'options', 'option_name', 'option_value' );
	}
} else {
	$tables[] = array( $wpdb->options, 'option_name', 'option_value' );
}
$out = array();
foreach ( $tables as $t ) {
	foreach ( (array) $wpdb->get_results( "SELECT {$t[1]} AS k, {$t[2]} AS v FROM {$t[0]}" ) as $row ) {
		if ( preg_match_all( $re, (string) $row->v, $m ) ) {
			foreach ( $m[0] as $h ) {
				$item = array( 'table' => $t[0], 'key' => $row->k, 'prefix' => keel_lab_hash_prefix( $h ), 'fp' => keel_lab_fp( $h ) );
				if ( isset( $GLOBALS['args'][0] ) && 'values' === $GLOBALS['args'][0] ) { $item['value'] = $h; }
				$out[] = $item;
			}
		}
	}
}
echo wp_json_encode( $out ), "\n";
PHPHR
cat > $LAB/hash-tamper.php <<'PHPHT'
<?php
// wp eval-file hash-tamper.php delete|garbage -> removes, or replaces with "garbage", every stored hash-shaped
// value that hash-rows.php finds, wherever it sits (a whole option, or one entry inside an array option).
$mode = $GLOBALS['args'][0];
ob_start();
$GLOBALS['args'] = array( 'values' );
include __DIR__ . '/hash-rows.php';
$rows = json_decode( ob_get_clean(), true );
$walk = function ( $v, $hash ) use ( &$walk, $mode ) {
	if ( is_string( $v ) ) {
		return $v === $hash ? ( 'delete' === $mode ? null : 'garbage' ) : str_replace( $hash, 'garbage', $v );
	}
	if ( is_array( $v ) ) {
		foreach ( $v as $k => $x ) {
			$n = $walk( $x, $hash );
			if ( null === $n ) { unset( $v[ $k ] ); } else { $v[ $k ] = $n; }
		}
	}
	return $v;
};
global $wpdb;
foreach ( $rows as $r ) {
	if ( $r['table'] === $wpdb->sitemeta ) {
		$get = function () use ( $r ) { return get_site_option( $r['key'] ); };
		$set = function ( $v ) use ( $r ) { return null === $v ? delete_site_option( $r['key'] ) : update_site_option( $r['key'], $v ); };
	} else {
		$blog = is_multisite() && preg_match( '/_(\d+)_options$/', $r['table'], $m ) ? (int) $m[1] : get_current_blog_id();
		$get  = function () use ( $r, $blog ) { return get_blog_option( $blog, $r['key'] ); };
		$set  = function ( $v ) use ( $r, $blog ) { return null === $v ? delete_blog_option( $blog, $r['key'] ) : update_blog_option( $blog, $r['key'], $v ); };
		if ( ! is_multisite() ) {
			$get = function () use ( $r ) { return get_option( $r['key'] ); };
			$set = function ( $v ) use ( $r ) { return null === $v ? delete_option( $r['key'] ) : update_option( $r['key'], $v ); };
		}
	}
	$set( $walk( $get(), $r['value'] ) );
	echo $mode, ' ', $r['table'], ' ', $r['key'], "\n";
}
PHPHT
cat > $LAB/set-setting.php <<'PHPSS'
<?php
// wp eval-file set-setting.php key value  -> saves through Keel's own sanitizer as an administrator.
// wp eval-file set-setting.php --network key value|unset -> network policy through keel_defaults_sanitize_network().
$args = $GLOBALS['args'];
$admin = get_users( array( 'role__in' => array( 'administrator' ), 'number' => 1, 'blog_id' => get_current_blog_id() ) );
$super = get_user_by( 'login', 'labadmin' );
wp_set_current_user( $super ? $super->ID : $admin[0]->ID );
do_action( 'admin_init' );
if ( 'network' === $args[0] ) {
	$net    = keel_defaults_network_settings();
	$manage = array_keys( $net );
	$raw    = $net;
	if ( 'unset' === $args[2] ) {
		$manage = array_values( array_diff( $manage, array( $args[1] ) ) );
		unset( $raw[ $args[1] ] );
	} else {
		$manage[]        = $args[1];
		$raw[ $args[1] ] = $args[2];
	}
	update_site_option( KEEL_DEFAULTS_NETWORK_OPTION, keel_defaults_sanitize_network( $raw, array_fill_keys( array_unique( $manage ), '1' ) ) ); // the form posts keel_network_manage[key]=1
	echo wp_json_encode( get_site_option( KEEL_DEFAULTS_NETWORK_OPTION ) ), "\n";
	return;
}
$values = array();
foreach ( keel_defaults_schema() as $key => $field ) {
	$values[ $key ] = keel_defaults_resolve( $key, keel_defaults_stored_settings(), array() );
}
$values[ $args[0] ] = $args[1];
foreach ( $values as $k => $v ) { if ( 'no' === $v ) { unset( $values[ $k ] ); } } // unticked boxes are absent from a form post
update_option( KEEL_DEFAULTS_OPTION, $values );
$stored = get_option( KEEL_DEFAULTS_OPTION );
echo $args[0], '=', isset( $stored[ $args[0] ] ) ? $stored[ $args[0] ] : '(absent)', ' resolved=', keel_defaults_get( $args[0] ), "\n";
PHPSS
cat > $LAB/router.php <<'PHPRT'
<?php
// php -S router: WordPress subdirectory multisite rewrite (same rules as core's .htaccess).
$uri  = parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
$root = $_SERVER['DOCUMENT_ROOT'];
if ( preg_match( '#^/[_0-9a-zA-Z-]+(/wp-(content|admin|includes).*)#', $uri, $m ) && ! file_exists( $root . $uri ) ) {
	$uri = $m[1];
} elseif ( preg_match( '#^/[_0-9a-zA-Z-]+(/.*\.php)$#', $uri, $m ) && ! file_exists( $root . $uri ) ) {
	$uri = $m[1];
}
$file = $root . $uri;
if ( is_dir( $file ) ) { $file = rtrim( $file, '/' ) . '/index.php'; }
if ( is_file( $file ) && ! preg_match( '/\.php$/', $file ) ) { return false; }
if ( ! is_file( $file ) ) { $file = $root . '/index.php'; }
$_SERVER['SCRIPT_FILENAME'] = $file;
$_SERVER['SCRIPT_NAME']     = substr( $file, strlen( $root ) );
$_SERVER['PHP_SELF']        = $_SERVER['SCRIPT_NAME'];
chdir( dirname( $file ) );
require $file;
PHPRT
[ -f $LAB/state/.pw ] || openssl rand -hex 12 > $LAB/state/.pw
PW=$(cat $LAB/state/.pw)
db_start
trap 'db_stop' EXIT
mysql_root() { mariadb --socket=$LAB/mysql.sock -uroot -e "$1"; }
mk_site() { # name tag engine(mysql|sqlite) multisite(0|1)
  local s=$1 tag=$2 eng=$3 ms=$4 d=$LAB/sites/$1
  rm -rf $d; mkdir -p $d
  git -C ${KEEL_LA_WP_GIT:?clone https://github.com/WordPress/WordPress.git and set KEEL_LA_WP_GIT} archive $tag | tar -x -C $d
  mkdir -p $d/wp-content/mu-plugins $d/wp-content/plugins
  cp $LAB/lab-mu.php $d/wp-content/mu-plugins/
  ln -s $KEEL $d/wp-content/plugins/keel-defaults
  if [ $eng = sqlite ]; then
    cp -rL ${KEEL_LA_SQLITE_GIT:-$LAB/dl/sqlite}/packages/plugin-sqlite-database-integration $d/wp-content/plugins/sqlite-database-integration
    sed -e "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$d/wp-content/plugins/sqlite-database-integration#" -e "s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#" $d/wp-content/plugins/sqlite-database-integration/db.copy > $d/wp-content/db.php
  else
    mysql_root "DROP DATABASE IF EXISTS lab_$s; CREATE DATABASE lab_$s;"
  fi
  $WP config create --path=$d --dbname=lab_$s --dbuser=lab --dbpass=lab --dbhost=127.0.0.1:33306 --skip-check --extra-php <<PHP
define( 'WP_ENVIRONMENT_TYPE', 'production' );
define( 'KEEL_LAB_SITE', '$s' );
define( 'WP_HTTP_BLOCK_EXTERNAL', true );
define( 'DISABLE_WP_CRON', true );
PHP
  if [ $ms = 1 ]; then
    $WP core multisite-install --path=$d --url=http://$s.test --title="Lab $s" --admin_user=labadmin --admin_password=$PW --admin_email=admin@example.test --skip-email >/dev/null
  else
    $WP core install --path=$d --url=http://$s.test --title="Lab $s" --admin_user=labadmin --admin_password=$PW --admin_email=admin@example.test --skip-email >/dev/null
  fi
  $WP user create riley riley@example.test --role=author --user_pass=$PW --path=$d >/dev/null
  [ $ms = 1 ] || $WP user create Casey casey@example.test --role=author --user_pass=$PW --path=$d >/dev/null
  $WP user create noreset noreset@example.test --role=author --user_pass=$PW --path=$d >/dev/null
  $WP user create eddy eddy@example.test --role=editor --user_pass=$PW --path=$d >/dev/null
  # #383 I2: a login that is itself an email address (core looks it up as a login, then as an email).
  $WP user create ella@example.test ella@example.test --role=author --user_pass=$PW --path=$d >/dev/null
  # #383 old-email follow-up: a login that is an email address the account no longer holds (signed up as
  # old@example.test, email changed to new@example.test). Inserted directly: multisite refuses such a login.
  LAB_PW=$PW $WP eval '$id = wp_insert_user( array( "user_login" => "old@example.test", "user_email" => "old@example.test", "user_pass" => getenv( "LAB_PW" ), "role" => "author" ) ); global $wpdb; $wpdb->update( $wpdb->users, array( "user_email" => "new@example.test" ), array( "ID" => $id ) ); clean_user_cache( $id );' --path=$d >/dev/null
  if [ $ms = 1 ]; then
    $WP site create --slug=site2 --title="Lab site2" --email=admin@example.test --path=$d --url=http://$s.test >/dev/null
    S2=http://$s.test/site2/
    $WP user set-role riley author --url=$S2 --path=$d >/dev/null 2>&1 || $WP user add-role riley author --url=$S2 --path=$d >/dev/null
    $WP user create siteadmin siteadmin@example.test --role=administrator --user_pass=$PW --url=$S2 --path=$d >/dev/null
    $WP user create netonly netonly@example.test --role=subscriber --user_pass=$PW --path=$d >/dev/null
    $WP user create spammy spammy@example.test --role=subscriber --user_pass=$PW --path=$d >/dev/null
    # P28: a site with its own mapped domain (no path of its own) on the subdirectory network.
    $WP site create --slug=site3 --title="Lab site3" --email=admin@example.test --path=$d --url=http://$s.test >/dev/null
    $WP db query "UPDATE wp_blogs SET domain='mapped.test', path='/' WHERE blog_id=3" --path=$d
    $WP option update home http://mapped.test --url=http://mapped.test --path=$d >/dev/null
    $WP option update siteurl http://mapped.test --url=http://mapped.test --path=$d >/dev/null
    $WP eval '$u=get_user_by("login","spammy"); update_user_status($u->ID,"spam",1); wpmu_signup_user("pendingone","pendingone@example.test",array());' --path=$d >/dev/null
  fi
  echo "site $s ($tag, $eng, ms=$ms) ready"
}
for spec in "$@"; do mk_site $spec; done
# P25: WooCommerce on the s71 site, when KEEL_LA_WOO names an unpacked woocommerce/ folder.
if [ -n "${KEEL_LA_WOO:-}" ] && [ -d $LAB/sites/s71 ]; then
  rm -rf $LAB/sites/s71/wp-content/plugins/woocommerce
  cp -r "$KEEL_LA_WOO" $LAB/sites/s71/wp-content/plugins/woocommerce
  $WP plugin activate woocommerce --path=$LAB/sites/s71 >/dev/null
  $WP wc tool run install_pages --user=labadmin --path=$LAB/sites/s71 >/dev/null
  $WP plugin deactivate woocommerce --path=$LAB/sites/s71 >/dev/null
  echo "woocommerce ready on s71"
fi
