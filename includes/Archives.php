<?php

namespace ArtificialImageGenerator;

use ArtificialImageGenerator\Rendering\Hybrid;
use ArtificialImageGenerator\Templates\Repository;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * Images for term and author archives, drawn from a template.
 *
 * @since 2.1.0
 * @package ArtificialImageGenerator
 */
class Archives {

	/**
	 * Term and user meta key holding the attachment ID.
	 *
	 * @var string
	 */
	const META = '_aimg_archive_image';

	/**
	 * Block bindings source.
	 *
	 * @var string
	 */
	const BINDING = 'aimg/archive-image';

	/**
	 * Constructor.
	 *
	 * @since 2.1.0
	 */
	public function __construct() {
		add_shortcode( 'aimg_archive_image', array( __CLASS__, 'shortcode' ) );
		add_action( 'init', array( __CLASS__, 'register_blocks' ), 20 );
	}

	/**
	 * Taxonomies whose terms can have an image.
	 *
	 * @since 2.1.0
	 * @return string[] Taxonomy names.
	 */
	public static function taxonomies() {
		return array_values( array_filter( array_keys( Generator::get_rule_taxonomies() ), 'is_taxonomy_viewable' ) );
	}

	/**
	 * Template archive images are drawn from: the chosen one, the default template, else a random one.
	 *
	 * @since 2.1.0
	 * @return int 0 when there is no published template.
	 */
	public static function template_id() {
		foreach ( array( 'archive_template', 'default_template_id' ) as $setting ) {
			$id = absint( aimg_get_settings( $setting, 0 ) );

			if ( $id && 'aimg_template' === get_post_type( $id ) && 'publish' === get_post_status( $id ) ) {
				return $id;
			}
		}

		return Generator::get_random_template_id();
	}

	/**
	 * Make a term's image.
	 *
	 * @param int $term_id Term ID.
	 *
	 * @since 2.1.0
	 * @return int|\WP_Error Attachment ID.
	 */
	public static function generate_for_term( $term_id ) {
		$term = get_term( $term_id );

		if ( ! $term instanceof \WP_Term || ! in_array( $term->taxonomy, self::taxonomies(), true ) ) {
			return new \WP_Error( 'aimg_no_term', __( 'This term cannot have an image.', 'artificial-image-generator' ) );
		}

		$name = aimg_plain_text( $term->name );
		$text = aimg_plain_text( $term->description );
		$id   = self::generate(
			$name,
			array(
				'title'    => $name,
				'excerpt'  => '' !== $text ? $text : $name,
				'category' => $name,
			)
		);

		if ( ! is_wp_error( $id ) ) {
			update_term_meta( $term->term_id, self::META, $id );
		}

		return $id;
	}

	/**
	 * Make an author's image.
	 *
	 * @param int $user_id User ID.
	 *
	 * @since 2.1.0
	 * @return int|\WP_Error Attachment ID.
	 */
	public static function generate_for_author( $user_id ) {
		$user = get_userdata( $user_id );

		if ( ! $user ) {
			return new \WP_Error( 'aimg_no_author', __( 'This author no longer exists.', 'artificial-image-generator' ) );
		}

		$name = aimg_plain_text( $user->display_name );
		$text = aimg_plain_text( $user->description );
		$id   = self::generate(
			$name,
			array(
				'title'   => $name,
				'excerpt' => '' !== $text ? $text : $name,
				'author'  => $name,
			)
		);

		if ( ! is_wp_error( $id ) ) {
			update_user_meta( $user->ID, self::META, $id );
		}

		return $id;
	}

	/**
	 * Draw the template and add the image to the Media Library.
	 *
	 * @param string $name Title and alt text.
	 * @param array  $tags Merge tag values.
	 *
	 * @return int|\WP_Error Attachment ID.
	 */
	private static function generate( $name, $tags ) {
		$template_id = self::template_id();

		if ( ! $template_id ) {
			return new \WP_Error( 'aimg_no_template', __( 'There is no published image template to use.', 'artificial-image-generator' ) );
		}

		if ( Hybrid::document_is_remote( Repository::get_document( $template_id ) ) ) {
			return new \WP_Error( 'aimg_remote_layers', __( 'The template uses a stock photo or AI image layer. Choose another template for archive images under Settings → Image SEO.', 'artificial-image-generator' ) );
		}

		$path = Generator::render_template( $template_id, $tags );

		if ( ! $path ) {
			return new \WP_Error( 'aimg_generation_failed', __( 'Failed to generate image from template.', 'artificial-image-generator' ) );
		}

		return Generator::create_attachment(
			$path,
			array(
				'title'      => $name,
				'alt'        => $name,
				'provenance' => array(
					'source'      => 'template',
					'template_id' => $template_id,
				),
			)
		);
	}

	/**
	 * A term's image.
	 *
	 * @param int $term_id Term ID.
	 *
	 * @since 2.1.0
	 * @return int Attachment ID, or 0.
	 */
	public static function term_image_id( $term_id ) {
		return self::valid_image( get_term_meta( $term_id, self::META, true ), 'term', $term_id );
	}

	/**
	 * An author's image.
	 *
	 * @param int $user_id User ID.
	 *
	 * @since 2.1.0
	 * @return int Attachment ID, or 0.
	 */
	public static function author_image_id( $user_id ) {
		return self::valid_image( get_user_meta( $user_id, self::META, true ), 'author', $user_id );
	}

	/**
	 * Check that a stored image still exists.
	 *
	 * @param mixed  $image_id Stored attachment ID.
	 * @param string $type     `term` or `author`.
	 * @param int    $id       Term or user ID.
	 *
	 * @return int
	 */
	private static function valid_image( $image_id, $type, $id ) {
		$image_id = absint( $image_id );
		$image_id = $image_id && 'attachment' === get_post_type( $image_id ) ? $image_id : 0;

		/**
		 * Filter the image of a term or author archive.
		 *
		 * @param int    $image_id Attachment ID, or 0.
		 * @param string $type     `term` or `author`.
		 * @param int    $id       Term or user ID.
		 *
		 * @since 2.1.0
		 */
		return absint( apply_filters( 'aimg_archive_image_id', $image_id, $type, $id ) );
	}

	/**
	 * Image of the archive being viewed.
	 *
	 * @since 2.1.0
	 * @return int Attachment ID, or 0.
	 */
	public static function current_image_id() {
		$object = get_queried_object();

		if ( $object instanceof \WP_Term ) {
			return self::term_image_id( $object->term_id );
		}

		return $object instanceof \WP_User ? self::author_image_id( $object->ID ) : 0;
	}

	/**
	 * `[aimg_archive_image size="large"]`: the image of the archive being viewed.
	 *
	 * @param array|string $atts Attributes.
	 *
	 * @since 2.1.0
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'size' => 'large' ), $atts, 'aimg_archive_image' );
		$id   = self::current_image_id();

		return $id ? wp_get_attachment_image( $id, sanitize_key( $atts['size'] ), false, array( 'class' => 'aimg-archive-image' ) ) : '';
	}

	/**
	 * Register the block binding and a pattern that uses it, for archive templates of block themes.
	 *
	 * @since 2.1.0
	 * @return void
	 */
	public static function register_blocks() {
		if ( ! function_exists( 'register_block_bindings_source' ) ) {
			return;
		}

		register_block_bindings_source(
			self::BINDING,
			array(
				'label'              => __( 'Archive image', 'artificial-image-generator' ),
				'get_value_callback' => array( __CLASS__, 'binding_value' ),
			)
		);

		$binding = '{"source":"' . self::BINDING . '"}';

		register_block_pattern(
			'aimg/archive-image',
			array(
				'title'         => __( 'Archive image', 'artificial-image-generator' ),
				'description'   => __( 'The Image Generator image of the category, tag or author being viewed.', 'artificial-image-generator' ),
				'categories'    => array( 'media' ),
				'templateTypes' => array( 'archive', 'category', 'tag', 'taxonomy', 'author' ),
				'content'       => '<!-- wp:image {"sizeSlug":"large","metadata":{"name":"' . esc_attr__( 'Archive image', 'artificial-image-generator' ) . '","bindings":{"id":' . $binding . ',"url":' . $binding . ',"alt":' . $binding . '}}} --><figure class="wp-block-image size-large"><img alt=""/></figure><!-- /wp:image -->',
			)
		);
	}

	/**
	 * Value for a bound image block attribute.
	 *
	 * @param array     $args      Binding arguments.
	 * @param \WP_Block $block     Block.
	 * @param string    $attribute Attribute name.
	 *
	 * @since 2.1.0
	 * @return string|int|null
	 */
	public static function binding_value( $args, $block, $attribute ) {
		$id = self::current_image_id();

		if ( ! $id ) {
			return null;
		}

		if ( 'url' === $attribute ) {
			$size = isset( $block->parsed_block['attrs']['sizeSlug'] ) ? $block->parsed_block['attrs']['sizeSlug'] : 'large';

			return (string) wp_get_attachment_image_url( $id, $size );
		}

		if ( 'alt' === $attribute ) {
			return (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
		}

		return 'id' === $attribute ? $id : null;
	}
}
