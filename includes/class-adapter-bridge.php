<?php
/**
 * Applies MCP Connect settings to the MCP Adapter's global hooks.
 *
 * @package McpConnect
 */

namespace McpConnect;

defined( 'ABSPATH' ) || exit;

/**
 * Global adapter settings: sessions, STDIO, tool names, logging handlers.
 */
class Adapter_Bridge {

	/**
	 * Hooks the settings into the MCP Adapter's filters.
	 */
	public static function init() {
		add_filter( 'mcp_adapter_session_max_per_user', array( __CLASS__, 'session_max' ) );
		add_filter( 'mcp_adapter_session_inactivity_timeout', array( __CLASS__, 'session_timeout' ) );
		add_filter( 'mcp_adapter_enable_stdio_transport', array( __CLASS__, 'stdio' ) );
		add_filter( 'mcp_adapter_tool_name', array( __CLASS__, 'tool_name' ), 10, 2 );
	}

	/**
	 * Filters the maximum number of MCP sessions per user.
	 *
	 * @param mixed $max Maximum.
	 */
	public static function session_max( $max ) {
		$value = (int) Settings::get( 'session_max' );
		return $value > 0 ? $value : $max;
	}

	/**
	 * Filters how long an idle MCP session lasts.
	 *
	 * @param mixed $timeout Timeout in seconds.
	 */
	public static function session_timeout( $timeout ) {
		$hours = (int) Settings::get( 'session_timeout' );
		return $hours > 0 ? $hours * HOUR_IN_SECONDS : $timeout;
	}

	/**
	 * Filters whether the STDIO transport is enabled.
	 *
	 * @param mixed $enabled Whether it is enabled.
	 */
	public static function stdio( $enabled ) {
		return $enabled && (bool) Settings::get( 'stdio' );
	}

	/**
	 * Applies the chosen prefix to this plugin's tool names.
	 *
	 * @param string      $name    Sanitized tool name.
	 * @param \WP_Ability $ability Ability.
	 */
	public static function tool_name( $name, $ability ) {
		if ( ! is_string( $name ) || ! $ability instanceof \WP_Ability || 0 !== strpos( $ability->get_name(), PREFIX ) ) {
			return $name;
		}
		$prefix = (string) Settings::get( 'tool_prefix' );
		$slug   = substr( $ability->get_name(), strlen( PREFIX ) );
		return $prefix . $slug;
	}

	/**
	 * MCP Adapter error handler class for the current logging setting.
	 */
	public static function error_handler(): string {
		$class = Settings::get( 'error_log' )
			? '\WP\MCP\Infrastructure\ErrorHandling\ErrorLogMcpErrorHandler'
			: '\WP\MCP\Infrastructure\ErrorHandling\NullMcpErrorHandler';
		return class_exists( $class ) ? ltrim( $class, '\\' ) : '';
	}

	/**
	 * MCP Adapter observability handler class for the current logging setting.
	 */
	public static function observability_handler(): string {
		$class = Settings::get( 'request_log' )
			? '\WP\MCP\Infrastructure\Observability\ErrorLogMcpObservabilityHandler'
			: '\WP\MCP\Infrastructure\Observability\NullMcpObservabilityHandler';
		return class_exists( $class ) ? ltrim( $class, '\\' ) : '';
	}
}
