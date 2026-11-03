<?php
/**
 * "Connect your AI app" panel for one connection and one login.
 *
 * @package McpConnect
 */

namespace McpConnect;

use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Renders copy-ready connection instructions.
 */
class Instructions {

	/**
	 * Renders the instructions panel for a connection and login.
	 *
	 * @param array        $connection Connection.
	 * @param WP_User|null $user       Login the AI app uses.
	 * @param string       $return_to  Where password forms send you back to.
	 */
	public static function render( array $connection, ?WP_User $user, string $return_to = '' ) {
		$id     = $connection['id'];
		$secret = $user ? Logins::secret( $user->ID ) : null;
		/* translators: Placeholder shown instead of a username in copy-ready settings. Keep it short, uppercase, without spaces. */
		$login = $user ? $user->user_login : __( 'USERNAME', 'mcp-connect' );
		/* translators: Placeholder shown instead of the application password in copy-ready settings. Keep it uppercase, without spaces. */
		$password = $secret['password'] ?? __( 'APPLICATION-PASSWORD', 'mcp-connect' );
		$endpoint = Connections::endpoint( $id );
		$header   = 'Basic ' . base64_encode( $login . ':' . $password ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$slug     = sanitize_title( get_bloginfo( 'name' ) );
		$name     = ( $slug ? 'wordpress-' . $slug : 'WordPress' ) . ( 'default' === $id ? '' : '-' . $id );
		$label    = get_bloginfo( 'name' ) . ( 'default' === $id ? '' : ' – ' . $connection['name'] );
		$warning  = Connection::reachability_warning();
		$allowed  = $user && self::login_allowed( $connection, $user );

		$desktop  = wp_json_encode(
			array(
				'mcpServers' => array(
					$name => array(
						'command' => 'npx',
						'args'    => array( '-y', '@automattic/mcp-wordpress-remote@latest' ),
						'env'     => array(
							'WP_API_URL'      => $endpoint,
							'WP_API_USERNAME' => $login,
							'WP_API_PASSWORD' => $password,
						),
					),
				),
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
		);
		$code_cmd = sprintf( 'claude mcp add --transport http %s %s --header "Authorization: %s"', $name, $endpoint, $header );

		$cli_args = array( '--path=' . untrailingslashit( ABSPATH ), 'mcp-adapter', 'serve', '--server=' . Connections::server_id( $id ), '--user=' . $login );
		$stdio    = wp_json_encode(
			array(
				'mcpServers' => array(
					$name . '-local' => array(
						'command' => 'wp',
						'args'    => $cli_args,
					),
				),
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
		);
		$ssh      = wp_json_encode(
			array(
				'mcpServers' => array(
					$name . '-ssh' => array(
						'command' => 'ssh',
						'args'    => array( 'USER@YOUR-SERVER', 'wp ' . implode( ' ', array_map( 'escapeshellarg', $cli_args ) ) ),
					),
				),
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
		);
		$html     = Helpers::allowed_html();
		?>
		<div class="mcpc-connect" data-mcpc-connection="<?php echo esc_attr( $id ); ?>" data-mcpc-login="<?php echo $user ? (int) $user->ID : 0; ?>">
			<?php if ( ! $connection['enabled'] ) : ?>
				<div class="mcpc-callout mcpc-callout--warn"><p><?php echo wp_kses( __( '<strong>This connection is switched off.</strong> Switch it on in the Connections tab before connecting.', 'mcp-connect' ), $html ); ?></p></div>
			<?php endif; ?>
			<?php if ( $user && ! $allowed ) : ?>
				<div class="mcpc-callout mcpc-callout--warn"><p>
					<?php
					echo wp_kses(
						sprintf(
							/* translators: 1: username, 2: who may connect, e.g. "MCP Connect logins only". */
							__( '<strong>%1$s is not allowed to use this connection</strong> (%2$s). Change "Who may connect" or pick another login.', 'mcp-connect' ),
							esc_html( $login ),
							esc_html( Connections::access_label( $connection ) )
						),
						$html
					);
					?>
				</p></div>
			<?php endif; ?>

			<?php if ( ! $user ) : ?>
				<div class="mcpc-callout mcpc-callout--warn"><p><?php esc_html_e( 'Create a login first, then come back here for ready-to-paste details.', 'mcp-connect' ); ?></p></div>
			<?php elseif ( ! $secret ) : ?>
				<div class="mcpc-callout mcpc-callout--warn">
					<p>
						<?php
						echo wp_kses(
							sprintf(
								/* translators: %s: username. */
								__( '<strong>The password for %s is no longer shown</strong> (only for 30 minutes after it\'s created). To connect another app, create a new password. Apps using the old password will need the new one too.', 'mcp-connect' ),
								esc_html( $login )
							),
							$html
						);
						?>
					</p>
					<?php
					Actions::form_open(
						'new_password',
						'mcpc-inline',
						array(
							'user_id' => $user->ID,
							'return'  => $return_to,
						)
					);
					?>
						<button type="submit" class="button">
							<?php
							/* translators: %s: username. */
							echo esc_html( sprintf( __( 'Create a new password for %s', 'mcp-connect' ), $login ) );
							?>
						</button>
					</form>
				</div>
			<?php else : ?>
				<div class="mcpc-callout">
					<p>
						<?php
						echo wp_kses(
							sprintf(
								/* translators: %s: username. */
								__( 'Treat these details like a password. Anyone who has them can act as <strong>%s</strong> within the abilities this connection allows.', 'mcp-connect' ),
								esc_html( $login )
							),
							$html
						);
						?>
					</p>
				</div>
			<?php endif; ?>

			<div class="mcpc-tabs" data-mcpc-tabs>
				<div class="mcpc-tabs__list" role="tablist">
					<button type="button" role="tab" class="mcpc-tab is-active" data-mcpc-tab="claude"><?php esc_html_e( 'Claude (web, desktop & mobile)', 'mcp-connect' ); ?></button>
					<button type="button" role="tab" class="mcpc-tab" data-mcpc-tab="desktop"><?php esc_html_e( 'Claude Desktop (local config)', 'mcp-connect' ); ?></button>
					<button type="button" role="tab" class="mcpc-tab" data-mcpc-tab="code"><?php esc_html_e( 'Claude Code', 'mcp-connect' ); ?></button>
					<button type="button" role="tab" class="mcpc-tab" data-mcpc-tab="cli"><?php esc_html_e( 'WP-CLI (local or SSH)', 'mcp-connect' ); ?></button>
					<button type="button" role="tab" class="mcpc-tab" data-mcpc-tab="other"><?php esc_html_e( 'Other MCP apps', 'mcp-connect' ); ?></button>
				</div>

				<div class="mcpc-tabs__panel is-active" role="tabpanel" data-mcpc-panel="claude">
					<?php if ( $warning ) : ?>
						<div class="mcpc-callout mcpc-callout--warn"><p><?php echo esc_html( $warning ); ?></p></div>
					<?php endif; ?>
					<ol class="mcpc-howto">
						<li><?php echo wp_kses( __( 'In Claude, open <strong>Settings → Connectors</strong> and choose <strong>Add custom connector</strong>.', 'mcp-connect' ), $html ); ?></li>
						<li><?php esc_html_e( 'Name:', 'mcp-connect' ); ?> <?php self::copy_field( $label ); ?></li>
						<li><?php esc_html_e( 'Remote MCP server URL:', 'mcp-connect' ); ?> <?php self::copy_field( $endpoint ); ?></li>
						<li><?php echo wp_kses( __( 'Under the authentication settings, add a <strong>request header</strong> (do not use OAuth):', 'mcp-connect' ), $html ); ?><br>
							<?php esc_html_e( 'Header name', 'mcp-connect' ); ?> <?php self::copy_field( 'Authorization', 'short' ); ?> <?php esc_html_e( 'value', 'mcp-connect' ); ?> <?php self::copy_field( $header ); ?></li>
						<li><?php echo wp_kses( __( 'Click <strong>Add</strong>, then turn the connector on in a chat from the tools menu. It works on claude.ai, the desktop app and the mobile apps.', 'mcp-connect' ), $html ); ?></li>
					</ol>
					<p class="description"><?php esc_html_e( 'On Team and Enterprise plans an organisation owner adds custom connectors first.', 'mcp-connect' ); ?></p>
				</div>

				<div class="mcpc-tabs__panel" role="tabpanel" data-mcpc-panel="desktop" hidden>
					<p>
						<?php
						echo wp_kses(
							sprintf(
								/* translators: %s: link to nodejs.org. */
								__( 'Runs a small connector on your own computer, so it also works for local sites and sites that aren\'t on the public internet. Needs %s installed.', 'mcp-connect' ),
								'<a href="https://nodejs.org/" target="_blank" rel="noopener">Node.js</a>'
							),
							$html
						);
						?>
					</p>
					<ol class="mcpc-howto">
						<li><?php echo wp_kses( __( 'In Claude Desktop, open <strong>Settings → Developer → Edit Config</strong>.', 'mcp-connect' ), $html ); ?></li>
						<li><?php echo wp_kses( __( 'Paste this into <code>claude_desktop_config.json</code> (if the file already has an <code>mcpServers</code> section, add just the inner entry):', 'mcp-connect' ), $html ); ?>
							<?php self::copy_block( $desktop ); ?>
						</li>
						<li><?php esc_html_e( 'Save and restart Claude Desktop.', 'mcp-connect' ); ?></li>
					</ol>
				</div>

				<div class="mcpc-tabs__panel" role="tabpanel" data-mcpc-panel="code" hidden>
					<p><?php esc_html_e( 'Run this in your terminal:', 'mcp-connect' ); ?></p>
					<?php self::copy_block( $code_cmd ); ?>
					<p class="description"><?php echo wp_kses( __( 'Add <code>--scope user</code> to make it available in all your projects.', 'mcp-connect' ), $html ); ?></p>
				</div>

				<div class="mcpc-tabs__panel" role="tabpanel" data-mcpc-panel="cli" hidden>
					<?php if ( ! Settings::get( 'stdio' ) ) : ?>
						<div class="mcpc-callout mcpc-callout--warn"><p><?php esc_html_e( 'The WP-CLI connection is switched off in the Settings tab.', 'mcp-connect' ); ?></p></div>
					<?php endif; ?>
					<p><?php esc_html_e( 'For developers: the AI app starts WordPress itself through WP-CLI, with no web request, password or HTTPS involved. Use it when Claude Desktop or Claude Code runs on the same machine as the site (local development), or over SSH.', 'mcp-connect' ); ?></p>
					<p>
						<?php
						echo wp_kses(
							sprintf(
								/* translators: %s: link to wp-cli.org. */
								__( '<strong>Same machine</strong> (needs %s):', 'mcp-connect' ),
								'<a href="https://wp-cli.org/" target="_blank" rel="noopener">WP-CLI</a>'
							),
							$html
						);
						?>
					</p>
					<?php self::copy_block( $stdio ); ?>
					<p><?php echo wp_kses( __( '<strong>Over SSH</strong> (replace <code>USER@YOUR-SERVER</code>; needs key-based SSH login):', 'mcp-connect' ), $html ); ?></p>
					<?php self::copy_block( $ssh ); ?>
					<p class="description"><?php esc_html_e( 'Anyone who can run WP-CLI already controls the site, so this route skips the password and the "Who may connect" rules. The abilities this connection allows and the user\'s role still apply.', 'mcp-connect' ); ?></p>
				</div>

				<div class="mcpc-tabs__panel" role="tabpanel" data-mcpc-panel="other" hidden>
					<p><?php esc_html_e( 'Any app that supports remote MCP servers over HTTP with a custom header (Streamable HTTP transport):', 'mcp-connect' ); ?></p>
					<table class="mcpc-kv">
						<tr><th><?php esc_html_e( 'Server URL', 'mcp-connect' ); ?></th><td><?php self::copy_field( $endpoint ); ?></td></tr>
						<tr><th><?php esc_html_e( 'Header', 'mcp-connect' ); ?></th><td><?php self::copy_field( 'Authorization: ' . $header ); ?></td></tr>
						<tr><th><?php esc_html_e( 'Username', 'mcp-connect' ); ?></th><td><?php self::copy_field( $login, 'short' ); ?></td></tr>
						<tr><th><?php esc_html_e( 'Application password', 'mcp-connect' ); ?></th><td><?php self::copy_field( $password ); ?></td></tr>
					</table>
				</div>
			</div>

			<div class="mcpc-test">
				<button type="button" class="button" data-mcpc-selftest <?php disabled( ! $secret ); ?>><?php esc_html_e( 'Test the connection from this server', 'mcp-connect' ); ?></button>
				<span class="description"><?php esc_html_e( 'Checks that the endpoint answers and the login works, the way your AI app will call it.', 'mcp-connect' ); ?></span>
				<div class="mcpc-test__result" data-mcpc-selftest-result hidden></div>
			</div>

			<?php $state = Connection::describe( $id ); ?>
			<div class="mcpc-live <?php echo $state['connected'] ? 'is-connected' : ''; ?>" data-mcpc-live data-mcpc-watch>
				<span class="mcpc-live__dot" aria-hidden="true"></span>
				<span data-mcpc-live-text><?php echo esc_html( $state['text'] ); ?></span>
			</div>
		</div>
		<?php
	}

	/**
	 * Whether the access rules let this login in (cookie-free check for display).
	 *
	 * @param array   $connection Connection.
	 * @param WP_User $user       User.
	 */
	private static function login_allowed( array $connection, WP_User $user ): bool {
		switch ( $connection['access'] ) {
			case 'anyone':
				return true;
			case 'users':
				return in_array( $user->ID, array_map( 'intval', $connection['users'] ), true );
			case 'roles':
				return (bool) array_intersect( $user->roles, $connection['roles'] );
			default:
				return Logins::is_login( $user->ID );
		}
	}

	/**
	 * Prints a read-only text field with a Copy button.
	 *
	 * @param string $value Value.
	 * @param string $size  Size modifier.
	 */
	public static function copy_field( string $value, string $size = '' ) {
		$id = 'mcpc-' . wp_generate_password( 8, false );
		?>
		<span class="mcpc-copy <?php echo $size ? 'mcpc-copy--' . esc_attr( $size ) : ''; ?>">
			<input type="text" id="<?php echo esc_attr( $id ); ?>" value="<?php echo esc_attr( $value ); ?>" readonly onclick="this.select()">
			<button type="button" class="button" data-mcpc-copy="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Copy', 'mcp-connect' ); ?></button>
		</span>
		<?php
	}

	/**
	 * Prints a code block with a Copy button.
	 *
	 * @param string $value Value.
	 */
	public static function copy_block( string $value ) {
		$id = 'mcpc-' . wp_generate_password( 8, false );
		?>
		<div class="mcpc-codeblock">
			<pre id="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $value ); ?></pre>
			<button type="button" class="button" data-mcpc-copy="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Copy', 'mcp-connect' ); ?></button>
		</div>
		<?php
	}
}
