<?php

namespace ArtificialImageGenerator;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * Abilities for AI agents (WordPress 6.9+ Abilities API, used by the MCP Adapter).
 *
 * Same capability checks as the REST API, and nothing an ability does calls an outside
 * service that the plugin would not call anyway.
 *
 * @since 1.9.3
 * @package ArtificialImageGenerator
 */
class Abilities {

	/**
	 * Ability category.
	 *
	 * @var string
	 */
	const CATEGORY = 'image-generator';

	/**
	 * Constructor.
	 */
	public function __construct() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Register the category.
	 *
	 * @return void
	 */
	public static function register_category() {
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'Image Generator', 'artificial-image-generator' ),
				'description' => __( 'Featured images from templates, AI and stock photos.', 'artificial-image-generator' ),
			)
		);
	}

	/**
	 * Register the abilities.
	 *
	 * @return void
	 */
	public static function register() {
		wp_register_ability(
			'image-generator/list-templates',
			array(
				'label'               => __( 'List image templates', 'artificial-image-generator' ),
				'description'         => __( 'Lists the published image templates with their size, the merge tags they use and whether they are the default. Use an ID with render-template.', 'artificial-image-generator' ),
				'category'            => self::CATEGORY,
				'output_schema'       => array(
					'type'  => 'array',
					'items' => array( 'type' => 'object' ),
				),
				'execute_callback'    => array( __CLASS__, 'list_templates' ),
				'permission_callback' => function () {
					return current_user_can( 'upload_files' );
				},
				'meta'                => array(
					'show_in_rest' => true,
					'annotations'  => array(
						'readonly'   => true,
						'idempotent' => true,
					),
				),
			)
		);

		wp_register_ability(
			'image-generator/render-template',
			array(
				'label'               => __( 'Render an image template', 'artificial-image-generator' ),
				'description'         => __( 'Draws a template on the server with the given merge-tag values (or a post\'s values) and adds the image to the Media Library. Templates with stock or AI photo layers are refused. Does not set a featured image.', 'artificial-image-generator' ),
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'template_id' => array(
							'type'        => 'integer',
							'description' => __( 'Template ID from list-templates; 0 picks the template the plugin would use for the post.', 'artificial-image-generator' ),
							'default'     => 0,
						),
						'post_id'     => array(
							'type'        => 'integer',
							'description' => __( 'Post that supplies the values of tags not given, and the attachment parent.', 'artificial-image-generator' ),
							'default'     => 0,
						),
						'tags'        => array(
							'type'                 => 'object',
							'description'          => __( 'Merge-tag values, e.g. {"title": "Step 1", "custom_field:price": "$9"}.', 'artificial-image-generator' ),
							'additionalProperties' => array( 'type' => 'string' ),
						),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'attachment_id' => array( 'type' => 'integer' ),
						'url'           => array( 'type' => 'string' ),
						'template_id'   => array( 'type' => 'integer' ),
					),
				),
				'execute_callback'    => array( __CLASS__, 'render_template' ),
				'permission_callback' => function ( $input = array() ) {
					$post_id = absint( $input['post_id'] ?? 0 );

					return current_user_can( 'upload_files' ) && ( ! $post_id || current_user_can( 'edit_post', $post_id ) );
				},
				'meta'                => array(
					'show_in_rest' => true,
					'annotations'  => array(
						'readonly'    => false,
						'destructive' => false,
					),
				),
			)
		);

		wp_register_ability(
			'image-generator/generate-featured-image',
			array(
				'label'               => __( 'Generate a featured image', 'artificial-image-generator' ),
				'description'         => __( 'Makes a post\'s featured image with its configured method and sets it. Templates finish at once; AI and stock photos run in the background and return status "queued". May use the site\'s AI credits.', 'artificial-image-generator' ),
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'post_id' => array(
							'type'        => 'integer',
							'description' => __( 'Post ID.', 'artificial-image-generator' ),
						),
					),
					'required'             => array( 'post_id' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'status'        => array( 'type' => 'string' ),
						'error'         => array( 'type' => 'string' ),
						'attachment_id' => array( 'type' => 'integer' ),
						'url'           => array( 'type' => 'string' ),
					),
				),
				'execute_callback'    => function ( $input = array() ) {
					return RestAPI::generate_featured( absint( $input['post_id'] ?? 0 ) );
				},
				'permission_callback' => function ( $input = array() ) {
					return RestAPI::can_generate_featured( absint( $input['post_id'] ?? 0 ) );
				},
				'meta'                => array(
					'show_in_rest' => true,
					'annotations'  => array(
						'readonly'    => false,
						'destructive' => false,
					),
				),
			)
		);
	}

	/**
	 * List published templates.
	 *
	 * @return array[]
	 */
	public static function list_templates() {
		return Api::templates();
	}

	/**
	 * Render a template and add it to the Media Library.
	 *
	 * @param array $input Input.
	 *
	 * @return array|\WP_Error
	 */
	public static function render_template( $input = array() ) {
		$post_id  = absint( $input['post_id'] ?? 0 );
		$rendered = Api::render(
			absint( $input['template_id'] ?? 0 ),
			array(
				'post_id' => $post_id,
				'tags'    => isset( $input['tags'] ) ? (array) $input['tags'] : array(),
			)
		);

		if ( is_wp_error( $rendered ) ) {
			return $rendered;
		}

		$title         = isset( $input['tags']['title'] ) ? aimg_plain_text( $input['tags']['title'] ) : ( $post_id ? aimg_get_plain_title( $post_id ) : '' );
		$attachment_id = Api::import(
			$rendered['path'],
			array_filter(
				array(
					'title'       => $title,
					'parent'      => $post_id,
					'template_id' => $rendered['template_id'],
					'source'      => 'ability',
				)
			)
		);

		if ( is_wp_error( $attachment_id ) ) {
			return $attachment_id;
		}

		return array(
			'attachment_id' => (int) $attachment_id,
			'url'           => (string) wp_get_attachment_url( $attachment_id ),
			'template_id'   => (int) $rendered['template_id'],
		);
	}
}
