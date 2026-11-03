<?php
/**
 * Shared helpers for ability callbacks.
 *
 * @package McpConnect
 */

namespace McpConnect;

use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Helper functions.
 */
class Helpers {

	/**
	 * Post types the content abilities may touch.
	 *
	 * @return string[]
	 */
	public static function post_types(): array {
		$excluded = array(
			'attachment',
			'revision',
			'nav_menu_item',
			'custom_css',
			'customize_changeset',
			'oembed_cache',
			'user_request',
			'wp_template',
			'wp_template_part',
			'wp_global_styles',
			'wp_font_family',
			'wp_font_face',
		);

		$types = array();
		foreach ( get_post_types( array(), 'objects' ) as $type ) {
			if ( in_array( $type->name, $excluded, true ) ) {
				continue;
			}
			if ( $type->show_ui || $type->public ) {
				$types[] = $type->name;
			}
		}

		/**
		 * Filters the post types MCP Connect's content abilities can work with.
		 *
		 * @param string[] $types Post type names.
		 */
		return (array) apply_filters( 'mcp_connect_post_types', $types );
	}

	/**
	 * Whether the content abilities may work with a post type.
	 *
	 * @param string $type Type.
	 */
	public static function is_allowed_post_type( string $type ): bool {
		return in_array( $type, self::post_types(), true );
	}

	/**
	 * Fetches a post of an allowed type.
	 *
	 * @param mixed $id Post ID.
	 * @return WP_Post|WP_Error
	 */
	public static function get_post( $id ) {
		$post = get_post( absint( $id ) );
		if ( ! $post || ! self::is_allowed_post_type( $post->post_type ) ) {
			return new WP_Error( 'not_found', __( 'No post, page or item found with that ID.', 'mcp-connect' ) );
		}
		return $post;
	}

	/**
	 * Permission helper for abilities acting on one post.
	 * A missing post falls through to a general capability so the callback can return "not found".
	 *
	 * @param mixed  $id         Post ID.
	 * @param string $meta_cap   Meta capability, e.g. edit_post.
	 * @param string $fallback   Capability checked when the post does not exist.
	 */
	public static function can_for_post( $id, string $meta_cap, string $fallback = 'edit_posts' ): bool {
		$post = get_post( absint( $id ) );
		if ( ! $post ) {
			return current_user_can( $fallback );
		}
		return current_user_can( $meta_cap, $post->ID );
	}

	/**
	 * Shapes a post for output.
	 *
	 * @param WP_Post $post            Post.
	 * @param bool    $include_content Include raw content.
	 * @param bool    $include_meta    Include custom fields.
	 */
	public static function format_post( WP_Post $post, bool $include_content = false, bool $include_meta = false ): array {
		$data = array(
			'id'         => $post->ID,
			'type'       => $post->post_type,
			'status'     => $post->post_status,
			'title'      => $post->post_title,
			'slug'       => $post->post_name,
			'link'       => get_permalink( $post ),
			'edit_link'  => get_edit_post_link( $post->ID, 'raw' ),
			'date'       => $post->post_date,
			'modified'   => $post->post_modified,
			'author'     => array(
				'id'   => (int) $post->post_author,
				'name' => get_the_author_meta( 'display_name', (int) $post->post_author ),
			),
			'parent'     => (int) $post->post_parent,
			'menu_order' => (int) $post->menu_order,
			'excerpt'    => $post->post_excerpt,
		);

		if ( post_type_supports( $post->post_type, 'thumbnail' ) ) {
			$data['featured_media'] = (int) get_post_thumbnail_id( $post );
		}

		$template = get_page_template_slug( $post );
		if ( $template ) {
			$data['template'] = $template;
		}

		$terms = array();
		foreach ( get_object_taxonomies( $post->post_type, 'objects' ) as $taxonomy ) {
			if ( ! $taxonomy->show_ui ) {
				continue;
			}
			$assigned = wp_get_object_terms( $post->ID, $taxonomy->name );
			if ( is_wp_error( $assigned ) || ! $assigned ) {
				continue;
			}
			$terms[ $taxonomy->name ] = array_map(
				static function ( $term ) {
					return array(
						'id'   => $term->term_id,
						'name' => $term->name,
						'slug' => $term->slug,
					);
				},
				$assigned
			);
		}
		if ( $terms ) {
			$data['terms'] = $terms;
		}

		if ( $include_content ) {
			$data['content'] = $post->post_content;
		}

		if ( $include_meta ) {
			$data['meta'] = self::get_meta( $post->ID );
		}

		return $data;
	}

	/**
	 * Custom fields for a post. Protected (underscore) keys only when allowed in settings.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function get_meta( int $post_id ): array {
		$allow_protected = (bool) Settings::get( 'allow_protected_meta' );
		$meta            = array();
		foreach ( get_post_meta( $post_id ) as $key => $values ) {
			if ( is_protected_meta( $key, 'post' ) && ! $allow_protected ) {
				continue;
			}
			$values       = array_map( 'maybe_unserialize', $values );
			$meta[ $key ] = 1 === count( $values ) ? $values[0] : $values;
		}
		return $meta;
	}

	/**
	 * Writes custom fields. A null value deletes the key.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $meta    Key => value.
	 * @return true|WP_Error
	 */
	public static function set_meta( int $post_id, array $meta ) {
		$allow_protected = (bool) Settings::get( 'allow_protected_meta' );
		$skipped         = array();

		foreach ( $meta as $key => $value ) {
			$key = (string) $key;
			if ( '' === $key ) {
				continue;
			}
			if ( is_protected_meta( $key, 'post' ) ) {
				if ( ! $allow_protected || ! current_user_can( 'edit_post', $post_id ) ) {
					$skipped[] = $key;
					continue;
				}
			} elseif ( ! current_user_can( 'edit_post_meta', $post_id, $key ) ) {
				$skipped[] = $key;
				continue;
			}

			if ( null === $value ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, wp_slash( $value ) );
			}
		}

		if ( $skipped ) {
			return new WP_Error(
				'meta_not_allowed',
				sprintf(
					/* translators: %s: comma-separated list of custom field names. */
					__( 'These custom fields were not saved because they are protected or not editable: %s. Protected (underscore) fields can be allowed in Tools → MCP Connect → Settings.', 'mcp-connect' ),
					implode( ', ', $skipped )
				)
			);
		}
		return true;
	}

	/**
	 * Assigns terms. Values may be term IDs or names/slugs (new ones are created).
	 *
	 * @param int   $post_id Post ID.
	 * @param array $terms   Taxonomy => list of terms.
	 * @return true|WP_Error
	 */
	public static function set_terms( int $post_id, array $terms ) {
		$post = get_post( $post_id );
		foreach ( $terms as $taxonomy => $list ) {
			$taxonomy = (string) $taxonomy;
			$tax      = get_taxonomy( $taxonomy );
			if ( ! $tax || ! is_object_in_taxonomy( $post->post_type, $taxonomy ) ) {
				return new WP_Error(
					'invalid_taxonomy',
					sprintf(
						/* translators: %s: taxonomy name. */
						__( 'The taxonomy "%s" does not exist for this post type.', 'mcp-connect' ),
						$taxonomy
					)
				);
			}
			if ( ! current_user_can( $tax->cap->assign_terms ) ) {
				return new WP_Error(
					'cannot_assign_terms',
					sprintf(
						/* translators: %s: taxonomy name. */
						__( 'You are not allowed to assign %s terms.', 'mcp-connect' ),
						$taxonomy
					)
				);
			}
			$list = array_map(
				static function ( $term ) {
					return is_numeric( $term ) ? (int) $term : (string) $term;
				},
				(array) $list
			);

			// Assigning a name that doesn't exist yet creates a term. Same rule as the REST API:
			// needs edit_terms, except non-hierarchical terms (tags) which anyone who may assign can add.
			$can_create = current_user_can( $tax->cap->edit_terms ) || ! $tax->hierarchical;
			foreach ( $list as $term ) {
				if ( ! term_exists( $term, $taxonomy ) && ( is_int( $term ) || ! $can_create ) ) {
					return new WP_Error(
						'term_not_found',
						is_int( $term )
							? sprintf(
								/* translators: 1: taxonomy name, 2: term ID. */
								__( 'There is no %1$s term with ID %2$d.', 'mcp-connect' ),
								$taxonomy,
								$term
							)
							: sprintf(
								/* translators: 1: taxonomy name, 2: term name. */
								__( 'The %1$s term "%2$s" does not exist and you are not allowed to create new ones.', 'mcp-connect' ),
								$taxonomy,
								$term
							)
					);
				}
			}

			$result = wp_set_object_terms( $post_id, $list, $taxonomy, false );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		return true;
	}

	/**
	 * Whether the current user may give a post the requested status.
	 *
	 * @param string $post_type Post type.
	 * @param string $status    Requested status.
	 */
	public static function can_set_status( string $post_type, string $status ): bool {
		$type = get_post_type_object( $post_type );
		if ( ! $type ) {
			return false;
		}
		if ( in_array( $status, array( 'publish', 'future', 'private' ), true ) ) {
			return current_user_can( $type->cap->publish_posts );
		}
		return true;
	}

	/**
	 * Standard paginated response.
	 *
	 * @param array $items    Items.
	 * @param int   $total    Total matches.
	 * @param int   $per_page Per page.
	 * @param int   $page     Current page.
	 */
	public static function paged( array $items, int $total, int $per_page, int $page ): array {
		return array(
			'items'       => array_values( $items ),
			'total'       => $total,
			'total_pages' => $per_page > 0 ? (int) ceil( $total / $per_page ) : 1,
			'page'        => $page,
		);
	}

	/**
	 * Results-per-page value from the input, limited to 1-100.
	 *
	 * @param array $input    Ability input.
	 * @param int   $fallback Value when not given.
	 */
	public static function per_page( array $input, int $fallback = 20 ): int {
		return max( 1, min( 100, (int) ( $input['per_page'] ?? $fallback ) ) );
	}

	/**
	 * Page number from the input.
	 *
	 * @param array $input Ability input.
	 */
	public static function page( array $input ): int {
		return max( 1, (int) ( $input['page'] ?? 1 ) );
	}

	/**
	 * Markup allowed inside translated sentences (used with wp_kses()).
	 */
	public static function allowed_html(): array {
		return array(
			'strong' => array(),
			'em'     => array(),
			'code'   => array(),
			'br'     => array(),
			'a'      => array(
				'href'   => array(),
				'target' => array(),
				'rel'    => array(),
			),
		);
	}

	/**
	 * Loads admin include files needed outside wp-admin.
	 *
	 * @param string ...$files File names inside wp-admin/includes.
	 */
	public static function require_admin( string ...$files ) {
		foreach ( $files as $file ) {
			require_once ABSPATH . 'wp-admin/includes/' . $file;
		}
	}
}
