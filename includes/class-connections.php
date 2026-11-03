<?php
/**
 * Connections: the adapter's default MCP server plus extra servers, each with
 * its own abilities, access rules and instructions.
 *
 * @package McpConnect
 */

namespace McpConnect;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Connection model and adapter wiring.
 */
class Connections {

	const OPTION         = 'mcp_connect_connections';
	const NAMESPACE_REST = 'mcp-connect';
	const DEFAULT_ROUTE  = '/mcp/mcp-adapter-default-server';
	const ACCESS_MODES   = array( 'logins', 'users', 'roles', 'anyone' );

	/**
	 * Hooks the connections into the MCP Adapter and the REST API.
	 */
	public static function init() {
		add_filter( 'mcp_adapter_default_server_config', array( __CLASS__, 'default_server_config' ), 20 );
		add_filter( 'mcp_adapter_create_default_server', array( __CLASS__, 'create_default_server' ) );
		add_action( 'mcp_adapter_init', array( __CLASS__, 'register_servers' ), 20 );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'gate' ), 5, 3 );
	}

	// Model.

	/**
	 * A connection with default values.
	 *
	 * @param string $id ID.
	 */
	public static function blank( string $id = '' ): array {
		return array(
			'id'           => $id,
			'name'         => '',
			'enabled'      => true,
			'abilities'    => 'all', // 'all' or a list of ability names.
			'access'       => 'logins',
			'users'        => array(),
			'roles'        => array(),
			'instructions' => '',
		);
	}

	/**
	 * All connections, default first.
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();

		$default       = wp_parse_args( $stored['default'] ?? array(), self::blank( 'default' ) );
		$default['id'] = 'default';
		// An unrenamed default connection is stored without a name, so it shows in each admin's language.
		$default['name'] = in_array( $default['name'], array( '', 'Default' ), true ) ? __( 'Default', 'mcp-connect' ) : $default['name'];
		// The default connection always offers every available ability.
		$default['abilities'] = 'all';

		$all = array( 'default' => $default );
		foreach ( $stored as $id => $connection ) {
			if ( 'default' === $id || ! is_array( $connection ) ) {
				continue;
			}
			$all[ $id ]       = wp_parse_args( $connection, self::blank( $id ) );
			$all[ $id ]['id'] = (string) $id;
		}
		return $all;
	}

	/**
	 * One connection by ID.
	 *
	 * @param string $id ID.
	 */
	public static function get( string $id ): ?array {
		$all = self::all();
		return $all[ $id ] ?? null;
	}

	/**
	 * Validates and stores a connection.
	 *
	 * @param array $connection Connection data.
	 * @param bool  $is_new     Whether it's being created.
	 * @return array|WP_Error Saved connection.
	 */
	public static function save( array $connection, bool $is_new ) {
		$all = self::all();
		$id  = (string) $connection['id'];

		if ( $is_new ) {
			$id = sanitize_title( $id ? $id : $connection['name'] );
			if ( '' === $id || 'default' === $id ) {
				return new WP_Error( 'invalid_slug', __( 'Choose a different address name (letters, numbers and dashes).', 'mcp-connect' ) );
			}
			if ( isset( $all[ $id ] ) ) {
				return new WP_Error(
					'slug_taken',
					sprintf(
						/* translators: %s: connection address name. */
						__( 'There is already a connection with the address "%s".', 'mcp-connect' ),
						$id
					)
				);
			}
		} elseif ( ! isset( $all[ $id ] ) ) {
			return new WP_Error( 'not_found', __( 'Connection not found.', 'mcp-connect' ) );
		}

		$clean         = self::blank( $id );
		$clean['name'] = sanitize_text_field( (string) ( $connection['name'] ?? '' ) );
		if ( 'default' === $id && __( 'Default', 'mcp-connect' ) === $clean['name'] ) {
			$clean['name'] = ''; // Stays translatable; see all().
		} elseif ( '' === $clean['name'] ) {
			$clean['name'] = 'default' === $id ? '' : ucfirst( str_replace( '-', ' ', $id ) );
		}
		$clean['enabled'] = ! empty( $connection['enabled'] );
		$clean['access']  = in_array( $connection['access'] ?? '', self::ACCESS_MODES, true ) ? $connection['access'] : 'logins';
		$clean['users']   = array_values( array_filter( array_map( 'absint', (array) ( $connection['users'] ?? array() ) ) ) );
		$clean['roles']   = array_values( array_intersect( array_map( 'sanitize_key', (array) ( $connection['roles'] ?? array() ) ), array_keys( wp_roles()->get_names() ) ) );

		$clean['instructions'] = sanitize_textarea_field( (string) ( $connection['instructions'] ?? '' ) );

		if ( 'default' === $id ) {
			$clean['abilities'] = 'all';
		} else {
			$abilities          = $connection['abilities'] ?? array();
			$clean['abilities'] = 'all' === $abilities
				? 'all'
				: array_values( array_unique( array_map( 'sanitize_text_field', (array) $abilities ) ) );
		}

		$stored        = get_option( self::OPTION, array() );
		$stored        = is_array( $stored ) ? $stored : array();
		$stored[ $id ] = $clean;
		update_option( self::OPTION, $stored, false );

		return self::get( $id );
	}

	/**
	 * Deletes an extra connection (the default one can only be switched off).
	 *
	 * @param string $id ID.
	 */
	public static function delete( string $id ): bool {
		if ( 'default' === $id ) {
			return false;
		}
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) || ! isset( $stored[ $id ] ) ) {
			return false;
		}
		unset( $stored[ $id ] );
		update_option( self::OPTION, $stored, false );
		Connection::forget_status( $id );
		return true;
	}

	// Addresses.

	/**
	 * REST route of a connection.
	 *
	 * @param string $id ID.
	 */
	public static function route( string $id ): string {
		return 'default' === $id ? self::DEFAULT_ROUTE : '/' . self::NAMESPACE_REST . '/' . $id;
	}

	/**
	 * Endpoint URL of a connection.
	 *
	 * @param string $id ID.
	 */
	public static function endpoint( string $id ): string {
		return rest_url( ltrim( self::route( $id ), '/' ) );
	}

	/**
	 * MCP Adapter server ID of a connection.
	 *
	 * @param string $id ID.
	 */
	public static function server_id( string $id ): string {
		return 'default' === $id ? 'mcp-adapter-default-server' : 'mcp-connect-' . $id;
	}

	/**
	 * Which connection a REST route belongs to.
	 *
	 * @param string $route REST route.
	 */
	public static function for_route( string $route ): ?array {
		foreach ( self::all() as $id => $connection ) {
			$base = self::route( $id );
			if ( $route === $base || 0 === strpos( $route, $base . '/' ) ) {
				return $connection;
			}
		}
		return null;
	}

	// Abilities per connection.

	/**
	 * MCP type of an ability: tool, resource or prompt.
	 *
	 * @param \WP_Ability $ability Ability.
	 */
	public static function mcp_type( $ability ): string {
		$mcp  = $ability->get_meta_item( 'mcp', array() );
		$type = is_array( $mcp ) ? ( $mcp['type'] ?? 'tool' ) : 'tool';
		return in_array( $type, array( 'tool', 'resource', 'prompt' ), true ) ? $type : 'tool';
	}

	/**
	 * Abilities connections can offer: this plugin's switched-on abilities plus
	 * other abilities that are available over MCP.
	 *
	 * @return array<string,array> name => [label, description, type, source]
	 */
	public static function available_abilities(): array {
		if ( ! function_exists( 'wp_get_abilities' ) ) {
			return array();
		}
		$available = array();
		foreach ( wp_get_abilities() as $ability ) {
			$name = $ability->get_name();
			if ( 0 === strpos( $name, 'mcp-adapter/' ) ) {
				continue;
			}
			$ours = 0 === strpos( $name, PREFIX );
			if ( ! $ours && ! Exposure::is_public( $ability ) ) {
				continue;
			}
			$annotations        = (array) $ability->get_meta_item( 'annotations', array() );
			$kind               = ! empty( $annotations['readonly'] ) ? 'read' : ( ! empty( $annotations['destructive'] ) ? 'delete' : 'write' );
			$available[ $name ] = array(
				'label'       => $ability->get_label(),
				'description' => $ability->get_description(),
				'type'        => self::mcp_type( $ability ),
				'kind'        => 'tool' === self::mcp_type( $ability ) ? $kind : 'read',
				'source'      => $ours ? 'mcp-connect' : 'external',
			);
		}
		return $available;
	}

	/**
	 * Ability names a connection offers, grouped by MCP type.
	 *
	 * @param array $connection Connection.
	 * @return array{tool:string[],resource:string[],prompt:string[]}
	 */
	public static function abilities_for( array $connection ): array {
		$available = self::available_abilities();
		$names     = 'all' === $connection['abilities'] ? array_keys( $available ) : array_values( array_intersect( (array) $connection['abilities'], array_keys( $available ) ) );

		$grouped = array(
			'tool'     => array(),
			'resource' => array(),
			'prompt'   => array(),
		);
		foreach ( $names as $name ) {
			$grouped[ $available[ $name ]['type'] ][] = $name;
		}
		return $grouped;
	}

	// Instructions sent to the AI when it connects.

	/**
	 * Instructions sent to the AI when no custom text is set.
	 */
	public static function default_instructions(): string {
		$lines = array(
			sprintf(
				/* translators: 1: site name, 2: site URL. */
				__( 'You are connected to the WordPress site "%1$s" (%2$s).', 'mcp-connect' ),
				get_bloginfo( 'name' ),
				home_url()
			),
			'- ' . __( 'Look things up before changing them: find posts, pages or terms first, then work with their IDs.', 'mcp-connect' ),
			'- ' . __( 'Write post and page content as WordPress block markup. list-block-types and list-block-patterns show what this site supports.', 'mcp-connect' ),
			'- ' . __( 'New posts and pages are drafts unless the user asks you to publish.', 'mcp-connect' ),
			'- ' . __( 'Confirm with the user before trashing or deleting anything.', 'mcp-connect' ),
		);
		return implode( "\n", $lines );
	}

	/**
	 * Instructions sent to the AI for a connection.
	 *
	 * @param array $connection Connection.
	 */
	public static function instructions( array $connection ): string {
		return '' !== trim( (string) $connection['instructions'] ) ? $connection['instructions'] : self::default_instructions();
	}

	// Adapter wiring.

	/**
	 * Filters whether the MCP Adapter creates its default server.
	 *
	 * @param mixed $create Whether to create it.
	 */
	public static function create_default_server( $create ) {
		$default = self::get( 'default' );
		return $create && $default && $default['enabled'];
	}

	/**
	 * Configures the adapter's default server.
	 *
	 * @param array $config Server config.
	 */
	public static function default_server_config( $config ) {
		if ( ! is_array( $config ) ) {
			return $config;
		}
		$default = self::get( 'default' );

		$tools = isset( $config['tools'] ) && is_array( $config['tools'] ) ? $config['tools'] : array();
		if ( Settings::get( 'direct_tools' ) || Settings::get( 'named_external' ) ) {
			foreach ( self::available_abilities() as $name => $ability ) {
				if ( 'tool' !== $ability['type'] ) {
					continue;
				}
				$wanted = 'mcp-connect' === $ability['source'] ? Settings::get( 'direct_tools' ) : Settings::get( 'named_external' );
				if ( $wanted ) {
					$tools[] = $name;
				}
			}
		}
		$config['tools'] = array_values( array_unique( $tools ) );

		$config['server_name']           = wp_strip_all_tags( get_bloginfo( 'name' ) ) . ' (WordPress)';
		$config['server_description']    = self::instructions( $default );
		$config['error_handler']         = Adapter_Bridge::error_handler();
		$config['observability_handler'] = Adapter_Bridge::observability_handler();

		return $config;
	}

	/**
	 * Creates the extra connections as MCP servers.
	 *
	 * @param object $adapter The MCP Adapter instance.
	 */
	public static function register_servers( $adapter ) {
		if ( ! is_object( $adapter ) || ! method_exists( $adapter, 'create_server' ) || ! class_exists( '\WP\MCP\Transport\HttpTransport' ) ) {
			return;
		}
		foreach ( self::all() as $id => $connection ) {
			if ( 'default' === $id || ! $connection['enabled'] ) {
				continue;
			}
			$abilities = self::abilities_for( $connection );
			$result    = $adapter->create_server(
				self::server_id( $id ),
				self::NAMESPACE_REST,
				$id,
				wp_strip_all_tags( get_bloginfo( 'name' ) ) . ' – ' . $connection['name'],
				self::instructions( $connection ),
				VERSION,
				array( \WP\MCP\Transport\HttpTransport::class ),
				Adapter_Bridge::error_handler(),
				Adapter_Bridge::observability_handler(),
				$abilities['tool'],
				$abilities['resource'],
				$abilities['prompt'],
				static function () use ( $connection ) {
					return is_user_logged_in() && ! Settings::get( 'paused' ) && self::user_allowed( $connection );
				}
			);
			if ( is_wp_error( $result ) && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'MCP Connect: could not create connection "' . $id . '": ' . $result->get_error_message() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
		}
	}

	// Access.

	/**
	 * Whether the current user may use a connection.
	 *
	 * @param array $connection Connection.
	 */
	public static function user_allowed( array $connection ): bool {
		$user = wp_get_current_user();
		if ( ! $user->exists() ) {
			return false;
		}
		switch ( $connection['access'] ) {
			case 'anyone':
				return true;
			case 'users':
				return in_array( $user->ID, array_map( 'intval', $connection['users'] ), true );
			case 'roles':
				return (bool) array_intersect( $user->roles, $connection['roles'] );
			case 'logins':
			default:
				return Logins::current_request_uses_login();
		}
	}

	/**
	 * Blocks MCP requests that the connection's access rules (or the pause switch) don't allow.
	 *
	 * @param mixed            $result  Pre-dispatch result.
	 * @param \WP_REST_Server  $server  Server.
	 * @param \WP_REST_Request $request Request.
	 */
	public static function gate( $result, $server, $request ) {
		if ( null !== $result || ! $request instanceof \WP_REST_Request ) {
			return $result;
		}
		$connection = self::for_route( $request->get_route() );
		if ( ! $connection ) {
			return $result;
		}
		if ( Settings::get( 'paused' ) ) {
			return new WP_Error( 'mcp_connect_paused', __( 'AI access to this site is paused by an administrator.', 'mcp-connect' ), array( 'status' => 503 ) );
		}
		if ( ! is_user_logged_in() ) {
			return $result; // The adapter answers with its own 401.
		}
		if ( ! self::user_allowed( $connection ) ) {
			return new WP_Error(
				'mcp_connect_forbidden',
				__( 'This user is not allowed to use this MCP connection. An administrator can change who may connect in Tools → MCP Connect → Connections.', 'mcp-connect' ),
				array( 'status' => 403 )
			);
		}
		return $result;
	}

	/**
	 * Human-readable summary of who may use a connection.
	 *
	 * @param array $connection Connection.
	 */
	public static function access_label( array $connection ): string {
		switch ( $connection['access'] ) {
			case 'anyone':
				return __( 'Any logged-in user', 'mcp-connect' );
			case 'users':
				$names = array();
				foreach ( $connection['users'] as $user_id ) {
					$user = get_userdata( (int) $user_id );
					if ( $user ) {
						$names[] = $user->user_login;
					}
				}
				return $names
					/* translators: %s: comma-separated usernames. */
					? sprintf( __( 'Users: %s', 'mcp-connect' ), implode( ', ', $names ) )
					: __( 'Nobody (no users chosen)', 'mcp-connect' );
			case 'roles':
				$names = wp_roles()->get_names();
				$roles = array_map(
					static function ( $role ) use ( $names ) {
						return translate_user_role( $names[ $role ] ?? $role );
					},
					$connection['roles']
				);
				return $roles
					/* translators: %s: comma-separated role names. */
					? sprintf( __( 'Roles: %s', 'mcp-connect' ), implode( ', ', $roles ) )
					: __( 'Nobody (no roles chosen)', 'mcp-connect' );
			default:
				return __( 'MCP Connect logins only', 'mcp-connect' );
		}
	}
}
