<?php
/**
 * Categories, tags and custom taxonomies.
 *
 * @package McpConnect
 */

namespace McpConnect\Abilities;

use McpConnect\Helpers;
use McpConnect\Schema;
use WP_Error;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Taxonomy abilities.
 */
class Taxonomies {

	/**
	 * Definitions of the taxonomy abilities.
	 */
	public static function definitions(): array {
		$term_fields = array(
			'name'        => Schema::str( __( 'Term name.', 'mcp-connect' ) ),
			'slug'        => Schema::str( __( 'Term slug.', 'mcp-connect' ) ),
			'description' => Schema::str( __( 'Term description.', 'mcp-connect' ) ),
			'parent'      => Schema::int( __( 'Parent term ID (hierarchical taxonomies such as categories). 0 for none.', 'mcp-connect' ), array( 'minimum' => 0 ) ),
		);

		return array(
			array(
				'slug'        => 'list-taxonomies',
				'label'       => __( 'List taxonomies', 'mcp-connect' ),
				'description' => __( 'Lists taxonomies (categories, tags and custom taxonomies) and which post types use them.', 'mcp-connect' ),
				'permission'  => static function () {
					return current_user_can( 'edit_posts' );
				},
				'execute'     => array( __CLASS__, 'list_taxonomies' ),
			),
			array(
				'slug'        => 'find-terms',
				'label'       => __( 'Find terms', 'mcp-connect' ),
				'description' => __( 'Lists or searches the terms of a taxonomy, e.g. all categories.', 'mcp-connect' ),
				'input'       => Schema::object(
					array(
						'taxonomy' => Schema::str( __( 'Taxonomy, e.g. "category" or "post_tag".', 'mcp-connect' ), array( 'default' => 'category' ) ),
						'search'   => Schema::str( __( 'Text to search for.', 'mcp-connect' ) ),
						'parent'   => Schema::int( __( 'Only direct children of this term ID.', 'mcp-connect' ), array( 'minimum' => 0 ) ),
						'per_page' => Schema::per_page( 50 ),
						'page'     => Schema::page(),
					)
				),
				'permission'  => static function () {
					return current_user_can( 'edit_posts' );
				},
				'execute'     => array( __CLASS__, 'find_terms' ),
			),
			array(
				'slug'        => 'create-term',
				'label'       => __( 'Create term', 'mcp-connect' ),
				'description' => __( 'Creates a category, tag or custom taxonomy term.', 'mcp-connect' ),
				'type'        => 'write',
				'input'       => Schema::object(
					array_merge( array( 'taxonomy' => Schema::str( __( 'Taxonomy, e.g. "category".', 'mcp-connect' ) ) ), $term_fields ),
					array( 'taxonomy', 'name' )
				),
				'permission'  => static function ( $input = null ) {
					$input = (array) $input;
					$tax   = get_taxonomy( (string) ( $input['taxonomy'] ?? '' ) );
					return $tax ? current_user_can( $tax->cap->edit_terms ) : current_user_can( 'manage_categories' );
				},
				'execute'     => array( __CLASS__, 'create_term' ),
			),
			array(
				'slug'        => 'update-term',
				'label'       => __( 'Update term', 'mcp-connect' ),
				'description' => __( 'Renames or otherwise changes an existing term.', 'mcp-connect' ),
				'type'        => 'write',
				'input'       => Schema::object(
					array_merge( array( 'id' => Schema::id( __( 'ID of the term.', 'mcp-connect' ) ) ), $term_fields ),
					array( 'id' )
				),
				'permission'  => static function ( $input = null ) {
					$input = (array) $input;
					$term  = get_term( absint( $input['id'] ?? 0 ) );
					return $term instanceof WP_Term ? current_user_can( 'edit_term', $term->term_id ) : current_user_can( 'manage_categories' );
				},
				'execute'     => array( __CLASS__, 'update_term' ),
			),
			array(
				'slug'        => 'delete-term',
				'label'       => __( 'Delete term', 'mcp-connect' ),
				'description' => __( 'Deletes a term. Posts keep existing but lose the term (posts left without a category move to the default category).', 'mcp-connect' ),
				'type'        => 'delete',
				'input'       => Schema::object( array( 'id' => Schema::id( __( 'ID of the term.', 'mcp-connect' ) ) ), array( 'id' ) ),
				'permission'  => static function ( $input = null ) {
					$input = (array) $input;
					$term  = get_term( absint( $input['id'] ?? 0 ) );
					return $term instanceof WP_Term ? current_user_can( 'delete_term', $term->term_id ) : current_user_can( 'manage_categories' );
				},
				'execute'     => array( __CLASS__, 'delete_term' ),
			),
		);
	}

	/**
	 * Shapes a term for output.
	 *
	 * @param WP_Term $term Term.
	 */
	public static function format( WP_Term $term ): array {
		$link = get_term_link( $term );
		return array(
			'id'          => $term->term_id,
			'taxonomy'    => $term->taxonomy,
			'name'        => $term->name,
			'slug'        => $term->slug,
			'description' => $term->description,
			'parent'      => (int) $term->parent,
			'count'       => (int) $term->count,
			'link'        => is_wp_error( $link ) ? null : $link,
		);
	}

	/**
	 * Ability callback: lists taxonomies.
	 */
	public static function list_taxonomies() {
		$items = array();
		foreach ( get_taxonomies( array( 'show_ui' => true ), 'objects' ) as $tax ) {
			$items[] = array(
				'name'         => $tax->name,
				'label'        => $tax->label,
				'hierarchical' => (bool) $tax->hierarchical,
				'post_types'   => array_values( (array) $tax->object_type ),
			);
		}
		return array( 'taxonomies' => $items );
	}

	/**
	 * Ability callback: lists or searches the terms of a taxonomy.
	 *
	 * @param mixed $input Ability input.
	 */
	public static function find_terms( $input = null ) {
		$input    = (array) $input;
		$taxonomy = (string) ( $input['taxonomy'] ?? 'category' );
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return new WP_Error(
				'invalid_taxonomy',
				sprintf(
					/* translators: %s: taxonomy name. */
					__( 'Unknown taxonomy "%s".', 'mcp-connect' ),
					$taxonomy
				)
			);
		}
		$per_page = Helpers::per_page( $input, 50 );
		$page     = Helpers::page( $input );
		$args     = array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
			'orderby'    => 'name',
		);
		if ( ! empty( $input['search'] ) ) {
			$args['search'] = (string) $input['search'];
		}
		if ( isset( $input['parent'] ) ) {
			$args['parent'] = (int) $input['parent'];
		}

		$total = (int) wp_count_terms( $args );
		$terms = get_terms(
			array_merge(
				$args,
				array(
					'number' => $per_page,
					'offset' => ( $page - 1 ) * $per_page,
				)
			)
		);
		if ( is_wp_error( $terms ) ) {
			return $terms;
		}
		return Helpers::paged( array_map( array( __CLASS__, 'format' ), $terms ), $total, $per_page, $page );
	}

	/**
	 * Picks term args from input.
	 *
	 * @param array $input Input.
	 */
	private static function term_args( array $input ): array {
		$args = array();
		foreach ( array( 'name', 'slug', 'description', 'parent' ) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$args[ $key ] = $input[ $key ];
			}
		}
		return $args;
	}

	/**
	 * Ability callback: creates a term.
	 *
	 * @param mixed $input Ability input.
	 */
	public static function create_term( $input = null ) {
		$input    = (array) $input;
		$taxonomy = (string) ( $input['taxonomy'] ?? '' );
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return new WP_Error(
				'invalid_taxonomy',
				sprintf(
					/* translators: %s: taxonomy name. */
					__( 'Unknown taxonomy "%s".', 'mcp-connect' ),
					$taxonomy
				)
			);
		}
		$args = self::term_args( $input );
		$name = (string) $args['name'];
		unset( $args['name'] );

		$result = wp_insert_term( wp_slash( $name ), $taxonomy, wp_slash( $args ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return self::format( get_term( $result['term_id'], $taxonomy ) );
	}

	/**
	 * Ability callback: updates a term.
	 *
	 * @param mixed $input Ability input.
	 */
	public static function update_term( $input = null ) {
		$input = (array) $input;
		$term  = get_term( absint( $input['id'] ?? 0 ) );
		if ( ! $term instanceof WP_Term ) {
			return new WP_Error( 'not_found', __( 'Term not found.', 'mcp-connect' ) );
		}
		$result = wp_update_term( $term->term_id, $term->taxonomy, wp_slash( self::term_args( $input ) ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return self::format( get_term( $term->term_id, $term->taxonomy ) );
	}

	/**
	 * Ability callback: deletes a term.
	 *
	 * @param mixed $input Ability input.
	 */
	public static function delete_term( $input = null ) {
		$input = (array) $input;
		$term  = get_term( absint( $input['id'] ?? 0 ) );
		if ( ! $term instanceof WP_Term ) {
			return new WP_Error( 'not_found', __( 'Term not found.', 'mcp-connect' ) );
		}
		$result = wp_delete_term( $term->term_id, $term->taxonomy );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( true !== $result ) {
			return new WP_Error( 'delete_failed', __( 'This term could not be deleted (the default category cannot be removed).', 'mcp-connect' ) );
		}
		return array(
			'id'      => $term->term_id,
			'deleted' => true,
			'message' => sprintf(
				/* translators: 1: taxonomy name, 2: term name. */
				__( 'Deleted %1$s "%2$s".', 'mcp-connect' ),
				$term->taxonomy,
				$term->name
			),
		);
	}
}
