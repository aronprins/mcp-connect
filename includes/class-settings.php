<?php
/**
 * Stored settings.
 *
 * @package McpConnect
 */

namespace McpConnect;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and sanitizes the plugin's main option.
 */
class Settings {

	const OPTION = 'mcp_connect';

	/**
	 * Checkbox fields per admin form. Unticked boxes are not posted, so a form only
	 * switches off the boxes that belong to it.
	 */
	const FORM_BOOLEANS = array(
		'abilities' => array( 'direct_tools', 'named_external' ),
		'settings'  => array( 'allow_protected_meta', 'log', 'error_log', 'request_log', 'stdio' ),
	);

	/**
	 * Cached settings for the current request.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Default settings.
	 */
	public static function defaults(): array {
		return array(
			'enabled'              => array(), // ability name => bool, stored once saved.
			'external'             => array(), // ability name => 'on'|'off'.
			'direct_tools'         => true,
			'named_external'       => true,
			'allow_protected_meta' => false,
			'log'                  => true,
			'error_log'            => true,
			'request_log'          => false,
			'session_max'          => 32,
			'session_timeout'      => 24, // Hours.
			'stdio'                => true,
			'tool_prefix'          => 'mcp-connect-',
			'paused'               => false,
		);
	}

	/**
	 * All settings, merged with defaults.
	 */
	public static function all(): array {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = wp_parse_args( is_array( $stored ) ? $stored : array(), self::defaults() );
		}
		return self::$cache;
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 */
	public static function get( string $key ) {
		$all = self::all();
		return $all[ $key ] ?? null;
	}

	/**
	 * Forgets the settings cached for this request.
	 */
	public static function flush_cache() {
		self::$cache = null;
	}

	/**
	 * Merges changes into the stored settings and saves them.
	 *
	 * @param array $changes Partial settings.
	 */
	public static function save( array $changes ) {
		update_option( self::OPTION, self::sanitize( $changes ) );
		self::flush_cache();
	}

	/**
	 * Whether one of this plugin's abilities is switched on.
	 *
	 * @param array $definition Ability definition from the registry.
	 */
	public static function is_enabled( array $definition ): bool {
		$enabled = self::get( 'enabled' );
		if ( is_array( $enabled ) && array_key_exists( $definition['name'], $enabled ) ) {
			return (bool) $enabled[ $definition['name'] ];
		}
		return (bool) $definition['default'];
	}

	/**
	 * Override mode for an ability registered by core or another plugin.
	 *
	 * @param string $name Ability name.
	 * @return string 'default', 'on' or 'off'.
	 */
	public static function external_mode( string $name ): string {
		$external = self::get( 'external' );
		$mode     = is_array( $external ) ? ( $external[ $name ] ?? 'default' ) : 'default';
		return in_array( $mode, array( 'on', 'off' ), true ) ? $mode : 'default';
	}

	/**
	 * Enabled-map for a preset.
	 *
	 * @param string $preset read | write | all | none.
	 */
	public static function preset( string $preset ): array {
		$allowed = array(
			'read'  => array( 'read' ),
			'write' => array( 'read', 'write' ),
			'all'   => array( 'read', 'write', 'delete' ),
		);
		$types   = $allowed[ $preset ] ?? array();
		$enabled = array();
		foreach ( Registry::definitions() as $name => $definition ) {
			$enabled[ $name ] = in_array( $definition['type'], $types, true );
		}
		return $enabled;
	}

	/**
	 * Number of abilities each preset switches on.
	 */
	public static function preset_counts(): array {
		$counts = array();
		foreach ( array( 'read', 'write', 'all' ) as $preset ) {
			$counts[ $preset ] = count( array_filter( self::preset( $preset ) ) );
		}
		return $counts;
	}

	/**
	 * Whether the ability switches were ever saved.
	 */
	public static function has_saved_abilities(): bool {
		$enabled = self::get( 'enabled' );
		return is_array( $enabled ) && ! empty( $enabled );
	}

	/**
	 * Sanitize callback (also used by save()). Keys that aren't posted keep their current value,
	 * except checkboxes belonging to the submitted form.
	 *
	 * @param mixed $input Raw value.
	 */
	public static function sanitize( $input ): array {
		$input   = is_array( $input ) ? $input : array();
		$current = self::all();
		$clean   = $current;
		$form    = isset( $input['_form'] ) ? sanitize_key( (string) $input['_form'] ) : '';

		// Abilities on/off.
		if ( isset( $input['enabled'] ) || 'abilities' === $form ) {
			$posted           = isset( $input['enabled'] ) && is_array( $input['enabled'] ) ? $input['enabled'] : array();
			$clean['enabled'] = array();
			foreach ( Registry::definitions() as $name => $definition ) {
				$clean['enabled'][ $name ] = ! empty( $posted[ $name ] );
			}
		}

		// Exposure overrides for other plugins' abilities.
		if ( isset( $input['external'] ) && is_array( $input['external'] ) ) {
			$clean['external'] = array();
			foreach ( $input['external'] as $name => $mode ) {
				$name = sanitize_text_field( (string) $name );
				$mode = sanitize_key( (string) $mode );
				if ( '' !== $name && in_array( $mode, array( 'on', 'off' ), true ) ) {
					$clean['external'][ $name ] = $mode;
				}
			}
		}

		// Booleans.
		$booleans = array( 'direct_tools', 'named_external', 'allow_protected_meta', 'log', 'error_log', 'request_log', 'stdio', 'paused' );
		$in_form  = self::FORM_BOOLEANS[ $form ] ?? array();
		foreach ( $booleans as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$clean[ $key ] = ! empty( $input[ $key ] );
			} elseif ( in_array( $key, $in_form, true ) ) {
				$clean[ $key ] = false;
			}
		}

		// Numbers.
		if ( isset( $input['session_max'] ) ) {
			$clean['session_max'] = max( 1, min( 500, (int) $input['session_max'] ) );
		}
		if ( isset( $input['session_timeout'] ) ) {
			$clean['session_timeout'] = max( 1, min( 24 * 90, (int) $input['session_timeout'] ) );
		}

		// Tool name prefix: letters, numbers, dashes and underscores; may be empty.
		if ( array_key_exists( 'tool_prefix', $input ) ) {
			$prefix               = strtolower( (string) $input['tool_prefix'] );
			$clean['tool_prefix'] = substr( (string) preg_replace( '/[^a-z0-9_-]/', '', $prefix ), 0, 24 );
		}

		// Normalise types for anything that came from an older version.
		$clean = array_intersect_key( wp_parse_args( $clean, self::defaults() ), self::defaults() );

		self::flush_cache();
		return $clean;
	}
}
