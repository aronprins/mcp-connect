<?php
/**
 * Plugin Name:       MCP Connect
 * Plugin URI:        https://github.com/aronprins/mcp-connect
 * Description:       Connect Claude and other AI apps to WordPress through the MCP Adapter. Guided setup, 35 abilities with their own on/off switches, multiple connections with their own access rules, and full control over the adapter's settings.
 * Version:           1.1.1
 * Requires at least: 6.9
 * Requires PHP:      7.4
 * Requires Plugins:  mcp-adapter
 * Author:            Aron & Sharon
 * Author URI:        https://aronandsharon.com
 * Update URI:        https://github.com/aronprins/mcp-connect
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mcp-connect
 * Domain Path:       /languages
 *
 * @package McpConnect
 */

namespace McpConnect;

defined( 'ABSPATH' ) || exit;

const VERSION     = '1.1.1';
const PREFIX      = 'mcp-connect/';
const GITHUB_REPO = 'aronprins/mcp-connect';

define( 'MCP_CONNECT_FILE', __FILE__ );

require_once __DIR__ . '/includes/class-schema.php';
require_once __DIR__ . '/includes/class-helpers.php';
require_once __DIR__ . '/includes/class-settings.php';
require_once __DIR__ . '/includes/class-registry.php';
require_once __DIR__ . '/includes/class-exposure.php';
require_once __DIR__ . '/includes/class-activity-log.php';
require_once __DIR__ . '/includes/class-logins.php';
require_once __DIR__ . '/includes/class-connections.php';
require_once __DIR__ . '/includes/class-adapter-bridge.php';
require_once __DIR__ . '/includes/class-connection.php';
require_once __DIR__ . '/includes/class-actions.php';
require_once __DIR__ . '/includes/class-instructions.php';
require_once __DIR__ . '/includes/class-onboarding.php';
require_once __DIR__ . '/includes/class-admin-page.php';
require_once __DIR__ . '/includes/class-updater.php';
require_once __DIR__ . '/includes/abilities/class-content.php';
require_once __DIR__ . '/includes/abilities/class-media.php';
require_once __DIR__ . '/includes/abilities/class-taxonomies.php';
require_once __DIR__ . '/includes/abilities/class-comments.php';
require_once __DIR__ . '/includes/abilities/class-menus.php';
require_once __DIR__ . '/includes/abilities/class-users.php';
require_once __DIR__ . '/includes/abilities/class-site.php';
require_once __DIR__ . '/includes/abilities/class-extensions.php';
require_once __DIR__ . '/includes/abilities/class-editor.php';

/**
 * Boots the plugin.
 */
function bootstrap() {
	Admin_Page::init();
	Actions::init();
	Connection::init();
	Updater::init();

	if ( ! function_exists( 'wp_register_ability' ) ) {
		add_action(
			'admin_notices',
			static function () {
				echo '<div class="notice notice-error"><p>' . wp_kses_post( __( '<strong>MCP Connect</strong> needs WordPress 6.9 or later (it relies on the Abilities API).', 'mcp-connect' ) ) . '</p></div>';
			}
		);
		return;
	}

	Registry::init();
	Exposure::init();
	Activity_Log::init();
	Connections::init();
	Adapter_Bridge::init();
}
add_action( 'plugins_loaded', __NAMESPACE__ . '\\bootstrap' );

/**
 * Loads translations shipped in the plugin's languages folder.
 *
 * Translations installed in wp-content/languages/plugins take precedence.
 */
function load_translations() {
	// Needed: MCP Connect is distributed through GitHub, not WordPress.org, so WordPress won't fetch language packs for it.
	load_plugin_textdomain( 'mcp-connect', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' ); // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound
}
add_action( 'init', __NAMESPACE__ . '\\load_translations', 0 );

/**
 * Opens the setup screen right after activation.
 */
function on_activate() {
	set_transient( 'mcp_connect_activation_redirect', get_current_user_id(), MINUTE_IN_SECONDS );
}
register_activation_hook( __FILE__, __NAMESPACE__ . '\\on_activate' );
