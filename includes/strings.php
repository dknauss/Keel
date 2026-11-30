<?php
/**
 * Translatable display strings for the settings schema.
 *
 * Kept separate from schema.php so the structural schema stays free of __() and
 * safe to build at plugins_loaded. Every function here runs only at render time
 * (settings page, Site Health, Help tab) — all post-init — so translations
 * resolve and no early text-domain load is triggered.
 *
 * @package Keel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Per-setting display copy (label, statement, help, choice/range labels).
 *
 * @return array[]
 */
function keel_defaults_strings() {
	return array(
		'restrict_rest_user_discovery'    => array(
			'label'     => __( 'REST User Discovery', 'keel-defaults' ),
			'statement' => __( 'Hide users from anonymous REST requests', 'keel-defaults' ),
			'help'      => __( 'Stops the REST API from listing usernames to logged-out visitors.', 'keel-defaults' ),
		),
		'disable_rest'                    => array(
			'label'     => __( 'REST Authentication', 'keel-defaults' ),
			'statement' => __( 'Require authentication for all REST requests', 'keel-defaults' ),
			'help'      => __( 'Blocks REST requests from logged-out visitors, which can break public blocks, search, and integrations.', 'keel-defaults' ),
		),
		'xmlrpc_allow_pingbacks'          => array(
			'label'     => __( 'XML-RPC Pingbacks', 'keel-defaults' ),
			'statement' => __( 'Accept incoming pingbacks', 'keel-defaults' ),
			'help'      => __( 'Accepts pingbacks sent to this site over XML-RPC.', 'keel-defaults' ),
		),
		'xmlrpc_allow_remote_publishing'  => array(
			'label'     => __( 'XML-RPC Remote Publishing', 'keel-defaults' ),
			'statement' => __( 'Allow remote publishing (blogging apps)', 'keel-defaults' ),
			'help'      => __( 'Lets apps publish and manage content over XML-RPC with a username and password.', 'keel-defaults' ),
		),
		'xmlrpc_allow_multicall'          => array(
			'label'     => __( 'XML-RPC Multicall', 'keel-defaults' ),
			'statement' => __( 'Allow <code>system.multicall</code>', 'keel-defaults' ),
			'help'      => __( 'Accepts XML-RPC requests that bundle several calls into one. Jetpack works without it.', 'keel-defaults' ),
		),
		'block_xmlrpc_endpoint'           => array(
			'label'     => __( 'XML-RPC Endpoint', 'keel-defaults' ),
			'statement' => __( 'Block the endpoint entirely (returns 403)', 'keel-defaults' ),
			'help'      => __( 'Answers every XML-RPC request with 403. This breaks Jetpack’s connection.', 'keel-defaults' ),
		),
		'disable_application_passwords'   => array(
			'label'     => __( 'Application Passwords', 'keel-defaults' ),
			'statement' => __( 'Prohibit application passwords', 'keel-defaults' ),
			'help'      => __( 'Stops anyone from creating or using application passwords for API access.', 'keel-defaults' ),
		),
		'uniform_login_answers'           => array(
			'label'     => __( 'Login Answers', 'keel-defaults' ),
			'statement' => __( 'Answer failed logins and password resets the same whether or not the account exists', 'keel-defaults' ),
			'help'      => __( 'Stops the login and lost-password forms from telling visitors which usernames and email addresses have accounts.', 'keel-defaults' ),
		),
		'require_strong_passwords'        => array(
			'label'     => __( 'Password Strength', 'keel-defaults' ),
			'statement' => __( 'Require strong passwords', 'keel-defaults' ),
			'help'      => __( 'Requires 15 or more characters, not the username or email name, not a common password, and not found in a known breach.', 'keel-defaults' ),
		),
		'password_exempt_roles'           => array(
			'label' => __( 'Password Policy Exemptions', 'keel-defaults' ),
			'help'  => __( 'Roles that skip the length, common-password, and username rules. Breach screening still applies to everyone.', 'keel-defaults' ),
		),
		'protect_public_names'            => array(
			'label'     => __( 'Public Names', 'keel-defaults' ),
			'statement' => __( 'Keep logins and email addresses out of public names', 'keel-defaults' ),
			'help'      => __( 'When an account is saved, a display name, nickname, or author slug that repeats the login or email address is replaced with a safe one.', 'keel-defaults' ),
		),
		'limit_unfiltered_html_to_admins' => array(
			'label'     => __( 'Unfiltered HTML', 'keel-defaults' ),
			'statement' => __( 'Limit raw HTML and JavaScript to Administrators', 'keel-defaults' ),
			'help'      => __( 'Only Administrators can save raw HTML and scripts.', 'keel-defaults' ),
		),
		'remove_version'                  => array(
			'label'     => __( 'Version Fingerprint', 'keel-defaults' ),
			'statement' => __( 'Remove the WordPress version fingerprint', 'keel-defaults' ),
			'help'      => __( 'Removes the WordPress version from the page’s generator tag.', 'keel-defaults' ),
		),
		'security_headers'                => array(
			'label'     => __( 'Security Headers', 'keel-defaults' ),
			'statement' => __( 'Send baseline security headers', 'keel-defaults' ),
			'help'      => __( 'Sends the <code>X-Content-Type-Options</code> and <code>Referrer-Policy</code> headers, without replacing ones already set.', 'keel-defaults' ),
		),
		'frame_options'                   => array(
			'label'   => __( 'Frame Options', 'keel-defaults' ),
			'help'    => __( 'Decides whether other sites can show this one in an iframe.', 'keel-defaults' ),
			'choices' => array(
				'SAMEORIGIN' => __( 'SAMEORIGIN — only this site may frame it', 'keel-defaults' ),
				'DENY'       => __( 'DENY — nobody may frame it', 'keel-defaults' ),
				''           => __( 'Leave unchanged (host/CDN sets it, or the site is embedded elsewhere)', 'keel-defaults' ),
			),
		),
		'disable_ai_connectors'           => array(
			'label'     => __( 'AI Connectors', 'keel-defaults' ),
			'statement' => __( 'Disable AI provider connectors', 'keel-defaults' ),
			'help'      => __( 'Turns off WordPress’s AI provider connectors and the Connectors screen.', 'keel-defaults' ),
		),
		'core_update_policy'              => array(
			'label'   => __( 'Core Auto-Updates', 'keel-defaults' ),
			'help'    => __( 'Chooses which WordPress releases install automatically.', 'keel-defaults' ),
			'choices' => array(
				'minor'   => __( 'Maintenance/security releases only — recommended', 'keel-defaults' ),
				'all'     => __( 'All stable releases', 'keel-defaults' ),
				'manual'  => __( 'No automatic core releases', 'keel-defaults' ),
				'inherit' => __( 'Leave unchanged (WordPress, host, or another plugin decides)', 'keel-defaults' ),
			),
		),
		'plugin_auto_update_policy'       => array(
			'label'   => __( 'Plugin Auto-Updates', 'keel-defaults' ),
			'help'    => __( 'Turns automatic plugin updates on or off for every plugin, or leaves each plugin’s own choice.', 'keel-defaults' ),
			'choices' => array(
				'enabled'  => __( 'Enabled', 'keel-defaults' ),
				'disabled' => __( 'Disabled', 'keel-defaults' ),
				'unset'    => __( 'Leave unchanged (WordPress per-item choices and other filters decide)', 'keel-defaults' ),
			),
		),
		'theme_auto_update_policy'        => array(
			'label'   => __( 'Theme Auto-Updates', 'keel-defaults' ),
			'help'    => __( 'Turns automatic theme updates on or off for every theme, or leaves each theme’s own choice.', 'keel-defaults' ),
			'choices' => array(
				'enabled'  => __( 'Enabled', 'keel-defaults' ),
				'disabled' => __( 'Disabled', 'keel-defaults' ),
				'unset'    => __( 'Leave unchanged (WordPress per-item choices and other filters decide)', 'keel-defaults' ),
			),
		),
		'auto_update_translations'        => array(
			'label'     => __( 'Translations', 'keel-defaults' ),
			'statement' => __( 'Automatically update translation files', 'keel-defaults' ),
			'help'      => __( 'Installs language updates for WordPress, plugins, and themes automatically.', 'keel-defaults' ),
		),
		'disable_comments'                => array(
			'label'     => __( 'Comments', 'keel-defaults' ),
			'statement' => __( 'Disable comments, trackbacks, and pingbacks', 'keel-defaults' ),
			'help'      => __( 'Closes and hides comments everywhere, without deleting any.', 'keel-defaults' ),
		),
		'disable_pingbacks'               => array(
			'label'     => __( 'Pingbacks On New Posts', 'keel-defaults' ),
			'statement' => __( 'Close pingbacks and trackbacks on new posts by default', 'keel-defaults' ),
			'help'      => __( 'New posts start with pingbacks and trackbacks closed.', 'keel-defaults' ),
		),
		'disable_self_pingbacks'          => array(
			'label'     => __( 'Self-Pingbacks', 'keel-defaults' ),
			'statement' => __( 'Disable self-pingbacks', 'keel-defaults' ),
			'help'      => __( 'Stops links between your own posts from sending pingbacks.', 'keel-defaults' ),
		),
		'disable_author_archives'         => array(
			'label'     => __( 'Author Archives', 'keel-defaults' ),
			'statement' => __( 'Disable public author archives', 'keel-defaults' ),
			'help'      => __( 'Answers author archive pages with a 404, so they cannot reveal usernames.', 'keel-defaults' ),
		),
		'redirect_attachment_pages'       => array(
			'label'     => __( 'Attachment Pages', 'keel-defaults' ),
			'statement' => __( 'Redirect attachment pages to the parent post', 'keel-defaults' ),
			'help'      => __( 'Sends attachment pages to the post they belong to, or to the file.', 'keel-defaults' ),
		),
		'disable_random_redirects'        => array(
			'label'     => __( 'Random Post Redirects', 'keel-defaults' ),
			'statement' => __( 'Disable random post redirects', 'keel-defaults' ),
			'help'      => __( 'Turns off the /random/ links WordPress 7.2 adds, which send visitors to a random post.', 'keel-defaults' ),
		),
		'disable_emojis'                  => array(
			'label'     => __( 'Emoji Script', 'keel-defaults' ),
			'statement' => __( 'Disable the emoji detection script', 'keel-defaults' ),
			'help'      => __( 'Removes the emoji detection script and its styles from every page.', 'keel-defaults' ),
		),
		'disable_post_passwords'          => array(
			'label'     => __( 'Post Passwords', 'keel-defaults' ),
			'statement' => __( 'Hide post password protection in the editor', 'keel-defaults' ),
			'help'      => __( 'Hides the Password protected option in the editor.', 'keel-defaults' ),
		),
		'protect_search'                  => array(
			'label'     => __( 'Protected Search Results', 'keel-defaults' ),
			'statement' => __( 'Hide password-protected posts from searches without access', 'keel-defaults' ),
			'help'      => __( 'Keeps password-protected posts out of search results for visitors who cannot read them.', 'keel-defaults' ),
		),
		'hide_shortcode_residue'          => array(
			'label'     => __( 'Broken Shortcodes', 'keel-defaults' ),
			'statement' => __( 'Hide recognizable missing-shortcode markup from readers', 'keel-defaults' ),
			'help'      => __( 'Hides leftover [shortcode] tags from readers when the plugin that handled them is gone.', 'keel-defaults' ),
		),
		'post_revisions_limit'            => array(
			'label'         => __( 'Post Revision Retention', 'keel-defaults' ),
			'unit'          => __( 'revisions', 'keel-defaults' ),
			'unit_singular' => __( 'revision', 'keel-defaults' ),
			'states'        => array(
				'-1' => __( 'Unlimited', 'keel-defaults' ),
				'0'  => __( 'Disabled', 'keel-defaults' ),
			),
			'help'          => __( 'How many revisions to keep for each post. Enter -1 for unlimited or 0 for none.', 'keel-defaults' ),
		),
		'force_classic_editor'            => array(
			'label'     => __( 'Classic Editor', 'keel-defaults' ),
			'statement' => __( 'Use the Classic editor instead of the block editor', 'keel-defaults' ),
			'help'      => __( 'Uses the Classic editor and the classic Widgets screen instead of the block editor.', 'keel-defaults' ),
		),
		'lowercase_upload_filenames'      => array(
			'label'     => __( 'Upload Filenames', 'keel-defaults' ),
			'statement' => __( 'Lowercase new upload filenames', 'keel-defaults' ),
			'help'      => __( 'Lowercases the names of new uploads.', 'keel-defaults' ),
		),
		'media_sizes_panel'               => array(
			'label'     => __( 'Image Sizes', 'keel-defaults' ),
			'statement' => __( 'Show generated image sizes on attachments', 'keel-defaults' ),
			'help'      => __( 'Lists each generated image size on the attachment edit screen.', 'keel-defaults' ),
		),
		'mail_failure_notice'             => array(
			'label'     => __( 'Email Deliverability', 'keel-defaults' ),
			'statement' => __( 'Warn when site email looks broken', 'keel-defaults' ),
			'help'      => __( 'Warns administrators when site email looks broken.', 'keel-defaults' ),
		),
		'suppress_nonproduction_mail'     => array(
			'label'     => __( 'Non-Production Email', 'keel-defaults' ),
			'statement' => __( 'Stop outgoing email unless this is the production site', 'keel-defaults' ),
			'help'      => __( 'Holds back outgoing email on staging, development, and local copies of the site.', 'keel-defaults' ),
		),
		'title_only_admin_search'         => array(
			'label'     => __( 'Admin Search', 'keel-defaults' ),
			'statement' => __( 'Search titles only in admin list tables', 'keel-defaults' ),
			'help'      => __( 'Admin list-table searches match titles only, which is faster on big sites.', 'keel-defaults' ),
		),
		'frontend_admin_bar_behavior'     => array(
			'label'   => __( 'Front-End Admin Bar', 'keel-defaults' ),
			'help'    => __( 'Shows, hides, or auto-hides the site toolbar for logged-in users, except those whose profile has “Show Toolbar when viewing site” turned off.', 'keel-defaults' ),
			'choices' => array(
				''                => __( 'Leave unchanged (WordPress default)', 'keel-defaults' ),
				'hide_non_admins' => __( 'Hide for non-admins', 'keel-defaults' ),
				'hide_all'        => __( 'Hide for everyone', 'keel-defaults' ),
				'auto_hide'       => __( 'Auto-hide, reveal on hover or keyboard focus (desktop)', 'keel-defaults' ),
			),
		),
		'admin_menu_width'                => array(
			'label'  => __( 'Admin Menu Width', 'keel-defaults' ),
			'help'   => __( 'Sets the width of the left admin menu.', 'keel-defaults' ),
			'labels' => array( __( 'Leave unchanged', 'keel-defaults' ), __( '160px (WordPress default)', 'keel-defaults' ), __( '200px', 'keel-defaults' ), __( '240px', 'keel-defaults' ), __( '280px', 'keel-defaults' ), __( '300px', 'keel-defaults' ) ),
		),
		'admin_list_tables'               => array(
			'label'   => __( 'Admin List Tables', 'keel-defaults' ),
			'help'    => __( 'Tidies admin list tables, and can add helper columns such as ID and Modified.', 'keel-defaults' ),
			'choices' => array(
				'unchanged'    => __( 'Leave unchanged', 'keel-defaults' ),
				'tidy'         => __( 'Tidy existing tables', 'keel-defaults' ),
				'tidy_helpers' => __( 'Tidy + helper columns', 'keel-defaults' ),
			),
		),
		'environment_indicator'           => array(
			'label'     => __( 'Environment Indicator', 'keel-defaults' ),
			'statement' => __( 'Show the current environment in the admin bar', 'keel-defaults' ),
			'help'      => __( 'Shows a label in the admin bar naming this site’s environment.', 'keel-defaults' ),
		),
		'environment_override'            => array(
			'label'   => __( 'Environment', 'keel-defaults' ),
			'help'    => __( 'What Keel treats this site as, when <code>WP_ENVIRONMENT_TYPE</code> is wrong.', 'keel-defaults' ),
			'choices' => array(
				'auto'        => __( 'Automatic (WordPress environment type)', 'keel-defaults' ),
				'production'  => __( 'Production', 'keel-defaults' ),
				'staging'     => __( 'Staging', 'keel-defaults' ),
				'development' => __( 'Development', 'keel-defaults' ),
				'local'       => __( 'Local', 'keel-defaults' ),
			),
		),
		'disable_remember_me'             => array(
			'label'     => __( 'Remember Me', 'keel-defaults' ),
			'statement' => __( 'Disable Remember Me and remove the login checkbox', 'keel-defaults' ),
			'help'      => __( 'Removes the Remember Me checkbox from the login form.', 'keel-defaults' ),
		),
		'session_regular_days'            => array(
			'label'         => __( 'Regular Session Length', 'keel-defaults' ),
			'unit'          => __( 'days', 'keel-defaults' ),
			'unit_singular' => __( 'day', 'keel-defaults' ),
			'help'          => __( 'How long a login stays signed in. WordPress’s default is 2 days.', 'keel-defaults' ),
		),
		'remember_me_days'                => array(
			'label'         => __( 'Remember Me Length', 'keel-defaults' ),
			'unit'          => __( 'days', 'keel-defaults' ),
			'unit_singular' => __( 'day', 'keel-defaults' ),
			'help'          => __( 'How long a remembered login stays signed in. WordPress’s default is 14 days.', 'keel-defaults' ),
		),
		'login_logo_behavior'             => array(
			'label'   => __( 'Login Logo', 'keel-defaults' ),
			'help'    => __( 'Keeps, removes, unlinks, or replaces the WordPress logo on the login screen.', 'keel-defaults' ),
			'choices' => array(
				'keep_default' => __( 'Keep the WordPress logo and wordpress.org link (WordPress default)', 'keel-defaults' ),
				'remove_logo'  => __( 'Remove the logo and the wordpress.org link', 'keel-defaults' ),
				'unlink_logo'  => __( 'Keep the logo, drop the wordpress.org link', 'keel-defaults' ),
				'replace_logo' => __( 'Replace the logo with your site logo', 'keel-defaults' ),
			),
		),
		'throttle_heartbeat'              => array(
			'label'     => __( 'Heartbeat API', 'keel-defaults' ),
			'statement' => __( 'Slow background admin polling', 'keel-defaults' ),
			'help'      => __( 'Slows background admin polling, which also slows autosave and post-lock warnings.', 'keel-defaults' ),
		),
	);
}

/**
 * Group (fieldset) titles, in display order.
 *
 * @return string[]
 */
function keel_defaults_group_labels() {
	return array(
		'security'    => __( 'Security and Attack Surface', 'keel-defaults' ),
		'updates'     => __( 'Updates', 'keel-defaults' ),
		'content'     => __( 'Content and Public Surfaces', 'keel-defaults' ),
		'editor'      => __( 'Editor', 'keel-defaults' ),
		'media'       => __( 'Media', 'keel-defaults' ),
		'email'       => __( 'Email', 'keel-defaults' ),
		'ux'          => __( 'Admin and Front-End UX', 'keel-defaults' ),
		'login'       => __( 'Login and Sessions', 'keel-defaults' ),
		'branding'    => __( 'Branding', 'keel-defaults' ),
		'performance' => __( 'Performance', 'keel-defaults' ),
	);
}

/**
 * Section titles for grouped toggles.
 *
 * @return string[]
 */
function keel_defaults_section_labels() {
	return array(
		'rest'   => __( 'REST API', 'keel-defaults' ),
		'xmlrpc' => __( 'XML-RPC', 'keel-defaults' ),
	);
}
