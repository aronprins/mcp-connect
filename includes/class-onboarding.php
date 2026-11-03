<?php
/**
 * Guided setup screen.
 *
 * @package McpConnect
 */

namespace McpConnect;

defined( 'ABSPATH' ) || exit;

/**
 * Four-step setup for the default connection.
 */
class Onboarding {

	/**
	 * URL of the MCP Connect screen.
	 *
	 * @param array $args Arguments.
	 */
	public static function url( array $args = array() ): string {
		return Actions::url( $args );
	}

	/**
	 * Which steps are complete.
	 */
	public static function progress(): array {
		$setup = Connection::setup();
		return array(
			'adapter'     => 'active' === Connection::adapter_state(),
			'permissions' => '' !== $setup['preset'] || Settings::has_saved_abilities(),
			'login'       => Connection::has_app_password(),
			'connected'   => Connection::is_connected(),
		);
	}

	/**
	 * Renders the guided setup.
	 */
	public static function render() {
		$progress = self::progress();
		$current  = array_search( false, $progress, true );
		$steps    = array(
			'adapter'     => __( 'MCP Adapter', 'mcp-connect' ),
			'permissions' => __( 'Choose what your AI may do', 'mcp-connect' ),
			'login'       => __( 'Create a login for your AI', 'mcp-connect' ),
			'connected'   => __( 'Connect your AI app', 'mcp-connect' ),
		);
		?>
		<div class="mcpc-setup">
			<p class="mcpc-intro">
				<?php
				echo wp_kses(
					sprintf(
						/* translators: %s: site name. */
						__( 'Connect Claude (or another AI app that speaks MCP) to <strong>%s</strong> in a few steps. You stay in control: every action can be switched on or off later.', 'mcp-connect' ),
						esc_html( get_bloginfo( 'name' ) )
					),
					Helpers::allowed_html()
				);
				?>
			</p>

			<ol class="mcpc-steps">
				<?php
				$number = 0;
				foreach ( $steps as $key => $title ) :
					++$number;
					$state = $progress[ $key ] ? 'done' : ( $key === $current ? 'current' : 'todo' );
					// The connect step stays open whenever a login exists, so you can connect more apps.
					$open = 'current' === $state || ( 'connected' === $key && $progress['login'] );
					?>
					<li class="mcpc-step is-<?php echo esc_attr( $state ); ?>">
						<div class="mcpc-step__marker" aria-hidden="true"><?php echo 'done' === $state ? '&#10003;' : (int) $number; ?></div>
						<div class="mcpc-step__body">
							<h2>
								<?php echo esc_html( $title ); ?>
								<?php if ( 'done' === $state ) : ?>
									<span class="screen-reader-text"><?php esc_html_e( '(done)', 'mcp-connect' ); ?></span>
								<?php endif; ?>
							</h2>
							<?php
							$method = 'step_' . $key;
							self::$method( $open, $state );
							?>
						</div>
					</li>
				<?php endforeach; ?>
			</ol>

			<p class="mcpc-skip">
				<?php if ( $progress['connected'] ) : ?>
					<a class="button button-primary" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Go to the MCP Connect overview', 'mcp-connect' ); ?></a>
				<?php else : ?>
					<?php Actions::form_open( 'dismiss', 'mcpc-inline' ); ?>
						<button type="submit" class="button-link"><?php esc_html_e( 'Skip setup and go to the overview', 'mcp-connect' ); ?></button>
					</form>
				<?php endif; ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Setup step 1: the MCP Adapter.
	 *
	 * @param bool   $open  Whether the step is open.
	 * @param string $state Step state.
	 */
	private static function step_adapter( bool $open, string $state ) {
		if ( 'done' === $state ) {
			echo '<p class="mcpc-summary">' . esc_html__( 'Active. It provides the connection point (MCP endpoint) your AI app talks to.', 'mcp-connect' ) . '</p>';
			return;
		}
		if ( ! $open ) {
			return;
		}
		$adapter = Connection::adapter_state();
		?>
		<p><?php esc_html_e( 'The MCP Adapter is the official WordPress plugin that lets AI apps talk to your site using the Model Context Protocol (MCP). MCP Connect needs it and decides what AI apps are allowed to do.', 'mcp-connect' ); ?></p>
		<?php if ( current_user_can( 'activate_plugins' ) && ( 'installed' === $adapter || current_user_can( 'install_plugins' ) ) ) : ?>
			<?php Actions::form_open( 'install_adapter' ); ?>
				<button type="submit" class="button button-primary button-hero">
					<?php echo 'installed' === $adapter ? esc_html__( 'Activate MCP Adapter', 'mcp-connect' ) : esc_html__( 'Install & activate MCP Adapter', 'mcp-connect' ); ?>
				</button>
			</form>
		<?php else : ?>
			<p><?php echo wp_kses( __( 'Ask a site administrator to install and activate the <strong>MCP Adapter</strong> plugin.', 'mcp-connect' ), Helpers::allowed_html() ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Setup step 2: the permissions preset.
	 *
	 * @param bool   $open  Whether the step is open.
	 * @param string $state Step state.
	 */
	private static function step_permissions( bool $open, string $state ) {
		$preset = Connection::setup()['preset'];
		$labels = array(
			'read'  => __( 'Read only', 'mcp-connect' ),
			'write' => __( 'Read and write, no deleting', 'mcp-connect' ),
			'all'   => __( 'Everything', 'mcp-connect' ),
		);
		if ( 'done' === $state && ! $open ) {
			$text = $preset ? ( $labels[ $preset ] ?? __( 'Custom', 'mcp-connect' ) ) : __( 'Custom selection', 'mcp-connect' );
			printf(
				'<p class="mcpc-summary">%s. <a href="%s">%s</a></p>',
				esc_html( $text ),
				esc_url( self::url( array( 'tab' => 'abilities' ) ) ),
				esc_html__( 'Fine-tune individual abilities', 'mcp-connect' )
			);
			return;
		}
		if ( ! $open ) {
			return;
		}
		$counts = Settings::preset_counts();
		/* translators: %d: number of abilities. */
		$count_text = _n_noop( '%d ability.', '%d abilities.', 'mcp-connect' );
		Actions::form_open( 'preset' );
		?>
			<div class="mcpc-cards">
				<label class="mcpc-card">
					<input type="radio" name="preset" value="read" checked>
					<span class="mcpc-card__title"><?php esc_html_e( 'Read only', 'mcp-connect' ); ?> <em><?php esc_html_e( 'Recommended to start', 'mcp-connect' ); ?></em></span>
					<span class="mcpc-card__text">
						<?php esc_html_e( 'Your AI can look things up (posts, pages, media, comments, settings) but can\'t change anything.', 'mcp-connect' ); ?>
						<?php echo esc_html( sprintf( translate_nooped_plural( $count_text, $counts['read'], 'mcp-connect' ), $counts['read'] ) ); ?>
					</span>
				</label>
				<label class="mcpc-card">
					<input type="radio" name="preset" value="write">
					<span class="mcpc-card__title"><?php esc_html_e( 'Read and write', 'mcp-connect' ); ?></span>
					<span class="mcpc-card__text">
						<?php esc_html_e( 'Also create and edit posts, pages, media, terms, comments and menus. Nothing can be deleted.', 'mcp-connect' ); ?>
						<?php echo esc_html( sprintf( translate_nooped_plural( $count_text, $counts['write'], 'mcp-connect' ), $counts['write'] ) ); ?>
					</span>
				</label>
				<label class="mcpc-card">
					<input type="radio" name="preset" value="all">
					<span class="mcpc-card__title"><?php esc_html_e( 'Everything', 'mcp-connect' ); ?></span>
					<span class="mcpc-card__text">
						<?php esc_html_e( 'Includes trashing and deleting content and deactivating plugins.', 'mcp-connect' ); ?>
						<?php echo esc_html( sprintf( translate_nooped_plural( $count_text, $counts['all'], 'mcp-connect' ), $counts['all'] ) ); ?>
					</span>
				</label>
			</div>
			<p class="description"><?php esc_html_e( 'Whatever you pick, the AI can never do more than the WordPress user from the next step is allowed to. You can switch individual abilities on or off later.', 'mcp-connect' ); ?></p>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save and continue', 'mcp-connect' ); ?></button></p>
		</form>
		<?php
	}

	/**
	 * Setup step 3: the AI login.
	 *
	 * @param bool   $open  Whether the step is open.
	 * @param string $state Step state.
	 */
	private static function step_login( bool $open, string $state ) {
		$user = Connection::login_user();
		if ( 'done' === $state && $user ) {
			?>
			<p class="mcpc-summary">
				<?php
				echo wp_kses(
					sprintf(
						/* translators: 1: username, 2: role name. */
						__( 'Your AI acts as <strong>%1$s</strong> (%2$s).', 'mcp-connect' ),
						esc_html( $user->user_login ),
						esc_html( Logins::role_label( $user ) )
					),
					Helpers::allowed_html()
				);
				?>
			</p>
			<?php
			Actions::form_open(
				'new_password',
				'mcpc-inline',
				array(
					'user_id' => $user->ID,
					'return'  => 'view=setup',
				)
			);
			?>
				<button type="submit" class="button button-small"><?php esc_html_e( 'Create a new password', 'mcp-connect' ); ?></button>
			</form>
			<?php
			return;
		}
		if ( ! $open ) {
			return;
		}
		self::login_form( 'setup', $user ? $user->user_login : '' );
	}

	/**
	 * The "create a login" form, shared with the Connections tab.
	 *
	 * @param string $context   'setup' or 'connections'.
	 * @param string $suggested Suggested username.
	 */
	public static function login_form( string $context, string $suggested = '' ) {
		if ( '' === $suggested ) {
			$suggested = 'claude';
			$n         = 2;
			while ( username_exists( $suggested ) ) {
				$suggested = 'claude-' . $n;
				++$n;
			}
		}
		$html = Helpers::allowed_html();
		Actions::form_open(
			'create_login',
			'',
			array(
				'context' => $context,
				'return'  => 'tab=connections',
			)
		);
		?>
			<p><?php echo wp_kses( __( 'Your AI app logs in with an <strong>Application Password</strong>: a separate password that only works for API access and can be revoked at any time without touching anyone\'s normal login.', 'mcp-connect' ), $html ); ?></p>
			<fieldset class="mcpc-login">
				<label class="mcpc-option">
					<input type="radio" name="mode" value="new" checked>
					<span><?php echo wp_kses( __( '<strong>Create a dedicated user</strong> (recommended). Everything the AI does shows up under this name, and its role sets the limits.', 'mcp-connect' ), $html ); ?></span>
				</label>
				<div class="mcpc-option__fields">
					<label><?php esc_html_e( 'Username', 'mcp-connect' ); ?> <input type="text" name="username" value="<?php echo esc_attr( $suggested ); ?>" class="regular-text" autocomplete="off"></label>
					<label><?php esc_html_e( 'Role', 'mcp-connect' ); ?>
						<select name="role">
							<option value="editor" selected><?php esc_html_e( 'Editor: manages all posts, pages, media and comments', 'mcp-connect' ); ?></option>
							<option value="author"><?php esc_html_e( 'Author: only their own posts', 'mcp-connect' ); ?></option>
							<?php if ( current_user_can( 'promote_users' ) ) : ?>
								<option value="administrator"><?php esc_html_e( 'Administrator: needed for site settings and plugins', 'mcp-connect' ); ?></option>
							<?php endif; ?>
						</select>
					</label>
				</div>
				<label class="mcpc-option">
					<input type="radio" name="mode" value="me">
					<span>
						<?php
						echo wp_kses(
							sprintf(
								/* translators: %s: the current user's username. */
								__( '<strong>Use my own account</strong> (%s). Simpler, but the AI gets all of your permissions.', 'mcp-connect' ),
								esc_html( wp_get_current_user()->user_login )
							),
							$html
						);
						?>
					</span>
				</label>
			</fieldset>
			<p class="description"><?php esc_html_e( 'Site settings and plugin abilities only work for administrators. Editor is the safe choice for content work.', 'mcp-connect' ); ?></p>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Create login', 'mcp-connect' ); ?></button></p>
		</form>
		<?php
	}

	/**
	 * Setup step 4: connection instructions and live status.
	 *
	 * @param bool   $open  Whether the step is open.
	 * @param string $state Step state.
	 */
	private static function step_connected( bool $open, string $state ) {
		unset( $state ); // Same signature as the other steps; this one only needs $open.
		if ( ! $open ) {
			return;
		}
		Instructions::render( Connections::get( 'default' ), Connection::login_user(), 'view=setup' );
	}
}
