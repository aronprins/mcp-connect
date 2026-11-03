<?php
/**
 * Plugins and themes.
 *
 * @package McpConnect
 */

namespace McpConnect\Abilities;

use McpConnect\Helpers;
use McpConnect\Schema;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin and theme abilities.
 */
class Extensions {

	/**
	 * Definitions of the plugin and theme abilities.
	 */
	public static function definitions(): array {
		$plugin_input = Schema::object(
			array( 'plugin' => Schema::str( __( 'Plugin file as returned by list-plugins, e.g. "akismet/akismet.php".', 'mcp-connect' ) ) ),
			array( 'plugin' )
		);

		return array(
			array(
				'slug'        => 'list-plugins',
				'label'       => __( 'List plugins', 'mcp-connect' ),
				'description' => __( 'Lists installed plugins with version, active state and available updates.', 'mcp-connect' ),
				'permission'  => static function () {
					return current_user_can( 'activate_plugins' );
				},
				'execute'     => array( __CLASS__, 'list_plugins' ),
			),
			array(
				'slug'        => 'activate-plugin',
				'label'       => __( 'Activate plugin', 'mcp-connect' ),
				'description' => __( 'Activates an installed plugin.', 'mcp-connect' ),
				'type'        => 'write',
				'input'       => $plugin_input,
				'permission'  => static function ( $input = null ) {
					$input = (array) $input;
					return current_user_can( 'activate_plugin', (string) ( $input['plugin'] ?? '' ) );
				},
				'execute'     => array( __CLASS__, 'activate_plugin' ),
			),
			array(
				'slug'        => 'deactivate-plugin',
				'label'       => __( 'Deactivate plugin', 'mcp-connect' ),
				'description' => __( 'Deactivates an active plugin. MCP Connect and the MCP Adapter cannot be deactivated this way.', 'mcp-connect' ),
				'type'        => 'delete',
				'input'       => $plugin_input,
				'permission'  => static function ( $input = null ) {
					$input = (array) $input;
					return current_user_can( 'deactivate_plugin', (string) ( $input['plugin'] ?? '' ) );
				},
				'execute'     => array( __CLASS__, 'deactivate_plugin' ),
			),
			array(
				'slug'        => 'list-themes',
				'label'       => __( 'List themes', 'mcp-connect' ),
				'description' => __( 'Lists installed themes and shows which one is active.', 'mcp-connect' ),
				'permission'  => static function () {
					return current_user_can( 'switch_themes' );
				},
				'execute'     => array( __CLASS__, 'list_themes' ),
			),
		);
	}

	/**
	 * Ability callback: lists installed plugins.
	 */
	public static function list_plugins() {
		Helpers::require_admin( 'plugin.php' );
		$updates = get_site_transient( 'update_plugins' );
		$items   = array();
		foreach ( get_plugins() as $file => $plugin ) {
			$items[] = array(
				'plugin'           => $file,
				'name'             => $plugin['Name'],
				'version'          => $plugin['Version'],
				'author'           => wp_strip_all_tags( $plugin['Author'] ),
				'description'      => wp_strip_all_tags( $plugin['Description'] ),
				'active'           => is_plugin_active( $file ),
				'update_available' => isset( $updates->response[ $file ] ) ? $updates->response[ $file ]->new_version : null,
			);
		}
		return array( 'plugins' => $items );
	}

	/**
	 * Confirms the plugin file exists.
	 *
	 * @param mixed $plugin Plugin file.
	 * @return string|WP_Error
	 */
	private static function plugin_file( $plugin ) {
		Helpers::require_admin( 'plugin.php' );
		$plugin = (string) $plugin;
		if ( ! array_key_exists( $plugin, get_plugins() ) ) {
			return new WP_Error(
				'not_found',
				sprintf(
					/* translators: %s: plugin file, e.g. akismet/akismet.php. */
					__( 'Plugin "%s" is not installed. Use list-plugins for the exact file name.', 'mcp-connect' ),
					$plugin
				)
			);
		}
		return $plugin;
	}

	/**
	 * Ability callback: activates an installed plugin.
	 *
	 * @param mixed $input Ability input.
	 */
	public static function activate_plugin( $input = null ) {
		$input  = (array) $input;
		$plugin = self::plugin_file( $input['plugin'] ?? '' );
		if ( is_wp_error( $plugin ) ) {
			return $plugin;
		}
		if ( is_plugin_active( $plugin ) ) {
			return array(
				'plugin' => $plugin,
				'active' => true,
			);
		}
		ob_start();
		$result = activate_plugin( $plugin );
		ob_end_clean();
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return array(
			'plugin' => $plugin,
			'active' => true,
		);
	}

	/**
	 * Ability callback: deactivates a plugin (never MCP Connect or the MCP Adapter).
	 *
	 * @param mixed $input Ability input.
	 */
	public static function deactivate_plugin( $input = null ) {
		$input  = (array) $input;
		$plugin = self::plugin_file( $input['plugin'] ?? '' );
		if ( is_wp_error( $plugin ) ) {
			return $plugin;
		}
		$protected = array( plugin_basename( MCP_CONNECT_FILE ) );
		if ( in_array( $plugin, $protected, true ) || 0 === strpos( $plugin, 'mcp-adapter/' ) ) {
			return new WP_Error( 'protected_plugin', __( 'This plugin keeps the AI connection working and cannot be deactivated from here.', 'mcp-connect' ) );
		}
		deactivate_plugins( $plugin );
		return array(
			'plugin' => $plugin,
			'active' => is_plugin_active( $plugin ),
		);
	}

	/**
	 * Ability callback: lists installed themes.
	 */
	public static function list_themes() {
		$active = get_stylesheet();
		$items  = array();
		foreach ( wp_get_themes() as $stylesheet => $theme ) {
			$items[] = array(
				'stylesheet'     => $stylesheet,
				'name'           => $theme->get( 'Name' ),
				'version'        => $theme->get( 'Version' ),
				'parent'         => $theme->parent() ? $theme->get_template() : null,
				'is_block_theme' => $theme->is_block_theme(),
				'active'         => $stylesheet === $active,
			);
		}
		return array( 'themes' => $items );
	}
}
