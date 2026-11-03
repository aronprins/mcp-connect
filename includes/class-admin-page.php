<?php
/**
 * Tools → MCP Connect screen.
 *
 * @package McpConnect
 */

namespace McpConnect;

defined( 'ABSPATH' ) || exit;

/**
 * Admin screen: guided setup until connected, then tabs.
 */
class Admin_Page {

	const SLUG  = 'mcp-connect';
	const GROUP = 'mcp_connect_group';
	const HOOK  = 'tools_page_mcp-connect';

	/**
	 * Tab slugs and their labels.
	 */
	private static function tabs(): array {
		return array(
			'overview'    => __( 'Overview', 'mcp-connect' ),
			'abilities'   => __( 'Abilities', 'mcp-connect' ),
			'connections' => __( 'Connections & logins', 'mcp-connect' ),
			'settings'    => __( 'Settings', 'mcp-connect' ),
			'activity'    => __( 'Activity', 'mcp-connect' ),
		);
	}

	/**
	 * Registers the admin screen, notices and assets.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_setting' ) );
		add_action( 'admin_init', array( __CLASS__, 'activation_redirect' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'setup_nudge' ) );
		add_action( 'admin_notices', array( __CLASS__, 'adapter_notice' ) );
		add_action( 'admin_notices', array( __CLASS__, 'paused_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( MCP_CONNECT_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Registers the admin menu.
	 */
	public static function menu() {
		add_management_page( __( 'MCP Connect', 'mcp-connect' ), __( 'MCP Connect', 'mcp-connect' ), 'manage_options', self::SLUG, array( __CLASS__, 'render' ) );
	}

	/**
	 * Registers the main option with its sanitize callback.
	 */
	public static function register_setting() {
		register_setting(
			self::GROUP,
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
				'default'           => Settings::defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Opens the MCP Connect screen once, right after activation.
	 */
	public static function activation_redirect() {
		$user_id = get_transient( 'mcp_connect_activation_redirect' );
		if ( ! $user_id ) {
			return;
		}
		delete_transient( 'mcp_connect_activation_redirect' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check.
		if ( get_current_user_id() !== (int) $user_id || wp_doing_ajax() || is_network_admin() || isset( $_GET['activate-multi'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_safe_redirect( Actions::url() );
		exit;
	}

	/**
	 * Enqueues the admin CSS and JavaScript on the MCP Connect screen.
	 *
	 * @param mixed $hook Admin page hook suffix.
	 */
	public static function assets( $hook ) {
		if ( self::HOOK !== $hook ) {
			return;
		}
		$base = plugin_dir_url( MCP_CONNECT_FILE ) . 'assets/';
		wp_enqueue_style( 'mcp-connect-admin', $base . 'admin.css', array(), VERSION );
		wp_enqueue_script( 'mcp-connect-admin', $base . 'admin.js', array(), VERSION, true );
		wp_localize_script(
			'mcp-connect-admin',
			'mcpConnect',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'mcp_connect_ajax' ),
				'i18n'    => array(
					'copied'     => __( 'Copied', 'mcp-connect' ),
					'testing'    => __( 'Testing…', 'mcp-connect' ),
					'testFailed' => __( 'The test could not run. Reload the page and try again.', 'mcp-connect' ),
				),
			)
		);
	}

	// Notices outside the plugin screen.

	/**
	 * Reminds admins to finish setup, on the Dashboard and Plugins screens only.
	 */
	public static function setup_nudge() {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( Connection::is_connected() || Connection::setup()['dismissed'] || 'active' !== Connection::adapter_state() ) {
			return;
		}
		printf(
			'<div class="notice notice-info"><p>%s <a class="button button-primary" style="margin-left:8px" href="%s">%s</a></p></div>',
			wp_kses( __( '<strong>MCP Connect</strong> is installed. Connect Claude or another AI app to this site in a few steps.', 'mcp-connect' ), Helpers::allowed_html() ),
			esc_url( Actions::url() ),
			esc_html__( 'Continue setup', 'mcp-connect' )
		);
	}

	/**
	 * Site-wide warning when the MCP Adapter is missing or inactive (e.g. removed over FTP),
	 * since AI apps then can't connect at all.
	 */
	public static function adapter_notice() {
		if ( ! current_user_can( 'activate_plugins' ) || 'active' === Connection::adapter_state() ) {
			return;
		}
		$screen = get_current_screen();
		if ( $screen && self::HOOK === $screen->id ) {
			return; // The MCP Connect screen shows its own status.
		}
		$installed = 'installed' === Connection::adapter_state();
		$can_fix   = $installed || current_user_can( 'install_plugins' );
		$message   = $installed
			? __( '<strong>MCP Connect:</strong> the MCP Adapter plugin is not active, so Claude and other AI apps can\'t connect to this site right now.', 'mcp-connect' )
			: __( '<strong>MCP Connect:</strong> the MCP Adapter plugin is not installed, so Claude and other AI apps can\'t connect to this site right now.', 'mcp-connect' );
		?>
		<div class="notice notice-error">
			<p><?php echo wp_kses( $message, Helpers::allowed_html() ); ?></p>
			<?php if ( $can_fix ) : ?>
				<?php Actions::form_open( 'install_adapter' ); ?>
					<p><button type="submit" class="button button-primary"><?php echo $installed ? esc_html__( 'Activate MCP Adapter', 'mcp-connect' ) : esc_html__( 'Install & activate MCP Adapter', 'mcp-connect' ); ?></button></p>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Site-wide notice while AI access is paused.
	 */
	public static function paused_notice() {
		if ( ! Settings::get( 'paused' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( $screen && self::HOOK === $screen->id ) {
			return;
		}
		printf(
			'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
			wp_kses( __( '<strong>MCP Connect:</strong> AI access to this site is paused.', 'mcp-connect' ), Helpers::allowed_html() ),
			esc_url( Actions::url() ),
			esc_html__( 'Manage', 'mcp-connect' )
		);
	}

	/**
	 * Adds a "Set up" or "Settings" link on the Plugins screen.
	 *
	 * @param mixed $links Plugin action links.
	 */
	public static function action_links( $links ) {
		$label = Connection::is_connected() ? __( 'Settings', 'mcp-connect' ) : __( 'Set up', 'mcp-connect' );
		array_unshift( $links, '<a href="' . esc_url( Actions::url() ) . '">' . esc_html( $label ) . '</a>' );
		return $links;
	}

	// Screen.

	/**
	 * A sanitized query-string value (navigation only).
	 *
	 * @param string $key Key.
	 */
	private static function query( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only.
		return isset( $_GET[ $key ] ) ? sanitize_key( wp_unslash( $_GET[ $key ] ) ) : '';
	}

	/**
	 * Shows the message for the action that just ran.
	 */
	private static function render_notice() {
		$key     = self::query( 'mcpc_notice' );
		$notices = Actions::notices();
		if ( ! isset( $notices[ $key ] ) ) {
			return;
		}
		list( $type, $message ) = $notices[ $key ];
		$detail                 = '';
		if ( 'error' === $type ) {
			$detail = (string) get_transient( 'mcp_connect_error_' . get_current_user_id() );
			delete_transient( 'mcp_connect_error_' . get_current_user_id() );
		}
		printf(
			'<div class="notice notice-%s is-dismissible"><p>%s%s</p></div>',
			esc_attr( $type ),
			esc_html( $message ),
			$detail ? ' <br><em>' . esc_html( $detail ) . '</em>' : ''
		);
	}

	/**
	 * HTML for a small type label (Read, Write, Delete, Tool, Resource, Prompt).
	 *
	 * @param string $type Type.
	 */
	private static function badge( string $type ): string {
		$labels = array(
			'read'     => __( 'Read', 'mcp-connect' ),
			'write'    => __( 'Write', 'mcp-connect' ),
			'delete'   => __( 'Delete', 'mcp-connect' ),
			'tool'     => __( 'Tool', 'mcp-connect' ),
			'resource' => __( 'Resource', 'mcp-connect' ),
			'prompt'   => __( 'Prompt', 'mcp-connect' ),
			'off'      => __( 'Off', 'mcp-connect' ),
		);
		return '<span class="mcpc-badge mcpc-badge--' . esc_attr( $type ) . '">' . esc_html( $labels[ $type ] ?? $type ) . '</span>';
	}

	/**
	 * Prints a link styled as a button.
	 *
	 * @param array  $args      Screen arguments for the URL.
	 * @param string $label     Link text.
	 * @param string $css_class Button classes.
	 */
	private static function button_link( array $args, string $label, string $css_class = 'button' ) {
		printf( '<a class="%s" href="%s">%s</a>', esc_attr( $css_class ), esc_url( Actions::url( $args ) ), esc_html( $label ) );
	}

	/**
	 * Renders the screen: guided setup until connected, tabs afterwards.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$tabs       = self::tabs();
		$view       = self::query( 'view' );
		$tab        = self::query( 'tab' );
		$show_setup = 'setup' === $view || ( '' === $tab && ! Connection::is_connected() && ! Connection::setup()['dismissed'] );
		$tab        = isset( $tabs[ $tab ] ) ? $tab : 'overview';
		?>
		<div class="wrap mcpc">
			<h1 class="mcpc-title"><?php esc_html_e( 'MCP Connect', 'mcp-connect' ); ?></h1>
			<?php self::render_notice(); ?>

			<?php if ( ! function_exists( 'wp_register_ability' ) ) : ?>
				<div class="notice notice-error inline"><p><?php esc_html_e( 'This site runs a WordPress version without the Abilities API. Update to WordPress 6.9 or later.', 'mcp-connect' ); ?></p></div>
			<?php endif; ?>

			<?php
			if ( $show_setup ) {
				Onboarding::render();
			} else {
				echo '<nav class="nav-tab-wrapper mcpc-nav">';
				foreach ( $tabs as $slug => $label ) {
					printf(
						'<a href="%s" class="nav-tab%s">%s</a>',
						esc_url( Actions::url( array( 'tab' => $slug ) ) ),
						$slug === $tab ? ' nav-tab-active' : '',
						esc_html( $label )
					);
				}
				echo '</nav>';
				$method = 'tab_' . $tab;
				self::$method();
			}
			?>
		</div>
		<?php
	}

	// Overview.

	/**
	 * Renders the Overview tab.
	 */
	private static function tab_overview() {
		$adapter     = Connection::adapter_state();
		$connected   = Connection::is_connected();
		$paused      = (bool) Settings::get( 'paused' );
		$description = Connection::describe();
		$definitions = Registry::definitions();
		$enabled     = count( array_filter( array_map( array( Settings::class, 'is_enabled' ), $definitions ) ) );
		$offline     = 'active' !== $adapter;

		if ( $offline ) {
			$state = array(
				'is-offline',
				__( 'Offline', 'mcp-connect' ),
				'installed' === $adapter
					? __( 'The MCP Adapter plugin is not active, so AI apps can\'t connect.', 'mcp-connect' )
					: __( 'The MCP Adapter plugin is not installed, so AI apps can\'t connect.', 'mcp-connect' ),
			);
		} elseif ( $paused ) {
			$state = array( 'is-paused', __( 'Paused', 'mcp-connect' ), __( 'Every MCP request is refused until you resume AI access.', 'mcp-connect' ) );
		} elseif ( $connected ) {
			$state = array( 'is-connected', __( 'Connected', 'mcp-connect' ), $description['text'] );
		} else {
			$state = array( 'is-idle', __( 'Not connected yet', 'mcp-connect' ), '' );
		}

		$all_connections     = Connections::all();
		$enabled_connections = array_filter(
			$all_connections,
			static function ( $c ) {
				return $c['enabled'];
			}
		);
		$logins              = Logins::all();
		?>
		<div class="mcpc-connection <?php echo esc_attr( $state[0] ); ?>">
			<div class="mcpc-connection__head">
				<div class="mcpc-live <?php echo esc_attr( $state[0] ); ?>">
					<span class="mcpc-live__dot" aria-hidden="true"></span>
					<strong><?php echo esc_html( $state[1] ); ?></strong>
					<span><?php echo esc_html( $state[2] ); ?></span>
				</div>
				<div class="mcpc-connection__actions">
					<?php if ( $offline && current_user_can( 'activate_plugins' ) && ( 'installed' === $adapter || current_user_can( 'install_plugins' ) ) ) : ?>
						<?php Actions::form_open( 'install_adapter', 'mcpc-inline' ); ?>
							<button type="submit" class="button button-primary"><?php echo 'installed' === $adapter ? esc_html__( 'Activate MCP Adapter', 'mcp-connect' ) : esc_html__( 'Install & activate MCP Adapter', 'mcp-connect' ); ?></button>
						</form>
					<?php elseif ( ! $connected ) : ?>
						<?php Actions::form_open( 'restart', 'mcpc-inline' ); ?>
							<button type="submit" class="button button-primary"><?php esc_html_e( 'Run setup', 'mcp-connect' ); ?></button>
						</form>
					<?php else : ?>
						<?php
						self::button_link(
							array(
								'tab'  => 'connections',
								'view' => 'connect',
							),
							__( 'Connect another app', 'mcp-connect' )
						);
						?>
					<?php endif; ?>

					<?php if ( $paused ) : ?>
						<?php Actions::form_open( 'resume', 'mcpc-inline', array( 'return' => 'tab=overview' ) ); ?>
							<button type="submit" class="button button-primary"><?php esc_html_e( 'Resume AI access', 'mcp-connect' ); ?></button>
						</form>
					<?php else : ?>
						<?php Actions::form_open( 'pause', 'mcpc-inline', array( 'return' => 'tab=overview' ), __( 'Pause AI access? Every MCP request will be refused until you resume it. Logins and settings stay as they are.', 'mcp-connect' ) ); ?>
							<button type="submit" class="button"><?php esc_html_e( 'Pause AI access', 'mcp-connect' ); ?></button>
						</form>
					<?php endif; ?>

					<?php if ( $logins ) : ?>
						<?php Actions::form_open( 'revoke_all', 'mcpc-inline', array( 'return' => 'tab=overview' ), __( 'Revoke every AI login? All connected AI apps stop working until you create new passwords.', 'mcp-connect' ) ); ?>
							<button type="submit" class="button mcpc-button-danger"><?php esc_html_e( 'Revoke all access', 'mcp-connect' ); ?></button>
						</form>
					<?php endif; ?>
				</div>
			</div>
			<div class="mcpc-connection__grid">
				<div>
					<span class="mcpc-label"><?php esc_html_e( 'MCP Adapter', 'mcp-connect' ); ?></span>
					<?php if ( 'active' === $adapter ) : ?>
						<span class="mcpc-ok"><?php esc_html_e( 'Active', 'mcp-connect' ); ?></span>
					<?php else : ?>
						<span class="mcpc-warn"><?php echo 'installed' === $adapter ? esc_html__( 'Installed, not active', 'mcp-connect' ) : esc_html__( 'Not installed', 'mcp-connect' ); ?></span>
					<?php endif; ?>
				</div>
				<div>
					<span class="mcpc-label"><?php esc_html_e( 'Connections', 'mcp-connect' ); ?></span>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: number of switched-on connections, 2: total number of connections. */
							__( '%1$d active of %2$d', 'mcp-connect' ),
							count( $enabled_connections ),
							count( $all_connections )
						)
					);
					?>
					<a href="<?php echo esc_url( Actions::url( array( 'tab' => 'connections' ) ) ); ?>"><?php esc_html_e( 'Manage', 'mcp-connect' ); ?></a>
				</div>
				<div>
					<span class="mcpc-label"><?php esc_html_e( 'AI logins', 'mcp-connect' ); ?></span>
					<?php if ( $logins ) : ?>
						<?php echo esc_html( implode( ', ', wp_list_pluck( $logins, 'user_login' ) ) ); ?>
					<?php else : ?>
						<span class="mcpc-muted"><?php esc_html_e( 'None', 'mcp-connect' ); ?></span>
					<?php endif; ?>
				</div>
				<div>
					<span class="mcpc-label"><?php esc_html_e( 'Abilities switched on', 'mcp-connect' ); ?></span>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: number of switched-on abilities, 2: total number of abilities. */
							__( '%1$d of %2$d', 'mcp-connect' ),
							$enabled,
							count( $definitions )
						)
					);
					?>
					<a href="<?php echo esc_url( Actions::url( array( 'tab' => 'abilities' ) ) ); ?>"><?php esc_html_e( 'Manage', 'mcp-connect' ); ?></a>
				</div>
			</div>
		</div>

		<h2 class="mcpc-section-title"><?php esc_html_e( 'Connections', 'mcp-connect' ); ?></h2>
		<?php self::connections_table( false ); ?>
		<?php
	}

	// Abilities.

	/**
	 * Renders the Abilities tab.
	 */
	private static function tab_abilities() {
		$definitions = Registry::definitions();
		$option      = Settings::OPTION;
		?>
		<form method="post" action="options.php" id="abilities">
			<?php settings_fields( self::GROUP ); ?>
			<input type="hidden" name="<?php echo esc_attr( $option ); ?>[_form]" value="abilities">

			<p class="mcpc-intro"><?php esc_html_e( 'Switched-off abilities are not registered at all, so no connection can offer them. Everything also runs as the connected WordPress user, so that user\'s role limits it too.', 'mcp-connect' ); ?></p>

			<div class="mcpc-presets">
				<span><?php esc_html_e( 'Quick presets:', 'mcp-connect' ); ?></span>
				<button type="button" class="button" data-mcpc-preset="read"><?php esc_html_e( 'Read only', 'mcp-connect' ); ?></button>
				<button type="button" class="button" data-mcpc-preset="write"><?php esc_html_e( 'Read + write, no deleting', 'mcp-connect' ); ?></button>
				<button type="button" class="button" data-mcpc-preset="all"><?php esc_html_e( 'Everything', 'mcp-connect' ); ?></button>
				<button type="button" class="button" data-mcpc-preset="none"><?php esc_html_e( 'Nothing', 'mcp-connect' ); ?></button>
				<span class="description"><?php esc_html_e( 'Presets only tick boxes. Click Save to apply.', 'mcp-connect' ); ?></span>
			</div>

			<?php foreach ( Registry::groups() as $group_slug => $group ) : ?>
				<?php
				$rows = array_filter(
					$definitions,
					static function ( $definition ) use ( $group_slug ) {
						return $definition['group'] === $group_slug;
					}
				);
				if ( ! $rows ) {
					continue;
				}
				?>
				<div class="mcpc-group">
					<div class="mcpc-group__head">
						<h3><?php echo esc_html( $group['label'] ); ?></h3>
						<label class="mcpc-group__all"><input type="checkbox" data-mcpc-group-toggle="<?php echo esc_attr( $group_slug ); ?>"> <?php esc_html_e( 'All in this section', 'mcp-connect' ); ?></label>
					</div>
					<table class="widefat striped mcpc-table">
						<tbody>
						<?php foreach ( $rows as $name => $definition ) : ?>
							<tr>
								<td class="mcpc-col-toggle">
									<label class="mcpc-switch">
										<input type="checkbox"
											name="<?php echo esc_attr( $option . '[enabled][' . $name . ']' ); ?>"
											value="1"
											data-mcpc-type="<?php echo esc_attr( $definition['type'] ); ?>"
											data-mcpc-group="<?php echo esc_attr( $group_slug ); ?>"
											<?php checked( Settings::is_enabled( $definition ) ); ?>>
										<span class="mcpc-switch__ui" aria-hidden="true"></span>
										<span class="screen-reader-text"><?php echo esc_html( $definition['label'] ); ?></span>
									</label>
								</td>
								<td class="mcpc-col-name">
									<strong><?php echo esc_html( $definition['label'] ); ?></strong>
									<?php echo self::badge( $definition['type'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in badge(). ?>
									<br><code><?php echo esc_html( $name ); ?></code>
								</td>
								<td class="mcpc-col-desc"><?php echo esc_html( $definition['description'] ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endforeach; ?>

			<?php self::external_table(); ?>

			<div class="mcpc-group">
				<h2 class="mcpc-section-title"><?php esc_html_e( 'How abilities appear to the AI', 'mcp-connect' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'MCP Connect abilities', 'mcp-connect' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $option ); ?>[direct_tools]" value="1" <?php checked( Settings::get( 'direct_tools' ) ); ?>> <?php esc_html_e( 'List them as named tools on the default connection', 'mcp-connect' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Other plugins\' abilities', 'mcp-connect' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $option ); ?>[named_external]" value="1" <?php checked( Settings::get( 'named_external' ) ); ?>> <?php esc_html_e( 'List exposed tools from WordPress core and other plugins as named tools on the default connection', 'mcp-connect' ); ?></label>
							<p class="description"><?php esc_html_e( 'Recommended for both. The AI sees each ability by name, which it uses much more reliably, and you can set approval per tool in Claude. When off, abilities are only reachable through the adapter\'s generic discover/execute tools. Extra connections always list their abilities by name.', 'mcp-connect' ); ?></p>
						</td>
					</tr>
				</table>
			</div>

			<?php submit_button( __( 'Save changes', 'mcp-connect' ) ); ?>
		</form>
		<?php
	}

	/**
	 * Renders the table of abilities from WordPress core and other plugins.
	 */
	private static function external_table() {
		if ( ! function_exists( 'wp_get_abilities' ) ) {
			return;
		}
		$others = array();
		foreach ( wp_get_abilities() as $ability ) {
			if ( ! Exposure::is_managed_elsewhere( $ability->get_name() ) ) {
				$others[] = $ability;
			}
		}
		$option = Settings::OPTION;
		?>
		<div class="mcpc-group">
			<h2 class="mcpc-section-title"><?php esc_html_e( 'Abilities from WordPress core and other plugins', 'mcp-connect' ); ?></h2>
			<p class="description"><?php echo wp_kses( __( 'Other plugins (and WordPress itself) register their own abilities. <strong>Tools</strong> are actions, <strong>resources</strong> are read-only data the AI can open, and <strong>prompts</strong> are ready-made instructions it can use. Decide whether each is available over MCP; "Plugin\'s choice" keeps what the plugin decided.', 'mcp-connect' ), Helpers::allowed_html() ); ?></p>
			<?php if ( ! $others ) : ?>
				<p><em><?php esc_html_e( 'No other abilities are registered on this site.', 'mcp-connect' ); ?></em></p>
			<?php else : ?>
				<table class="widefat striped mcpc-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Ability', 'mcp-connect' ); ?></th>
							<th><?php esc_html_e( 'Type', 'mcp-connect' ); ?></th>
							<th><?php esc_html_e( 'Description', 'mcp-connect' ); ?></th>
							<th><?php esc_html_e( 'Plugin\'s choice', 'mcp-connect' ); ?></th>
							<th><?php esc_html_e( 'Available over MCP', 'mcp-connect' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $others as $ability ) : ?>
						<?php
						$name     = $ability->get_name();
						$mode     = Settings::external_mode( $name );
						$original = Exposure::original( $name );
						?>
						<tr>
							<td><strong><?php echo esc_html( $ability->get_label() ); ?></strong><br><code><?php echo esc_html( $name ); ?></code></td>
							<td><?php echo self::badge( Connections::mcp_type( $ability ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in badge(). ?></td>
							<td class="mcpc-col-desc"><?php echo esc_html( $ability->get_description() ); ?></td>
							<td>
								<?php
								if ( null === $original ) {
									echo '–';
								} else {
									echo $original ? esc_html__( 'Exposed', 'mcp-connect' ) : esc_html__( 'Hidden', 'mcp-connect' );
								}
								?>
							</td>
							<td>
								<select name="<?php echo esc_attr( $option . '[external][' . $name . ']' ); ?>">
									<option value="default" <?php selected( $mode, 'default' ); ?>><?php esc_html_e( 'Plugin\'s choice', 'mcp-connect' ); ?></option>
									<option value="on" <?php selected( $mode, 'on' ); ?>><?php esc_html_e( 'Expose', 'mcp-connect' ); ?></option>
									<option value="off" <?php selected( $mode, 'off' ); ?>><?php esc_html_e( 'Hide', 'mcp-connect' ); ?></option>
								</select>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	// Connections & logins.

	/**
	 * Renders the Connections & logins tab.
	 */
	private static function tab_connections() {
		$view = self::query( 'view' );
		$edit = self::query( 'edit' );

		if ( 'connect' === $view ) {
			self::connect_view();
			return;
		}
		if ( '' !== $edit ) {
			self::edit_connection( $edit );
			return;
		}
		?>
		<div class="mcpc-section-head">
			<h2 class="mcpc-section-title"><?php esc_html_e( 'Connections', 'mcp-connect' ); ?></h2>
			<?php
			self::button_link(
				array(
					'tab'  => 'connections',
					'edit' => 'new',
				),
				__( 'Add connection', 'mcp-connect' ),
				'button button-primary'
			);
			?>
		</div>
		<p class="mcpc-intro"><?php esc_html_e( 'Each connection is its own MCP address with its own abilities and rules for who may use it. For example, a read-only address for one app and a full one for another.', 'mcp-connect' ); ?></p>
		<?php self::connections_table( true ); ?>

		<div class="mcpc-section-head">
			<h2 class="mcpc-section-title"><?php esc_html_e( 'AI logins', 'mcp-connect' ); ?></h2>
		</div>
		<p class="mcpc-intro"><?php esc_html_e( 'WordPress users with an MCP Connect password. Each login\'s role limits what any connection can do through it.', 'mcp-connect' ); ?></p>
		<?php self::logins_table(); ?>

		<details class="mcpc-details">
			<summary class="button"><?php esc_html_e( 'Add login', 'mcp-connect' ); ?></summary>
			<div class="mcpc-details__body"><?php Onboarding::login_form( 'connections' ); ?></div>
		</details>
		<?php
	}

	/**
	 * Renders the table of connections.
	 *
	 * @param bool $actions Whether to show the row buttons.
	 */
	private static function connections_table( bool $actions ) {
		?>
		<table class="widefat striped mcpc-table mcpc-connections">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Connection', 'mcp-connect' ); ?></th>
					<th><?php esc_html_e( 'Address', 'mcp-connect' ); ?></th>
					<th><?php esc_html_e( 'Abilities', 'mcp-connect' ); ?></th>
					<th><?php esc_html_e( 'Who may connect', 'mcp-connect' ); ?></th>
					<th><?php esc_html_e( 'Last activity', 'mcp-connect' ); ?></th>
					<?php if ( $actions ) : ?>
						<th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'mcp-connect' ); ?></span></th>
					<?php endif; ?>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( Connections::all() as $id => $connection ) : ?>
				<?php
				$grouped = Connections::abilities_for( $connection );
				$count   = count( $grouped['tool'] ) + count( $grouped['resource'] ) + count( $grouped['prompt'] );
				$status  = Connection::describe( $id );
				?>
				<tr class="<?php echo $connection['enabled'] ? '' : 'is-disabled'; ?>">
					<td>
						<strong><?php echo esc_html( $connection['name'] ); ?></strong>
						<?php echo $connection['enabled'] ? '' : self::badge( 'off' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in badge(). ?>
					</td>
					<td><code class="mcpc-address"><?php echo esc_html( Connections::endpoint( $id ) ); ?></code></td>
					<td>
						<?php
						echo esc_html(
							'all' === $connection['abilities']
								/* translators: %d: number of abilities. */
								? sprintf( __( 'All available (%d)', 'mcp-connect' ), $count )
								/* translators: %d: number of abilities. */
								: sprintf( __( 'Selected (%d)', 'mcp-connect' ), $count )
						);
						?>
					</td>
					<td><?php echo esc_html( Connections::access_label( $connection ) ); ?></td>
					<td>
						<?php if ( $status['connected'] ) : ?>
							<?php echo esc_html( $status['client'] . ', ' . $status['ago'] ); ?>
						<?php else : ?>
							<span class="mcpc-muted"><?php esc_html_e( 'Never', 'mcp-connect' ); ?></span>
						<?php endif; ?>
					</td>
					<?php if ( $actions ) : ?>
						<td class="mcpc-row-actions">
							<?php
							self::button_link(
								array(
									'tab'        => 'connections',
									'view'       => 'connect',
									'connection' => $id,
								),
								__( 'Connect an app', 'mcp-connect' ),
								'button button-small'
							);
							self::button_link(
								array(
									'tab'  => 'connections',
									'edit' => $id,
								),
								__( 'Edit', 'mcp-connect' ),
								'button button-small'
							);
							?>
						</td>
					<?php endif; ?>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Renders the table of AI logins.
	 */
	private static function logins_table() {
		$logins = Logins::all();
		if ( ! $logins ) {
			echo '<p><em>' . esc_html__( 'No AI logins yet.', 'mcp-connect' ) . '</em></p>';
			return;
		}
		?>
		<table class="widefat striped mcpc-table mcpc-logins">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Login', 'mcp-connect' ); ?></th>
					<th><?php esc_html_e( 'Role', 'mcp-connect' ); ?></th>
					<th><?php esc_html_e( 'Password last used', 'mcp-connect' ); ?></th>
					<th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'mcp-connect' ); ?></span></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $logins as $user ) : ?>
				<?php $last = Logins::last_used( $user->ID ); ?>
				<tr>
					<td>
						<strong><?php echo esc_html( $user->user_login ); ?></strong>
						<?php if ( (int) Connection::setup()['user_id'] === $user->ID ) : ?>
							<span class="mcpc-muted"><?php esc_html_e( '(from setup)', 'mcp-connect' ); ?></span>
						<?php endif; ?>
					</td>
					<td><?php echo esc_html( Logins::role_label( $user ) ); ?></td>
					<td>
						<?php if ( $last ) : ?>
							<?php
							/* translators: %s: time span, e.g. "5 mins". */
							echo esc_html( sprintf( __( '%s ago', 'mcp-connect' ), human_time_diff( $last ) ) );
							?>
						<?php else : ?>
							<span class="mcpc-muted"><?php esc_html_e( 'Not yet', 'mcp-connect' ); ?></span>
						<?php endif; ?>
					</td>
					<td class="mcpc-row-actions">
						<?php
						self::button_link(
							array(
								'tab'   => 'connections',
								'view'  => 'connect',
								'login' => $user->ID,
							),
							__( 'Connect an app', 'mcp-connect' ),
							'button button-small'
						);
						Actions::form_open(
							'new_password',
							'mcpc-inline',
							array(
								'user_id' => $user->ID,
								'return'  => 'tab=connections&view=connect&login=' . $user->ID,
							),
							sprintf(
								/* translators: %s: username. */
								__( 'Create a new password for %s? AI apps using the current one will stop working until you update them.', 'mcp-connect' ),
								$user->user_login
							)
						);
						?>
							<button type="submit" class="button button-small"><?php esc_html_e( 'New password', 'mcp-connect' ); ?></button>
						</form>
						<?php
						Actions::form_open(
							'revoke_login',
							'mcpc-inline',
							array(
								'user_id' => $user->ID,
								'return'  => 'tab=connections',
							),
							sprintf(
								/* translators: %s: username. */
								__( 'Revoke %s? AI apps using this login stop working immediately. The WordPress user itself is kept.', 'mcp-connect' ),
								$user->user_login
							)
						);
						?>
							<button type="submit" class="button button-small mcpc-button-danger"><?php esc_html_e( 'Revoke', 'mcp-connect' ); ?></button>
						</form>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Renders the "Connect an app" view with connection and login pickers.
	 */
	private static function connect_view() {
		$connections = Connections::all();
		$id          = self::query( 'connection' );
		$id          = isset( $connections[ $id ] ) ? $id : 'default';
		$logins      = Logins::all();
		$login_id    = (int) self::query( 'login' );
		if ( ! $login_id ) {
			$login_id = (int) Connection::setup()['user_id'];
		}
		$user = null;
		foreach ( $logins as $candidate ) {
			if ( $candidate->ID === $login_id ) {
				$user = $candidate;
			}
		}
		if ( ! $user && $logins ) {
			$user = $logins[0];
		}
		?>
		<p><a href="<?php echo esc_url( Actions::url( array( 'tab' => 'connections' ) ) ); ?>">&larr; <?php esc_html_e( 'All connections', 'mcp-connect' ); ?></a></p>
		<h2 class="mcpc-section-title"><?php esc_html_e( 'Connect an app', 'mcp-connect' ); ?></h2>
		<form method="get" action="<?php echo esc_url( admin_url( 'tools.php' ) ); ?>" class="mcpc-pickers">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
			<input type="hidden" name="tab" value="connections">
			<input type="hidden" name="view" value="connect">
			<label><?php esc_html_e( 'Connection', 'mcp-connect' ); ?>
				<select name="connection" onchange="this.form.submit()">
					<?php foreach ( $connections as $cid => $connection ) : ?>
						<option value="<?php echo esc_attr( $cid ); ?>" <?php selected( $cid, $id ); ?>>
							<?php
							echo esc_html(
								$connection['enabled']
									? $connection['name']
									/* translators: %s: connection name. */
									: sprintf( __( '%s (off)', 'mcp-connect' ), $connection['name'] )
							);
							?>
						</option>
					<?php endforeach; ?>
				</select>
			</label>
			<label><?php esc_html_e( 'Login', 'mcp-connect' ); ?>
				<select name="login" onchange="this.form.submit()">
					<?php foreach ( $logins as $login ) : ?>
						<option value="<?php echo (int) $login->ID; ?>" <?php selected( $user ? $user->ID : 0, $login->ID ); ?>><?php echo esc_html( $login->user_login . ' (' . Logins::role_label( $login ) . ')' ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<noscript><button type="submit" class="button"><?php esc_html_e( 'Show', 'mcp-connect' ); ?></button></noscript>
		</form>
		<?php
		Instructions::render( $connections[ $id ], $user, 'tab=connections&view=connect&connection=' . $id . ( $user ? '&login=' . $user->ID : '' ) );
		if ( ! $logins ) {
			echo '<h3>' . esc_html__( 'Create a login', 'mcp-connect' ) . '</h3>';
			Onboarding::login_form( 'connections' );
		}
	}

	/**
	 * Renders the add/edit connection form.
	 *
	 * @param string $id Connection ID, or "new".
	 */
	private static function edit_connection( string $id ) {
		$is_new     = 'new' === $id;
		$connection = $is_new ? Connections::blank( '' ) : Connections::get( $id );
		if ( ! $connection ) {
			echo '<p>' . esc_html__( 'Connection not found.', 'mcp-connect' ) . '</p>';
			return;
		}
		$is_default   = 'default' === $connection['id'];
		$available    = Connections::available_abilities();
		$selected     = 'all' === $connection['abilities'] ? array_keys( $available ) : (array) $connection['abilities'];
		$instructions = Connections::instructions( $connection );
		$candidates   = get_users(
			array(
				'role__in' => array( 'administrator', 'editor', 'author' ),
				'number'   => 200,
				'orderby'  => 'login',
			)
		);
		$definitions  = Registry::definitions();
		$html         = Helpers::allowed_html();
		?>
		<p><a href="<?php echo esc_url( Actions::url( array( 'tab' => 'connections' ) ) ); ?>">&larr; <?php esc_html_e( 'All connections', 'mcp-connect' ); ?></a></p>
		<h2 class="mcpc-section-title">
			<?php
			echo esc_html(
				$is_new
					? __( 'Add connection', 'mcp-connect' )
					/* translators: %s: connection name. */
					: sprintf( __( 'Edit connection: %s', 'mcp-connect' ), $connection['name'] )
			);
			?>
		</h2>

		<?php
		Actions::form_open(
			'save_connection',
			'mcpc-edit',
			array(
				'id'     => $connection['id'],
				'is_new' => $is_new ? '1' : '0',
				'return' => 'tab=connections',
			)
		);
		?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="mcpc-name"><?php esc_html_e( 'Name', 'mcp-connect' ); ?></label></th>
					<td><input type="text" id="mcpc-name" name="name" class="regular-text" value="<?php echo esc_attr( $connection['name'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. Claude – read only', 'mcp-connect' ); ?>" required></td>
				</tr>
				<tr>
					<th scope="row"><label for="mcpc-slug"><?php esc_html_e( 'Address', 'mcp-connect' ); ?></label></th>
					<td>
						<?php if ( $is_new ) : ?>
							<code><?php echo esc_html( rest_url( Connections::NAMESPACE_REST . '/' ) ); ?></code><input type="text" id="mcpc-slug" name="slug" class="mcpc-slug" pattern="[a-z0-9\-]+" placeholder="<?php esc_attr_e( 'read-only', 'mcp-connect' ); ?>" required>
							<p class="description"><?php esc_html_e( 'Lowercase letters, numbers and dashes. Can\'t be changed later.', 'mcp-connect' ); ?></p>
						<?php else : ?>
							<code><?php echo esc_html( Connections::endpoint( $connection['id'] ) ); ?></code>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Status', 'mcp-connect' ); ?></th>
					<td>
						<label><input type="checkbox" name="enabled" value="1" <?php checked( $connection['enabled'] ); ?>> <?php esc_html_e( 'Switched on', 'mcp-connect' ); ?></label>
						<?php if ( $is_default ) : ?>
							<p class="description"><?php esc_html_e( 'Switching the default connection off removes the MCP Adapter\'s default address entirely. Only your extra connections stay reachable.', 'mcp-connect' ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Who may connect', 'mcp-connect' ); ?></th>
					<td>
						<fieldset class="mcpc-access" data-mcpc-access>
							<label><input type="radio" name="access" value="logins" <?php checked( $connection['access'], 'logins' ); ?>> <?php echo wp_kses( __( '<strong>MCP Connect logins only</strong> (recommended). Only the passwords created here work.', 'mcp-connect' ), $html ); ?></label>
							<label><input type="radio" name="access" value="users" <?php checked( $connection['access'], 'users' ); ?>> <strong><?php esc_html_e( 'These users', 'mcp-connect' ); ?></strong></label>
							<div class="mcpc-access__choices" data-mcpc-access-for="users">
								<?php foreach ( $candidates as $candidate ) : ?>
									<label><input type="checkbox" name="users[]" value="<?php echo (int) $candidate->ID; ?>" <?php checked( in_array( $candidate->ID, array_map( 'intval', $connection['users'] ), true ) ); ?>> <?php echo esc_html( $candidate->user_login . ' (' . Logins::role_label( $candidate ) . ')' ); ?></label>
								<?php endforeach; ?>
							</div>
							<label><input type="radio" name="access" value="roles" <?php checked( $connection['access'], 'roles' ); ?>> <strong><?php esc_html_e( 'Users with these roles', 'mcp-connect' ); ?></strong></label>
							<div class="mcpc-access__choices" data-mcpc-access-for="roles">
								<?php foreach ( wp_roles()->get_names() as $role => $role_name ) : ?>
									<label><input type="checkbox" name="roles[]" value="<?php echo esc_attr( $role ); ?>" <?php checked( in_array( $role, $connection['roles'], true ) ); ?>> <?php echo esc_html( translate_user_role( $role_name ) ); ?></label>
								<?php endforeach; ?>
							</div>
							<label><input type="radio" name="access" value="anyone" <?php checked( $connection['access'], 'anyone' ); ?>> <?php echo wp_kses( __( '<strong>Any logged-in user</strong> with an Application Password (the MCP Adapter\'s own behaviour)', 'mcp-connect' ), $html ); ?></label>
						</fieldset>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Abilities', 'mcp-connect' ); ?></th>
					<td>
						<?php if ( $is_default ) : ?>
							<p>
								<?php
								echo wp_kses(
									sprintf(
										/* translators: 1: link to the Abilities tab, 2: number of abilities. */
										__( 'The default connection offers every available ability: the ones switched on in the <a href="%1$s">Abilities tab</a> plus exposed abilities from other plugins (%2$d right now). Add a connection to offer a smaller set.', 'mcp-connect' ),
										esc_url( Actions::url( array( 'tab' => 'abilities' ) ) ),
										count( $available )
									),
									$html
								);
								?>
							</p>
						<?php else : ?>
							<fieldset class="mcpc-abilities-mode">
								<label><input type="radio" name="abilities_mode" value="all" <?php checked( 'all' === $connection['abilities'] ); ?>> <?php esc_html_e( 'All available abilities (follows the Abilities tab)', 'mcp-connect' ); ?></label>
								<label><input type="radio" name="abilities_mode" value="custom" <?php checked( 'all' !== $connection['abilities'] ); ?>> <?php esc_html_e( 'Only the ones ticked below', 'mcp-connect' ); ?></label>
							</fieldset>
							<div class="mcpc-presets">
								<span><?php esc_html_e( 'Tick:', 'mcp-connect' ); ?></span>
								<button type="button" class="button button-small" data-mcpc-pick="read"><?php esc_html_e( 'Read only', 'mcp-connect' ); ?></button>
								<button type="button" class="button button-small" data-mcpc-pick="write"><?php esc_html_e( 'Read + write', 'mcp-connect' ); ?></button>
								<button type="button" class="button button-small" data-mcpc-pick="all"><?php esc_html_e( 'All', 'mcp-connect' ); ?></button>
								<button type="button" class="button button-small" data-mcpc-pick="none"><?php esc_html_e( 'None', 'mcp-connect' ); ?></button>
							</div>
							<div class="mcpc-pick-list">
								<?php foreach ( $available as $name => $ability ) : ?>
									<label>
										<input type="checkbox" name="abilities[]" value="<?php echo esc_attr( $name ); ?>" data-mcpc-kind="<?php echo esc_attr( $ability['kind'] ); ?>" <?php checked( in_array( $name, $selected, true ) ); ?>>
										<?php echo esc_html( $ability['label'] ); ?>
										<?php echo isset( $definitions[ $name ] ) ? self::badge( $definitions[ $name ]['type'] ) : self::badge( $ability['type'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in badge(). ?>
										<code><?php echo esc_html( $name ); ?></code>
									</label>
								<?php endforeach; ?>
							</div>
							<p class="description"><?php esc_html_e( 'Only abilities switched on in the Abilities tab (and exposed abilities from other plugins) can be chosen. Extra connections don\'t include the adapter\'s generic discover/execute tools, so the AI can only use what\'s ticked here.', 'mcp-connect' ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="mcpc-instructions"><?php esc_html_e( 'Instructions for the AI', 'mcp-connect' ); ?></label></th>
					<td>
						<textarea id="mcpc-instructions" name="instructions" rows="7" class="large-text"><?php echo esc_textarea( $instructions ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Sent to the AI app when it connects, as guidance for working with this site: house style, what to avoid, which categories to use, and so on.', 'mcp-connect' ); ?></p>
						<?php if ( '' !== trim( (string) $connection['instructions'] ) ) : ?>
							<label><input type="checkbox" name="reset_instructions" value="1"> <?php esc_html_e( 'Reset to the default text', 'mcp-connect' ); ?></label>
						<?php endif; ?>
					</td>
				</tr>
			</table>
			<p class="submit">
				<button type="submit" class="button button-primary"><?php echo $is_new ? esc_html__( 'Create connection', 'mcp-connect' ) : esc_html__( 'Save connection', 'mcp-connect' ); ?></button>
			</p>
		</form>

		<?php if ( ! $is_new && ! $is_default ) : ?>
			<?php
			Actions::form_open(
				'delete_connection',
				'mcpc-delete',
				array(
					'id'     => $connection['id'],
					'return' => 'tab=connections',
				),
				__( 'Delete this connection? AI apps using its address stop working.', 'mcp-connect' )
			);
			?>
				<button type="submit" class="button mcpc-button-danger"><?php esc_html_e( 'Delete connection', 'mcp-connect' ); ?></button>
			</form>
		<?php endif; ?>
		<?php
	}

	// Settings.

	/**
	 * Renders the Settings tab.
	 */
	private static function tab_settings() {
		$option = Settings::OPTION;
		$html   = Helpers::allowed_html();
		?>
		<form method="post" action="options.php">
			<?php settings_fields( self::GROUP ); ?>
			<input type="hidden" name="<?php echo esc_attr( $option ); ?>[_form]" value="settings">

			<h2 class="mcpc-section-title"><?php esc_html_e( 'Content', 'mcp-connect' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Protected custom fields', 'mcp-connect' ); ?></th>
					<td>
						<label><input type="checkbox" name="<?php echo esc_attr( $option ); ?>[allow_protected_meta]" value="1" <?php checked( Settings::get( 'allow_protected_meta' ) ); ?>> <?php esc_html_e( 'Allow reading and writing custom fields that start with an underscore', 'mcp-connect' ); ?></label>
						<p class="description"><?php echo wp_kses( __( 'Page builders and SEO plugins store their data in these fields (for example <code>_elementor_data</code> or <code>_yoast_wpseo_title</code>). Writing them wrongly can break a page layout, so leave this off unless you need it.', 'mcp-connect' ), $html ); ?></p>
					</td>
				</tr>
			</table>

			<h2 class="mcpc-section-title"><?php esc_html_e( 'Logging', 'mcp-connect' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Activity log', 'mcp-connect' ); ?></th>
					<td><label><input type="checkbox" name="<?php echo esc_attr( $option ); ?>[log]" value="1" <?php checked( Settings::get( 'log' ) ); ?>> <?php esc_html_e( 'Record every change made through abilities (shown in the Activity tab)', 'mcp-connect' ); ?></label></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Error log', 'mcp-connect' ); ?></th>
					<td>
						<label><input type="checkbox" name="<?php echo esc_attr( $option ); ?>[error_log]" value="1" <?php checked( Settings::get( 'error_log' ) ); ?>> <?php esc_html_e( 'Write MCP errors (failed tool calls, refused logins) to the PHP error log', 'mcp-connect' ); ?></label>
						<p class="description"><?php esc_html_e( 'The MCP Adapter does this by default. Useful while troubleshooting; turn it off if it clutters your log.', 'mcp-connect' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Request log', 'mcp-connect' ); ?></th>
					<td>
						<label><input type="checkbox" name="<?php echo esc_attr( $option ); ?>[request_log]" value="1" <?php checked( Settings::get( 'request_log' ) ); ?>> <?php esc_html_e( 'Write every MCP request, with timings, to the PHP error log', 'mcp-connect' ); ?></label>
						<p class="description"><?php esc_html_e( 'Very detailed. Only switch on to diagnose a problem.', 'mcp-connect' ); ?></p>
					</td>
				</tr>
			</table>

			<h2 class="mcpc-section-title"><?php esc_html_e( 'Sessions', 'mcp-connect' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="mcpc-session-max"><?php esc_html_e( 'Sessions per user', 'mcp-connect' ); ?></label></th>
					<td>
						<input type="number" id="mcpc-session-max" name="<?php echo esc_attr( $option ); ?>[session_max]" min="1" max="500" value="<?php echo (int) Settings::get( 'session_max' ); ?>" class="small-text">
						<p class="description"><?php esc_html_e( 'How many open MCP sessions one login may have at once (each chat or app window opens one). Default 32.', 'mcp-connect' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="mcpc-session-timeout"><?php esc_html_e( 'Session timeout', 'mcp-connect' ); ?></label></th>
					<td>
						<input type="number" id="mcpc-session-timeout" name="<?php echo esc_attr( $option ); ?>[session_timeout]" min="1" max="2160" value="<?php echo (int) Settings::get( 'session_timeout' ); ?>" class="small-text"> <?php esc_html_e( 'hours', 'mcp-connect' ); ?>
						<p class="description"><?php esc_html_e( 'Idle sessions expire after this long; the AI app then starts a new one automatically. Default 24.', 'mcp-connect' ); ?></p>
					</td>
				</tr>
			</table>

			<h2 class="mcpc-section-title"><?php esc_html_e( 'Developer options', 'mcp-connect' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'WP-CLI connection', 'mcp-connect' ); ?></th>
					<td>
						<label><input type="checkbox" name="<?php echo esc_attr( $option ); ?>[stdio]" value="1" <?php checked( Settings::get( 'stdio' ) ); ?>> <?php echo wp_kses( __( 'Allow AI apps to connect through <code>wp mcp-adapter serve</code> (local or over SSH)', 'mcp-connect' ), $html ); ?></label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="mcpc-prefix"><?php esc_html_e( 'Tool name prefix', 'mcp-connect' ); ?></label></th>
					<td>
						<input type="text" id="mcpc-prefix" name="<?php echo esc_attr( $option ); ?>[tool_prefix]" value="<?php echo esc_attr( (string) Settings::get( 'tool_prefix' ) ); ?>" class="regular-text" pattern="[a-z0-9_\-]*">
						<p class="description">
							<?php
							echo wp_kses(
								sprintf(
									/* translators: %s: example tool name. */
									__( 'Put in front of MCP Connect\'s tool names, e.g. %s. Leave empty for short names like <code>create-post</code>. Changing it renames the tools, so AI apps forget per-tool approval choices.', 'mcp-connect' ),
									'<code>' . esc_html( Settings::get( 'tool_prefix' ) . 'create-post' ) . '</code>'
								),
								$html
							);
							?>
						</p>
					</td>
				</tr>
			</table>

			<?php submit_button( __( 'Save settings', 'mcp-connect' ) ); ?>
		</form>
		<?php
		Updater::render_settings_section();
	}

	// Activity.

	/**
	 * Renders the Activity tab.
	 */
	private static function tab_activity() {
		$all_entries = Activity_Log::entries();
		$entries     = array_slice( $all_entries, 0, 50 );
		$definitions = Registry::definitions();
		?>
		<h2 class="mcpc-section-title"><?php esc_html_e( 'Activity', 'mcp-connect' ); ?></h2>
		<?php if ( ! $entries ) : ?>
			<p><em><?php esc_html_e( 'No changes recorded yet. Read-only lookups are not logged.', 'mcp-connect' ); ?></em></p>
			<?php return; ?>
		<?php endif; ?>
		<p class="description">
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: number of entries shown, 2: number of stored entries. */
					__( 'Changes made through abilities (read-only lookups are not logged). Showing the latest %1$d of %2$d stored entries.', 'mcp-connect' ),
					count( $entries ),
					count( $all_entries )
				)
			);
			?>
		</p>
		<table class="widefat striped mcpc-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'When', 'mcp-connect' ); ?></th>
					<th><?php esc_html_e( 'User', 'mcp-connect' ); ?></th>
					<th><?php esc_html_e( 'Ability', 'mcp-connect' ); ?></th>
					<th><?php esc_html_e( 'Item', 'mcp-connect' ); ?></th>
					<th><?php esc_html_e( 'Input', 'mcp-connect' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $entries as $entry ) : ?>
				<tr>
					<td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $entry['time'] ) ); ?></td>
					<td><?php echo esc_html( $entry['user'] ); ?></td>
					<td><code><?php echo esc_html( $entry['ability'] ); ?></code></td>
					<td>
						<?php
						if ( ! empty( $entry['target'] ) ) {
							$group = $definitions[ $entry['ability'] ]['group'] ?? '';
							$link  = in_array( $group, array( 'content', 'media' ), true ) ? get_edit_post_link( (int) $entry['target'] ) : '';
							echo $link
								? '<a href="' . esc_url( $link ) . '">#' . (int) $entry['target'] . '</a>'
								: '#' . (int) $entry['target'];
						}
						?>
					</td>
					<td class="mcpc-col-desc"><?php echo esc_html( $entry['input'] ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php Actions::form_open( 'clear_log', 'mcpc-clear-log', array( 'return' => 'tab=activity' ), __( 'Clear the activity log?', 'mcp-connect' ) ); ?>
			<button type="submit" class="button"><?php esc_html_e( 'Clear log', 'mcp-connect' ); ?></button>
		</form>
		<?php
	}
}
