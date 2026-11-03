<?php
/**
 * Adapter status, setup state, connection detection and self-test.
 *
 * @package McpConnect
 */

namespace McpConnect;

use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Connection status helpers.
 */
class Connection {

	const STATUS_OPTION   = 'mcp_connect_status';
	const SETUP_OPTION    = 'mcp_connect_setup';
	const ADAPTER_SLUG    = 'mcp-adapter';
	const ADAPTER_FILE    = 'mcp-adapter/mcp-adapter.php';
	const SELFTEST_HEADER = 'X-MCP-Connect-Selftest';

	/**
	 * Registers connection tracking and the AJAX handlers.
	 */
	public static function init() {
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'track' ), 10, 3 );
		add_action( 'wp_ajax_mcp_connect_status', array( __CLASS__, 'ajax_status' ) );
		add_action( 'wp_ajax_mcp_connect_selftest', array( __CLASS__, 'ajax_selftest' ) );
	}

	// Adapter.

	/**
	 * Whether the MCP Adapter is active, installed but inactive, or missing.
	 *
	 * @return string 'active', 'installed' or 'missing'.
	 */
	public static function adapter_state(): string {
		if ( class_exists( '\WP\MCP\Core\McpAdapter' ) ) {
			return 'active';
		}
		Helpers::require_admin( 'plugin.php' );
		return array_key_exists( self::ADAPTER_FILE, get_plugins() ) ? 'installed' : 'missing';
	}

	/**
	 * Endpoint URL of the default connection.
	 */
	public static function endpoint(): string {
		return Connections::endpoint( 'default' );
	}

	// Setup state (the guided setup works with the default connection and one login).

	/**
	 * Guided-setup state.
	 */
	public static function setup(): array {
		$setup = get_option( self::SETUP_OPTION, array() );
		return wp_parse_args(
			is_array( $setup ) ? $setup : array(),
			array(
				'user_id'   => 0,
				'preset'    => '',
				'dismissed' => false,
			)
		);
	}

	/**
	 * Saves changes to the guided-setup state.
	 *
	 * @param array $changes Changes to apply.
	 */
	public static function update_setup( array $changes ) {
		update_option( self::SETUP_OPTION, array_merge( self::setup(), $changes ), false );
	}

	/**
	 * The login chosen during setup.
	 */
	public static function login_user(): ?WP_User {
		$user_id = (int) self::setup()['user_id'];
		$user    = $user_id ? get_userdata( $user_id ) : false;
		return $user ? $user : null;
	}

	/**
	 * Whether the setup login still has an MCP Connect password.
	 */
	public static function has_app_password(): bool {
		$user = self::login_user();
		return $user && Logins::is_login( $user->ID );
	}

	/**
	 * Creates (or replaces) the setup login's password.
	 *
	 * @param WP_User $user User.
	 * @return string|\WP_Error
	 */
	public static function create_app_password( WP_User $user ) {
		$password = Logins::create_password( $user );
		if ( ! is_wp_error( $password ) ) {
			self::update_setup( array( 'user_id' => $user->ID ) );
		}
		return $password;
	}

	/**
	 * The setup login's password, if it was created in the last 30 minutes.
	 */
	public static function secret(): ?array {
		$user = self::login_user();
		return $user ? Logins::secret( $user->ID ) : null;
	}

	/**
	 * Revokes every MCP Connect login and clears connection records.
	 */
	public static function revoke() {
		foreach ( Logins::all() as $user ) {
			Logins::delete_passwords( $user->ID );
		}
		delete_option( self::STATUS_OPTION );
	}

	// Connection detection (per connection).

	/**
	 * Notes when an MCP client talks to the site.
	 *
	 * @param mixed            $result  Pre-dispatch result (passed through untouched).
	 * @param \WP_REST_Server  $server  Server.
	 * @param \WP_REST_Request $request Request.
	 */
	public static function track( $result, $server, $request ) {
		if ( null !== $result || ! $request instanceof \WP_REST_Request || ! is_user_logged_in() || $request->get_header( self::SELFTEST_HEADER ) ) {
			return $result;
		}
		$connection = Connections::for_route( $request->get_route() );
		if ( ! $connection ) {
			return $result;
		}

		$body    = json_decode( (string) $request->get_body(), true );
		$message = is_array( $body ) && isset( $body[0] ) && is_array( $body[0] ) ? $body[0] : $body;
		$method  = is_array( $message ) ? (string) ( $message['method'] ?? '' ) : '';
		$all     = self::all_status();
		$status  = $all[ $connection['id'] ] ?? array();
		$user    = wp_get_current_user();
		$now     = time();

		$is_initialize = 'initialize' === $method;
		$fresh         = ! empty( $status['last_seen'] ) && $now - (int) $status['last_seen'] < 60 && (int) ( $status['user_id'] ?? 0 ) === $user->ID;
		if ( ! $is_initialize && $fresh ) {
			return $result; // Avoid a database write on every request.
		}

		$status['last_seen']  = $now;
		$status['user_id']    = $user->ID;
		$status['user_login'] = $user->user_login;
		if ( empty( $status['first_seen'] ) ) {
			$status['first_seen'] = $now;
		}
		if ( $is_initialize ) {
			$client                   = $message['params']['clientInfo'] ?? array();
			$status['client']         = sanitize_text_field( (string) ( $client['name'] ?? '' ) );
			$status['client_version'] = sanitize_text_field( (string) ( $client['version'] ?? '' ) );
		}
		$all[ $connection['id'] ] = $status;
		update_option( self::STATUS_OPTION, $all, false );

		return $result;
	}

	/**
	 * Status per connection ID. Older versions stored a single status for the default connection.
	 */
	public static function all_status(): array {
		$status = get_option( self::STATUS_OPTION, array() );
		if ( ! is_array( $status ) ) {
			return array();
		}
		if ( isset( $status['last_seen'] ) ) {
			$status = array( 'default' => $status );
		}
		return $status;
	}

	/**
	 * Connection status of one connection.
	 *
	 * @param string $id ID.
	 */
	public static function status( string $id = 'default' ): array {
		$all = self::all_status();
		return $all[ $id ] ?? array();
	}

	/**
	 * Removes the stored status of a connection.
	 *
	 * @param string $id ID.
	 */
	public static function forget_status( string $id ) {
		$all = self::all_status();
		unset( $all[ $id ] );
		update_option( self::STATUS_OPTION, $all, false );
	}

	/**
	 * Whether any connection has been used.
	 */
	public static function is_connected(): bool {
		foreach ( self::all_status() as $status ) {
			if ( ! empty( $status['last_seen'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The most recently used connection's status.
	 */
	public static function latest(): array {
		$latest = array();
		foreach ( self::all_status() as $id => $status ) {
			if ( (int) ( $status['last_seen'] ?? 0 ) > (int) ( $latest['last_seen'] ?? 0 ) ) {
				$latest       = $status;
				$latest['id'] = $id;
			}
		}
		return $latest;
	}

	/**
	 * Human-readable summary for one connection (or the latest one when null).
	 *
	 * @param string|null $id Connection ID.
	 */
	public static function describe( ?string $id = null ): array {
		$status = null === $id ? self::latest() : self::status( $id );
		if ( empty( $status['last_seen'] ) ) {
			return array(
				'connected' => false,
				'text'      => __( 'Waiting for your AI app to connect…', 'mcp-connect' ),
			);
		}
		$client     = ! empty( $status['client'] ) ? self::client_label( $status['client'] ) : __( 'An MCP client', 'mcp-connect' );
		$user       = $status['user_login'] ?? '?';
		$since      = human_time_diff( (int) $status['last_seen'] );
		$connection = null;
		if ( null === $id && ! empty( $status['id'] ) && 'default' !== $status['id'] ) {
			$connection = Connections::get( $status['id'] );
		}
		if ( $connection ) {
			$text = sprintf(
				/* translators: 1: AI app name, e.g. Claude, 2: connection name, 3: username, 4: time span, e.g. "5 mins". */
				__( '%1$s connected to "%2$s" as %3$s. Last activity %4$s ago.', 'mcp-connect' ),
				$client,
				$connection['name'],
				$user,
				$since
			);
		} else {
			$text = sprintf(
				/* translators: 1: AI app name, e.g. Claude, 2: username, 3: time span, e.g. "5 mins". */
				__( '%1$s connected as %2$s. Last activity %3$s ago.', 'mcp-connect' ),
				$client,
				$user,
				$since
			);
		}
		return array(
			'connected' => true,
			'client'    => $client,
			'user'      => $status['user_login'] ?? '',
			/* translators: %s: time span, e.g. "5 mins". */
			'ago'       => sprintf( __( '%s ago', 'mcp-connect' ), $since ),
			'text'      => $text,
		);
	}

	/**
	 * Friendly name for an MCP client.
	 *
	 * @param string $client Client.
	 */
	private static function client_label( string $client ): string {
		$known = array(
			'claude-ai'            => 'Claude',
			'claude-code'          => 'Claude Code',
			'mcp-wordpress-remote' => __( 'Claude Desktop (via mcp-wordpress-remote)', 'mcp-connect' ),
		);
		return $known[ strtolower( $client ) ] ?? $client;
	}

	/**
	 * AJAX: live connection status for the setup and connect screens.
	 */
	public static function ajax_status() {
		check_ajax_referer( 'mcp_connect_ajax' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$id = isset( $_POST['connection'] ) ? sanitize_key( wp_unslash( $_POST['connection'] ) ) : 'default';
		wp_send_json_success( self::describe( $id ) );
	}

	// Self-test: call an MCP endpoint from the server, the way an AI app would.

	/**
	 * AJAX: runs the connection self-test.
	 */
	public static function ajax_selftest() {
		check_ajax_referer( 'mcp_connect_ajax' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$id      = isset( $_POST['connection'] ) ? sanitize_key( wp_unslash( $_POST['connection'] ) ) : 'default';
		$user_id = isset( $_POST['login'] ) ? absint( $_POST['login'] ) : (int) self::setup()['user_id'];
		$secret  = Logins::secret( $user_id );
		if ( ! Connections::get( $id ) ) {
			wp_send_json_success(
				array(
					'ok'      => false,
					'message' => esc_html__( 'Unknown connection.', 'mcp-connect' ),
				)
			);
		}
		if ( ! $secret ) {
			wp_send_json_success(
				array(
					'ok'      => false,
					'message' => esc_html__( 'The test needs a password created in the last 30 minutes. Create a new password for this login and try again.', 'mcp-connect' ),
				)
			);
		}
		wp_send_json_success( self::self_test( $secret['login'], $secret['password'], Connections::endpoint( $id ) ) );
	}

	/**
	 * Runs initialize + tools/list against an endpoint.
	 *
	 * @param string $login    Username.
	 * @param string $password Application password.
	 * @param string $endpoint MCP endpoint URL.
	 */
	public static function self_test( string $login, string $password, string $endpoint ): array {
		$headers = array(
			'Authorization'       => 'Basic ' . base64_encode( $login . ':' . $password ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
			'Content-Type'        => 'application/json',
			'Accept'              => 'application/json, text/event-stream',
			self::SELFTEST_HEADER => '1',
		);
		$args    = array(
			'headers'   => $headers,
			'timeout'   => 20,
			// Same as WordPress's own loopback requests (Site Health): this is a core filter, not ours.
			'sslverify' => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WordPress filter.
		);

		$init = wp_remote_post(
			$endpoint,
			$args + array(
				'body' => wp_json_encode(
					array(
						'jsonrpc' => '2.0',
						'id'      => 1,
						'method'  => 'initialize',
						'params'  => array(
							'protocolVersion' => '2025-06-18',
							'capabilities'    => new \stdClass(),
							'clientInfo'      => array(
								'name'    => 'mcp-connect-selftest',
								'version' => VERSION,
							),
						),
					)
				),
			)
		);

		if ( is_wp_error( $init ) ) {
			return array(
				'ok'      => false,
				'message' => esc_html(
					sprintf(
						/* translators: %s: technical error message. */
						__( 'Your server could not call its own MCP endpoint (%s). Some hosts block requests from a site to itself, so this does not necessarily mean your AI app can\'t connect. Try connecting and watch the status line.', 'mcp-connect' ),
						$init->get_error_message()
					)
				),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $init );
		$data = self::parse_body( wp_remote_retrieve_body( $init ) );

		if ( 503 === $code && 'mcp_connect_paused' === ( $data['code'] ?? '' ) ) {
			return array(
				'ok'      => false,
				'message' => esc_html__( 'AI access is paused. Resume it on the Overview tab first.', 'mcp-connect' ),
			);
		}
		if ( 403 === $code && 'mcp_connect_forbidden' === ( $data['code'] ?? '' ) ) {
			return array(
				'ok'      => false,
				'message' => esc_html(
					sprintf(
						/* translators: %s: username. */
						__( 'The login works, but this connection\'s access rules don\'t allow %s. Change "Who may connect" for this connection.', 'mcp-connect' ),
						$login
					)
				),
			);
		}
		if ( 401 === $code || 403 === $code ) {
			if ( self::looks_like_stripped_auth( $data ) ) {
				$hint = sprintf(
					/* translators: %s: a line of web server configuration. */
					esc_html__( 'The login was rejected. Your web server seems to drop the Authorization header before WordPress sees it (common on Apache with PHP-CGI/FastCGI). Add this line to the top of your .htaccess file and test again: %s', 'mcp-connect' ),
					'<code>SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1</code>'
				);
			} else {
				$hint = esc_html__( 'The login was rejected. A security plugin or firewall may be blocking Application Passwords or REST API access.', 'mcp-connect' );
			}
			return array(
				'ok'      => false,
				'message' => $hint,
			);
		}
		if ( 404 === $code ) {
			return array(
				'ok'      => false,
				'message' => esc_html__( 'The MCP endpoint was not found. Make sure the MCP Adapter is active and the connection is switched on, then visit Settings → Permalinks and click Save to refresh the URL rules.', 'mcp-connect' ),
			);
		}
		if ( 200 !== $code || empty( $data['result'] ) ) {
			return array(
				'ok'      => false,
				'message' => esc_html(
					sprintf(
						/* translators: %d: HTTP status code. */
						__( 'The endpoint answered with HTTP %d instead of a valid MCP response. A caching, security or firewall layer may be interfering.', 'mcp-connect' ),
						$code
					)
				),
			);
		}

		$session = wp_remote_retrieve_header( $init, 'mcp-session-id' );
		$list    = wp_remote_post(
			$endpoint,
			array_merge(
				$args,
				array(
					'headers' => $headers + array_filter(
						array(
							'Mcp-Session-Id'       => is_string( $session ) ? $session : '',
							'MCP-Protocol-Version' => (string) ( $data['result']['protocolVersion'] ?? '2025-06-18' ),
						)
					),
					'body'    => wp_json_encode(
						array(
							'jsonrpc' => '2.0',
							'id'      => 2,
							'method'  => 'tools/list',
						)
					),
				)
			)
		);
		$tools   = is_wp_error( $list ) ? null : ( self::parse_body( wp_remote_retrieve_body( $list ) )['result']['tools'] ?? null );

		return array(
			'ok'      => true,
			'message' => is_array( $tools )
				? esc_html(
					sprintf(
						/* translators: 1: username, 2: number of tools. */
						_n( 'It works. Logged in as %1$s and found %2$d tool your AI app will see.', 'It works. Logged in as %1$s and found %2$d tools your AI app will see.', count( $tools ), 'mcp-connect' ),
						$login,
						count( $tools )
					)
				)
				: esc_html(
					sprintf(
						/* translators: %s: username. */
						__( 'It works. Logged in as %s.', 'mcp-connect' ),
						$login
					)
				),
		);
	}

	/**
	 * Parses a JSON or SSE response body.
	 *
	 * @param string $body Body.
	 */
	private static function parse_body( string $body ): array {
		$data = json_decode( $body, true );
		if ( is_array( $data ) ) {
			return $data;
		}
		foreach ( preg_split( '/\r?\n/', $body ) as $line ) {
			if ( 0 === strpos( $line, 'data:' ) ) {
				$data = json_decode( trim( substr( $line, 5 ) ), true );
				if ( is_array( $data ) ) {
					return $data;
				}
			}
		}
		return array();
	}

	/**
	 * The REST API answers "not logged in" (rather than "wrong password") when the header never arrives.
	 *
	 * @param array $data Response.
	 */
	private static function looks_like_stripped_auth( array $data ): bool {
		$code = (string) ( $data['code'] ?? ( $data['error']['code'] ?? '' ) );
		return ! in_array( $code, array( 'incorrect_password', 'invalid_username', 'invalid_email', 'application_passwords_disabled' ), true );
	}

	/**
	 * Why Claude's cloud apps might not reach this site, if anything.
	 */
	public static function reachability_warning(): string {
		$url  = home_url();
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );

		$is_local = in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true )
			|| preg_match( '/\.(local|test|localhost|lan|internal|invalid|example)$/', $host )
			|| ( filter_var( $host, FILTER_VALIDATE_IP ) && ! filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) );

		if ( $is_local ) {
			return __( 'This site runs on a local or private address. Claude\'s web and mobile apps connect from Anthropic\'s servers, so they can\'t reach it. Use the Claude Desktop, Claude Code or WP-CLI option instead.', 'mcp-connect' );
		}
		if ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) ) {
			return __( 'This site does not use HTTPS. Claude\'s apps need an https:// address, and your login would otherwise travel unencrypted.', 'mcp-connect' );
		}
		return '';
	}
}
