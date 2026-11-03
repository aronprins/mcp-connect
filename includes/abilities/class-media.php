<?php
/**
 * Media library.
 *
 * @package McpConnect
 */

namespace McpConnect\Abilities;

use McpConnect\Helpers;
use McpConnect\Schema;
use WP_Error;
use WP_Post;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Media abilities.
 */
class Media {

	/**
	 * Definitions of the media library abilities.
	 */
	public static function definitions(): array {
		$text_fields = array(
			'title'       => Schema::str( __( 'Title.', 'mcp-connect' ) ),
			'alt'         => Schema::str( __( 'Alternative text (images).', 'mcp-connect' ) ),
			'caption'     => Schema::str( __( 'Caption.', 'mcp-connect' ) ),
			'description' => Schema::str( __( 'Description.', 'mcp-connect' ) ),
		);

		return array(
			array(
				'slug'        => 'find-media',
				'label'       => __( 'Find media', 'mcp-connect' ),
				'description' => __( 'Searches the media library by text and file type.', 'mcp-connect' ),
				'input'       => Schema::object(
					array(
						'search'    => Schema::str( __( 'Text to search for.', 'mcp-connect' ) ),
						'mime_type' => Schema::str( __( 'File type filter, e.g. "image", "image/png", "video", "application/pdf".', 'mcp-connect' ) ),
						'attached'  => Schema::int( __( 'Only media attached to this post ID.', 'mcp-connect' ), array( 'minimum' => 1 ) ),
						'per_page'  => Schema::per_page(),
						'page'      => Schema::page(),
					)
				),
				'permission'  => static function () {
					return current_user_can( 'upload_files' );
				},
				'execute'     => array( __CLASS__, 'find_media' ),
			),
			array(
				'slug'        => 'upload-media',
				'label'       => __( 'Upload media from URL', 'mcp-connect' ),
				'description' => __( 'Downloads a file from a public URL into the media library, optionally attached to a post.', 'mcp-connect' ),
				'type'        => 'write',
				'input'       => Schema::object(
					array_merge(
						array(
							'url'       => Schema::str( __( 'Public http(s) URL of the file.', 'mcp-connect' ), array( 'format' => 'uri' ) ),
							'filename'  => Schema::str( __( 'File name to save as, including extension. Defaults to the name in the URL.', 'mcp-connect' ) ),
							'attach_to' => Schema::int( __( 'Post ID to attach the file to.', 'mcp-connect' ), array( 'minimum' => 1 ) ),
						),
						$text_fields
					),
					array( 'url' )
				),
				'permission'  => static function ( $input = null ) {
					$input = (array) $input;
					if ( ! current_user_can( 'upload_files' ) ) {
						return false;
					}
					return empty( $input['attach_to'] ) || current_user_can( 'edit_post', absint( $input['attach_to'] ) );
				},
				'execute'     => array( __CLASS__, 'upload_media' ),
			),
			array(
				'slug'        => 'update-media',
				'label'       => __( 'Update media details', 'mcp-connect' ),
				'description' => __( 'Changes the title, alt text, caption or description of a media item.', 'mcp-connect' ),
				'type'        => 'write',
				'input'       => Schema::object(
					array_merge( array( 'id' => Schema::id( __( 'ID of the media item.', 'mcp-connect' ) ) ), $text_fields ),
					array( 'id' )
				),
				'permission'  => static function ( $input = null ) {
					$input = (array) $input;
					return Helpers::can_for_post( $input['id'] ?? 0, 'edit_post', 'upload_files' );
				},
				'execute'     => array( __CLASS__, 'update_media' ),
			),
			array(
				'slug'        => 'delete-media',
				'label'       => __( 'Delete media', 'mcp-connect' ),
				'description' => __( 'Permanently deletes a media item and its files. This cannot be undone.', 'mcp-connect' ),
				'type'        => 'delete',
				'input'       => Schema::object( array( 'id' => Schema::id( __( 'ID of the media item.', 'mcp-connect' ) ) ), array( 'id' ) ),
				'permission'  => static function ( $input = null ) {
					$input = (array) $input;
					return Helpers::can_for_post( $input['id'] ?? 0, 'delete_post', 'delete_posts' );
				},
				'execute'     => array( __CLASS__, 'delete_media' ),
			),
		);
	}

	/**
	 * Shapes a media item for output.
	 *
	 * @param WP_Post $attachment Attachment.
	 */
	public static function format( WP_Post $attachment ): array {
		$meta = wp_get_attachment_metadata( $attachment->ID );
		$data = array(
			'id'          => $attachment->ID,
			'title'       => $attachment->post_title,
			'url'         => wp_get_attachment_url( $attachment->ID ),
			'mime_type'   => $attachment->post_mime_type,
			'alt'         => (string) get_post_meta( $attachment->ID, '_wp_attachment_image_alt', true ),
			'caption'     => $attachment->post_excerpt,
			'description' => $attachment->post_content,
			'date'        => $attachment->post_date,
			'attached_to' => (int) $attachment->post_parent,
		);
		if ( is_array( $meta ) && isset( $meta['width'], $meta['height'] ) ) {
			$data['width']  = (int) $meta['width'];
			$data['height'] = (int) $meta['height'];
		}
		return $data;
	}

	/**
	 * Fetches an attachment.
	 *
	 * @param mixed $id ID.
	 * @return WP_Post|WP_Error
	 */
	private static function get_attachment( $id ) {
		$post = get_post( absint( $id ) );
		if ( ! $post || 'attachment' !== $post->post_type ) {
			return new WP_Error( 'not_found', __( 'No media item found with that ID.', 'mcp-connect' ) );
		}
		return $post;
	}

	/**
	 * Ability callback: searches the media library.
	 *
	 * @param mixed $input Ability input.
	 */
	public static function find_media( $input = null ) {
		$input    = (array) $input;
		$per_page = Helpers::per_page( $input );
		$page     = Helpers::page( $input );
		$args     = array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'posts_per_page' => $per_page,
			'paged'          => $page,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);
		if ( ! empty( $input['search'] ) ) {
			$args['s'] = (string) $input['search'];
		}
		if ( ! empty( $input['mime_type'] ) ) {
			$args['post_mime_type'] = (string) $input['mime_type'];
		}
		if ( ! empty( $input['attached'] ) ) {
			$args['post_parent'] = (int) $input['attached'];
		}

		$query = new WP_Query( $args );
		return Helpers::paged( array_map( array( __CLASS__, 'format' ), $query->posts ), (int) $query->found_posts, $per_page, $page );
	}

	/**
	 * Applies text fields to an attachment.
	 *
	 * @param int   $id    Attachment ID.
	 * @param array $input Input.
	 */
	private static function apply_text( int $id, array $input ) {
		$update = array( 'ID' => $id );
		if ( isset( $input['title'] ) ) {
			$update['post_title'] = (string) $input['title'];
		}
		if ( isset( $input['caption'] ) ) {
			$update['post_excerpt'] = (string) $input['caption'];
		}
		if ( isset( $input['description'] ) ) {
			$update['post_content'] = (string) $input['description'];
		}
		if ( count( $update ) > 1 ) {
			wp_update_post( wp_slash( $update ) );
		}
		if ( isset( $input['alt'] ) ) {
			update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( sanitize_text_field( (string) $input['alt'] ) ) );
		}
	}

	/**
	 * Ability callback: downloads a file from a URL into the media library.
	 *
	 * @param mixed $input Ability input.
	 */
	public static function upload_media( $input = null ) {
		$input = (array) $input;
		$url   = esc_url_raw( (string) ( $input['url'] ?? '' ), array( 'http', 'https' ) );
		if ( ! $url ) {
			return new WP_Error( 'invalid_url', __( 'A valid http(s) URL is required.', 'mcp-connect' ) );
		}

		Helpers::require_admin( 'file.php', 'media.php', 'image.php' );

		$tmp = download_url( $url, 60 );
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}

		$name = ! empty( $input['filename'] ) ? (string) $input['filename'] : wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		if ( '' === pathinfo( $name, PATHINFO_EXTENSION ) ) {
			$mime       = wp_get_image_mime( $tmp );
			$extensions = $mime ? wp_get_default_extension_for_mime_type( $mime ) : false;
			$name       = ( $name ? $name : 'download' ) . ( $extensions ? '.' . $extensions : '' );
		}

		$file = array(
			'name'     => sanitize_file_name( $name ),
			'tmp_name' => $tmp,
		);

		$id = media_handle_sideload( $file, absint( $input['attach_to'] ?? 0 ) );
		if ( is_wp_error( $id ) ) {
			if ( file_exists( $tmp ) ) {
				wp_delete_file( $tmp );
			}
			return $id;
		}

		self::apply_text( $id, $input );
		return self::format( get_post( $id ) );
	}

	/**
	 * Ability callback: updates a media item's title, alt text, caption or description.
	 *
	 * @param mixed $input Ability input.
	 */
	public static function update_media( $input = null ) {
		$input      = (array) $input;
		$attachment = self::get_attachment( $input['id'] ?? 0 );
		if ( is_wp_error( $attachment ) ) {
			return $attachment;
		}
		self::apply_text( $attachment->ID, $input );
		return self::format( get_post( $attachment->ID ) );
	}

	/**
	 * Ability callback: permanently deletes a media item and its files.
	 *
	 * @param mixed $input Ability input.
	 */
	public static function delete_media( $input = null ) {
		$input      = (array) $input;
		$attachment = self::get_attachment( $input['id'] ?? 0 );
		if ( is_wp_error( $attachment ) ) {
			return $attachment;
		}
		if ( ! wp_delete_attachment( $attachment->ID, true ) ) {
			return new WP_Error( 'delete_failed', __( 'The media item could not be deleted.', 'mcp-connect' ) );
		}
		return array(
			'id'      => $attachment->ID,
			'deleted' => true,
			'message' => sprintf(
				/* translators: %s: title of the post or media item. */
				__( 'Permanently deleted "%s".', 'mcp-connect' ),
				$attachment->post_title
			),
		);
	}
}
