<?php
/**
 * Typography of readme.txt, and its Canadian English copy.
 *
 * - readme.txt prose uses curly quotes and apostrophes, with periods and
 *   commas inside closing quotes. Code spans, link targets, URLs and the
 *   header block are exempt.
 * - docs/readme-en_CA.txt is exactly what bin/readme-en-ca.php makes from
 *   readme.txt, so the two never drift.
 *
 * Run: php tests/readme-en-ca.php
 *
 * @package Keel
 */

require dirname( __DIR__ ) . '/bin/readme-en-ca.php';

$root     = dirname( __DIR__ );
$readme   = file_get_contents( $root . '/readme.txt' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
$failures = 0;
$check    = static function ( $ok, $msg ) use ( &$failures ) {
	if ( ! $ok ) {
		++$failures;
		echo "FAIL {$msg}\n";
	}
};

// Curly quotes in prose.
$body  = substr( $readme, (int) strpos( $readme, '== Description ==' ) );
$prose = preg_replace( '/`[^`\n]*`|\]\([^)\s]*\)|https?:\/\/[^\s)]+/', '', $body );
if ( preg_match_all( '/.{0,30}["\'].{0,30}/u', $prose, $m ) ) {
	foreach ( $m[0] as $hit ) {
		$check( false, 'straight quote in readme.txt prose: ' . trim( $hit ) );
	}
}
if ( preg_match_all( '/.{0,30}\x{201D}[.,].{0,10}/u', $prose, $m ) ) {
	foreach ( $m[0] as $hit ) {
		$check( false, 'period or comma outside a closing quote: ' . trim( $hit ) );
	}
}

// The Canadian copy is current.
$ca = $root . '/docs/readme-en_CA.txt';
$check( is_readable( $ca ), 'docs/readme-en_CA.txt exists' );
$check( is_readable( $ca ) && file_get_contents( $ca ) === keel_readme_en_ca( $readme ), 'docs/readme-en_CA.txt is current; run php bin/readme-en-ca.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

// The conversion itself.
$check( 'behaviour, colour-coded, catalogue, no licence key' === keel_readme_en_ca( 'behavior, color-coded, catalog, no license key' ), 'converts US spellings' );
$check( 'Behaviour' === keel_readme_en_ca( 'Behavior' ), 'keeps a capital' );
$check( 'licensed and licenses' === keel_readme_en_ca( 'licensed and licenses' ), 'leaves the verb license alone' );
$check( 'the Help Center' === keel_readme_en_ca( 'the Help Center' ), 'keeps proper names' );
$check( '`color` and [x](https://e.test/color)' === keel_readme_en_ca( '`color` and [x](https://e.test/color)' ), 'skips code and URLs' );
$check( "License: GPL\n== Description ==\nbehaviour" === keel_readme_en_ca( "License: GPL\n== Description ==\nbehavior" ), 'leaves the header alone' );

if ( $failures ) {
	echo "{$failures} failure(s)\n";
	exit( 1 );
}
echo "readme-en-ca: all checks passed\n";
