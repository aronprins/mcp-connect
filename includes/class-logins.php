<?php
/**
 * AI logins: WordPress users with an "MCP Connect" application password.
 *
 * @package McpConnect
 */

namespace McpConnect;

use WP_Application_Passwords;
use WP_Error;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Login management.
 */
class Logins {

	const APP_NAME   = 'MCP Connect';
	const SECRET_TTL = 30 * MINUTE_IN_SECONDS;

	/**
	 * MCP Connect application passwords of a user.
	 *
	 * @param int $user_id User ID.
	 */
	public static function passwords_of( int $user_id ): array {
		$items = array();
		foreach ( WP_Application_Passwords::get_user_application_passwords( $user_id ) as $item ) {
			if ( self::APP_NAME === $item['name'] ) {
				$items[] = $item;
			}
		}
		return $items;
	}

	/**
	 * Whether a user has an MCP Connect password.
	 *
	 * @param int $user_id User ID.
	 */
	public static function is_login( int $user_id ): bool {
		return (bool) self::passwords_of( $user_id );
	}

	/**
	 * All users that currently have an MCP Connect password.
	 *
	 * @return WP_User[]
	 */
	public static function all(): array {
		$users = get_users(
			array(
				'meta_key'     => WP_Application_Passwords::USERMETA_KEY_APPLICATION_PASSWORDS, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_compare' => 'EXISTS',
				'number'       => 200,
			)
		);
		return array_values(
			array_filter(
				$users,
				static function ( $user ) {
					return self::is_login( $user->ID );
				}
			)
		);
	}

	/**
	 * Most recent use of a login's MCP Connect password (WordPress records it at most once a day).
	 *
	 * @param int $user_id User ID.
	 */
	public static function last_used( int $user_id ): ?int {
		$last = null;
		foreach ( self::passwords_of( $user_id ) as $item ) {
			if ( ! empty( $item['last_used'] ) ) {
				$last = max( (int) $last, (int) $item['last_used'] );
			}
		}
		return $last;
	}

	/**
	 * Creates (or replaces) a user's MCP Connect password and keeps it briefly for the admin.
	 *
	 * @param WP_User $user User.
	 * @return string|WP_Error
	 */
	public static function create_password( WP_User $user ) {
		if ( ! wp_is_application_passwords_available_for_user( $user ) ) {
			return new WP_Error(
				'app_passwords_unavailable',
				wp_is_application_passwords_available()
					? __( 'Application Passwords are disabled for this user (a security plugin may be blocking them).', 'mcp-connect' )
					: __( 'Application Passwords are not available on this site. WordPress only allows them over HTTPS, and a security plugin may also turn them off.', 'mcp-connect' )
			);
		}

		self::delete_passwords( $user->ID );

		$created = WP_Application_Passwords::create_new_application_password( $user->ID, array( 'name' => self::APP_NAME ) );
		if ( is_wp_error( $created ) ) {
			return $created;
		}

		$secrets              = self::secrets();
		$secrets[ $user->ID ] = array(
			'login'    => $user->user_login,
			'password' => $created[0],
			'created'  => time(),
		);
		set_transient( self::secret_key(), $secrets, self::SECRET_TTL );

		return $created[0];
	}

	/**
	 * Deletes a user's MCP Connect passwords.
	 *
	 * @param int $user_id User ID.
	 */
	public static function delete_passwords( int $user_id ) {
		foreach ( self::passwords_of( $user_id ) as $item ) {
			WP_Application_Passwords::delete_application_password( $user_id, $item['uuid'] );
		}
		$secrets = self::secrets();
		if ( isset( $secrets[ $user_id ] ) ) {
			unset( $secrets[ $user_id ] );
			set_transient( self::secret_key(), $secrets, self::SECRET_TTL );
		}
	}

	/**
	 * Transient key holding recently created passwords for the current admin.
	 */
	private static function secret_key(): string {
		return 'mcp_connect_secrets_' . get_current_user_id();
	}

	/**
	 * Recently created passwords for the current admin.
	 */
	private static function secrets(): array {
		$secrets = get_transient( self::secret_key() );
		return is_array( $secrets ) ? $secrets : array();
	}

	/**
	 * Plain password created by the current admin in the last 30 minutes, if any.
	 *
	 * @param int $user_id Login user ID.
	 */
	public static function secret( int $user_id ): ?array {
		$secrets = self::secrets();
		if ( empty( $secrets[ $user_id ] ) || ! self::is_login( $user_id ) ) {
			return null;
		}
		return $secrets[ $user_id ];
	}

	/**
	 * Whether the current request was authenticated with an MCP Connect password
	 * (or, for cookie-authenticated requests, whether the user is a login).
	 */
	public static function current_request_uses_login(): bool {
		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			return false;
		}
		$uuid = rest_get_authenticated_app_password();
		if ( ! $uuid ) {
			return self::is_login( $user_id );
		}
		foreach ( self::passwords_of( $user_id ) as $item ) {
			if ( $item['uuid'] === $uuid ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Readable role names of a user.
	 *
	 * @param WP_User $user User.
	 */
	public static function role_label( WP_User $user ): string {
		$names = wp_roles()->get_names();
		$roles = array_map(
			static function ( $role ) use ( $names ) {
				return translate_user_role( $names[ $role ] ?? ucfirst( $role ) );
			},
			$user->roles
		);
		return $roles ? implode( ', ', $roles ) : __( 'No role', 'mcp-connect' );
	}
}
