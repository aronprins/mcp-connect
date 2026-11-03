<?php
/**
 * Small helpers for writing JSON Schema definitions.
 *
 * @package McpConnect
 */

namespace McpConnect;

defined( 'ABSPATH' ) || exit;

/**
 * JSON Schema shorthand.
 */
class Schema {

	/**
	 * Top-level object schema for an ability's input.
	 *
	 * @param array    $props    Property schemas keyed by name.
	 * @param string[] $required Required property names.
	 * @return array
	 */
	public static function object( array $props = array(), array $required = array() ): array {
		$schema = array(
			'type'                 => 'object',
			'additionalProperties' => false,
		);
		if ( $props ) {
			$schema['properties'] = $props;
		}
		if ( $required ) {
			$schema['required'] = array_values( $required );
		} else {
			// Lets the ability run with no input at all.
			$schema['default'] = array();
		}
		return $schema;
	}

	/**
	 * Integer property schema.
	 *
	 * @param string $description Description.
	 * @param array  $extra       Extra schema keywords.
	 */
	public static function int( string $description, array $extra = array() ): array {
		return array_merge(
			array(
				'type'        => 'integer',
				'description' => $description,
			),
			$extra
		);
	}

	/**
	 * String property schema.
	 *
	 * @param string $description Description.
	 * @param array  $extra       Extra schema keywords.
	 */
	public static function str( string $description, array $extra = array() ): array {
		return array_merge(
			array(
				'type'        => 'string',
				'description' => $description,
			),
			$extra
		);
	}

	/**
	 * Boolean property schema.
	 *
	 * @param string $description Description.
	 * @param array  $extra       Extra schema keywords.
	 */
	public static function bool( string $description, array $extra = array() ): array {
		return array_merge(
			array(
				'type'        => 'boolean',
				'description' => $description,
			),
			$extra
		);
	}

	/**
	 * String property schema limited to a set of values.
	 *
	 * @param string $description Description.
	 * @param array  $values      Allowed values.
	 * @param array  $extra       Extra schema keywords.
	 */
	public static function enum( string $description, array $values, array $extra = array() ): array {
		return array_merge(
			array(
				'type'        => 'string',
				'description' => $description,
				'enum'        => array_values( $values ),
			),
			$extra
		);
	}

	/**
	 * Schema for a results-per-page property.
	 *
	 * @param int $fallback Default number of results.
	 */
	public static function per_page( int $fallback = 20 ): array {
		return self::int(
			__( 'Results per page (1-100).', 'mcp-connect' ),
			array(
				'minimum' => 1,
				'maximum' => 100,
				'default' => $fallback,
			)
		);
	}

	/**
	 * Schema for a page-number property.
	 */
	public static function page(): array {
		return self::int(
			__( 'Page number, starting at 1.', 'mcp-connect' ),
			array(
				'minimum' => 1,
				'default' => 1,
			)
		);
	}

	/**
	 * Schema for a positive ID property.
	 *
	 * @param string $description Translated description, e.g. "ID of the post or page.".
	 */
	public static function id( string $description ): array {
		return self::int( $description, array( 'minimum' => 1 ) );
	}
}
