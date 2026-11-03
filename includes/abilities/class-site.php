<?php
/**
 * General site settings.
 *
 * @package McpConnect
 */

namespace McpConnect\Abilities;

use McpConnect\Schema;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Site settings abilities.
 */
class Site {

	/**
	 * Definitions of the site settings abilities.
	 */
	public static function definitions(): array {
		$can = static function () {
			return current_user_can( 'manage_options' );
		};

		return array(
			array(
				'slug'        => 'get-site-settings',
				'label'       => __( 'Get site settings', 'mcp-connect' ),
				'description' => __( 'Gets the site title, tagline, homepage setup, date/time formats, reading and discussion settings, active theme and WordPress version.', 'mcp-connect' ),
				'permission'  => $can,
				'execute'     => array( __CLASS__, 'get_settings' ),
			),
			array(
				'slug'        => 'update-site-settings',
				'label'       => __( 'Update site settings', 'mcp-connect' ),
				'description' => __( 'Changes general site settings such as title, tagline, homepage, timezone and posts per page. Site URL, admin email and permalinks are deliberately not changeable.', 'mcp-connect' ),
				'type'        => 'write',
				'input'       => Schema::object(
					array(
						'title'                    => Schema::str( __( 'Site title.', 'mcp-connect' ) ),
						'tagline'                  => Schema::str( __( 'Tagline.', 'mcp-connect' ) ),
						'timezone'                 => Schema::str( __( 'Timezone, e.g. "Europe/Amsterdam".', 'mcp-connect' ) ),
						'date_format'              => Schema::str( __( 'PHP date format, e.g. "j F Y".', 'mcp-connect' ) ),
						'time_format'              => Schema::str( __( 'PHP time format, e.g. "H:i".', 'mcp-connect' ) ),
						'start_of_week'            => Schema::int(
							__( 'First day of the week, 0 = Sunday.', 'mcp-connect' ),
							array(
								'minimum' => 0,
								'maximum' => 6,
							)
						),
						'posts_per_page'           => Schema::int(
							__( 'Blog posts per page.', 'mcp-connect' ),
							array(
								'minimum' => 1,
								'maximum' => 100,
							)
						),
						'homepage_displays'        => Schema::enum( __( 'Homepage shows latest posts or a static page.', 'mcp-connect' ), array( 'posts', 'page' ) ),
						'homepage_id'              => Schema::int( __( 'Page ID used as the static homepage.', 'mcp-connect' ), array( 'minimum' => 0 ) ),
						'posts_page_id'            => Schema::int( __( 'Page ID used for the blog posts page.', 'mcp-connect' ), array( 'minimum' => 0 ) ),
						'default_comment_status'   => Schema::enum( __( 'Whether new posts allow comments.', 'mcp-connect' ), array( 'open', 'closed' ) ),
						'search_engine_visibility' => Schema::bool( __( 'false asks search engines not to index the site.', 'mcp-connect' ) ),
					)
				),
				'permission'  => $can,
				'execute'     => array( __CLASS__, 'update_settings' ),
			),
		);
	}

	/**
	 * Ability field names mapped to WordPress option names.
	 */
	private static function map(): array {
		return array(
			'title'                    => 'blogname',
			'tagline'                  => 'blogdescription',
			'timezone'                 => 'timezone_string',
			'date_format'              => 'date_format',
			'time_format'              => 'time_format',
			'start_of_week'            => 'start_of_week',
			'posts_per_page'           => 'posts_per_page',
			'homepage_displays'        => 'show_on_front',
			'homepage_id'              => 'page_on_front',
			'posts_page_id'            => 'page_for_posts',
			'default_comment_status'   => 'default_comment_status',
			'search_engine_visibility' => 'blog_public',
		);
	}

	/**
	 * Ability callback: gets general site settings.
	 */
	public static function get_settings() {
		$settings = array();
		foreach ( self::map() as $key => $option ) {
			$settings[ $key ] = get_option( $option );
		}
		$settings['timezone']                 = wp_timezone_string();
		$settings['start_of_week']            = (int) $settings['start_of_week'];
		$settings['posts_per_page']           = (int) $settings['posts_per_page'];
		$settings['homepage_id']              = (int) $settings['homepage_id'];
		$settings['posts_page_id']            = (int) $settings['posts_page_id'];
		$settings['search_engine_visibility'] = (bool) $settings['search_engine_visibility'];

		$theme = wp_get_theme();
		return array_merge(
			$settings,
			array(
				'site_url'            => home_url( '/' ),
				'admin_url'           => admin_url(),
				'language'            => get_locale(),
				'permalink_structure' => get_option( 'permalink_structure' ),
				'wordpress_version'   => get_bloginfo( 'version' ),
				'theme'               => array(
					'name'           => $theme->get( 'Name' ),
					'version'        => $theme->get( 'Version' ),
					'stylesheet'     => $theme->get_stylesheet(),
					'is_block_theme' => $theme->is_block_theme(),
				),
			)
		);
	}

	/**
	 * Ability callback: changes general site settings.
	 *
	 * @param mixed $input Ability input.
	 */
	public static function update_settings( $input = null ) {
		$input   = (array) $input;
		$changed = array();

		if ( isset( $input['timezone'] ) && ! in_array( $input['timezone'], timezone_identifiers_list(), true ) ) {
			return new WP_Error( 'invalid_timezone', __( 'Unknown timezone. Use a name such as "Europe/Amsterdam".', 'mcp-connect' ) );
		}
		foreach ( array( 'homepage_id', 'posts_page_id' ) as $key ) {
			if ( ! empty( $input[ $key ] ) ) {
				$page = get_post( (int) $input[ $key ] );
				if ( ! $page || 'page' !== $page->post_type ) {
					return new WP_Error(
						'invalid_page',
						sprintf(
							/* translators: %s: setting name, e.g. homepage_id. */
							__( '%s must be the ID of a page.', 'mcp-connect' ),
							$key
						)
					);
				}
			}
		}

		foreach ( self::map() as $key => $option ) {
			if ( ! array_key_exists( $key, $input ) ) {
				continue;
			}
			$value = $input[ $key ];
			if ( 'search_engine_visibility' === $key ) {
				$value = $value ? 1 : 0;
			}
			if ( 'timezone' === $key ) {
				update_option( 'gmt_offset', '' );
			}
			update_option( $option, $value );
			$changed[] = $key;
		}

		$result            = self::get_settings();
		$result['changed'] = $changed;
		return $result;
	}
}
