<?php
/**
 * Removes stored settings, connection state and the activity log.
 * The dedicated AI user (if one was created) is left in place so its content keeps an author.
 *
 * @package McpConnect
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'mcp_connect' );
delete_option( 'mcp_connect_log' );
delete_option( 'mcp_connect_status' );
delete_option( 'mcp_connect_setup' );
delete_option( 'mcp_connect_connections' );
