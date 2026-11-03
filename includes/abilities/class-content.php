<?php
/**
 * Posts, pages and custom post types.
 *
 * @package McpConnect
 */

namespace McpConnect\Abilities;

use McpConnect\Helpers;
use McpConnect\Schema;
use WP_Error;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Content abilities.
 */
class Content {

	const STATUSES = array( 'publish', 'draft', 'pending', 'future', 'private' );

	/**
	 * Definitions of the posts and pages abilities.
	 */
	public static function definitions(): array {
		$post_fields = array(
			'title'          => Schema::str( __( 'Title.', 'mcp-connect' ) ),
			'content'        => Schema::str( __( 'Full content. For the block editor use block markup (<!-- wp:paragraph --><p>…</p><!-- /wp:paragraph -->).', 'mcp-connect' ) ),
			'excerpt'        => Schema::str( __( 'Excerpt.', 'mcp-connect' ) ),
			'status'         => Schema::enum( __( 'Status. Publishing needs the publish capability for the post type.', 'mcp-connect' ), self::STATUSES ),
			'slug'           => Schema::str( __( 'URL slug.', 'mcp-connect' ) ),
			'date'           => Schema::str( __( 'Publish date in site time, format YYYY-MM-DD HH:MM:SS. A future date with status "future" schedules the post.', 'mcp-connect' ) ),
			'parent'         => Schema::int( __( 'Parent ID for hierarchical types such as pages. 0 for none.', 'mcp-connect' ), array( 'minimum' => 0 ) ),
			'menu_order'     => Schema::int( __( 'Menu order.', 'mcp-connect' ) ),
			'author'         => Schema::int( __( 'Author user ID.', 'mcp-connect' ), array( 'minimum' => 1 ) ),
			'template'       => Schema::str( __( 'Page template file or block template slug. Empty string for the default template.', 'mcp-connect' ) ),
			'featured_media' => Schema::int( __( 'Attachment ID for the featured image. 0 removes it.', 'mcp-connect' ), array( 'minimum' => 0 ) ),
			'terms'          => array(
				'type'                 => 'object',
				'description'          => __( 'Terms keyed by taxonomy, e.g. {"category": ["News"], "post_tag": ["launch", 12]}. Values are term IDs or names; new names are created. Replaces existing terms for each taxonomy given.', 'mcp-connect' ),
				'additionalProperties' => array(
					'type'  => 'array',
					'items' => array( 'type' => array( 'integer', 'string' ) ),
				),
			),
			'meta'           => array(
				'type'        => 'object',
				'description' => __( 'Custom fields as key => value. A null value deletes the field.', 'mcp-connect' ),
			),
		);

		return array(
			array(
				'slug'        => 'list-post-types',
				'label'       => __( 'List post types', 'mcp-connect' ),
				'description' => __( 'Lists the post types (posts, pages, custom post types) available on the site, with their taxonomies and supported features.', 'mcp-connect' ),
				'permission'  => static function () {
					return current_user_can( 'edit_posts' );
				},
				'execute'     => array( __CLASS__, 'list_post_types' ),
			),
			array(
				'slug'        => 'find-posts',
				'label'       => __( 'Find posts or pages', 'mcp-connect' ),
				'description' => __( 'Searches posts, pages or any custom post type by text, status, author, parent or term. Returns summaries without content; use get-post for the full content.', 'mcp-connect' ),
				'input'       => Schema::object(
					array(
						'post_type' => Schema::str( __( 'Post type, e.g. "post", "page", or "any".', 'mcp-connect' ), array( 'default' => 'post' ) ),
						'status'    => array(
							'type'        => 'array',
							'description' => __( 'Statuses to include. Defaults to all except trash.', 'mcp-connect' ),
							'items'       => array(
								'type' => 'string',
								'enum' => array_merge( self::STATUSES, array( 'trash' ) ),
							),
						),
						'search'    => Schema::str( __( 'Text to search for.', 'mcp-connect' ) ),
						'author'    => Schema::int( __( 'Author user ID.', 'mcp-connect' ) ),
						'parent'    => Schema::int( __( 'Parent ID (pages).', 'mcp-connect' ), array( 'minimum' => 0 ) ),
						'taxonomy'  => Schema::str( __( 'Taxonomy to filter by, e.g. "category". Use together with terms.', 'mcp-connect' ) ),
						'terms'     => array(
							'type'        => 'array',
							'description' => __( 'Term IDs or slugs to filter by.', 'mcp-connect' ),
							'items'       => array( 'type' => array( 'integer', 'string' ) ),
						),
						'orderby'   => Schema::enum( __( 'Sort field.', 'mcp-connect' ), array( 'date', 'modified', 'title', 'menu_order', 'ID' ), array( 'default' => 'date' ) ),
						'order'     => Schema::enum( __( 'Sort direction.', 'mcp-connect' ), array( 'asc', 'desc' ), array( 'default' => 'desc' ) ),
						'per_page'  => Schema::per_page(),
						'page'      => Schema::page(),
					)
				),
				'permission'  => static function ( $input = null ) {
					$input = (array) $input;
					$type  = get_post_type_object( (string) ( $input['post_type'] ?? 'post' ) );
					return current_user_can( $type ? $type->cap->edit_posts : 'edit_posts' );
				},
				'execute'     => array( __CLASS__, 'find_posts' ),
			),
			array(
				'slug'        => 'get-post',
				'label'       => __( 'Get post or page', 'mcp-connect' ),
				'description' => __( 'Gets one post, page or custom post type item by ID, including its raw content (block markup), terms and optionally custom fields.', 'mcp-connect' ),
				'input'       => Schema::object(
					array(
						'id'              => Schema::id( __( 'ID of the post or page.', 'mcp-connect' ) ),
						'include_content' => Schema::bool( __( 'Include the raw content.', 'mcp-connect' ), array( 'default' => true ) ),
						'include_meta'    => Schema::bool( __( 'Include custom fields.', 'mcp-connect' ), array( 'default' => false ) ),
					),
					array( 'id' )
				),
				'permission'  => static function ( $input = null ) {
					$input = (array) $input;
					return Helpers::can_for_post( $input['id'] ?? 0, 'edit_post' );
				},
				'execute'     => array( __CLASS__, 'get_post' ),
			),
			array(
				'slug'        => 'create-post',
				'label'       => __( 'Create post or page', 'mcp-connect' ),
				'description' => __( 'Creates a post, page or custom post type item. Defaults to a draft.', 'mcp-connect' ),
				'type'        => 'write',
				'input'       => Schema::object(
					array_merge(
						array( 'post_type' => Schema::str( __( 'Post type, e.g. "post" or "page".', 'mcp-connect' ), array( 'default' => 'post' ) ) ),
						$post_fields
					),
					array( 'title' )
				),
				'permission'  => static function ( $input = null ) {
					$input = (array) $input;
					$type  = get_post_type_object( (string) ( $input['post_type'] ?? 'post' ) );
					if ( ! $type || ! current_user_can( $type->cap->create_posts ) ) {
						return false;
					}
					if ( ! Helpers::can_set_status( $type->name, (string) ( $input['status'] ?? 'draft' ) ) ) {
						return false;
					}
					if ( ! empty( $input['author'] ) && get_current_user_id() !== (int) $input['author'] && ! current_user_can( $type->cap->edit_others_posts ) ) {
						return false;
					}
					return true;
				},
				'execute'     => array( __CLASS__, 'create_post' ),
			),
			array(
				'slug'        => 'update-post',
				'label'       => __( 'Update post or page', 'mcp-connect' ),
				'description' => __( 'Updates an existing post, page or custom post type item. Only the fields you pass are changed. WordPress keeps a revision of the previous version.', 'mcp-connect' ),
				'type'        => 'write',
				'input'       => Schema::object(
					array_merge( array( 'id' => Schema::id( __( 'ID of the post or page.', 'mcp-connect' ) ) ), $post_fields ),
					array( 'id' )
				),
				'permission'  => static function ( $input = null ) {
					$input = (array) $input;
					$post  = get_post( absint( $input['id'] ?? 0 ) );
					if ( ! $post ) {
						return current_user_can( 'edit_posts' );
					}
					if ( ! current_user_can( 'edit_post', $post->ID ) ) {
						return false;
					}
					if ( isset( $input['status'] ) && $input['status'] !== $post->post_status && ! Helpers::can_set_status( $post->post_type, (string) $input['status'] ) ) {
						return false;
					}
					$type = get_post_type_object( $post->post_type );
					if ( ! empty( $input['author'] ) && get_current_user_id() !== (int) $input['author'] && ! current_user_can( $type->cap->edit_others_posts ) ) {
						return false;
					}
					return true;
				},
				'execute'     => array( __CLASS__, 'update_post' ),
			),
			array(
				'slug'        => 'trash-post',
				'label'       => __( 'Move post or page to trash', 'mcp-connect' ),
				'description' => __( 'Moves a post, page or custom post type item to the trash. It can be restored with restore-post.', 'mcp-connect' ),
				'type'        => 'delete',
				'input'       => Schema::object( array( 'id' => Schema::id( __( 'ID of the post or page.', 'mcp-connect' ) ) ), array( 'id' ) ),
				'permission'  => static function ( $input = null ) {
					$input = (array) $input;
					return Helpers::can_for_post( $input['id'] ?? 0, 'delete_post', 'delete_posts' );
				},
				'execute'     => array( __CLASS__, 'trash_post' ),
			),
			array(
				'slug'        => 'restore-post',
				'label'       => __( 'Restore post or page from trash', 'mcp-connect' ),
				'description' => __( 'Restores a trashed post, page or custom post type item. It comes back as a draft.', 'mcp-connect' ),
				'type'        => 'write',
				'input'       => Schema::object( array( 'id' => Schema::id( __( 'ID of the post or page.', 'mcp-connect' ) ) ), array( 'id' ) ),
				'permission'  => static function ( $input = null ) {
					$input = (array) $input;
					return Helpers::can_for_post( $input['id'] ?? 0, 'delete_post', 'delete_posts' );
				},
				'execute'     => array( __CLASS__, 'restore_post' ),
			),
			array(
				'slug'        => 'delete-post',
				'label'       => __( 'Permanently delete post or page', 'mcp-connect' ),
				'description' => __( 'Permanently deletes a post, page or custom post type item, skipping the trash. This cannot be undone.', 'mcp-connect' ),
				'type'        => 'delete',
				'input'       => Schema::object( array( 'id' => Schema::id( __( 'ID of the post or page.', 'mcp-connect' ) ) ), array( 'id' ) ),
				'permission'  => static function ( $input = null ) {
					$input = (array) $input;
					return Helpers::can_for_post( $input['id'] ?? 0, 'delete_post', 'delete_posts' );
				},
				'execute'     => array( __CLASS__, 'delete_post' ),
			),
			array(
				'slug'        => 'list-revisions',
				'label'       => __( 'List revisions', 'mcp-connect' ),
				'description' => __( 'Lists saved revisions of a post or page, newest first.', 'mcp-connect' ),
				'input'       => Schema::object( array( 'id' => Schema::id( __( 'ID of the post or page.', 'mcp-connect' ) ) ), array( 'id' ) ),
				'permission'  => static function ( $input = null ) {
					$input = (array) $input;
					return Helpers::can_for_post( $input['id'] ?? 0, 'edit_post' );
				},
				'execute'     => array( __CLASS__, 'list_revisions' ),
			),
			array(
				'slug'        => 'restore-revision',
				'label'       => __( 'Restore revision', 'mcp-connect' ),
				'description' => __( 'Restores a post or page to an earlier revision (use list-revisions to find the revision ID).', 'mcp-connect' ),
				'type'        => 'write',
				'input'       => Schema::object( array( 'revision_id' => Schema::id( __( 'ID of the revision.', 'mcp-connect' ) ) ), array( 'revision_id' ) ),
				'permission'  => static function ( $input = null ) {
					$input    = (array) $input;
					$revision = wp_get_post_revision( absint( $input['revision_id'] ?? 0 ) );
					if ( ! $revision ) {
						return current_user_can( 'edit_posts' );
					}
					return current_user_can( 'edit_post', $revision->post_parent );
				},
				'execute'     => array( __CLASS__, 'restore_revision' ),
			),
		);
	}

	/**
	 * Ability callback: lists the post types the current user can edit.
	 */
	public static function list_post_types() {
		$items = array();
		foreach ( Helpers::post_types() as $name ) {
			$type = get_post_type_object( $name );
			if ( ! $type || ! current_user_can( $type->cap->edit_posts ) ) {
				continue;
			}
			$items[] = array(
				'name'         => $type->name,
				'label'        => $type->label,
				'hierarchical' => (bool) $type->hierarchical,
				'public'       => (bool) $type->public,
				'supports'     => array_keys( get_all_post_type_supports( $type->name ) ),
				'taxonomies'   => get_object_taxonomies( $type->name ),
			);
		}
		return array( 'post_types' => $items );
	}

	/**
	 * Ability callback: searches posts, pages or custom post types.
	 *
	 * @param mixed $input Ability input.
	 */
	public static function find_posts( $input = null ) {
		$input     = (array) $input;
		$post_type = (string) ( $input['post_type'] ?? 'post' );

		if ( 'any' === $post_type ) {
			$post_type = Helpers::post_types();
		} elseif ( ! Helpers::is_allowed_post_type( $post_type ) ) {
			return new WP_Error(
				'invalid_post_type',
				sprintf(
					/* translators: %s: post type name. */
					__( 'Unknown or unsupported post type "%s". Use list-post-types to see what\'s available.', 'mcp-connect' ),
					$post_type
				)
			);
		}

		$per_page = Helpers::per_page( $input );
		$page     = Helpers::page( $input );
		$args     = array(
			'post_type'           => $post_type,
			'post_status'         => ! empty( $input['status'] ) ? array_map( 'strval', (array) $input['status'] ) : self::STATUSES,
			'posts_per_page'      => $per_page,
			'paged'               => $page,
			'orderby'             => (string) ( $input['orderby'] ?? 'date' ),
			'order'               => strtoupper( (string) ( $input['order'] ?? 'desc' ) ),
			'perm'                => 'readable',
			'ignore_sticky_posts' => true,
		);
		if ( ! empty( $input['search'] ) ) {
			$args['s'] = (string) $input['search'];
		}
		if ( ! empty( $input['author'] ) ) {
			$args['author'] = (int) $input['author'];
		}
		if ( isset( $input['parent'] ) ) {
			$args['post_parent'] = (int) $input['parent'];
		}
		if ( ! empty( $input['taxonomy'] ) && ! empty( $input['terms'] ) ) {
			$terms             = (array) $input['terms'];
			$numeric           = count( array_filter( $terms, 'is_numeric' ) ) === count( $terms );
			$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				array(
					'taxonomy' => (string) $input['taxonomy'],
					'field'    => $numeric ? 'term_id' : 'slug',
					'terms'    => $numeric ? array_map( 'intval', $terms ) : array_map( 'strval', $terms ),
				),
			);
		}

		$query = new WP_Query( $args );
		$items = array();
		foreach ( $query->posts as $post ) {
			$items[] = array(
				'id'       => $post->ID,
				'type'     => $post->post_type,
				'status'   => $post->post_status,
				'title'    => $post->post_title,
				'slug'     => $post->post_name,
				'date'     => $post->post_date,
				'modified' => $post->post_modified,
				'author'   => (int) $post->post_author,
				'parent'   => (int) $post->post_parent,
				'link'     => get_permalink( $post ),
			);
		}

		return Helpers::paged( $items, (int) $query->found_posts, $per_page, $page );
	}

	/**
	 * Ability callback: gets one post, page or custom post type item.
	 *
	 * @param mixed $input Ability input.
	 */
	public static function get_post( $input = null ) {
		$input = (array) $input;
		$post  = Helpers::get_post( $input['id'] ?? 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		return Helpers::format_post( $post, (bool) ( $input['include_content'] ?? true ), (bool) ( $input['include_meta'] ?? false ) );
	}

	/**
	 * Maps ability input to wp_insert_post() fields.
	 *
	 * @param array $input Input.
	 */
	private static function post_array( array $input ): array {
		$map = array(
			'title'      => 'post_title',
			'content'    => 'post_content',
			'excerpt'    => 'post_excerpt',
			'status'     => 'post_status',
			'slug'       => 'post_name',
			'parent'     => 'post_parent',
			'menu_order' => 'menu_order',
			'author'     => 'post_author',
			'template'   => 'page_template',
		);

		$post = array();
		foreach ( $map as $from => $to ) {
			if ( array_key_exists( $from, $input ) ) {
				$post[ $to ] = $input[ $from ];
			}
		}
		if ( ! empty( $input['date'] ) ) {
			$post['post_date']     = (string) $input['date'];
			$post['post_date_gmt'] = get_gmt_from_date( (string) $input['date'] );
			$post['edit_date']     = true;
		}
		return $post;
	}

	/**
	 * Applies featured image, terms and meta after saving.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $input   Input.
	 * @return string[] Warnings.
	 */
	private static function apply_extras( int $post_id, array $input ): array {
		$warnings = array();

		if ( array_key_exists( 'featured_media', $input ) ) {
			$media_id = (int) $input['featured_media'];
			if ( 0 === $media_id ) {
				delete_post_thumbnail( $post_id );
			} elseif ( ! wp_attachment_is_image( $media_id ) ) {
				$warnings[] = sprintf(
					/* translators: %d: attachment ID. */
					__( 'Featured image not set: attachment %d is not an image.', 'mcp-connect' ),
					$media_id
				);
			} else {
				set_post_thumbnail( $post_id, $media_id );
			}
		}

		if ( ! empty( $input['terms'] ) && is_array( $input['terms'] ) ) {
			$result = Helpers::set_terms( $post_id, $input['terms'] );
			if ( is_wp_error( $result ) ) {
				$warnings[] = $result->get_error_message();
			}
		}

		if ( ! empty( $input['meta'] ) && is_array( $input['meta'] ) ) {
			$result = Helpers::set_meta( $post_id, $input['meta'] );
			if ( is_wp_error( $result ) ) {
				$warnings[] = $result->get_error_message();
			}
		}

		return $warnings;
	}

	/**
	 * Ability callback: creates a post, page or custom post type item.
	 *
	 * @param mixed $input Ability input.
	 */
	public static function create_post( $input = null ) {
		$input     = (array) $input;
		$post_type = (string) ( $input['post_type'] ?? 'post' );
		if ( ! Helpers::is_allowed_post_type( $post_type ) ) {
			return new WP_Error(
				'invalid_post_type',
				sprintf(
					/* translators: %s: post type name. */
					__( 'Unknown or unsupported post type "%s".', 'mcp-connect' ),
					$post_type
				)
			);
		}

		$post                = self::post_array( $input );
		$post['post_type']   = $post_type;
		$post['post_status'] = $post['post_status'] ?? 'draft';

		$post_id = wp_insert_post( wp_slash( $post ), true );
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		$warnings = self::apply_extras( $post_id, $input );
		$result   = Helpers::format_post( get_post( $post_id ) );
		if ( $warnings ) {
			$result['warnings'] = $warnings;
		}
		return $result;
	}

	/**
	 * Ability callback: updates the given fields of an existing item.
	 *
	 * @param mixed $input Ability input.
	 */
	public static function update_post( $input = null ) {
		$input    = (array) $input;
		$existing = Helpers::get_post( $input['id'] ?? 0 );
		if ( is_wp_error( $existing ) ) {
			return $existing;
		}

		$post = self::post_array( $input );
		if ( $post ) {
			$post['ID'] = $existing->ID;
			$result     = wp_update_post( wp_slash( $post ), true );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		$warnings = self::apply_extras( $existing->ID, $input );
		$result   = Helpers::format_post( get_post( $existing->ID ) );
		if ( $warnings ) {
			$result['warnings'] = $warnings;
		}
		return $result;
	}

	/**
	 * Ability callback: moves an item to the trash.
	 *
	 * @param mixed $input Ability input.
	 */
	public static function trash_post( $input = null ) {
		$input = (array) $input;
		$post  = Helpers::get_post( $input['id'] ?? 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( ! EMPTY_TRASH_DAYS ) {
			return new WP_Error( 'trash_disabled', __( 'The trash is disabled on this site, so trashing would delete permanently. Use delete-post if that is intended.', 'mcp-connect' ) );
		}
		if ( 'trash' === $post->post_status ) {
			return new WP_Error( 'already_trashed', __( 'This item is already in the trash.', 'mcp-connect' ) );
		}
		if ( ! wp_trash_post( $post->ID ) ) {
			return new WP_Error( 'trash_failed', __( 'The item could not be moved to the trash.', 'mcp-connect' ) );
		}
		return array(
			'id'      => $post->ID,
			'status'  => 'trash',
			'message' => sprintf(
				/* translators: %s: post title. */
				__( 'Moved "%s" to the trash.', 'mcp-connect' ),
				$post->post_title
			),
		);
	}

	/**
	 * Ability callback: restores an item from the trash.
	 *
	 * @param mixed $input Ability input.
	 */
	public static function restore_post( $input = null ) {
		$input = (array) $input;
		$post  = Helpers::get_post( $input['id'] ?? 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( 'trash' !== $post->post_status ) {
			return new WP_Error( 'not_trashed', __( 'This item is not in the trash.', 'mcp-connect' ) );
		}
		if ( ! wp_untrash_post( $post->ID ) ) {
			return new WP_Error( 'restore_failed', __( 'The item could not be restored.', 'mcp-connect' ) );
		}
		return Helpers::format_post( get_post( $post->ID ) );
	}

	/**
	 * Ability callback: permanently deletes an item.
	 *
	 * @param mixed $input Ability input.
	 */
	public static function delete_post( $input = null ) {
		$input = (array) $input;
		$post  = Helpers::get_post( $input['id'] ?? 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( ! wp_delete_post( $post->ID, true ) ) {
			return new WP_Error( 'delete_failed', __( 'The item could not be deleted.', 'mcp-connect' ) );
		}
		return array(
			'id'      => $post->ID,
			'deleted' => true,
			'message' => sprintf(
				/* translators: %s: title of the post or media item. */
				__( 'Permanently deleted "%s".', 'mcp-connect' ),
				$post->post_title
			),
		);
	}

	/**
	 * Ability callback: lists the revisions of an item.
	 *
	 * @param mixed $input Ability input.
	 */
	public static function list_revisions( $input = null ) {
		$input = (array) $input;
		$post  = Helpers::get_post( $input['id'] ?? 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$items = array();
		foreach ( wp_get_post_revisions( $post->ID ) as $revision ) {
			$items[] = array(
				'revision_id' => $revision->ID,
				'date'        => $revision->post_modified,
				'author'      => get_the_author_meta( 'display_name', (int) $revision->post_author ),
				'title'       => $revision->post_title,
				'autosave'    => wp_is_post_autosave( $revision ) ? true : false,
			);
		}
		return array(
			'post_id'   => $post->ID,
			'revisions' => $items,
		);
	}

	/**
	 * Ability callback: restores an item to an earlier revision.
	 *
	 * @param mixed $input Ability input.
	 */
	public static function restore_revision( $input = null ) {
		$input    = (array) $input;
		$revision = wp_get_post_revision( absint( $input['revision_id'] ?? 0 ) );
		if ( ! $revision ) {
			return new WP_Error( 'not_found', __( 'Revision not found.', 'mcp-connect' ) );
		}
		$post_id = wp_restore_post_revision( $revision->ID );
		if ( ! $post_id ) {
			return new WP_Error( 'restore_failed', __( 'The revision could not be restored.', 'mcp-connect' ) );
		}
		return Helpers::format_post( get_post( $post_id ) );
	}
}
