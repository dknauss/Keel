<?php
/**
 * Write docs/readme-en_CA.txt, the Canadian English copy of readme.txt.
 *
 * The readme.txt file is the US English original WordPress.org reads. The Canadian copy
 * is what gets entered on translate.wordpress.org for English (Canada): the
 * same text with Canadian spelling (-our, -re, doubled l, catalogue, licence as
 * a noun) and -ize endings kept. Proper names (Help Center) and anything inside
 * code spans or link targets stay as written, and so does the header block,
 * whose field names WordPress.org parses.
 *
 * Run after every readme.txt change:
 *
 *     php bin/readme-en-ca.php          # rewrite docs/readme-en_CA.txt
 *     php bin/readme-en-ca.php --check  # exit 1 if it is out of date
 *
 * tests/readme-en-ca.php runs the check in CI.
 *
 * @package Keel
 */

/**
 * US spellings and their Canadian forms. Whole words, case kept from the
 * first letter. Verbs that Canadian English spells the US way (license,
 * licensed, licenses) are left alone; only "licence" as a noun changes, so
 * it is matched with the noun phrases the readme uses.
 *
 * @return array<string, string>
 */
function keel_readme_en_ca_words() {
	return array(
		'behavior'    => 'behaviour',
		'behaviors'   => 'behaviours',
		'favor'       => 'favour',
		'favorite'    => 'favourite',
		'favorites'   => 'favourites',
		'color'       => 'colour',
		'colors'      => 'colours',
		'colored'     => 'coloured',
		'honor'       => 'honour',
		'neighbor'    => 'neighbour',
		'catalog'     => 'catalogue',
		'catalogs'    => 'catalogues',
		'center'      => 'centre',
		'centers'     => 'centres',
		'canceled'    => 'cancelled',
		'canceling'   => 'cancelling',
		'labeled'     => 'labelled',
		'labeling'    => 'labelling',
		'modeled'     => 'modelled',
		'modeling'    => 'modelling',
		'traveled'    => 'travelled',
		'gray'        => 'grey',
		'defense'     => 'defence',
		'practicing'  => 'practising',
		'license key' => 'licence key',
		'a license'   => 'a licence',
		'the license' => 'the licence',
	);
}

/** Proper names that keep their US spelling. */
function keel_readme_en_ca_keep() {
	return array( 'Help Center' );
}

/**
 * Convert readme.txt text to Canadian spelling.
 *
 * @param string $text Whole readme.txt.
 * @return string
 */
function keel_readme_en_ca( $text ) {
	$at   = strpos( $text, '== Description ==' );
	$head = false === $at ? '' : substr( $text, 0, $at );
	$body = false === $at ? $text : substr( $text, $at );

	$keep  = keel_readme_en_ca_keep();
	$parts = preg_split( '/(`[^`\n]*`|\]\([^)\s]*\)|https?:\/\/[^\s)]+)/', $body, -1, PREG_SPLIT_DELIM_CAPTURE );
	foreach ( $parts as $i => $part ) {
		if ( 1 === $i % 2 ) {
			continue; // Code span, link target or URL.
		}
		foreach ( $keep as $n => $name ) {
			$part = str_replace( $name, "\x01{$n}\x01", $part );
		}
		foreach ( keel_readme_en_ca_words() as $us => $ca ) {
			$part = preg_replace_callback(
				'/\b' . preg_quote( $us, '/' ) . '\b/i',
				static function ( $m ) use ( $ca ) {
					return ctype_upper( $m[0][0] ) ? ucfirst( $ca ) : $ca;
				},
				$part
			);
		}
		foreach ( $keep as $n => $name ) {
			$part = str_replace( "\x01{$n}\x01", $name, $part );
		}
		$parts[ $i ] = $part;
	}
	return $head . implode( '', $parts );
}

if ( 'cli' === PHP_SAPI && isset( $argv[0] ) && realpath( __FILE__ ) === realpath( $argv[0] ) ) {
	$root   = dirname( __DIR__ );
	$source = file_get_contents( $root . '/readme.txt' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	$target = $root . '/docs/readme-en_CA.txt';
	$output = keel_readme_en_ca( $source );

	if ( in_array( '--check', $argv, true ) ) {
		$current = is_readable( $target ) ? file_get_contents( $target ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( $current !== $output ) {
			fwrite( STDERR, "docs/readme-en_CA.txt is out of date. Run: php bin/readme-en-ca.php\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
			exit( 1 );
		}
		echo "docs/readme-en_CA.txt is current.\n";
		exit( 0 );
	}

	file_put_contents( $target, $output ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	echo "Wrote docs/readme-en_CA.txt\n";
}
