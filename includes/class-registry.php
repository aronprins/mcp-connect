<?php
/**
 * Collects ability definitions and registers the enabled ones.
 *
 * @package McpConnect
 */

namespace McpConnect;

defined( 'ABSPATH' ) || exit;

/**
 * Ability registry for this plugin.
 */
class Registry {

	/**
	 * Definitions keyed by full ability name.
	 *
	 * @var array|null
	 */
	private static $definitions = null;

	/**
	 * Hooks ability and category registration into the Abilities API.
	 */
	public static function init() {
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_categories' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
	}

	/**
	 * Ability groups, shown as sections in the admin and as ability categories.
	 */
	public static function groups(): array {
		return array(
			'content'    => array(
				'label'       => __( 'Posts & pages', 'mcp-connect' ),
				'description' => __( 'Posts, pages and custom post types: find, read, create, update, trash, restore, delete and revisions.', 'mcp-connect' ),
			),
			'media'      => array(
				'label'       => __( 'Media library', 'mcp-connect' ),
				'description' => __( 'Find, upload, edit and delete media files.', 'mcp-connect' ),
			),
			'taxonomies' => array(
				'label'       => __( 'Categories, tags & taxonomies', 'mcp-connect' ),
				'description' => __( 'Find, create, update and delete terms.', 'mcp-connect' ),
			),
			'comments'   => array(
				'label'       => __( 'Comments', 'mcp-connect' ),
				'description' => __( 'Find, moderate, reply to and delete comments.', 'mcp-connect' ),
			),
			'menus'      => array(
				'label'       => __( 'Menus', 'mcp-connect' ),
				'description' => __( 'Classic navigation menus. Block themes store navigation as wp_navigation posts (see Posts & pages).', 'mcp-connect' ),
			),
			'users'      => array(
				'label'       => __( 'Users', 'mcp-connect' ),
				'description' => __( 'Look up user accounts.', 'mcp-connect' ),
			),
			'site'       => array(
				'label'       => __( 'Site settings', 'mcp-connect' ),
				'description' => __( 'Read and change general site settings.', 'mcp-connect' ),
			),
			'extensions' => array(
				'label'       => __( 'Plugins & themes', 'mcp-connect' ),
				'description' => __( 'List plugins and themes, activate and deactivate plugins.', 'mcp-connect' ),
			),
			'editor'     => array(
				'label'       => __( 'Block editor reference', 'mcp-connect' ),
				'description' => __( 'Look up registered blocks and patterns so content can be written as valid block markup.', 'mcp-connect' ),
			),
		);
	}

	/**
	 * All ability definitions, whether enabled or not.
	 */
	public static function definitions(): array {
		if ( null !== self::$definitions ) {
			return self::$definitions;
		}

		$sources = array(
			'content'    => Abilities\Content::definitions(),
			'media'      => Abilities\Media::definitions(),
			'taxonomies' => Abilities\Taxonomies::definitions(),
			'comments'   => Abilities\Comments::definitions(),
			'menus'      => Abilities\Menus::definitions(),
			'users'      => Abilities\Users::definitions(),
			'site'       => Abilities\Site::definitions(),
			'extensions' => Abilities\Extensions::definitions(),
			'editor'     => Abilities\Editor::definitions(),
		);

		self::$definitions = array();
		foreach ( $sources as $group => $definitions ) {
			foreach ( $definitions as $definition ) {
				$definition            = wp_parse_args(
					$definition,
					array(
						'group' => $group,
						'type'  => 'read', // read | write | delete.
						'input' => Schema::object(),
					)
				);
				$definition['name']    = PREFIX . $definition['slug'];
				$definition['default'] = $definition['default'] ?? ( 'read' === $definition['type'] );

				self::$definitions[ $definition['name'] ] = $definition;
			}
		}

		/**
		 * Filters the ability definitions provided by MCP Connect.
		 *
		 * @param array $definitions Definitions keyed by ability name.
		 */
		self::$definitions = apply_filters( 'mcp_connect_definitions', self::$definitions );

		return self::$definitions;
	}

	/**
	 * Registers one ability category per group.
	 */
	public static function register_categories() {
		foreach ( self::groups() as $slug => $group ) {
			wp_register_ability_category(
				'mcp-connect-' . $slug,
				array(
					'label'       => $group['label'],
					'description' => $group['description'],
				)
			);
		}
	}

	/**
	 * Registers the switched-on abilities.
	 */
	public static function register_abilities() {
		foreach ( self::definitions() as $name => $definition ) {
			if ( ! Settings::is_enabled( $definition ) ) {
				continue;
			}
			wp_register_ability( $name, self::build_args( $definition ) );
		}
	}

	/**
	 * Turns a definition into wp_register_ability() arguments.
	 *
	 * @param array $definition Definition.
	 */
	private static function build_args( array $definition ): array {
		$type = $definition['type'];

		return array(
			'label'               => $definition['label'],
			'description'         => $definition['description'],
			'category'            => 'mcp-connect-' . $definition['group'],
			'input_schema'        => $definition['input'],
			'execute_callback'    => $definition['execute'],
			'permission_callback' => $definition['permission'],
			'meta'                => array(
				'show_in_rest' => true,
				'annotations'  => array(
					'readonly'    => 'read' === $type,
					'destructive' => 'delete' === $type,
					'idempotent'  => 'write' !== $type,
				),
				'mcp'          => array(
					'public' => true,
					'type'   => 'tool',
				),
			),
		);
	}
}
