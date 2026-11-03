<?php
/**
 * Comments.
 *
 * @package McpConnect
 */

namespace McpConnect\Abilities;

use McpConnect\Helpers;
use McpConnect\Schema;
use WP_Comment;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Comment abilities.
 */
class Comments {

	/**
	 * Definitions of the comment abilities.
	 */
	public static function definitions(): array {
		return array(
			array(
				'slug'        => 'find-comments',
				'label'       => __( 'Find comments', 'mcp-connect' ),
				'description' => __( 'Lists or searches comments, e.g. everything waiting for moderation.', 'mcp-connect' ),
				'input'       => Schema::object(
					array(
						'status'   => Schema::enum( __( 'Comment status.', 'mcp-connect' ), array( 'all', 'hold', 'approve', 'spam', 'trash' ), array( 'default' => 'all' ) ),
						'post_id'  => Schema::int( __( 'Only comments on this post ID.', 'mcp-connect' ), array( 'minimum' => 1 ) ),
						'search'   => Schema::str( __( 'Text to search for.', 'mcp-connect' ) ),
						'per_page' => Schema::per_page(),
						'page'     => Schema::page(),
					)
				),
				'permission'  => static function () {
					return current_user_can( 'moderate_comments' );
				},
				'execute'     => array( __CLASS__, 'find_comments' ),
			),
			array(
				'slug'        => 'moderate-comment',
				'label'       => __( 'Moderate comment', 'mcp-connect' ),
				'description' => __( 'Approves, unapproves, marks as spam, trashes or restores a comment.', 'mcp-connect' ),
				'type'        => 'write',
				'input'       => Schema::object(
					array(
						'id'     => Schema::id( __( 'ID of the comment.', 'mcp-connect' ) ),
						'action' => Schema::enum( __( 'What to do.', 'mcp-connect' ), array( 'approve', 'unapprove', 'spam', 'unspam', 'trash', 'untrash' ) ),
					),
					array( 'id', 'action' )
				),
				'permission'  => array( __CLASS__, 'can_edit' ),
				'execute'     => array( __CLASS__, 'moderate_comment' ),
			),
			array(
				'slug'        => 'reply-to-comment',
				'label'       => __( 'Reply to comment', 'mcp-connect' ),
				'description' => __( 'Posts an approved reply to a comment as the connected user.', 'mcp-connect' ),
				'type'        => 'write',
				'input'       => Schema::object(
					array(
						'id'      => Schema::id( __( 'ID of the comment to reply to.', 'mcp-connect' ) ),
						'content' => Schema::str( __( 'Reply text.', 'mcp-connect' ) ),
					),
					array( 'id', 'content' )
				),
				'permission'  => static function ( $input = null ) {
					return current_user_can( 'moderate_comments' ) && self::can_edit( $input );
				},
				'execute'     => array( __CLASS__, 'reply_to_comment' ),
			),
			array(
				'slug'        => 'delete-comment',
				'label'       => __( 'Permanently delete comment', 'mcp-connect' ),
				'description' => __( 'Permanently deletes a comment, skipping the trash. This cannot be undone.', 'mcp-connect' ),
				'type'        => 'delete',
				'input'       => Schema::object( array( 'id' => Schema::id( __( 'ID of the comment.', 'mcp-connect' ) ) ), array( 'id' ) ),
				'permission'  => array( __CLASS__, 'can_edit' ),
				'execute'     => array( __CLASS__, 'delete_comment' ),
			),
		);
	}

	/**
	 * Permission check: may the current user edit the comment in the input.
	 *
	 * @param mixed $input Ability input.
	 */
	public static function can_edit( $input = null ): bool {
		$input   = (array) $input;
		$comment = get_comment( absint( $input['id'] ?? 0 ) );
		if ( ! $comment ) {
			return current_user_can( 'moderate_comments' );
		}
		return current_user_can( 'edit_comment', $comment->comment_ID );
	}

	/**
	 * Shapes a comment for output.
	 *
	 * @param WP_Comment $comment Comment.
	 */
	public static function format( WP_Comment $comment ): array {
		return array(
			'id'           => (int) $comment->comment_ID,
			'post_id'      => (int) $comment->comment_post_ID,
			'post_title'   => get_the_title( (int) $comment->comment_post_ID ),
			'parent'       => (int) $comment->comment_parent,
			'author_name'  => $comment->comment_author,
			'author_email' => $comment->comment_author_email,
			'author_url'   => $comment->comment_author_url,
			'content'      => $comment->comment_content,
			'date'         => $comment->comment_date,
			'status'       => wp_get_comment_status( $comment ),
			'link'         => get_comment_link( $comment ),
		);
	}

	/**
	 * Ability callback: lists or searches comments.
	 *
	 * @param mixed $input Ability input.
	 */
	public static function find_comments( $input = null ) {
		$input    = (array) $input;
		$per_page = Helpers::per_page( $input );
		$page     = Helpers::page( $input );
		$args     = array(
			'status'  => (string) ( $input['status'] ?? 'all' ),
			'orderby' => 'comment_date_gmt',
			'order'   => 'DESC',
			'type'    => 'comment',
		);
		if ( ! empty( $input['post_id'] ) ) {
			$args['post_id'] = (int) $input['post_id'];
		}
		if ( ! empty( $input['search'] ) ) {
			$args['search'] = (string) $input['search'];
		}

		$total    = (int) get_comments( array_merge( $args, array( 'count' => true ) ) );
		$comments = get_comments(
			array_merge(
				$args,
				array(
					'number' => $per_page,
					'offset' => ( $page - 1 ) * $per_page,
				)
			)
		);
		return Helpers::paged( array_map( array( __CLASS__, 'format' ), $comments ), $total, $per_page, $page );
	}

	/**
	 * Ability callback: approves, unapproves, spams, trashes or restores a comment.
	 *
	 * @param mixed $input Ability input.
	 */
	public static function moderate_comment( $input = null ) {
		$input   = (array) $input;
		$comment = get_comment( absint( $input['id'] ?? 0 ) );
		if ( ! $comment ) {
			return new WP_Error( 'not_found', __( 'Comment not found.', 'mcp-connect' ) );
		}

		switch ( (string) ( $input['action'] ?? '' ) ) {
			case 'approve':
				$ok = wp_set_comment_status( $comment, 'approve' );
				break;
			case 'unapprove':
				$ok = wp_set_comment_status( $comment, 'hold' );
				break;
			case 'spam':
				$ok = wp_spam_comment( $comment );
				break;
			case 'unspam':
				$ok = wp_unspam_comment( $comment );
				break;
			case 'trash':
				$ok = wp_trash_comment( $comment );
				break;
			case 'untrash':
				$ok = wp_untrash_comment( $comment );
				break;
			default:
				return new WP_Error( 'invalid_action', __( 'Unknown moderation action.', 'mcp-connect' ) );
		}

		if ( ! $ok || is_wp_error( $ok ) ) {
			return is_wp_error( $ok ) ? $ok : new WP_Error( 'moderation_failed', __( 'The comment could not be updated.', 'mcp-connect' ) );
		}
		return self::format( get_comment( $comment->comment_ID ) );
	}

	/**
	 * Ability callback: posts an approved reply to a comment as the current user.
	 *
	 * @param mixed $input Ability input.
	 */
	public static function reply_to_comment( $input = null ) {
		$input  = (array) $input;
		$parent = get_comment( absint( $input['id'] ?? 0 ) );
		if ( ! $parent ) {
			return new WP_Error( 'not_found', __( 'Comment not found.', 'mcp-connect' ) );
		}

		$user    = wp_get_current_user();
		$content = (string) ( $input['content'] ?? '' );
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			$content = wp_filter_kses( $content );
		}
		if ( '' === trim( $content ) ) {
			return new WP_Error( 'empty_reply', __( 'The reply is empty.', 'mcp-connect' ) );
		}

		$id = wp_insert_comment(
			wp_slash(
				array(
					'comment_post_ID'      => (int) $parent->comment_post_ID,
					'comment_parent'       => (int) $parent->comment_ID,
					'comment_content'      => $content,
					'comment_approved'     => 1,
					'user_id'              => $user->ID,
					'comment_author'       => $user->display_name,
					'comment_author_email' => $user->user_email,
					'comment_author_url'   => $user->user_url,
				)
			)
		);
		if ( ! $id ) {
			return new WP_Error( 'reply_failed', __( 'The reply could not be saved.', 'mcp-connect' ) );
		}
		return self::format( get_comment( $id ) );
	}

	/**
	 * Ability callback: permanently deletes a comment.
	 *
	 * @param mixed $input Ability input.
	 */
	public static function delete_comment( $input = null ) {
		$input   = (array) $input;
		$comment = get_comment( absint( $input['id'] ?? 0 ) );
		if ( ! $comment ) {
			return new WP_Error( 'not_found', __( 'Comment not found.', 'mcp-connect' ) );
		}
		if ( ! wp_delete_comment( $comment, true ) ) {
			return new WP_Error( 'delete_failed', __( 'The comment could not be deleted.', 'mcp-connect' ) );
		}
		return array(
			'id'      => (int) $comment->comment_ID,
			'deleted' => true,
		);
	}
}
