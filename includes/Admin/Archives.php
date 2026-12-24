<?php

namespace ArtificialImageGenerator\Admin;

use ArtificialImageGenerator\Archives as ArchiveImages;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * Archive images in the term and user screens: a field, a row action and a bulk action.
 *
 * @since 2.1.0
 * @package ArtificialImageGenerator\Admin
 */
class Archives {

	/**
	 * Action name, for admin-post.php and the bulk action.
	 *
	 * @var string
	 */
	const ACTION = 'aimg_archive_image';

	/**
	 * Seconds one bulk action may take before the rest is left for another go.
	 *
	 * @var int
	 */
	const TIME_LIMIT = 20;

	/**
	 * Constructor.
	 *
	 * @since 2.1.0
	 */
	public function __construct() {
		add_action( 'load-edit-tags.php', array( $this, 'register_terms' ) );
		add_action( 'load-term.php', array( $this, 'register_terms' ) );
		add_action( 'load-users.php', array( $this, 'register_users' ) );
		add_action( 'show_user_profile', array( $this, 'user_field' ) );
		add_action( 'edit_user_profile', array( $this, 'user_field' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
		add_action( 'admin_notices', array( $this, 'notice' ) );
		add_filter( 'removable_query_args', array( $this, 'removable_query_args' ) );
	}

	/**
	 * Hook into the term list and the term edit screen.
	 *
	 * @since 2.1.0
	 * @return void
	 */
	public function register_terms() {
		$screen   = get_current_screen();
		$taxonomy = $screen ? $screen->taxonomy : '';

		if ( ! in_array( $taxonomy, ArchiveImages::taxonomies(), true ) || ! current_user_can( 'upload_files' ) ) {
			return;
		}

		add_action( "{$taxonomy}_edit_form_fields", array( $this, 'term_field' ) );
		add_filter( "{$taxonomy}_row_actions", array( $this, 'term_row_actions' ), 10, 2 );
		add_filter( "bulk_actions-edit-{$taxonomy}", array( $this, 'bulk_actions' ) );
		add_filter( "handle_bulk_actions-edit-{$taxonomy}", array( $this, 'handle_bulk_terms' ), 10, 3 );
	}

	/**
	 * Hook into the user list.
	 *
	 * @since 2.1.0
	 * @return void
	 */
	public function register_users() {
		if ( current_user_can( 'upload_files' ) && current_user_can( 'edit_users' ) ) {
			add_filter( 'bulk_actions-users', array( $this, 'bulk_actions' ) );
			add_filter( 'handle_bulk_actions-users', array( $this, 'handle_bulk_users' ), 10, 3 );
		}
	}

	/**
	 * Whether the current user may change the image of a term or author.
	 *
	 * @param string $type `term` or `author`.
	 * @param int    $id   Term or user ID.
	 *
	 * @return bool
	 */
	private static function can_edit( $type, $id ) {
		return current_user_can( 'upload_files' ) && current_user_can( 'term' === $type ? 'edit_term' : 'edit_user', $id );
	}

	/**
	 * Link that makes or removes an image.
	 *
	 * @param string $type `term` or `author`.
	 * @param int    $id   Term or user ID.
	 * @param string $task `generate` or `remove`.
	 *
	 * @return string
	 */
	private static function url( $type, $id, $task = 'generate' ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::ACTION,
					'type'   => $type,
					'id'     => $id,
					'task'   => $task,
				),
				admin_url( 'admin-post.php' )
			),
			self::ACTION . $type . $id
		);
	}

	/**
	 * Image and buttons.
	 *
	 * @param string $type     `term` or `author`.
	 * @param int    $id       Term or user ID.
	 * @param int    $image_id Current image, or 0.
	 *
	 * @return void
	 */
	private static function field( $type, $id, $image_id ) {
		if ( $image_id ) {
			echo '<p>' . wp_get_attachment_image( $image_id, 'medium' ) . '</p>';
		}
		?>
		<p>
			<a class="button" href="<?php echo esc_url( self::url( $type, $id ) ); ?>"><?php echo $image_id ? esc_html__( 'Generate again', 'artificial-image-generator' ) : esc_html__( 'Generate image', 'artificial-image-generator' ); ?></a>
			<?php if ( $image_id ) : ?>
				<a class="button-link button-link-delete" href="<?php echo esc_url( self::url( $type, $id, 'remove' ) ); ?>"><?php esc_html_e( 'Remove', 'artificial-image-generator' ); ?></a>
			<?php endif; ?>
		</p>
		<p class="description"><?php esc_html_e( 'Drawn from your archive template. Save other changes on this page first. Show it with the Archive image pattern or the [aimg_archive_image] shortcode.', 'artificial-image-generator' ); ?></p>
		<?php
	}

	/**
	 * Field on the term edit screen.
	 *
	 * @param \WP_Term $term Term.
	 *
	 * @since 2.1.0
	 * @return void
	 */
	public function term_field( $term ) {
		if ( ! self::can_edit( 'term', $term->term_id ) ) {
			return;
		}
		?>
		<tr class="form-field">
			<th scope="row"><?php esc_html_e( 'Archive image', 'artificial-image-generator' ); ?></th>
			<td><?php self::field( 'term', $term->term_id, ArchiveImages::term_image_id( $term->term_id ) ); ?></td>
		</tr>
		<?php
	}

	/**
	 * Field on the profile screen.
	 *
	 * @param \WP_User $user User.
	 *
	 * @since 2.1.0
	 * @return void
	 */
	public function user_field( $user ) {
		if ( ! self::can_edit( 'author', $user->ID ) || ! user_can( $user, 'edit_posts' ) ) {
			return;
		}
		?>
		<h2><?php esc_html_e( 'Image Generator', 'artificial-image-generator' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Author archive image', 'artificial-image-generator' ); ?></th>
				<td><?php self::field( 'author', $user->ID, ArchiveImages::author_image_id( $user->ID ) ); ?></td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Row action in the term list.
	 *
	 * @param array    $actions Actions.
	 * @param \WP_Term $term    Term.
	 *
	 * @since 2.1.0
	 * @return array
	 */
	public function term_row_actions( $actions, $term ) {
		if ( self::can_edit( 'term', $term->term_id ) ) {
			$actions[ self::ACTION ] = sprintf(
				'<a href="%1$s">%2$s</a>',
				esc_url( self::url( 'term', $term->term_id ) ),
				ArchiveImages::term_image_id( $term->term_id ) ? esc_html__( 'Regenerate image', 'artificial-image-generator' ) : esc_html__( 'Generate image', 'artificial-image-generator' )
			);
		}

		return $actions;
	}

	/**
	 * Add the bulk action.
	 *
	 * @param array $actions Actions.
	 *
	 * @since 2.1.0
	 * @return array
	 */
	public function bulk_actions( $actions ) {
		$actions[ self::ACTION ] = __( 'Generate archive images', 'artificial-image-generator' );

		return $actions;
	}

	/**
	 * Bulk action on terms.
	 *
	 * @param string $redirect Where to go next.
	 * @param string $action   Action.
	 * @param array  $ids      Term IDs.
	 *
	 * @since 2.1.0
	 * @return string
	 */
	public function handle_bulk_terms( $redirect, $action, $ids ) {
		return self::ACTION === $action ? $this->run( 'term', $ids, $redirect ) : $redirect;
	}

	/**
	 * Bulk action on users.
	 *
	 * @param string $redirect Where to go next.
	 * @param string $action   Action.
	 * @param array  $ids      User IDs.
	 *
	 * @since 2.1.0
	 * @return string
	 */
	public function handle_bulk_users( $redirect, $action, $ids ) {
		return self::ACTION === $action ? $this->run( 'author', $ids, $redirect ) : $redirect;
	}

	/**
	 * Make images until done or out of time.
	 *
	 * @param string $type     `term` or `author`.
	 * @param array  $ids      Term or user IDs.
	 * @param string $redirect Where to go next.
	 *
	 * @return string
	 */
	private function run( $type, $ids, $redirect ) {
		$ids     = array_filter( array_map( 'absint', (array) $ids ) );
		$started = time();
		$done    = 0;
		$left    = count( $ids );
		$error   = '';

		foreach ( $ids as $id ) {
			if ( time() - $started >= self::TIME_LIMIT ) {
				break;
			}

			--$left;

			if ( ! self::can_edit( $type, $id ) ) {
				continue;
			}

			$result = self::generate( $type, $id );

			if ( is_wp_error( $result ) ) {
				$error = $result->get_error_message();
			} else {
				++$done;
			}
		}

		return $this->result( $redirect, $done, $left, $error );
	}

	/**
	 * Make one image.
	 *
	 * @param string $type `term` or `author`.
	 * @param int    $id   Term or user ID.
	 *
	 * @return int|\WP_Error
	 */
	private static function generate( $type, $id ) {
		return 'term' === $type ? ArchiveImages::generate_for_term( $id ) : ArchiveImages::generate_for_author( $id );
	}

	/**
	 * Handle the buttons and the row action.
	 *
	 * @since 2.1.0
	 * @return void
	 */
	public function handle() {
		$type = isset( $_GET['type'] ) && 'author' === $_GET['type'] ? 'author' : 'term';
		$id   = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;

		check_admin_referer( self::ACTION . $type . $id );

		if ( ! $id || ! self::can_edit( $type, $id ) ) {
			wp_die( esc_html__( 'You are not allowed to change this image.', 'artificial-image-generator' ), 403 );
		}

		$back = wp_get_referer() ? wp_get_referer() : admin_url();
		$back = remove_query_arg( array( 'aimg_archive_done', 'aimg_archive_left' ), $back );

		if ( isset( $_GET['task'] ) && 'remove' === $_GET['task'] ) {
			if ( 'term' === $type ) {
				delete_term_meta( $id, ArchiveImages::META );
			} else {
				delete_user_meta( $id, ArchiveImages::META );
			}
		} else {
			$result = self::generate( $type, $id );
			$back   = $this->result( $back, is_wp_error( $result ) ? 0 : 1, 0, is_wp_error( $result ) ? $result->get_error_message() : '' );
		}

		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * Add the outcome to the redirect.
	 *
	 * @param string $url   URL.
	 * @param int    $done  Images made.
	 * @param int    $left  Items not reached in time.
	 * @param string $error Last error message, or ''.
	 *
	 * @return string
	 */
	private function result( $url, $done, $left, $error ) {
		if ( '' !== $error ) {
			set_transient( 'aimg_regenerate_error_' . get_current_user_id(), $error, MINUTE_IN_SECONDS );
		}

		return add_query_arg(
			array(
				'aimg_archive_done' => $done,
				'aimg_archive_left' => $left,
			),
			$url
		);
	}

	/**
	 * Drop our flags from the address bar.
	 *
	 * @param string[] $args Query arguments.
	 *
	 * @since 2.1.0
	 * @return string[]
	 */
	public function removable_query_args( $args ) {
		return array_merge( $args, array( 'aimg_archive_done', 'aimg_archive_left' ) );
	}

	/**
	 * Say what happened.
	 *
	 * @since 2.1.0
	 * @return void
	 */
	public function notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only flags set by our own redirect.
		if ( ! isset( $_GET['aimg_archive_done'] ) ) {
			return;
		}

		$done = absint( $_GET['aimg_archive_done'] );
		$left = isset( $_GET['aimg_archive_left'] ) ? absint( $_GET['aimg_archive_left'] ) : 0;
		// phpcs:enable
		$key   = 'aimg_regenerate_error_' . get_current_user_id();
		$error = (string) get_transient( $key );
		delete_transient( $key );

		if ( $done ) {
			/* translators: %d: number of images */
			$message = sprintf( _n( '%d archive image generated.', '%d archive images generated.', $done, 'artificial-image-generator' ), $done );

			if ( $left ) {
				/* translators: %d: number of items */
				$message .= ' ' . sprintf( _n( '%d item was not reached in time; run the action again for it.', '%d items were not reached in time; run the action again for them.', $left, 'artificial-image-generator' ), $left );
			}

			printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( $message ) );
		}

		if ( '' !== $error ) {
			printf( '<div class="notice notice-error is-dismissible"><p>%s</p></div>', esc_html( $error ) );
		}
	}
}
