<?php
/**
 * Records what abilities were run, by whom.
 *
 * @package McpConnect
 */

namespace McpConnect;

defined( 'ABSPATH' ) || exit;

/**
 * Activity log stored in a non-autoloaded option.
 */
class Activity_Log {

	const OPTION = 'mcp_connect_log';
	const LIMIT  = 200;

	/**
	 * Starts logging ability runs.
	 */
	public static function init() {
		add_action( 'wp_after_execute_ability', array( __CLASS__, 'record' ), 10, 3 );
	}

	/**
	 * Logs a successful ability run.
	 *
	 * @param string $name   Ability name.
	 * @param mixed  $input  Input.
	 * @param mixed  $result Result.
	 */
	public static function record( $name, $input, $result ) {
		if ( ! Settings::get( 'log' ) || ! is_string( $name ) || 0 === strpos( $name, 'mcp-adapter/' ) ) {
			return;
		}
		$ability = function_exists( 'wp_get_ability' ) ? wp_get_ability( $name ) : null;
		if ( $ability ) {
			$annotations = $ability->get_meta_item( 'annotations', array() );
			// Skip read-only lookups; the log is about changes.
			if ( ! empty( $annotations['readonly'] ) ) {
				return;
			}
		}

		$user  = wp_get_current_user();
		$entry = array(
			'time'    => time(),
			'user'    => $user->exists() ? $user->user_login : __( '(none)', 'mcp-connect' ),
			'ability' => $name,
			'input'   => self::summarize( $input ),
			'target'  => is_array( $result ) && isset( $result['id'] ) ? (int) $result['id'] : null,
		);

		$log = get_option( self::OPTION, array() );
		$log = is_array( $log ) ? $log : array();
		array_unshift( $log, $entry );
		update_option( self::OPTION, array_slice( $log, 0, self::LIMIT ), false );
	}

	/**
	 * Short, readable version of the input.
	 *
	 * @param mixed $input Input.
	 */
	private static function summarize( $input ): string {
		if ( ! is_array( $input ) ) {
			return is_scalar( $input ) ? (string) $input : '';
		}
		$parts = array();
		foreach ( $input as $key => $value ) {
			if ( is_array( $value ) ) {
				$value = wp_json_encode( $value );
			} elseif ( is_bool( $value ) ) {
				$value = $value ? 'true' : 'false';
			}
			$value = wp_strip_all_tags( (string) $value );
			if ( mb_strlen( $value ) > 80 ) {
				$value = mb_substr( $value, 0, 77 ) . '…';
			}
			$parts[] = $key . '=' . $value;
		}
		$summary = implode( ', ', $parts );
		return mb_strlen( $summary ) > 400 ? mb_substr( $summary, 0, 397 ) . '…' : $summary;
	}

	/**
	 * Stored log entries, newest first.
	 */
	public static function entries(): array {
		$log = get_option( self::OPTION, array() );
		return is_array( $log ) ? $log : array();
	}

	/**
	 * Deletes all log entries.
	 */
	public static function clear() {
		delete_option( self::OPTION );
	}
}
