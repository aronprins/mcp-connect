<?php
/**
 * Classic navigation menus.
 *
 * @package McpConnect
 */

namespace McpConnect\Abilities;

use McpConnect\Schema;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Menu abilities.
 */
class Menus {

	/**
	 * Definitions of the menu abilities.
	 */
	public static function definitions(): array {
		$can = static function () {
			return current_user_can( 'edit_theme_options' );
		};

		return array(
			array(
				'slug'        => 'list-menus',
				'label'       => __( 'List menus', 'mcp-connect' ),
				'description' => __( 'Lists classic navigation menus with their items and theme locations. Block themes use wp_navigation posts instead (find-posts with post_type "wp_navigation").', 'mcp-connect' ),
				'input'       => Schema::object(
					array( 'include_items' => Schema::bool( __( 'Include each menu\'s items.', 'mcp-connect' ), array( 'default' => true ) ) )
				),
				'permission'  => $can,
				'execute'     => array( __CLASS__, 'list_menus' ),
			),
			array(
				'slug'        => 'add-menu-item',
				'label'       => __( 'Add menu item', 'mcp-connect' ),
				'description' => __( 'Adds a link to a classic menu: either a post/page/term (object + object_id) or a custom URL.', 'mcp-connect' ),
				'type'        => 'write',
				'input'       => Schema::object(
					array(
						'menu_id'   => Schema::id( __( 'ID of the menu.', 'mcp-connect' ) ),
						'title'     => Schema::str( __( 'Link text. Defaults to the linked item\'s title.', 'mcp-connect' ) ),
						'url'       => Schema::str( __( 'Custom URL (for custom links).', 'mcp-connect' ) ),
						'object'    => Schema::str( __( 'What to link to: a post type such as "page" or "post", or a taxonomy such as "category".', 'mcp-connect' ) ),
						'object_id' => Schema::int( __( 'ID of the post or term to link to.', 'mcp-connect' ), array( 'minimum' => 1 ) ),
						'parent'    => Schema::int( __( 'Parent menu item ID, to create a sub-item.', 'mcp-connect' ), array( 'minimum' => 0 ) ),
						'position'  => Schema::int( __( 'Position in the menu (1 = first).', 'mcp-connect' ), array( 'minimum' => 1 ) ),
					),
					array( 'menu_id' )
				),
				'permission'  => $can,
				'execute'     => array( __CLASS__, 'add_menu_item' ),
			),
			array(
				'slug'        => 'delete-menu-item',
				'label'       => __( 'Remove menu item', 'mcp-connect' ),
				'description' => __( 'Removes an item from a classic menu.', 'mcp-connect' ),
				'type'        => 'delete',
				'input'       => Schema::object( array( 'id' => Schema::id( __( 'ID of the menu item.', 'mcp-connect' ) ) ), array( 'id' ) ),
				'permission'  => $can,
				'execute'     => array( __CLASS__, 'delete_menu_item' ),
			),
		);
	}

	/**
	 * Ability callback: lists classic menus, their items and theme locations.
	 *
	 * @param mixed $input Ability input.
	 */
	public static function list_menus( $input = null ) {
		$input     = (array) $input;
		$locations = get_nav_menu_locations();
		$menus     = array();

		foreach ( wp_get_nav_menus() as $menu ) {
			$data = array(
				'id'        => $menu->term_id,
				'name'      => $menu->name,
				'slug'      => $menu->slug,
				'locations' => array_keys( $locations, $menu->term_id, true ),
			);
			if ( $input['include_items'] ?? true ) {
				$data['items'] = array();
				foreach ( (array) wp_get_nav_menu_items( $menu ) as $item ) {
					$data['items'][] = array(
						'id'        => $item->ID,
						'title'     => $item->title,
						'url'       => $item->url,
						'type'      => $item->type,
						'object'    => $item->object,
						'object_id' => (int) $item->object_id,
						'parent'    => (int) $item->menu_item_parent,
						'position'  => (int) $item->menu_order,
					);
				}
			}
			$menus[] = $data;
		}

		return array(
			'menus'                => $menus,
			'registered_locations' => get_registered_nav_menus(),
		);
	}

	/**
	 * Ability callback: adds a post, term or custom link to a classic menu.
	 *
	 * @param mixed $input Ability input.
	 */
	public static function add_menu_item( $input = null ) {
		$input = (array) $input;
		$menu  = wp_get_nav_menu_object( absint( $input['menu_id'] ?? 0 ) );
		if ( ! $menu ) {
			return new WP_Error( 'not_found', __( 'Menu not found.', 'mcp-connect' ) );
		}

		$item = array(
			'menu-item-status'    => 'publish',
			'menu-item-parent-id' => absint( $input['parent'] ?? 0 ),
			'menu-item-position'  => absint( $input['position'] ?? 0 ),
		);
		if ( isset( $input['title'] ) ) {
			$item['menu-item-title'] = (string) $input['title'];
		}

		if ( ! empty( $input['object'] ) && ! empty( $input['object_id'] ) ) {
			$object = (string) $input['object'];
			if ( post_type_exists( $object ) ) {
				$item['menu-item-type'] = 'post_type';
			} elseif ( taxonomy_exists( $object ) ) {
				$item['menu-item-type'] = 'taxonomy';
			} else {
				return new WP_Error(
					'invalid_object',
					sprintf(
						/* translators: %s: object type given by the AI. */
						__( '"%s" is not a post type or taxonomy.', 'mcp-connect' ),
						$object
					)
				);
			}
			$item['menu-item-object']    = $object;
			$item['menu-item-object-id'] = absint( $input['object_id'] );
		} elseif ( ! empty( $input['url'] ) ) {
			$item['menu-item-type'] = 'custom';
			$item['menu-item-url']  = esc_url_raw( (string) $input['url'] );
			if ( empty( $item['menu-item-title'] ) ) {
				$item['menu-item-title'] = (string) $input['url'];
			}
		} else {
			return new WP_Error( 'missing_target', __( 'Pass either object + object_id, or url.', 'mcp-connect' ) );
		}

		$id = wp_update_nav_menu_item( $menu->term_id, 0, wp_slash( $item ) );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		return array(
			'id'      => (int) $id,
			'menu_id' => $menu->term_id,
			'message' => sprintf(
				/* translators: %s: menu name. */
				__( 'Added item to menu "%s".', 'mcp-connect' ),
				$menu->name
			),
		);
	}

	/**
	 * Ability callback: removes an item from a classic menu.
	 *
	 * @param mixed $input Ability input.
	 */
	public static function delete_menu_item( $input = null ) {
		$input = (array) $input;
		$item  = get_post( absint( $input['id'] ?? 0 ) );
		if ( ! $item || 'nav_menu_item' !== $item->post_type ) {
			return new WP_Error( 'not_found', __( 'Menu item not found.', 'mcp-connect' ) );
		}
		if ( ! wp_delete_post( $item->ID, true ) ) {
			return new WP_Error( 'delete_failed', __( 'The menu item could not be removed.', 'mcp-connect' ) );
		}
		return array(
			'id'      => $item->ID,
			'deleted' => true,
		);
	}
}
