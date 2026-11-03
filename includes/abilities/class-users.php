<?php
/**
 * Users.
 *
 * @package McpConnect
 */

namespace McpConnect\Abilities;

use McpConnect\Helpers;
use McpConnect\Schema;
use WP_User_Query;

defined( 'ABSPATH' ) || exit;

/**
 * User abilities.
 */
class Users {

	/**
	 * Definitions of the user abilities.
	 */
	public static function definitions(): array {
		return array(
			array(
				'slug'        => 'find-users',
				'label'       => __( 'Find users', 'mcp-connect' ),
				'description' => __( 'Lists or searches user accounts, including email addresses and roles.', 'mcp-connect' ),
				'default'     => false, // Personal data: off until switched on.
				'input'       => Schema::object(
					array(
						'search'   => Schema::str( __( 'Text to search for in name, username or email.', 'mcp-connect' ) ),
						'role'     => Schema::str( __( 'Only users with this role, e.g. "editor".', 'mcp-connect' ) ),
						'per_page' => Schema::per_page(),
						'page'     => Schema::page(),
					)
				),
				'permission'  => static function () {
					return current_user_can( 'list_users' );
				},
				'execute'     => array( __CLASS__, 'find_users' ),
			),
		);
	}

	/**
	 * Ability callback: lists or searches user accounts.
	 *
	 * @param mixed $input Ability input.
	 */
	public static function find_users( $input = null ) {
		$input    = (array) $input;
		$per_page = Helpers::per_page( $input );
		$page     = Helpers::page( $input );
		$args     = array(
			'number'  => $per_page,
			'paged'   => $page,
			'orderby' => 'display_name',
		);
		if ( ! empty( $input['search'] ) ) {
			$args['search'] = '*' . (string) $input['search'] . '*';
		}
		if ( ! empty( $input['role'] ) ) {
			$args['role'] = (string) $input['role'];
		}

		$query = new WP_User_Query( $args );
		$items = array();
		foreach ( $query->get_results() as $user ) {
			$items[] = array(
				'id'           => $user->ID,
				'username'     => $user->user_login,
				'display_name' => $user->display_name,
				'email'        => $user->user_email,
				'roles'        => array_values( $user->roles ),
				'registered'   => $user->user_registered,
			);
		}
		return Helpers::paged( $items, (int) $query->get_total(), $per_page, $page );
	}
}
