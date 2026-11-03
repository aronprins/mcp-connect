<?php
/**
 * Block editor reference data.
 *
 * @package McpConnect
 */

namespace McpConnect\Abilities;

use McpConnect\Schema;
use WP_Block_Patterns_Registry;
use WP_Block_Type_Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Editor reference abilities.
 */
class Editor {

	/**
	 * Definitions of the block editor reference abilities.
	 */
	public static function definitions(): array {
		$can = static function () {
			return current_user_can( 'edit_posts' );
		};

		return array(
			array(
				'slug'        => 'list-block-types',
				'label'       => __( 'List block types', 'mcp-connect' ),
				'description' => __( 'Lists registered blocks (core and plugin blocks) with their attributes, to help write valid block markup.', 'mcp-connect' ),
				'input'       => Schema::object(
					array(
						'search'    => Schema::str( __( 'Filter by text in the name or title.', 'mcp-connect' ) ),
						'namespace' => Schema::str( __( 'Only blocks from this namespace, e.g. "core" or "woocommerce".', 'mcp-connect' ) ),
					)
				),
				'permission'  => $can,
				'execute'     => array( __CLASS__, 'list_block_types' ),
			),
			array(
				'slug'        => 'list-block-patterns',
				'label'       => __( 'List block patterns', 'mcp-connect' ),
				'description' => __( 'Lists registered block patterns from the theme and plugins. Pass a name to get that pattern\'s block markup. Synced patterns are wp_block posts (find-posts).', 'mcp-connect' ),
				'input'       => Schema::object(
					array(
						'search'   => Schema::str( __( 'Filter by text in the name or title.', 'mcp-connect' ) ),
						'category' => Schema::str( __( 'Only patterns in this category, e.g. "header".', 'mcp-connect' ) ),
						'name'     => Schema::str( __( 'Exact pattern name; returns its content.', 'mcp-connect' ) ),
					)
				),
				'permission'  => $can,
				'execute'     => array( __CLASS__, 'list_block_patterns' ),
			),
		);
	}

	/**
	 * Whether a search text occurs in any of the given texts (always true for an empty search).
	 *
	 * @param string $search       Search text.
	 * @param string ...$haystacks Texts to search in.
	 */
	private static function matches( string $search, string ...$haystacks ): bool {
		if ( '' === $search ) {
			return true;
		}
		foreach ( $haystacks as $haystack ) {
			if ( false !== stripos( $haystack, $search ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Ability callback: lists registered block types and their attributes.
	 *
	 * @param mixed $input Ability input.
	 */
	public static function list_block_types( $input = null ) {
		$input     = (array) $input;
		$search    = (string) ( $input['search'] ?? '' );
		$namespace = (string) ( $input['namespace'] ?? '' );
		$items     = array();

		foreach ( WP_Block_Type_Registry::get_instance()->get_all_registered() as $name => $block ) {
			if ( '' !== $namespace && 0 !== strpos( $name, $namespace . '/' ) ) {
				continue;
			}
			if ( ! self::matches( $search, $name, (string) $block->title ) ) {
				continue;
			}
			$attributes = array();
			foreach ( (array) $block->attributes as $attribute => $definition ) {
				$attributes[ $attribute ] = $definition['type'] ?? ( isset( $definition['enum'] ) ? 'enum' : 'mixed' );
			}
			$items[] = array(
				'name'        => $name,
				'title'       => (string) $block->title,
				'description' => (string) $block->description,
				'category'    => (string) $block->category,
				'parent'      => $block->parent,
				'attributes'  => $attributes,
			);
		}
		return array(
			'count'  => count( $items ),
			'blocks' => $items,
		);
	}

	/**
	 * Ability callback: lists block patterns, or returns one pattern with its markup.
	 *
	 * @param mixed $input Ability input.
	 */
	public static function list_block_patterns( $input = null ) {
		$input    = (array) $input;
		$registry = WP_Block_Patterns_Registry::get_instance();

		if ( ! empty( $input['name'] ) ) {
			$pattern = $registry->get_registered( (string) $input['name'] );
			if ( ! $pattern ) {
				return new \WP_Error( 'not_found', __( 'Pattern not found.', 'mcp-connect' ) );
			}
			return array(
				'name'       => $pattern['name'],
				'title'      => $pattern['title'],
				'categories' => $pattern['categories'] ?? array(),
				'content'    => $pattern['content'] ?? '',
			);
		}

		$search   = (string) ( $input['search'] ?? '' );
		$category = (string) ( $input['category'] ?? '' );
		$items    = array();
		foreach ( $registry->get_all_registered() as $pattern ) {
			$categories = $pattern['categories'] ?? array();
			if ( '' !== $category && ! in_array( $category, $categories, true ) ) {
				continue;
			}
			if ( ! self::matches( $search, $pattern['name'], (string) $pattern['title'] ) ) {
				continue;
			}
			$items[] = array(
				'name'        => $pattern['name'],
				'title'       => $pattern['title'],
				'description' => $pattern['description'] ?? '',
				'categories'  => $categories,
			);
		}
		return array(
			'count'    => count( $items ),
			'patterns' => $items,
		);
	}
}
