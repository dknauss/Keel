---
"keel-defaults": minor
---

Added: a Site Health check, Automatic security releases, warns when something stops WordPress from installing security releases on its own: recommended before a patch is due, critical once the site has fallen behind its release line. It names the cause, such as `WP_AUTO_UPDATE_CORE` in wp-config or the plugin, theme or must-use plugin that filters updates off, and gives hosts that manage updates themselves, such as GoDaddy, WP Engine and Pantheon, information instead of a warning. On multisite it runs on the main site only.
