<?php
/**
 * Site Health: are WordPress's own security updates blocked, and by whom?
 *
 * Some one-click installers switch WordPress's updater off and say updates are
 * "managed externally". On some hosts nothing then updates the site at all
 * (#389). Keel's Security patch status check only reacts once a patch is
 * missing, so a site that can never update itself looked clean until it fell
 * behind. This check says so up front, names what is doing the blocking, and
 * escalates once the site is actually behind its own release line.
 *
 * Read-only. Keel never edits wp-config.php, a host's files, or another
 * plugin's settings; it reports what it found and where.
 *
 * @package Keel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Base names of the must-use plugins in the must-use directory.
 *
 * Read from the list core loads, not from the files themselves. A host file
 * is identified by its name only; Keel does not open it.
 *
 * @return string[]
 */
function keel_defaults_mu_plugin_basenames() {
	if ( ! function_exists( 'wp_get_mu_plugins' ) ) {
		return array();
	}

	return array_map( 'basename', (array) wp_get_mu_plugins() );
}

/**
 * Whether Installatron's update-blocking must-use plugin is present.
 *
 * Installatron writes `automation-by-installatron.php` into the must-use
 * directory on some hosts (Strato is the documented one). It returns false
 * from every core and translation auto-update filter, and its opt-out is an
 * empty `block-automation-by-installatron.php` beside it.
 *
 * @return bool
 */
function keel_defaults_installatron_blocks_updates() {
	return in_array( 'automation-by-installatron.php', keel_defaults_mu_plugin_basenames(), true );
}

/**
 * A managed host that blocks WordPress's updater because it runs its own.
 *
 * Only hosts whose own documentation says they install WordPress releases
 * themselves. A match turns the warning into information: the block is real,
 * but somebody is still updating the site.
 *
 * @return string Host name, or '' when none is recognised.
 */
function keel_defaults_managed_update_host() {
	$mu = keel_defaults_mu_plugin_basenames();

	if ( in_array( 'gd-system-plugin.php', $mu, true ) ) {
		return 'GoDaddy';
	}

	if ( defined( 'WPE_APIKEY' ) || function_exists( 'is_wpe' ) ) {
		return 'WP Engine';
	}

	if ( defined( 'PANTHEON_ENVIRONMENT' ) ) {
		return 'Pantheon';
	}

	return '';
}

/**
 * Who, other than Keel, has a callback on a hook.
 *
 * Uses the conflict report's attribution, so a plugin, theme or must-use
 * plugin is named the same way everywhere Keel names one. Shared core helpers
 * such as `__return_false` cannot be traced to whoever registered them, and
 * are reported as untraceable rather than guessed at.
 *
 * @param string $hook Hook name.
 * @return array{named:string[],unnamed:bool}
 */
function keel_defaults_hook_owner_names( $hook ) {
	global $wp_filter;

	$owners = array(
		'named'   => array(),
		'unnamed' => false,
	);

	if ( empty( $wp_filter[ $hook ] ) || ! isset( $wp_filter[ $hook ]->callbacks ) ) {
		return $owners;
	}

	$own = keel_defaults_own_plugin_dir();

	foreach ( $wp_filter[ $hook ]->callbacks as $callbacks ) {
		foreach ( (array) $callbacks as $registered ) {
			if ( empty( $registered['function'] ) ) {
				continue;
			}

			$callback = $registered['function'];
			$plugin   = keel_defaults_callback_plugin_dir( $callback );

			if ( '' !== $plugin ) {
				if ( $own !== $plugin ) {
					$owners['named'][] = keel_defaults_plugin_name( $plugin );
				}
				continue;
			}

			$theme = keel_defaults_callback_theme( $callback );

			if ( '' !== $theme ) {
				$owners['named'][] = keel_defaults_plugin_name( KEEL_DEFAULTS_THEME_PREFIX . $theme );
				continue;
			}

			$mu_plugin = keel_defaults_callback_mu_plugin( $callback );

			if ( '' !== $mu_plugin ) {
				$owners['named'][] = keel_defaults_plugin_name( KEEL_DEFAULTS_MU_PLUGIN_PREFIX . $mu_plugin );
				continue;
			}

			$owners['unnamed'] = true;
		}
	}

	$owners['named'] = array_values( array_unique( $owners['named'] ) );

	return $owners;
}

/**
 * Say who is behind a filter, in a short clause.
 *
 * @param string $hook Hook name.
 * @return string Escaped clause, such as " (must-use plugin host.php)", or ''.
 */
function keel_defaults_hook_owner_clause( $hook ) {
	$owners = keel_defaults_hook_owner_names( $hook );

	if ( $owners['named'] ) {
		return ' ' . sprintf(
			/* translators: %s: comma-separated plugin, theme or must-use plugin names. */
			esc_html__( '(from %s)', 'keel-defaults' ),
			esc_html( implode( ', ', $owners['named'] ) )
		);
	}

	// A shared helper such as __return_false carries no trace of who added it.
	// When Installatron's file is present it is the likely source, and saying so
	// is more use than "untraceable", as long as it is worded as likely.
	if ( $owners['unnamed'] && keel_defaults_installatron_blocks_updates() ) {
		return ' ' . sprintf(
			/* translators: %s: Installatron's must-use plugin file name. */
			esc_html__( '(most likely from %s)', 'keel-defaults' ),
			'<code>automation-by-installatron.php</code>'
		);
	}

	if ( $owners['unnamed'] ) {
		return ' ' . esc_html__( '(from code Keel cannot trace to a plugin)', 'keel-defaults' );
	}

	return '';
}

/**
 * The offer to ask core's `auto_update_core` filter about.
 *
 * The cached offer for the branch tip when there is one, because that is the
 * object core will pass. Otherwise a stand-in shaped like a same-line patch,
 * so the question can be asked before any patch is due.
 *
 * @param string $tip Branch tip, or ''.
 * @return object
 */
function keel_defaults_minor_offer_probe( $tip ) {
	if ( '' !== $tip ) {
		$offer = keel_defaults_offer_for_version( $tip );

		if ( is_object( $offer ) ) {
			return $offer;
		}
	}

	$version = keel_defaults_wp_version();
	$parts   = array_map( 'intval', explode( '.', (string) preg_replace( '/-.*/', '', $version ) ) );
	$parts   = array_pad( $parts, 3, 0 );
	$next    = '' !== $tip ? $tip : $parts[0] . '.' . $parts[1] . '.' . ( $parts[2] + 1 );

	return (object) array(
		'response' => 'autoupdate',
		'current'  => $next,
		'version'  => $next,
		'locale'   => function_exists( 'get_locale' ) ? get_locale() : 'en_US',
	);
}

/**
 * Whether the `auto_update_core` filter vetoes a same-line patch.
 *
 * WP_Automatic_Updater::should_update() applies this filter after the
 * allow_*_auto_core_updates decisions, so a plugin that only uses it stops
 * every core update while the policy reads as on. Asked the way core asks it:
 * starting from yes, with the offer core would pass.
 *
 * @param string $tip Branch tip, or ''.
 * @return bool
 */
function keel_defaults_auto_update_core_vetoed( $tip ) {
	// Core's hook, asked deliberately: the point is what the updater will
	// conclude, which a keel_ prefixed hook could not tell us.
	// This filter is documented in wp-admin/includes/class-wp-automatic-updater.php.
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's hook, read deliberately.
	return ! apply_filters( 'auto_update_core', true, keel_defaults_minor_offer_probe( $tip ) );
}

/**
 * Whether something other than Keel's own setting blocks translation updates.
 *
 * Keel's Translations toggle answers this filter too, so a "no" that
 * matches the toggle is the owner's choice and is not reported.
 *
 * @return bool
 */
function keel_defaults_translation_updates_blocked_elsewhere() {
	if ( ! keel_defaults_enabled( 'auto_update_translations' ) ) {
		return false;
	}

	$item = (object) array(
		'type'     => 'core',
		'slug'     => 'default',
		'language' => function_exists( 'get_locale' ) ? get_locale() : 'en_US',
		'version'  => keel_defaults_wp_version(),
	);

	// This filter is documented in wp-admin/includes/class-wp-automatic-updater.php.
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's hook, read deliberately.
	return ! apply_filters( 'auto_update_translation', true, $item );
}

/**
 * Whether WordPress's own "Background updates" Site Health test was removed.
 *
 * Installatron unsets it, which hides the one check WordPress has for this.
 *
 * @return bool|null True when removed, null when the test list can't be read.
 */
function keel_defaults_core_update_test_removed() {
	$file = ABSPATH . 'wp-admin/includes/class-wp-site-health.php';

	if ( ! class_exists( 'WP_Site_Health' ) && is_readable( $file ) ) {
		require_once $file;
	}

	if ( ! class_exists( 'WP_Site_Health' ) || ! method_exists( 'WP_Site_Health', 'get_tests' ) ) {
		return null;
	}

	$tests = WP_Site_Health::get_tests();

	if ( ! is_array( $tests ) ) {
		return null;
	}

	return ! isset( $tests['async']['background_updates'] ) && ! isset( $tests['direct']['background_updates'] );
}

/**
 * Everything stopping same-line WordPress releases from installing by themselves.
 *
 * Built on keel_defaults_minor_update_state(), which already asks core about
 * constants, file access, credentials, version control and recorded failures,
 * and adds the `auto_update_core` veto that state does not cover.
 *
 * `kind` is one of:
 * - `open`    nothing blocks them.
 * - `choice`  only Keel's own Core Auto-Updates setting does. The owner chose it.
 * - `managed` a known managed host blocks them and runs its own updates.
 * - `blocked` something else blocks them.
 *
 * @param string|null $tip Pre-resolved branch tip, or null to resolve it.
 * @return array{kind:string,reasons:string[],behind:bool,tip:string,host:string,installatron:bool,translations:bool}
 */
function keel_defaults_auto_update_block_state( $tip = null ) {
	$tip     = null === $tip ? keel_defaults_branch_tip() : (string) $tip;
	$state   = keel_defaults_minor_update_state( $tip );
	$reasons = array();
	$choice  = false;

	if ( ! $state['policy'] ) {
		switch ( $state['owner'] ) {
			case 'keel':
				$choice = true;
				break;

			case 'constant':
				$reasons[] = __( '<code>WP_AUTO_UPDATE_CORE</code> is set to <code>false</code> in <code>wp-config.php</code>', 'keel-defaults' );
				break;

			case 'filter':
				$reasons[] = __( 'a filter on <code>allow_minor_auto_core_updates</code> turns them off', 'keel-defaults' ) . keel_defaults_hook_owner_clause( 'allow_minor_auto_core_updates' );
				break;

			default:
				$reasons[] = __( 'the <code>auto_update_core_minor</code> option is set to something other than <code>enabled</code>', 'keel-defaults' );
		}
	}

	foreach ( $state['blockers'] as $blocker ) {
		$text = $blocker['text'];

		if ( 'automatic_disabled_filter' === $blocker['code'] ) {
			$text .= keel_defaults_hook_owner_clause( 'automatic_updater_disabled' );
		}

		$reasons[] = $text;
	}

	if ( keel_defaults_auto_update_core_vetoed( $tip ) ) {
		$reasons[] = __( 'a filter on <code>auto_update_core</code> refuses every WordPress update', 'keel-defaults' ) . keel_defaults_hook_owner_clause( 'auto_update_core' );
	}

	$host = keel_defaults_managed_update_host();

	if ( $reasons ) {
		$kind = '' !== $host ? 'managed' : 'blocked';
	} else {
		$kind = $choice ? 'choice' : 'open';
	}

	return array(
		'kind'         => $kind,
		'reasons'      => $reasons,
		'behind'       => '' !== $tip,
		'tip'          => $tip,
		'host'         => $host,
		'installatron' => keel_defaults_installatron_blocks_updates(),
		'translations' => 'blocked' === $kind && keel_defaults_translation_updates_blocked_elsewhere(),
	);
}

/**
 * Report whether WordPress can install its own security releases.
 *
 * Recommended when it can't, before any patch is due, because by the time one
 * is due the site is already exposed. Critical once the site is behind the
 * patched tip of its own release line.
 *
 * @return array Site Health result.
 */
function keel_defaults_site_health_auto_updates() {
	$block  = keel_defaults_auto_update_block_state();
	$result = array(
		'label'       => __( 'WordPress can install security releases on its own', 'keel-defaults' ),
		'status'      => 'good',
		'badge'       => array(
			'label' => __( 'Security', 'keel-defaults' ),
			'color' => 'blue',
		),
		'description' => '<p>' . esc_html__( 'Nothing Keel can see stops WordPress from installing maintenance and security releases for your version by itself.', 'keel-defaults' ) . '</p>',
		'actions'     => '',
		'test'        => 'keel_defaults_auto_updates',
	);
	$kses   = array( 'code' => array() );

	if ( 'choice' === $block['kind'] ) {
		$result['label']       = __( 'You install WordPress security releases yourself', 'keel-defaults' );
		$result['description'] = '<p>' . sprintf(
			/* translators: %s: link to the Core Updates setting. */
			esc_html__( 'Keel’s %s setting is set so that WordPress installs no releases by itself. That is your choice to make. The Security patch status check tells you when a security release is waiting.', 'keel-defaults' ),
			keel_defaults_setting_link( 'core_update_policy', __( 'Core Auto-Updates', 'keel-defaults' ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by keel_defaults_setting_link(), which escapes both halves.
		) . '</p>';

		return $result;
	}

	if ( 'open' === $block['kind'] ) {
		return $result;
	}

	$why = '<p>' . esc_html__( 'What Keel found:', 'keel-defaults' ) . '</p><ul>';
	foreach ( $block['reasons'] as $reason ) {
		$why .= '<li>' . wp_kses( $reason, $kses ) . '</li>';
	}
	$why .= '</ul>';

	$behind = '';
	if ( $block['behind'] ) {
		$behind = '<p><strong>' . sprintf(
			/* translators: 1: running version, 2: patched version on the same line. */
			esc_html__( 'This site runs %1$s, and %2$s is already out.', 'keel-defaults' ),
			'<code>' . esc_html( keel_defaults_wp_version() ) . '</code>',
			'<code>' . esc_html( $block['tip'] ) . '</code>'
		) . '</strong></p>';
	}

	if ( 'managed' === $block['kind'] ) {
		$result['label'] = sprintf(
			/* translators: %s: hosting company, such as GoDaddy. */
			__( '%s installs WordPress updates on this site', 'keel-defaults' ),
			$block['host']
		);
		$result['status']      = $block['behind'] ? 'recommended' : 'good';
		$result['description'] = '<p>' . sprintf(
			/* translators: %s: hosting company, such as GoDaddy. */
			esc_html__( 'WordPress’s own updater is blocked here, which is normal on %s: the host installs WordPress releases on its own schedule. Keel can’t see that schedule. If a release seems late, check your hosting dashboard.', 'keel-defaults' ),
			esc_html( $block['host'] )
		) . '</p>' . $behind . $why;

		return $result;
	}

	$result['label']          = __( 'WordPress can’t install security releases on its own', 'keel-defaults' );
	$result['status']         = $block['behind'] ? 'critical' : 'recommended';
	$result['badge']['color'] = $block['behind'] ? 'red' : 'orange';
	$result['description']    = '<p>' . esc_html__( 'Security fixes ship in maintenance releases. Something on this site stops WordPress from installing those by itself, so each one waits until someone installs it by hand.', 'keel-defaults' ) . '</p>' . $behind . $why;

	if ( $block['installatron'] ) {
		$result['description'] .= '<p>' . sprintf(
			/* translators: 1: Installatron's must-use plugin file name, 2: the opt-out file name. */
			esc_html__( '%1$s comes from Installatron, the installer your host uses. It switches off WordPress’s updates because Installatron says it manages them. Check that automatic updates are turned on for this site in your host’s Installatron panel. To hand updates back to WordPress, Installatron’s own opt-out is an empty file named %2$s in the same folder. Keel doesn’t change host files.', 'keel-defaults' ),
			'<code>automation-by-installatron.php</code>',
			'<code>block-automation-by-installatron.php</code>'
		) . '</p>';
	}

	if ( true === keel_defaults_core_update_test_removed() ) {
		$result['description'] .= '<p>' . esc_html__( 'WordPress’s own Background updates check has also been removed from Site Health, so this is the only place that reports it.', 'keel-defaults' ) . '</p>';
	}

	if ( $block['translations'] ) {
		$result['description'] .= '<p>' . esc_html__( 'Translation updates are blocked too, even though Keel’s Translations setting allows them.', 'keel-defaults' ) . '</p>';
	}

	$result['actions'] = sprintf(
		'<p><a href="%s">%s</a></p>',
		esc_url( network_admin_url( 'update-core.php' ) ),
		esc_html__( 'Go to WordPress Updates', 'keel-defaults' )
	);

	return $result;
}
