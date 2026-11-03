<?php
/**
 * Form handlers (admin-post.php) for setup, logins, connections and the pause switch.
 *
 * @package McpConnect
 */

namespace McpConnect;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Admin actions.
 */
class Actions {

	const NONCE = 'mcp_connect_action';

	const ACTIONS = array(
		'install_adapter',
		'preset',
		'create_login',
		'new_password',
		'revoke_login',
		'revoke_all',
		'save_connection',
		'delete_connection',
		'pause',
		'resume',
		'dismiss',
		'restart',
		'clear_log',
	);

	/**
	 * Registers the admin-post handlers.
	 */
	public static function init() {
		foreach ( self::ACTIONS as $action ) {
			add_action( 'admin_post_mcp_connect_' . $action, array( __CLASS__, 'handle_' . $action ) );
		}
	}

	// Helpers.

	/**
	 * URL of the MCP Connect screen.
	 *
	 * @param array $args Arguments.
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => Admin_Page::SLUG ), $args ), admin_url( 'tools.php' ) );
	}

	/**
	 * Opens a form that posts to one of the handlers.
	 *
	 * @param string $action    Action name without prefix.
	 * @param string $css_class CSS class.
	 * @param array  $hidden    Extra hidden fields.
	 * @param string $confirm   Optional confirmation question.
	 */
	public static function form_open( string $action, string $css_class = '', array $hidden = array(), string $confirm = '' ) {
		printf(
			'<form method="post" action="%s" class="%s"%s>',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr( $css_class ),
			$confirm ? ' data-mcpc-confirm="' . esc_attr( $confirm ) . '"' : ''
		);
		echo '<input type="hidden" name="action" value="mcp_connect_' . esc_attr( $action ) . '">';
		foreach ( $hidden as $name => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '">';
		}
		wp_nonce_field( self::NONCE );
	}

	/**
	 * Where to go back to: a whitelisted set of screen arguments posted as "return".
	 */
	private static function return_args(): array {
		parse_str( self::post( 'return' ), $args );
		return array_intersect_key(
			array_map( 'sanitize_key', array_filter( $args, 'is_string' ) ),
			array_flip( array( 'tab', 'view', 'connection', 'login', 'edit' ) )
		);
	}

	/**
	 * Redirects back after an action.
	 *
	 * @param string $notice Notice key.
	 * @param array  $args   Arguments.
	 */
	private static function done( string $notice, ?array $args = null ) {
		$args = null === $args ? self::return_args() : $args;
		wp_safe_redirect( self::url( array_merge( $args, array( 'mcpc_notice' => $notice ) ) ) );
		exit;
	}

	/**
	 * Redirects back with an error.
	 *
	 * @param string $notice Notice key.
	 * @param string $detail Error detail.
	 * @param array  $args   Arguments.
	 */
	private static function fail( string $notice, string $detail, ?array $args = null ) {
		set_transient( 'mcp_connect_error_' . get_current_user_id(), $detail, 5 * MINUTE_IN_SECONDS );
		self::done( $notice, $args );
	}

	/**
	 * Verifies the nonce and capability.
	 *
	 * @param string $capability Capability.
	 */
	private static function verify( string $capability = 'manage_options' ) {
		if ( ! current_user_can( $capability ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'mcp-connect' ), 403 );
		}
		check_admin_referer( self::NONCE );
	}

	/**
	 * A posted single-line text value, sanitized. Callers have run verify() first.
	 *
	 * @param string $key      Field name.
	 * @param string $fallback Value when missing.
	 */
	private static function post( string $key, string $fallback = '' ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify().
		if ( ! isset( $_POST[ $key ] ) || ! is_scalar( $_POST[ $key ] ) ) {
			return $fallback;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify().
		return sanitize_text_field( wp_unslash( (string) $_POST[ $key ] ) );
	}

	/**
	 * A posted multi-line text value, sanitized (keeps line breaks).
	 *
	 * @param string $key Field name.
	 */
	private static function post_textarea( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify().
		if ( ! isset( $_POST[ $key ] ) || ! is_scalar( $_POST[ $key ] ) ) {
			return '';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify().
		return sanitize_textarea_field( wp_unslash( (string) $_POST[ $key ] ) );
	}

	/**
	 * A posted list of values (checkbox groups), each sanitized.
	 *
	 * @param string $key Field name.
	 * @return string[]
	 */
	private static function post_list( string $key ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify().
		if ( ! isset( $_POST[ $key ] ) || ! is_array( $_POST[ $key ] ) ) {
			return array();
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify().
		$values = map_deep( wp_unslash( $_POST[ $key ] ), 'sanitize_text_field' );
		return array_values( array_map( 'strval', array_filter( $values, 'is_scalar' ) ) );
	}

	/**
	 * Messages shown after a handler redirects back.
	 */
	public static function notices(): array {
		return array(
			'adapter_installed'  => array( 'success', __( 'The MCP Adapter is installed and active.', 'mcp-connect' ) ),
			'adapter_activated'  => array( 'success', __( 'The MCP Adapter is active.', 'mcp-connect' ) ),
			'adapter_failed'     => array( 'error', __( 'The MCP Adapter could not be installed automatically. Install it from Plugins → Add New (search "MCP Adapter"), then come back here.', 'mcp-connect' ) ),
			'preset_saved'       => array( 'success', __( 'Permissions saved. You can fine-tune each one in the Abilities tab later.', 'mcp-connect' ) ),
			'login_created'      => array( 'success', __( 'Login created. Copy the details below into your AI app; the password is shown for 30 minutes.', 'mcp-connect' ) ),
			'login_failed'       => array( 'error', __( 'The login could not be created.', 'mcp-connect' ) ),
			'password_created'   => array( 'success', __( 'New password created. The previous password for this login no longer works, so update your AI apps with this one.', 'mcp-connect' ) ),
			'login_revoked'      => array( 'success', __( 'Login revoked. AI apps using it can no longer connect.', 'mcp-connect' ) ),
			'revoked'            => array( 'success', __( 'All AI logins revoked. AI apps can no longer connect until you create a new password.', 'mcp-connect' ) ),
			'connection_saved'   => array( 'success', __( 'Connection saved.', 'mcp-connect' ) ),
			'connection_created' => array( 'success', __( 'Connection created. Connect an app to it below.', 'mcp-connect' ) ),
			'connection_failed'  => array( 'error', __( 'The connection could not be saved.', 'mcp-connect' ) ),
			'connection_deleted' => array( 'success', __( 'Connection deleted.', 'mcp-connect' ) ),
			'paused'             => array( 'warning', __( 'AI access is paused. Every MCP request is refused until you resume it.', 'mcp-connect' ) ),
			'resumed'            => array( 'success', __( 'AI access resumed.', 'mcp-connect' ) ),
			'restarted'          => array( 'success', __( 'Setup reopened.', 'mcp-connect' ) ),
			'log_cleared'        => array( 'success', __( 'Activity log cleared.', 'mcp-connect' ) ),
		);
	}

	// Adapter.

	/**
	 * Installs (if needed) and activates the MCP Adapter.
	 */
	public static function handle_install_adapter() {
		self::verify( 'activate_plugins' );
		Helpers::require_admin( 'plugin.php' );

		$state = Connection::adapter_state();
		if ( 'missing' === $state ) {
			if ( ! current_user_can( 'install_plugins' ) ) {
				self::fail( 'adapter_failed', __( 'You are not allowed to install plugins.', 'mcp-connect' ), array() );
			}
			$installed = self::install_adapter();
			if ( is_wp_error( $installed ) ) {
				self::fail( 'adapter_failed', $installed->get_error_message(), array() );
			}
		}

		$result = activate_plugin( Connection::ADAPTER_FILE );
		if ( is_wp_error( $result ) ) {
			self::fail( 'adapter_failed', $result->get_error_message(), array() );
		}

		flush_rewrite_rules( false );
		// No screen arguments: lands on setup if unfinished, otherwise the overview.
		self::done( 'missing' === $state ? 'adapter_installed' : 'adapter_activated', array() );
	}

	/**
	 * Installs the MCP Adapter from WordPress.org.
	 *
	 * @return true|WP_Error
	 */
	private static function install_adapter() {
		Helpers::require_admin( 'plugin-install.php', 'file.php', 'misc.php', 'class-wp-upgrader.php' );

		$api = plugins_api(
			'plugin_information',
			array(
				'slug'   => Connection::ADAPTER_SLUG,
				'fields' => array( 'sections' => false ),
			)
		);
		if ( is_wp_error( $api ) ) {
			return $api;
		}

		$skin     = new \WP_Ajax_Upgrader_Skin();
		$upgrader = new \Plugin_Upgrader( $skin );
		$result   = $upgrader->install( $api->download_link );

		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( is_wp_error( $skin->result ) ) {
			return $skin->result;
		}
		if ( $skin->get_errors()->has_errors() ) {
			return $skin->get_errors();
		}
		if ( ! $result ) {
			return new WP_Error( 'install_failed', __( 'WordPress could not write the plugin files (it may need FTP credentials on this server).', 'mcp-connect' ) );
		}
		return true;
	}

	// Setup.

	/**
	 * Setup: saves the chosen permissions preset.
	 */
	public static function handle_preset() {
		self::verify();
		$preset = sanitize_key( self::post( 'preset' ) );
		if ( ! in_array( $preset, array( 'read', 'write', 'all' ), true ) ) {
			$preset = 'read';
		}
		Settings::save( array( 'enabled' => Settings::preset( $preset ) ) );
		Connection::update_setup( array( 'preset' => $preset ) );
		self::done( 'preset_saved', array( 'view' => 'setup' ) );
	}

	/**
	 * Skips the guided setup.
	 */
	public static function handle_dismiss() {
		self::verify();
		Connection::update_setup( array( 'dismissed' => true ) );
		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Reopens the guided setup.
	 */
	public static function handle_restart() {
		self::verify();
		Connection::update_setup( array( 'dismissed' => false ) );
		self::done( 'restarted', array( 'view' => 'setup' ) );
	}

	// Logins.

	/**
	 * Creates an AI login (a dedicated user or the current one) with an MCP Connect password.
	 */
	public static function handle_create_login() {
		self::verify();
		$for_setup = 'setup' === self::post( 'context' );
		$back      = $for_setup ? array( 'view' => 'setup' ) : self::return_args();
		$mode      = sanitize_key( self::post( 'mode', 'new' ) );

		if ( 'me' === $mode ) {
			$user = wp_get_current_user();
		} else {
			if ( ! current_user_can( 'create_users' ) ) {
				self::fail( 'login_failed', __( 'You are not allowed to create users.', 'mcp-connect' ), $back );
			}
			$login = sanitize_user( self::post( 'username', 'claude' ), true );
			$role  = sanitize_key( self::post( 'role', 'editor' ) );

			if ( ! in_array( $role, array( 'editor', 'author', 'administrator' ), true ) || ! get_role( $role ) ) {
				self::fail( 'login_failed', __( 'Choose Editor, Author or Administrator.', 'mcp-connect' ), $back );
			}
			if ( 'administrator' === $role && ! current_user_can( 'promote_users' ) ) {
				self::fail( 'login_failed', __( 'You are not allowed to create administrators.', 'mcp-connect' ), $back );
			}
			if ( '' === $login || ! validate_username( $login ) ) {
				self::fail( 'login_failed', __( 'That username is not valid.', 'mcp-connect' ), $back );
			}

			$existing = get_user_by( 'login', $login );
			if ( $existing ) {
				// Re-using is only safe for an account this plugin already manages.
				if ( ! Logins::is_login( $existing->ID ) && (int) Connection::setup()['user_id'] !== (int) $existing->ID ) {
					self::fail(
						'login_failed',
						sprintf(
							/* translators: %s: username. */
							__( 'The username "%s" is already taken. Pick another name.', 'mcp-connect' ),
							$login
						),
						$back
					);
				}
				$existing->set_role( $role );
				$user = $existing;
			} else {
				$user_id = wp_insert_user(
					array(
						'user_login'   => $login,
						'user_pass'    => wp_generate_password( 32, true, true ),
						'display_name' => ucfirst( $login ),
						'role'         => $role,
						'description'  => __( 'Account used by AI assistants connected through MCP Connect.', 'mcp-connect' ),
					)
				);
				if ( is_wp_error( $user_id ) ) {
					self::fail( 'login_failed', $user_id->get_error_message(), $back );
				}
				$user = get_userdata( $user_id );
			}
		}

		$password = $for_setup ? Connection::create_app_password( $user ) : Logins::create_password( $user );
		if ( is_wp_error( $password ) ) {
			self::fail( 'login_failed', $password->get_error_message(), $back );
		}
		if ( ! Connection::setup()['user_id'] ) {
			Connection::update_setup( array( 'user_id' => $user->ID ) );
		}
		if ( ! $for_setup ) {
			// Straight to ready-to-paste details for the new login.
			$back = array(
				'tab'   => 'connections',
				'view'  => 'connect',
				'login' => (string) $user->ID,
			);
		}
		self::done( 'login_created', $back );
	}

	/**
	 * Replaces a login's MCP Connect password.
	 */
	public static function handle_new_password() {
		self::verify();
		$user_id = absint( self::post( 'user_id', (string) Connection::setup()['user_id'] ) );
		$user    = $user_id ? get_userdata( $user_id ) : false;
		if ( ! $user ) {
			self::fail( 'login_failed', __( 'That login no longer exists.', 'mcp-connect' ) );
		}
		$password = Logins::create_password( $user );
		if ( is_wp_error( $password ) ) {
			self::fail( 'login_failed', $password->get_error_message() );
		}
		self::done( 'password_created' );
	}

	/**
	 * Revokes one login's MCP Connect password.
	 */
	public static function handle_revoke_login() {
		self::verify();
		Logins::delete_passwords( absint( self::post( 'user_id' ) ) );
		self::done( 'login_revoked' );
	}

	/**
	 * Revokes every MCP Connect password.
	 */
	public static function handle_revoke_all() {
		self::verify();
		Connection::revoke();
		self::done( 'revoked' );
	}

	// Connections.

	/**
	 * Creates or updates a connection.
	 */
	public static function handle_save_connection() {
		self::verify();
		$is_new = '1' === self::post( 'is_new' );
		$id     = sanitize_key( self::post( 'id' ) );

		$connection = array(
			'id'           => $is_new ? sanitize_title( self::post( 'slug' ) ) : $id,
			'name'         => self::post( 'name' ),
			'enabled'      => '' !== self::post( 'enabled' ),
			'access'       => sanitize_key( self::post( 'access', 'logins' ) ),
			'users'        => self::post_list( 'users' ),
			'roles'        => self::post_list( 'roles' ),
			'instructions' => '' !== self::post( 'reset_instructions' ) ? '' : self::post_textarea( 'instructions' ),
			'abilities'    => 'custom' === self::post( 'abilities_mode' ) ? self::post_list( 'abilities' ) : 'all',
		);

		// Saving the default text unchanged keeps it automatic (it follows the site name).
		if ( trim( str_replace( "\r", '', $connection['instructions'] ) ) === trim( Connections::default_instructions() ) ) {
			$connection['instructions'] = '';
		}

		$saved = Connections::save( $connection, $is_new );
		if ( is_wp_error( $saved ) ) {
			self::fail(
				'connection_failed',
				$saved->get_error_message(),
				array(
					'tab'  => 'connections',
					'edit' => $is_new ? 'new' : $id,
				)
			);
		}
		flush_rewrite_rules( false );

		if ( $is_new ) {
			self::done(
				'connection_created',
				array(
					'tab'        => 'connections',
					'view'       => 'connect',
					'connection' => $saved['id'],
				)
			);
		}
		self::done( 'connection_saved', array( 'tab' => 'connections' ) );
	}

	/**
	 * Deletes an extra connection.
	 */
	public static function handle_delete_connection() {
		self::verify();
		Connections::delete( sanitize_key( self::post( 'id' ) ) );
		self::done( 'connection_deleted', array( 'tab' => 'connections' ) );
	}

	// Pause switch and log.

	/**
	 * Pauses all AI access.
	 */
	public static function handle_pause() {
		self::verify();
		Settings::save( array( 'paused' => true ) );
		self::done( 'paused' );
	}

	/**
	 * Resumes AI access.
	 */
	public static function handle_resume() {
		self::verify();
		Settings::save( array( 'paused' => false ) );
		self::done( 'resumed' );
	}

	/**
	 * Clears the activity log.
	 */
	public static function handle_clear_log() {
		self::verify();
		Activity_Log::clear();
		self::done( 'log_cleared', array( 'tab' => 'activity' ) );
	}
}
