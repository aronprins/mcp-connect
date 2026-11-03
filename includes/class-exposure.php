<?php
/**
 * MCP exposure overrides for abilities registered by core and other plugins.
 *
 * @package McpConnect
 */

namespace McpConnect;

defined( 'ABSPATH' ) || exit;

/**
 * Lets the admin expose or hide any other ability on the MCP Adapter's default server.
 */
class Exposure {

	/**
	 * Exposure each ability asked for itself, before our override.
	 *
	 * @var array<string,bool>
	 */
	private static $original = array();

	/**
	 * Hooks the exposure overrides into ability registration.
	 */
	public static function init() {
		add_filter( 'wp_register_ability_args', array( __CLASS__, 'filter_args' ), PHP_INT_MAX, 2 );
	}

	/**
	 * Whether an ability is ours or part of the MCP Adapter itself.
	 *
	 * @param string $name Ability name.
	 */
	public static function is_managed_elsewhere( string $name ): bool {
		return 0 === strpos( $name, PREFIX ) || 0 === strpos( $name, 'mcp-adapter/' );
	}

	/**
	 * Mirrors the MCP Adapter's rule: meta.mcp.public wins, otherwise meta.public.
	 *
	 * @param mixed $meta Ability meta.
	 */
	public static function meta_is_public( $meta ): bool {
		if ( ! is_array( $meta ) ) {
			return false;
		}
		$mcp = $meta['mcp'] ?? array();
		if ( ! is_array( $mcp ) ) {
			return false;
		}
		if ( isset( $mcp['public'] ) ) {
			return (bool) $mcp['public'];
		}
		return true === ( $meta['public'] ?? false );
	}

	/**
	 * Whether a registered ability is available over MCP (after overrides).
	 *
	 * @param \WP_Ability $ability Ability.
	 */
	public static function is_public( $ability ): bool {
		return self::meta_is_public( $ability->get_meta() );
	}

	/**
	 * Applies the admin's override.
	 *
	 * @param array  $args Ability args.
	 * @param string $name Ability name.
	 */
	public static function filter_args( $args, $name ) {
		if ( ! is_array( $args ) || ! is_string( $name ) || self::is_managed_elsewhere( $name ) ) {
			return $args;
		}

		$meta                    = isset( $args['meta'] ) && is_array( $args['meta'] ) ? $args['meta'] : array();
		self::$original[ $name ] = self::meta_is_public( $meta );

		$mode = Settings::external_mode( $name );
		if ( 'default' === $mode ) {
			return $args;
		}

		$mcp           = isset( $meta['mcp'] ) && is_array( $meta['mcp'] ) ? $meta['mcp'] : array();
		$mcp['public'] = ( 'on' === $mode );
		$meta['mcp']   = $mcp;
		$args['meta']  = $meta;

		return $args;
	}

	/**
	 * What the ability would do without an override.
	 *
	 * @param string $name Ability name.
	 * @return bool|null Null when unknown.
	 */
	public static function original( string $name ) {
		return self::$original[ $name ] ?? null;
	}
}
