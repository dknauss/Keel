<?php
/**
 * Conformance checks for readme.txt.
 *
 * The wordpress.org readme is not prose with a header on top: the header is
 * parsed, and a plugin whose `Stable tag` disagrees with its own `Version`
 * ships the wrong code to every existing install. That failure is silent,
 * happens at release, and is exactly the kind of thing a person checks once and
 * then never again.
 *
 * These assertions are about the contract, not the writing. Nothing here says
 * what the description should argue; it says the fields Review parses are
 * present and agree with the plugin, that the sections a user looks for exist,
 * and that the external-services disclosure still names the host, the opt-out
 * and the fail-open behaviour — because that disclosure has drifted three times
 * already, once out of the field help and into here, and it is a review blocker
 * if it goes missing.
 *
 * Run: php tests/readme-spec.php
 *
 * @package keel
 */

// Reading files off disk in a CLI test; wp_remote_get() is for HTTP, not this.
$readme = file_get_contents( dirname( __DIR__ ) . '/readme.txt' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
$plugin = file_get_contents( dirname( __DIR__ ) . '/keel.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

$fail = 0;

/**
 * Assert helper.
 *
 * @param bool   $cond Condition.
 * @param string $msg  Description.
 */
function keel_readme_assert( $cond, $msg ) {
	global $fail;
	if ( ! $cond ) {
		++$fail;
		fwrite( STDERR, "Assertion failed: {$msg}\n" );
	}
}

/**
 * Read a readme header field.
 *
 * @param string $readme Readme contents.
 * @param string $field  Field name.
 * @return string
 */
function keel_readme_field( $readme, $field ) {
	return preg_match( '/^' . preg_quote( $field, '/' ) . ':\s*(.+)$/mi', $readme, $m ) ? trim( $m[1] ) : '';
}

// --- header fields Review parses ---
foreach ( array( 'Contributors', 'Donate link', 'Tags', 'Requires at least', 'Tested up to', 'Requires PHP', 'Stable tag', 'License', 'License URI' ) as $field ) {
	keel_readme_assert( '' !== keel_readme_field( $readme, $field ), "readme.txt has a {$field} header." );
}

/*
 * --- Contributors names an account that exists ---
 *
 * The field is a list of wordpress.org usernames, and the directory resolves
 * each one to a profile: a name that is merely well-formed gets no avatar, no
 * profile link and no plugin listed on the author's page. Keel said `dknauss`,
 * which is the GitHub handle — profiles.wordpress.org/dknauss/ is a 404, while
 * profiles.wordpress.org/dpknauss/ is the real account, and it is what the
 * other plugins from the same author already ship.
 *
 * Pinned to the value rather than to a shape, because the failure this catches
 * is a plausible username that happens to be the wrong one. A test cannot
 * resolve a profile over HTTP, so it holds the answer that was resolved once.
 */
$contributors = array_map( 'trim', explode( ',', keel_readme_field( $readme, 'Contributors' ) ) );

keel_readme_assert(
	in_array( 'dpknauss', $contributors, true ),
	'readme.txt credits dpknauss — the wordpress.org account. The GitHub handle (dknauss) is a different string and resolves to nothing there.'
);

// The donate link is a header the directory renders as a button on the listing.
// Asserted as an absolute URL because a relative one silently renders a dead
// button rather than failing.
$donate = keel_readme_field( $readme, 'Donate link' );

keel_readme_assert(
	1 === preg_match( '#^https?://#', $donate ),
	"readme.txt Donate link is an absolute URL (found \"{$donate}\")."
);

// wordpress.org indexes at most five tags and ignores the rest, so a sixth is
// not a small overrun — it is a tag that silently does nothing.
$tags = array_filter( array_map( 'trim', explode( ',', keel_readme_field( $readme, 'Tags' ) ) ) );
keel_readme_assert( count( $tags ) <= 5, 'readme.txt lists no more than five tags (found ' . count( $tags ) . ').' );

// The one that ships the wrong code if it drifts.
preg_match( '/^\s*\*\s*Version:\s*(.+)$/mi', $plugin, $vm );
$version = isset( $vm[1] ) ? trim( $vm[1] ) : '';
keel_readme_assert( '' !== $version, 'keel.php declares a Version header.' );
$readme_stable = keel_readme_field( $readme, 'Stable tag' );
keel_readme_assert(
	$readme_stable === $version,
	"readme.txt Stable tag ({$readme_stable}) matches the plugin Version ({$version})."
);

/*
 * --- the floors, in both places ---
 *
 * `Requires at least` and `Requires PHP` exist in the plugin header and again in
 * readme.txt, and nothing compared them. They agree today by luck rather than by
 * guard, which is the state the Stable tag assertion above exists to prevent.
 *
 * Which copy matters depends on where the plugin came from. WordPress reads the
 * *header* to decide whether to activate, and wordpress.org reads *readme.txt* to
 * decide whether to offer the plugin and its updates at all. A readme floor lower
 * than the header's therefore offers an update to a site that then cannot run it;
 * a readme floor higher hides the plugin from sites that could. Neither shows up
 * on the install this suite runs on.
 */
foreach ( array( 'Requires at least', 'Requires PHP' ) as $floor ) {
	preg_match( '/^\s*\*\s*' . preg_quote( $floor, '/' ) . ':\s*(.+)$/mi', $plugin, $fm );
	$header_floor = isset( $fm[1] ) ? trim( $fm[1] ) : '';
	$readme_floor = keel_readme_field( $readme, $floor );

	keel_readme_assert( '' !== $header_floor, "keel.php declares a {$floor} header." );
	keel_readme_assert(
		$header_floor === $readme_floor,
		"{$floor} agrees: keel.php says {$header_floor}, readme.txt says {$readme_floor}."
	);
}

// Licence must agree in both places, or the two say different things about the
// same code.
keel_readme_assert(
	false !== strpos( $plugin, keel_readme_field( $readme, 'License' ) ),
	'The licence in readme.txt matches the one in the plugin header.'
);

// The short description is the line under the header block; wordpress.org
// truncates past 150 characters mid-sentence.
$lines = preg_split( '/\R/', $readme );
$short = '';
foreach ( $lines as $i => $line ) {
	if ( $i > 0 && '' !== trim( $line ) && false === strpos( $line, ':' ) && 0 !== strpos( $line, '=' ) ) {
		$short = trim( $line );
		break;
	}
}
keel_readme_assert( '' !== $short, 'readme.txt has a short description.' );
keel_readme_assert( strlen( $short ) <= 150, 'The short description is 150 characters or fewer (found ' . strlen( $short ) . ').' );
keel_readme_assert(
	false !== stripos( $short, 'alert' ),
	// Since 0.11.0 (Dan, 2026-12-01) the short description uses plain words
	// for searchers; the vulnerable-core report and backports lead the
	// Description instead. It still has to promise Keel's alerts.
	'The short description advertises Keel\'s alerts.'
);

// --- sections a reader looks for ---
foreach ( array( 'Description', 'Installation', 'Frequently Asked Questions', 'Changelog', 'Upgrade Notice', 'Support This Plugin' ) as $section ) {
	keel_readme_assert(
		1 === preg_match( '/^==\s*' . preg_quote( $section, '/' ) . '\s*==$/mi', $readme ),
		"readme.txt has a == {$section} == section."
	);
}

// --- the disclosure that blocks review if it goes missing ---
// Named parts, not a word count: each is a separate promise, and losing any one
// of them turns an accurate disclosure into a partial one.
$external = strstr( $readme, '== External services ==' );
$external = $external ? substr( $external, 0, (int) strpos( $external, "\n== ", 4 ) ) : '';
keel_readme_assert( '' !== $external, 'readme.txt has an External services section.' );

// Case-sensitively for the identifiers. The constant and the filter differ only
// by case — KEEL_DISABLE_HIBP against keel_disable_hibp — so a case-insensitive
// search cannot tell them apart, and asserting the constant would pass on the
// filter alone. That is not hypothetical: the first version of this test did
// exactly that and reported the disclosure intact after the constant was removed.
foreach ( array(
	'api.pwnedpasswords.com'     => 'names the host contacted',
	'KEEL_DISABLE_HIBP'          => 'names the opt-out constant',
	'keel_disable_hibp'          => 'names the opt-out filter',
	'haveibeenpwned.com/Privacy' => 'links the operator privacy policy',
) as $needle => $why ) {
	keel_readme_assert(
		false !== strpos( $external, $needle ),
		"The external-services disclosure {$why} ({$needle})."
	);
}

// Prose, so matched case-insensitively — but the fact has to be there.
foreach ( array(
	'first five'  => 'says how much of the hash is sent',
	'unreachable' => 'says what happens when the API cannot be reached',
) as $needle => $why ) {
	keel_readme_assert(
		false !== stripos( $external, $needle ),
		"The external-services disclosure {$why}."
	);
}

/*
 * --- the screenshots exist, and both readmes agree on how many ---
 *
 * README.md now shows the listing screenshots rather than only readme.txt naming
 * them. That is two files referencing the same images with no connection between
 * them, and a broken <img> in a GitHub README is invisible from inside the repo.
 *
 * The numbered captions in readme.txt are what wordpress.org pairs with
 * screenshot-N.png; the README embeds the same files. So assert three things: the
 * files exist, readme.txt captions one per file, and README.md shows one per file.
 */
$shots = glob( dirname( __DIR__ ) . '/.wordpress-org/screenshot-*.png' );
sort( $shots );

keel_readme_assert( count( $shots ) > 0, 'The listing screenshots exist in .wordpress-org/.' );

preg_match( '/^== Screenshots ==(.*?)^== /ms', $readme, $shot_block );
preg_match_all( '/^\d+\.\s+\S/m', isset( $shot_block[1] ) ? $shot_block[1] : '', $captions );

keel_readme_assert(
	count( $captions[0] ) === count( $shots ),
	'readme.txt captions every screenshot: ' . count( $captions[0] ) . ' captions for ' . count( $shots ) . ' files.'
);

$project_readme = file_get_contents( dirname( __DIR__ ) . '/README.md' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

foreach ( $shots as $shot ) {
	$name = basename( $shot );
	keel_readme_assert(
		false !== strpos( $project_readme, '.wordpress-org/' . $name ),
		"README.md shows {$name}, so a screenshot cannot be added to the listing and left off the project page."
	);
}

$contributing   = file_get_contents( dirname( __DIR__ ) . '/CONTRIBUTING.md' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
$expected_range = 'screenshot-1..' . count( $shots ) . '.png';
keel_readme_assert(
	false !== strpos( $contributing, $expected_range ),
	"CONTRIBUTING.md reviews every screenshot ({$expected_range})."
);

/*
 * --- the name, the slug, and the text domain are one decision ---
 *
 * wordpress.org derives the permalink from the plugin name it is submitted
 * under, and then serves language packs as `{slug}-{locale}.mo`. The text
 * domain has to be that same slug or translate.wordpress.org's catalogs are
 * downloaded to a filename nothing ever asks for — the plugin stays in English
 * with no error anywhere to say why.
 *
 * That is three values in three files agreeing by hand: the `=== Name ===`
 * heading here, the `Plugin Name` header in keel.php, and `Text Domain`. The
 * slug is permanent once the directory assigns it, so this is pinned before
 * submission rather than discovered after.
 */
preg_match( '/^===\s*(.+?)\s*===/m', $readme, $rname );
$readme_name = isset( $rname[1] ) ? $rname[1] : '';

preg_match( '/^\s*\*\s*Plugin Name:\s*(.+)$/mi', $plugin, $pname );
$plugin_name = isset( $pname[1] ) ? trim( $pname[1] ) : '';

preg_match( '/^\s*\*\s*Text Domain:\s*(.+)$/mi', $plugin, $pdomain );
$text_domain = isset( $pdomain[1] ) ? trim( $pdomain[1] ) : '';

keel_readme_assert( '' !== $readme_name, 'readme.txt opens with a === Plugin Name === heading.' );
keel_readme_assert( '' !== $plugin_name, 'keel.php declares a Plugin Name header.' );
keel_readme_assert( '' !== $text_domain, 'keel.php declares a Text Domain header.' );

keel_readme_assert(
	$readme_name === $plugin_name,
	"readme.txt is titled \"{$readme_name}\" and keel.php declares \"{$plugin_name}\". The directory reads the name to build the slug, so these cannot differ."
);

// The same derivation wordpress.org applies: lowercase, non-alphanumerics to
// hyphens, collapsed and trimmed.
// Since 0.11.0 the display name carries a subtitle after an en dash (Dan,
// 2026-12-01). The slug was fixed at approval from the part before it, and
// wordpress.org never re-derives it, so only that part must still match.
$base_name = trim( preg_split( '/\s+\x{2013}\s+/u', $plugin_name )[0] );
$slug      = trim( preg_replace( '/-+/', '-', preg_replace( '/[^a-z0-9]+/', '-', strtolower( $base_name ) ) ), '-' );

keel_readme_assert(
	$slug === $text_domain,
	"The plugin name \"{$plugin_name}\" yields the slug \"{$slug}\", but the text domain is \"{$text_domain}\". Language packs are served as {slug}-{locale}.mo, so a mismatch means no translation ever loads."
);

// The catalogs are named for the domain too, and a rename that misses them is
// the same silent failure one directory further down.
$catalogs = array_merge(
	(array) glob( dirname( __DIR__ ) . '/languages/*.po' ),
	(array) glob( dirname( __DIR__ ) . '/languages/*.mo' ),
	(array) glob( dirname( __DIR__ ) . '/languages/*.pot' )
);

foreach ( $catalogs as $catalog ) {
	$base = basename( $catalog );
	keel_readme_assert(
		0 === strpos( $base, $text_domain . '-' ) || $base === $text_domain . '.pot',
		"languages/{$base} is not named for the text domain \"{$text_domain}\", so WordPress will not load it."
	);
}

/*
 * --- wordpress.org's own length limits ---
 *
 * The directory truncates an Upgrade Notice over 300 characters and a short
 * description over 150. Neither is an error anywhere in this repository; both
 * are silently cut on the listing page, so the sentence a user reads ends
 * mid-clause and nothing local ever says so.
 *
 * Plugin Check found the 0.6.0 upgrade notice at 336 characters after this file
 * had already passed it. Checking the readme's structure and not its limits is
 * how a gate agrees with something the directory will reject.
 */
if ( preg_match( '/^== Upgrade Notice ==$(.*?)(?=^== |\z)/ms', $readme, $un ) ) {
	preg_match_all( '/^= ([0-9][^=]*) =\s*\n(.+?)(?=\n\s*\n|\z)/ms', $un[1], $notices, PREG_SET_ORDER );

	foreach ( $notices as $notice ) {
		$version = trim( $notice[1] );
		$body    = trim( preg_replace( '/\s+/', ' ', $notice[2] ) );

		keel_readme_assert(
			strlen( $body ) <= 300,
			sprintf(
				'the %s upgrade notice is %d characters; wordpress.org truncates over 300.',
				$version,
				strlen( $body )
			)
		);
	}
}

if ( preg_match( '/^=== [^=]+ ===\s*\n(.*?)^==/ms', $readme, $head )
	&& preg_match( '/\n\s*\n\s*([^\n]+?)\s*\n\s*\n/s', $head[1], $short )
) {
	$desc = trim( $short[1] );

	keel_readme_assert(
		strlen( $desc ) <= 150,
		sprintf( 'the short description is %d characters; wordpress.org truncates over 150.', strlen( $desc ) )
	);
}

/*
 * The Changelog has a limit too, and it is counted in words: 5,000, split on
 * whitespace over the raw section text (`section-changelog` in the directory's
 * readme parser). Past it the listing shows the section cut mid-entry and the
 * only notice is a warning on the plugin's own page, visible to committers.
 *
 * It grows by one entry per release and nothing else here reads its size, so it
 * crossed the line at 0.6.7 with every check green. When this fails, move the
 * oldest entries to changelog.txt, which stays in the repository (it is not in
 * bin/build-zip.sh's list) and is linked from the section.
 */
if ( preg_match( '/^== Changelog ==$(.*?)(?=^== |\z)/ms', $readme, $cl ) ) {
	$changelog_words = count( preg_split( '/\s+/u', trim( $cl[1] ) ) );

	keel_readme_assert(
		$changelog_words <= 5000,
		sprintf( 'the Changelog section is %d words; wordpress.org truncates over 5,000.', $changelog_words )
	);
}

/*
 * Ceiling guard: "Tested up to" must track the highest WordPress the live matrix
 * actually runs, so the header cannot quietly outrun the evidence for it.
 *
 * The sibling repo added this after its header sat at 6.9 while CI verified 7.0 --
 * an understatement rather than a lie, but the same mechanism produces the
 * overstatement, and only one of those is a claim to a user about a release nobody
 * ran. Keel's header has been correct so far by attention rather than by anything
 * checking it.
 *
 * The versions come from backport-install-matrix.yml, because that is the workflow
 * that installs WordPress and drives the plugin on it. ci.yml is a PHP matrix and
 * establishes nothing about a WordPress release. Every source, target, forward and
 * fresh version counts: a row that starts on 6.4.9, installs 6.4.10 and then
 * upgrades forward to 7.1 has exercised the plugin on all three.
 *
 * A pre-release pin such as 7.2-RC3 counts toward its release line. That is what
 * lets the header be raised ahead of release day, which is when WordPress.org asks
 * for it; once the final release ships, move the pins to it.
 */
$matrix_path = dirname( __DIR__ ) . '/.github/workflows/backport-install-matrix.yml';

keel_readme_assert( is_file( $matrix_path ), 'the live install matrix exists to read a ceiling from.' );

if ( is_file( $matrix_path ) ) {
	$matrix = file_get_contents( $matrix_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

	preg_match_all( "/^\s*(?:source|target|forward|fresh):\s*'([0-9]+\.[0-9]+(?:\.[0-9]+)?)(?:-(?:beta|RC)[0-9]+)?'/m", $matrix, $matrix_versions );

	keel_readme_assert(
		! empty( $matrix_versions[1] ),
		'the live matrix pins WordPress versions this header can be checked against.'
	);

	if ( ! empty( $matrix_versions[1] ) ) {
		$pinned = array_values( array_unique( $matrix_versions[1] ) );
		usort( $pinned, 'version_compare' );
		$highest = end( $pinned );

		// "Tested up to" is a release line, not a patch: 7.1, never 7.1.0.
		$parts   = explode( '.', $highest );
		$ceiling = $parts[0] . '.' . ( isset( $parts[1] ) ? $parts[1] : '0' );

		preg_match( '/^Tested up to:\s*(\S+)\s*$/m', $readme, $tested );
		$claimed = isset( $tested[1] ) ? $tested[1] : '(missing)';

		keel_readme_assert(
			$claimed === $ceiling,
			"'Tested up to' is {$claimed}; the live matrix runs WordPress up to {$ceiling}. "
				. 'Raise the header, or raise the matrix and re-run it.'
		);
	}
}

if ( $fail > 0 ) {
	fwrite( STDERR, "readme spec: {$fail} failed\n" );
	exit( 1 );
}

fwrite( STDOUT, "readme spec: OK\n" );
