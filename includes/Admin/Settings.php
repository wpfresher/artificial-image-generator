<?php

namespace ArtificialImageGenerator\Admin;

use ArtificialImageGenerator\Generator;
use ArtificialImageGenerator\PromptBuilder;
use ArtificialImageGenerator\Providers\Gemini;
use ArtificialImageGenerator\Providers\OpenAI;
use ArtificialImageGenerator\Providers\ProviderInterface;
use ArtificialImageGenerator\Providers\Registry as ProviderRegistry;
use ArtificialImageGenerator\Rendering\Hybrid;
use ArtificialImageGenerator\Stock\Registry as StockRegistry;
use ArtificialImageGenerator\Templates\Migrator;
use ArtificialImageGenerator\Templates\Repository;
use ArtificialImageGenerator\Templates\Schema;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * Class Settings
 *
 * The settings page (a React app fed by `SettingsController`) and the option sanitizer.
 *
 * @since 1.0.0
 * @package ArtificialImageGenerator/Admin
 */
class Settings {

	/**
	 * Admin page hook of the settings screen.
	 *
	 * @var string
	 */
	const HOOK = 'image-generator_page_aimg-settings';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
	}

	/**
	 * Enqueue the settings app.
	 *
	 * @param string $hook Admin page hook.
	 *
	 * @since 1.8.0
	 * @return void
	 */
	public function enqueue_scripts( $hook ) {
		if ( self::HOOK !== $hook || ! file_exists( AIMG_ASSETS_PATH . 'js/settings.asset.php' ) ) {
			return;
		}

		$asset = include AIMG_ASSETS_PATH . 'js/settings.asset.php';

		wp_enqueue_media();
		wp_enqueue_script( 'aimg-settings', AIMG_ASSETS_URL . 'js/settings.js', array_merge( $asset['dependencies'], array( 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n', 'wp-hooks', 'wp-url', 'wp-date', 'wp-dom-ready' ) ), $asset['version'], true );
		wp_set_script_translations( 'aimg-settings', 'artificial-image-generator', AIMG_PATH . 'languages' );
		wp_enqueue_style( 'aimg-settings', AIMG_ASSETS_URL . 'css/settings.css', array( 'wp-components' ), aimg_asset_version( 'css/settings.css' ) );
		wp_enqueue_style( 'aimg-admin', AIMG_ASSETS_URL . 'css/admin.css', array(), aimg_asset_version( 'css/admin.css' ) );

		wp_add_inline_script(
			'aimg-settings',
			'window.aimgSettings = ' . wp_json_encode(
				array(
					'setupUrl'    => Setup::url(),
					'spendCapUrl' => Admin::pro_prompt_url( 'ai_spend_cap' ),
				)
			) . ';',
			'before'
		);

		/**
		 * Fires after the settings app is enqueued, to enqueue scripts that use its JS filters
		 * (`aimg.settings.tab`). Make them depend on `aimg-settings`.
		 *
		 * @since 1.9.0
		 */
		do_action( 'aimg_enqueue_settings' );
	}

	/**
	 * Add the settings page under the plugin menu.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function add_settings_page() {
		add_submenu_page(
			'image-generator',
			__( 'Settings', 'artificial-image-generator' ),
			__( 'Settings', 'artificial-image-generator' ),
			'manage_options',
			'aimg-settings',
			array( $this, 'settings_page' )
		);
	}

	/**
	 * Render the settings app root.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function settings_page() {
		?>
		<div class="wrap aimg-page">
			<div class="aimg-layout">
			<div id="aimg-settings" class="aimg-layout__main">
				<h1><?php esc_html_e( 'Settings', 'artificial-image-generator' ); ?></h1>
				<div class="notice notice-info inline">
					<p><?php esc_html_e( 'Loading the settings… If this message does not go away, make sure JavaScript is enabled and reload the page.', 'artificial-image-generator' ); ?></p>
				</div>
			</div>
			<?php Admin::sidebar(); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Register the option with its sanitizer, so saves from wp-admin are sanitized too.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function register_settings() {
		register_setting( 'aimg', 'aimg_settings', array( __CLASS__, 'sanitize_settings' ) );
	}

	/**
	 * Tabs and fields of the settings app.
	 *
	 * Field types: toggle, select, text, textarea, number (`min`, `max`, `step`), color and secret (an API key that is
	 * never sent to the browser). `show_if` ({ setting: [ values ] }) shows a field only while
	 * every listed setting has one of the values.
	 *
	 * @since 1.9.0
	 * @return array { tabs: array[], fields: array[] }
	 */
	public static function schema() {
		$template_methods = array( Generator::METHOD_TEMPLATE, Generator::METHOD_TEMPLATE_AI, Generator::METHOD_AI_TEMPLATE, Generator::METHOD_STOCK_TEMPLATE );
		$ai_methods       = array( Generator::METHOD_AI, Generator::METHOD_TEMPLATE_AI, Generator::METHOD_AI_TEMPLATE );
		$templates        = array( 0 => __( 'A random template', 'artificial-image-generator' ) );

		foreach ( (array) aimg_get_templates( array( 'post_status' => 'publish' ) ) as $template ) {
			if ( $template ) {
				$templates[ $template->ID ] = aimg_plain_text( $template->post_title );
			}
		}

		$stock_libraries = array( '' => __( 'The first library with a key', 'artificial-image-generator' ) );
		foreach ( StockRegistry::all() as $provider ) {
			$stock_libraries[ $provider->get_id() ] = $provider->get_label();
		}

		$tabs = array(
			array(
				'id'    => 'general',
				'title' => __( 'General', 'artificial-image-generator' ),
			),
			array(
				'id'    => 'automatic',
				'title' => __( 'Automatic Images', 'artificial-image-generator' ),
			),
			array(
				'id'    => 'ai',
				'title' => __( 'AI Service', 'artificial-image-generator' ),
			),
			array(
				'id'    => 'stock',
				'title' => __( 'Stock Photos', 'artificial-image-generator' ),
			),
			array(
				'id'    => 'seo',
				'title' => __( 'Image SEO', 'artificial-image-generator' ),
			),
			array(
				'id'    => 'optimise',
				'title' => __( 'Optimize', 'artificial-image-generator' ),
			),
			array(
				'id'    => 'log',
				'title' => __( 'Log', 'artificial-image-generator' ),
			),
		);

		$fields = array(
			array(
				'id'          => 'default_bg_color',
				'tab'         => 'general',
				'type'        => 'color',
				'label'       => __( 'Default background color', 'artificial-image-generator' ),
				'placeholder' => '#008000',
				'help'        => __( 'Background color for new templates. Templates keep the colors they were saved with; change those in the Template Studio.', 'artificial-image-generator' ),
			),
			array(
				'id'          => 'default_text_color',
				'tab'         => 'general',
				'type'        => 'color',
				'label'       => __( 'Default text color', 'artificial-image-generator' ),
				'placeholder' => '#ffffff',
				'help'        => __( 'Title color for new templates. Templates keep the colors they were saved with; change those in the Template Studio.', 'artificial-image-generator' ),
			),
			array(
				'id'    => 'remove_data',
				'tab'   => 'general',
				'type'  => 'toggle',
				'label' => __( 'Delete templates and settings when the plugin is deleted', 'artificial-image-generator' ),
				'help'  => __( 'Leave this off to keep your image templates if you delete and later reinstall the plugin. Images already added to the Media Library are never removed.', 'artificial-image-generator' ),
			),
			array(
				'id'        => 'auto_post_types',
				'tab'       => 'automatic',
				'type'      => 'post_types',
				'label'     => __( 'Post types', 'artificial-image-generator' ),
				'help'      => __( 'When an item of a turned-on type is saved without a featured image, one is generated for it. Each type can use its own method and template.', 'artificial-image-generator' ),
				'postTypes' => self::options( Generator::get_post_types() ),
				'methods'   => self::options( array_merge( array( '' => __( 'Default method', 'artificial-image-generator' ) ), Generator::get_methods() ) ),
				'templates' => self::options( array( 0 => __( 'Default template', 'artificial-image-generator' ) ) + array_slice( $templates, 1, null, true ) ),
			),
			array(
				'id'         => 'template_rules',
				'tab'        => 'automatic',
				'type'       => 'template_rules',
				'label'      => __( 'Template rules', 'artificial-image-generator' ),
				'help'       => __( 'The first rule a post matches picks its template. Posts that match no rule use their post type\'s template, then the default template.', 'artificial-image-generator' ),
				'conditions' => self::rule_conditions(),
				'templates'  => self::options( array_slice( $templates, 1, null, true ) ),
			),
			array(
				'id'      => 'generation_method',
				'tab'     => 'automatic',
				'type'    => 'select',
				'label'   => __( 'Default method', 'artificial-image-generator' ),
				'options' => Generator::get_methods(),
				'help'    => __( 'AI images are created in the background once a post is published or scheduled, and use your API key. Templates are free and instant.', 'artificial-image-generator' ),
			),
			array(
				'id'      => 'default_template_id',
				'tab'     => 'automatic',
				'type'    => 'select',
				'label'   => __( 'Default template', 'artificial-image-generator' ),
				'options' => $templates,
				'show_if' => array( 'generation_method' => $template_methods ),
			),
			array(
				'id'      => 'auto_ai_size',
				'tab'     => 'automatic',
				'type'    => 'select',
				'label'   => __( 'AI image shape', 'artificial-image-generator' ),
				'options' => self::get_sizes(),
				'show_if' => array( 'generation_method' => $ai_methods ),
			),
			array(
				'id'          => 'ai_prompt_template',
				'tab'         => 'automatic',
				'type'        => 'textarea',
				'label'       => __( 'AI prompt', 'artificial-image-generator' ),
				'placeholder' => PromptBuilder::get_default_template(),
				'help'        => sprintf(
					/* translators: %s: list of merge tags */
					__( 'Leave empty to use the default shown. Available tags: %s', 'artificial-image-generator' ),
					'{title} {excerpt} {category} {tags} {site_name} {custom_field:key}'
				),
				'show_if'     => array( 'generation_method' => $ai_methods ),
			),
			array(
				'id'      => 'ai_style',
				'tab'     => 'automatic',
				'type'    => 'select',
				'label'   => __( 'AI style', 'artificial-image-generator' ),
				'options' => wp_list_pluck( PromptBuilder::get_styles(), 0 ),
				'help'    => __( 'Added to the prompt of automatic AI images.', 'artificial-image-generator' ),
				'show_if' => array( 'generation_method' => $ai_methods ),
			),
			array(
				'id'      => 'ai_negative_prompt',
				'tab'     => 'automatic',
				'type'    => 'textarea',
				'label'   => __( 'AI instructions', 'artificial-image-generator' ),
				'help'    => __( 'Added to the end of every automatic AI prompt. AI models often draw garbled text, so the default asks for none.', 'artificial-image-generator' ),
				'show_if' => array( 'generation_method' => $ai_methods ),
			),
			array(
				'id'      => 'stock_provider',
				'tab'     => 'automatic',
				'type'    => 'select',
				'label'   => __( 'Stock photo library', 'artificial-image-generator' ),
				'options' => $stock_libraries,
				'help'    => __( 'The photo is found with keywords from the post title. Add API keys under Stock Photos.', 'artificial-image-generator' ),
				'show_if' => array( 'generation_method' => array( Generator::METHOD_STOCK, Generator::METHOD_STOCK_TEMPLATE ) ),
			),
			array(
				'id'      => 'ai_provider',
				'tab'     => 'ai',
				'type'    => 'select',
				'label'   => __( 'AI service', 'artificial-image-generator' ),
				'options' => self::get_providers(),
				'help'    => __( 'The service that makes AI images, paid for with your own API key.', 'artificial-image-generator' ),
			),
			array_merge(
				self::secret_field( 'api_key', 'ai', __( 'OpenAI API key', 'artificial-image-generator' ), 'AIMG_API_KEY', 'https://platform.openai.com/api-keys', 'OpenAI', 'sk-...' ),
				array( 'show_if' => array( 'ai_provider' => array( 'openai' ) ) )
			),
			array(
				'id'      => 'api_model',
				'tab'     => 'ai',
				'type'    => 'select',
				'label'   => __( 'Image model', 'artificial-image-generator' ),
				'options' => self::get_models(),
				'show_if' => array( 'ai_provider' => array( 'openai' ) ),
				'help'    => __( 'GPT Image 2.5 Flare is fast and suited to everyday images; Sunburst is OpenAI\'s most capable model. Retired models (GPT Image 1 and DALL·E) are switched to GPT Image 2.5 Flare automatically.', 'artificial-image-generator' ),
			),
			array_merge(
				self::secret_field( 'gemini_key', 'ai', __( 'Gemini API key', 'artificial-image-generator' ), 'AIMG_GEMINI_KEY', 'https://aistudio.google.com/apikey', 'Google AI Studio', 'AIza...' ),
				array( 'show_if' => array( 'ai_provider' => array( 'gemini' ) ) )
			),
			array(
				'id'      => 'gemini_model',
				'tab'     => 'ai',
				'type'    => 'select',
				'label'   => __( 'Image model', 'artificial-image-generator' ),
				'options' => ( new Gemini() )->get_models(),
				'help'    => __( 'Nano Banana 3 suits everyday images; Nano Banana Pro draws text and fine detail best. Every Gemini image carries Google\'s invisible SynthID watermark.', 'artificial-image-generator' ),
				'show_if' => array( 'ai_provider' => array( 'gemini' ) ),
			),
			...self::extra_provider_fields(),
			array(
				'id'      => 'ai_size',
				'tab'     => 'ai',
				'type'    => 'select',
				'label'   => __( 'Default image shape', 'artificial-image-generator' ),
				'options' => self::get_sizes(),
				'help'    => __( 'Used for prompts in the editor and the Media Library; it can be changed per image there.', 'artificial-image-generator' ),
			),
			array(
				'id'      => 'ai_quality',
				'tab'     => 'ai',
				'type'    => 'select',
				'label'   => __( 'Image quality', 'artificial-image-generator' ),
				'options' => self::get_qualities(),
				'help'    => __( 'Higher quality costs more. With OpenAI, Extra high and Maximum need GPT Image 2.5 (GPT Image 2.6 uses High). With Gemini, Low is 1K, Medium and High are 2K, Extra high and Maximum are 4K.', 'artificial-image-generator' ),
			),
			array(
				'id'      => 'ai_access',
				'tab'     => 'ai',
				'type'    => 'select',
				'label'   => __( 'Who can generate AI images', 'artificial-image-generator' ),
				'options' => array(
					'authors' => __( 'Authors and above', 'artificial-image-generator' ),
					'editors' => __( 'Editors and above', 'artificial-image-generator' ),
					'admins'  => __( 'Administrators only', 'artificial-image-generator' ),
				),
				'help'    => __( 'AI images are paid for with your API key. Templates stay available to everyone who can upload files.', 'artificial-image-generator' ),
			),
			array(
				'id'    => 'ai_hourly_limit',
				'tab'   => 'ai',
				'type'  => 'number',
				'min'   => 0,
				'label' => __( 'Hourly limit per user', 'artificial-image-generator' ),
				'help'  => __( 'Maximum AI images each user can generate per hour. Set to 0 for no limit.', 'artificial-image-generator' ),
			),
		);

		$stock = StockRegistry::all();
		$stock = array_merge( array_intersect_key( array_flip( array( 'pixabay', 'pexels', 'unsplash' ) ), $stock ), $stock );

		foreach ( $stock as $provider ) {
			$key_mode = StockRegistry::key_mode( $provider );

			if ( 'none' === $key_mode ) {
				continue;
			}

			$fields[] = self::secret_field(
				$provider->get_id() . '_key',
				'stock',
				sprintf(
					/* translators: %s: provider name, e.g. Unsplash */
					'optional' === $key_mode ? __( '%s API key (optional)', 'artificial-image-generator' ) : __( '%s API key', 'artificial-image-generator' ),
					$provider->get_label()
				),
				'AIMG_' . strtoupper( $provider->get_id() ) . '_KEY',
				$provider->get_signup_url(),
				$provider->get_label(),
				'',
				$provider->get_id()
			);
		}

		$fields = array_merge(
			$fields,
			array(
				array(
					'id'      => 'stock_orientation',
					'tab'     => 'stock',
					'type'    => 'select',
					'label'   => __( 'Photo orientation', 'artificial-image-generator' ),
					'options' => StockRegistry::orientations(),
					'help'    => __( 'Used for automatic featured images.', 'artificial-image-generator' ),
				),
				array(
					'id'      => 'stock_size',
					'tab'     => 'stock',
					'type'    => 'select',
					'label'   => __( 'Import size', 'artificial-image-generator' ),
					'options' => StockRegistry::sizes(),
				),
				array(
					'id'    => 'stock_attribution',
					'tab'   => 'stock',
					'type'  => 'toggle',
					'label' => __( 'Add the photographer credit to the image caption', 'artificial-image-generator' ),
					'help'  => __( 'Unsplash, Pexels and Pixabay ask you to credit photographers where you can. The credit is always saved with the image.', 'artificial-image-generator' ),
				),
			)
		);

		$fields = array_merge( $fields, self::seo_fields( $templates ), self::optimise_fields() );
		$legacy = count( Migrator::legacy_templates() );

		if ( $legacy ) {
			$fields[] = array(
				'id'    => 'legacy_data',
				'tab'   => 'general',
				'type'  => 'legacy_data',
				'label' => __( 'Data from version 1', 'artificial-image-generator' ),
				'help'  => sprintf(
					/* translators: %d: number of templates */
					_n( '%d template still keeps its version 1 settings, so it works if you go back to an older version of the plugin. Image Generator no longer reads them.', '%d templates still keep their version 1 settings, so they work if you go back to an older version of the plugin. Image Generator no longer reads them.', $legacy, 'artificial-image-generator' ),
					$legacy
				),
				'count' => $legacy,
			);
		}

		foreach ( $fields as &$field ) {
			if ( isset( $field['options'] ) ) {
				$field['options'] = self::options( $field['options'] );
			}
		}
		unset( $field );

		$schema = array(
			'tabs'   => $tabs,
			'fields' => $fields,
		);

		/**
		 * Filter the tabs and fields of the settings app. Keep values an added field saves
		 * with the `aimg_sanitize_settings` filter.
		 *
		 * @param array $schema { tabs: array[], fields: array[] }.
		 *
		 * @since 1.9.0
		 */
		return (array) apply_filters( 'aimg_settings_schema', $schema );
	}

	/**
	 * Current settings in the shape the settings app edits. API keys are never included.
	 *
	 * @since 1.9.0
	 * @return array
	 */
	public static function values() {
		$saved    = (array) get_option( 'aimg_settings', array() );
		$defaults = array(
			'default_bg_color'    => '',
			'default_text_color'  => '',
			'remove_data'         => 'no',
			'is_post_thumbnail'   => 'yes',
			'is_page_thumbnail'   => 'no',
			'generation_method'   => Generator::METHOD_TEMPLATE,
			'default_template_id' => 0,
			'auto_ai_size'        => 'landscape',
			'ai_prompt_template'  => '',
			'ai_style'            => 'photo',
			'ai_negative_prompt'  => PromptBuilder::get_default_negative(),
			'ai_provider'         => 'openai',
			'api_model'           => ( new OpenAI() )->get_default_model(),
			'gemini_model'        => ( new Gemini() )->get_default_model(),
			'ai_size'             => 'square',
			'ai_quality'          => 'auto',
			'ai_access'           => 'authors',
			'ai_hourly_limit'     => 20,
			'stock_provider'      => '',
			'stock_orientation'   => 'landscape',
			'stock_size'          => 'large',
			'stock_attribution'   => 'yes',
			'archive_template'    => 0,
			'social_template'     => 0,
			'optimise_format'     => 'webp',
			'optimise_quality'    => 82,
			'watermark_type'      => '',
			'watermark_position'  => 'bottom-right',
			'watermark_size'      => 25,
			'watermark_opacity'   => 70,
		);
		$values   = array_merge( $defaults, $saved );

		foreach ( self::schema()['fields'] as $field ) {
			$id = $field['id'];

			if ( 'secret' === $field['type'] ) {
				$values[ $id ] = '';
			} elseif ( 'toggle' === $field['type'] ) {
				$values[ $id ] = 'yes' === aimg_sanitize_checkbox( isset( $values[ $id ] ) ? $values[ $id ] : '' );
			} elseif ( 'select' === $field['type'] ) {
				$values[ $id ] = isset( $values[ $id ] ) ? (string) $values[ $id ] : '';
			} elseif ( 'post_types' === $field['type'] ) {
				$values[ $id ] = array();

				foreach ( array_keys( Generator::get_post_types() ) as $post_type ) {
					$rule                        = Generator::get_post_type_rule( $post_type );
					$values[ $id ][ $post_type ] = array(
						'enabled'  => $rule['enabled'],
						'method'   => $rule['method'],
						'template' => (string) $rule['template'],
					);
				}

				$values[ $id ] = (object) $values[ $id ];
			} elseif ( 'template_rules' === $field['type'] ) {
				$values[ $id ] = self::rule_values( isset( $saved[ $id ] ) ? $saved[ $id ] : array() );
			}
		}

		return $values;
	}

	/**
	 * Fields of the Optimize tab.
	 *
	 * @since 2.2.0
	 * @return array
	 */
	private static function optimise_fields() {
		$watermark = array( 'watermark_type' => array( 'text', 'logo' ) );
		$logo      = absint( aimg_get_settings( 'watermark_logo', 0 ) );

		return array(
			array(
				'id'      => 'optimise_format',
				'tab'     => 'optimise',
				'type'    => 'select',
				'label'   => __( 'Convert images to', 'artificial-image-generator' ),
				'options' => array_intersect_key( Schema::output_formats(), array_flip( array( 'webp', 'avif' ) ) ),
				'help'    => __( 'Preselected on the Optimize page; nothing is converted until you start it there. AVIF files are smaller, but some social networks and older email apps cannot show them.', 'artificial-image-generator' ),
			),
			array(
				'id'    => 'optimise_quality',
				'tab'   => 'optimise',
				'type'  => 'number',
				'min'   => 1,
				'max'   => 100,
				'label' => __( 'Quality', 'artificial-image-generator' ),
				'help'  => __( '1–100. 82 is hard to tell from the original; lower values make smaller files.', 'artificial-image-generator' ),
			),
			array(
				'id'      => 'watermark_type',
				'tab'     => 'optimise',
				'type'    => 'select',
				'label'   => __( 'Watermark', 'artificial-image-generator' ),
				'options' => array(
					''     => __( 'No watermark', 'artificial-image-generator' ),
					'text' => __( 'Text', 'artificial-image-generator' ),
					'logo' => __( 'Logo', 'artificial-image-generator' ),
				),
				'help'    => __( 'Add it to one image in the Media Library or to many on the Optimize page. The original file is kept, so a watermark can be changed or removed later. It is not hidden: someone who knows the address of the original can still open it.', 'artificial-image-generator' ),
			),
			array(
				'id'          => 'watermark_text',
				'tab'         => 'optimise',
				'type'        => 'text',
				'label'       => __( 'Watermark text', 'artificial-image-generator' ),
				'placeholder' => aimg_plain_text( get_bloginfo( 'name' ) ),
				'help'        => __( 'Leave empty to use the site name.', 'artificial-image-generator' ),
				'show_if'     => array( 'watermark_type' => array( 'text' ) ),
			),
			array(
				'id'          => 'watermark_color',
				'tab'         => 'optimise',
				'type'        => 'color',
				'label'       => __( 'Text color', 'artificial-image-generator' ),
				'placeholder' => '#ffffff',
				'show_if'     => array( 'watermark_type' => array( 'text' ) ),
			),
			array(
				'id'      => 'watermark_logo',
				'tab'     => 'optimise',
				'type'    => 'image',
				'label'   => __( 'Logo', 'artificial-image-generator' ),
				'preview' => $logo ? (string) wp_get_attachment_image_url( $logo, 'medium' ) : '',
				'help'    => __( 'A PNG with a transparent background works best.', 'artificial-image-generator' ),
				'show_if' => array( 'watermark_type' => array( 'logo' ) ),
			),
			array(
				'id'      => 'watermark_position',
				'tab'     => 'optimise',
				'type'    => 'select',
				'label'   => __( 'Position', 'artificial-image-generator' ),
				'options' => array(
					'top-left'      => __( 'Top left', 'artificial-image-generator' ),
					'top-center'    => __( 'Top center', 'artificial-image-generator' ),
					'top-right'     => __( 'Top right', 'artificial-image-generator' ),
					'left-center'   => __( 'Middle left', 'artificial-image-generator' ),
					'center-center' => __( 'Center', 'artificial-image-generator' ),
					'right-center'  => __( 'Middle right', 'artificial-image-generator' ),
					'bottom-left'   => __( 'Bottom left', 'artificial-image-generator' ),
					'bottom-center' => __( 'Bottom center', 'artificial-image-generator' ),
					'bottom-right'  => __( 'Bottom right', 'artificial-image-generator' ),
				),
				'show_if' => $watermark,
			),
			array(
				'id'      => 'watermark_size',
				'tab'     => 'optimise',
				'type'    => 'number',
				'min'     => 5,
				'max'     => 100,
				'label'   => __( 'Width, in percent of the image', 'artificial-image-generator' ),
				'show_if' => $watermark,
			),
			array(
				'id'      => 'watermark_opacity',
				'tab'     => 'optimise',
				'type'    => 'number',
				'min'     => 5,
				'max'     => 100,
				'label'   => __( 'Opacity, in percent', 'artificial-image-generator' ),
				'show_if' => $watermark,
			),
		);
	}

	/**
	 * Fields of the Image SEO tab.
	 *
	 * @param array $templates Published templates as ID => title; 0 is the random one.
	 *
	 * @return array[]
	 */
	private static function seo_fields( $templates ) {
		$local = array();

		// Stock and AI layers cost a request per image, so those templates are not offered here.
		foreach ( array_slice( $templates, 1, null, true ) as $id => $title ) {
			if ( ! Hybrid::document_is_remote( Repository::get_document( $id ) ) ) {
				$local[ $id ] = $title;
			}
		}

		$fields = array(
			array(
				'id'          => 'image_filename_pattern',
				'tab'         => 'seo',
				'type'        => 'text',
				'label'       => __( 'File name pattern', 'artificial-image-generator' ),
				'placeholder' => '{title}-{site_name}',
				'help'        => __( 'For new images only. Tags: {title} {category} {tags} {author} {site_name} {custom_field:key}. Leave empty to keep the standard names.', 'artificial-image-generator' ),
			),
			array(
				'id'          => 'image_title_pattern',
				'tab'         => 'seo',
				'type'        => 'text',
				'label'       => __( 'Image title pattern', 'artificial-image-generator' ),
				'placeholder' => '{title} | {site_name}',
				'help'        => __( 'Title of new images in the Media Library. The same tags work. Leave empty to use the post title or the photo description.', 'artificial-image-generator' ),
			),
			array(
				'id'    => 'social_images',
				'tab'   => 'seo',
				'type'  => 'toggle',
				'label' => __( 'Create a social sharing image for every post', 'artificial-image-generator' ),
				'help'  => __( 'A 1200 × 630 image drawn from a template and used as og:image and twitter:image, through Yoast SEO, Rank Math, All in One SEO or SEOPress when one is active. An image you chose in the SEO plugin is kept. Older posts get theirs after their next visit.', 'artificial-image-generator' ),
			),
			array(
				'id'      => 'social_template',
				'tab'     => 'seo',
				'type'    => 'select',
				'label'   => __( 'Social image template', 'artificial-image-generator' ),
				'options' => array( 0 => __( 'Choose a template', 'artificial-image-generator' ) ) + $local,
				'help'    => __( 'No social images are made until you choose one. Templates of another shape are fitted into 1200 × 630. Templates with stock photo or AI layers are not listed.', 'artificial-image-generator' ),
				'show_if' => array( 'social_images' => array( true ) ),
			),
			array(
				'id'      => 'archive_template',
				'tab'     => 'seo',
				'type'    => 'select',
				'label'   => __( 'Archive image template', 'artificial-image-generator' ),
				'options' => array( 0 => __( 'Default template', 'artificial-image-generator' ) ) + $local,
				'help'    => __( 'For category, tag and author images, which you generate from the Categories, Tags and Users screens.', 'artificial-image-generator' ),
			),
		);

		if ( class_exists( 'WooCommerce' ) ) {
			$fields[] = array(
				'id'    => 'woo_category_images',
				'tab'   => 'seo',
				'type'  => 'toggle',
				'label' => __( 'Show a category image for products without an image', 'artificial-image-generator' ),
				'help'  => __( 'Replaces the grey WooCommerce placeholder in your shop with an image of the product\'s category, drawn from the archive template. The product itself is not changed.', 'artificial-image-generator' ),
			);
		}

		return $fields;
	}

	/**
	 * What template rules can match: each rule taxonomy, then authors.
	 *
	 * @return array[] { value, label, path } where path is the REST route used to search.
	 */
	private static function rule_conditions() {
		$conditions = array();

		foreach ( Generator::get_rule_taxonomies() as $name => $taxonomy ) {
			if ( empty( $taxonomy->show_in_rest ) ) {
				continue;
			}

			$conditions[] = array(
				'value' => $name,
				'label' => $taxonomy->labels->singular_name,
				'path'  => '/' . ( $taxonomy->rest_namespace ? $taxonomy->rest_namespace : 'wp/v2' ) . '/' . ( $taxonomy->rest_base ? $taxonomy->rest_base : $name ),
			);
		}

		$conditions[] = array(
			'value' => 'author',
			'label' => __( 'Author', 'artificial-image-generator' ),
			'path'  => '/wp/v2/users',
		);

		return $conditions;
	}

	/**
	 * Saved template rules for the settings app, with the names of their terms and authors.
	 *
	 * @param mixed $rules Saved rules.
	 *
	 * @return array[]
	 */
	private static function rule_values( $rules ) {
		$values = array();

		foreach ( self::sanitize_template_rules( $rules ) as $rule ) {
			if ( 'author' === $rule['type'] ) {
				$user      = get_userdata( $rule['author'] );
				$condition = 'author';
				$item      = $rule['author'];
				$label     = $user ? $user->display_name : '';
			} else {
				$term      = get_term( $rule['term'], $rule['taxonomy'] );
				$condition = $rule['taxonomy'];
				$item      = $rule['term'];
				$label     = $term && ! is_wp_error( $term ) ? $term->name : '';
			}

			$values[] = array(
				'condition' => $condition,
				'item'      => (string) $item,
				'itemLabel' => $label,
				'template'  => (string) $rule['template'],
			);
		}

		return $values;
	}

	/**
	 * Clean template rules. Rules from the settings app use { condition, item, template };
	 * stored rules use { type, taxonomy, term, author, template }. Incomplete rules are dropped.
	 *
	 * @param mixed $input Rules.
	 *
	 * @return array[]
	 */
	private static function sanitize_template_rules( $input ) {
		$clean      = array();
		$taxonomies = Generator::get_rule_taxonomies();

		foreach ( array_slice( (array) $input, 0, 100 ) as $rule ) {
			if ( ! is_array( $rule ) ) {
				continue;
			}

			if ( isset( $rule['condition'] ) ) {
				$condition = sanitize_key( $rule['condition'] );
				$item      = isset( $rule['item'] ) ? absint( $rule['item'] ) : 0;
				$rule      = 'author' === $condition
					? array(
						'type'     => 'author',
						'author'   => $item,
						'template' => isset( $rule['template'] ) ? $rule['template'] : 0,
					)
					: array(
						'type'     => 'term',
						'taxonomy' => $condition,
						'term'     => $item,
						'template' => isset( $rule['template'] ) ? $rule['template'] : 0,
					);
			}

			$type     = isset( $rule['type'] ) ? $rule['type'] : '';
			$template = isset( $rule['template'] ) ? absint( $rule['template'] ) : 0;

			if ( ! $template || ! aimg_get_template( $template ) ) {
				continue;
			}

			if ( 'author' === $type ) {
				$author = isset( $rule['author'] ) ? absint( $rule['author'] ) : 0;

				if ( $author && get_userdata( $author ) ) {
					$clean[] = array(
						'type'     => 'author',
						'author'   => $author,
						'template' => $template,
					);
				}
			} elseif ( 'term' === $type ) {
				$taxonomy = isset( $rule['taxonomy'] ) ? sanitize_key( $rule['taxonomy'] ) : '';
				$term     = isset( $rule['term'] ) ? absint( $rule['term'] ) : 0;

				if ( isset( $taxonomies[ $taxonomy ] ) && $term && term_exists( $term, $taxonomy ) ) {
					$clean[] = array(
						'type'     => 'term',
						'taxonomy' => $taxonomy,
						'term'     => $term,
						'template' => $template,
					);
				}
			}
		}

		return $clean;
	}

	/**
	 * Save settings sent by the settings app.
	 *
	 * Empty API key fields keep the saved key; `remove_{id}` clears it. Settings the app
	 * does not show are kept.
	 *
	 * @param array $values Values from the settings app.
	 *
	 * @since 1.9.0
	 * @return array The saved settings.
	 */
	public static function save( $values ) {
		$input = array_merge( (array) get_option( 'aimg_settings', array() ), (array) $values );

		foreach ( self::secret_ids() as $id ) {
			$input[ $id . '_form' ] = '1';
			$input[ $id ]           = isset( $values[ $id ] ) ? (string) $values[ $id ] : '';
		}

		foreach ( self::schema()['fields'] as $field ) {
			if ( 'toggle' === $field['type'] ) {
				$input[ $field['id'] ] = empty( $input[ $field['id'] ] ) || 'no' === $input[ $field['id'] ] ? 'no' : 'yes';
			}
		}

		$clean = self::sanitize_settings( $input );
		update_option( 'aimg_settings', $clean );

		return $clean;
	}

	/**
	 * State of each API key field: saved or not, its last characters, defined as a constant.
	 *
	 * @since 1.9.0
	 * @return array
	 */
	public static function secrets() {
		$secrets = array();

		foreach ( self::schema()['fields'] as $field ) {
			if ( 'secret' !== $field['type'] ) {
				continue;
			}

			$constant    = $field['constant'];
			$is_constant = $constant && defined( $constant ) && constant( $constant );
			$value       = $is_constant ? (string) constant( $constant ) : (string) aimg_get_settings( $field['id'], '' );

			$secrets[ $field['id'] ] = array(
				'saved'    => '' !== $value,
				'masked'   => '' !== $value ? str_repeat( '•', 8 ) . substr( $value, -4 ) : '',
				'constant' => (bool) $is_constant,
			);
		}

		return $secrets;
	}

	/**
	 * IDs of the API key fields.
	 *
	 * @since 1.9.0
	 * @return string[]
	 */
	private static function secret_ids() {
		return wp_list_pluck(
			array_filter(
				self::schema()['fields'],
				function ( $field ) {
					return 'secret' === $field['type'];
				}
			),
			'id'
		);
	}

	/**
	 * An API key field.
	 *
	 * @param string $id          Setting key.
	 * @param string $tab         Tab ID.
	 * @param string $label       Label.
	 * @param string $constant    PHP constant that can hold the key instead.
	 * @param string $signup_url  Where to get a key.
	 * @param string $service     Service name.
	 * @param string $placeholder Placeholder while no key is saved.
	 * @param string $test        Stock library to test the key against, if any.
	 *
	 * @return array
	 */
	private static function secret_field( $id, $tab, $label, $constant, $signup_url, $service, $placeholder = '', $test = '' ) {
		return array(
			'id'          => $id,
			'tab'         => $tab,
			'type'        => 'secret',
			'label'       => $label,
			'constant'    => $constant,
			'signupUrl'   => esc_url_raw( $signup_url ),
			'service'     => $service,
			'placeholder' => $placeholder,
			'test'        => $test,
		);
	}

	/**
	 * Clean the post type settings: { type: { enabled: yes|no, method: '' or a method, template: ID } }.
	 *
	 * @param array $input Submitted post type settings.
	 *
	 * @return array
	 */
	private static function sanitize_post_types( $input ) {
		$clean = array();

		foreach ( array_keys( Generator::get_post_types() ) as $post_type ) {
			$rule     = isset( $input[ $post_type ] ) && is_array( $input[ $post_type ] ) ? $input[ $post_type ] : array();
			$enabled  = isset( $rule['enabled'] ) ? $rule['enabled'] : false;
			$method   = isset( $rule['method'] ) ? sanitize_key( $rule['method'] ) : '';
			$template = isset( $rule['template'] ) ? absint( $rule['template'] ) : 0;

			$clean[ $post_type ] = array(
				'enabled'  => true === $enabled || 'yes' === $enabled || '1' === (string) $enabled ? 'yes' : 'no',
				'method'   => isset( Generator::get_methods()[ $method ] ) ? $method : '',
				'template' => $template && aimg_get_template( $template ) ? $template : 0,
			);
		}

		return $clean;
	}

	/**
	 * Options as a list of { value, label }.
	 *
	 * @param array $options Options as value => label.
	 *
	 * @return array[]
	 */
	private static function options( $options ) {
		$list = array();

		foreach ( $options as $value => $label ) {
			$list[] = array(
				'value' => (string) $value,
				'label' => (string) $label,
			);
		}

		return $list;
	}

	/**
	 * Supported image generation models.
	 *
	 * @since 1.4.3
	 * @since 1.6.0 Lists the OpenAI provider's models.
	 * @return array
	 */
	public static function get_models() {
		return ( new OpenAI() )->get_models();
	}

	/**
	 * Key and model fields for providers other plugins add with `aimg_providers`. The key is
	 * saved as `{id}_key` (or the `AIMG_{ID}_KEY` constant), the model as `{id}_model`.
	 *
	 * @since 2.0.0
	 * @return array[]
	 */
	private static function extra_provider_fields() {
		$fields = array();

		foreach ( self::extra_providers() as $id => $provider ) {
			$key_url  = method_exists( $provider, 'get_key_url' ) ? (string) $provider->get_key_url() : '';
			$fields[] = array_merge(
				self::secret_field(
					$id . '_key',
					'ai',
					/* translators: %s: AI service name */
					sprintf( __( '%s API key', 'artificial-image-generator' ), $provider->get_label() ),
					'AIMG_' . strtoupper( $id ) . '_KEY',
					$key_url,
					$provider->get_label()
				),
				array( 'show_if' => array( 'ai_provider' => array( $id ) ) )
			);
			$fields[] = array(
				'id'      => $id . '_model',
				'tab'     => 'ai',
				'type'    => 'select',
				'label'   => __( 'Image model', 'artificial-image-generator' ),
				'options' => $provider->get_models(),
				'show_if' => array( 'ai_provider' => array( $id ) ),
			);
		}

		return $fields;
	}

	/**
	 * Providers other than the two built in.
	 *
	 * @return ProviderInterface[]
	 */
	private static function extra_providers() {
		return array_diff_key( ProviderRegistry::all(), array_flip( array( 'openai', 'gemini' ) ) );
	}

	/**
	 * AI services, as ID => label.
	 *
	 * @since 1.9.3
	 * @return array
	 */
	public static function get_providers() {
		return array_map(
			function ( $provider ) {
				return $provider->get_label();
			},
			ProviderRegistry::all()
		);
	}

	/**
	 * Image shapes, as key => label.
	 *
	 * @since 1.6.0
	 * @return array
	 */
	public static function get_sizes() {
		return array(
			'square'    => __( 'Square', 'artificial-image-generator' ),
			'landscape' => __( 'Landscape', 'artificial-image-generator' ),
			'portrait'  => __( 'Portrait', 'artificial-image-generator' ),
		);
	}

	/**
	 * Image qualities, as key => label.
	 *
	 * @since 1.6.0
	 * @return array
	 */
	public static function get_qualities() {
		return array(
			'auto'   => __( 'Automatic', 'artificial-image-generator' ),
			'low'    => __( 'Low (cheapest)', 'artificial-image-generator' ),
			'medium' => __( 'Medium', 'artificial-image-generator' ),
			'high'   => __( 'High', 'artificial-image-generator' ),
			'xhigh'  => __( 'Extra high', 'artificial-image-generator' ),
			'max'    => __( 'Maximum (most expensive)', 'artificial-image-generator' ),
		);
	}

	/**
	 * Sanitize settings.
	 *
	 * @param array $settings Settings to sanitize.
	 *
	 * @since 1.0.0
	 * @return array
	 */
	public static function sanitize_settings( $settings ) {
		$sanitized_settings = array();

		$sanitized_settings['default_bg_color']   = isset( $settings['default_bg_color'] ) ? sanitize_text_field( $settings['default_bg_color'] ) : '';
		$sanitized_settings['default_text_color'] = isset( $settings['default_text_color'] ) ? sanitize_text_field( $settings['default_text_color'] ) : '';

		// The value decides, not merely its presence, so saving the option back programmatically cannot flip a 'no' to 'yes'.
		$sanitized_settings['is_post_thumbnail'] = aimg_sanitize_checkbox( isset( $settings['is_post_thumbnail'] ) ? $settings['is_post_thumbnail'] : '' );
		$sanitized_settings['is_page_thumbnail'] = aimg_sanitize_checkbox( isset( $settings['is_page_thumbnail'] ) ? $settings['is_page_thumbnail'] : '' );
		$sanitized_settings['remove_data']       = aimg_sanitize_checkbox( isset( $settings['remove_data'] ) ? $settings['remove_data'] : '' );

		// If the constant is defined, never persist a key here.
		if ( defined( 'AIMG_API_KEY' ) && AIMG_API_KEY ) {
			$sanitized_settings['api_key'] = '';
		} else {
			$sanitized_settings['api_key'] = isset( $settings['api_key'] ) ? trim( sanitize_text_field( $settings['api_key'] ) ) : '';

			// The form never shows the saved key, so an empty field there means "keep it".
			if ( ! empty( $settings['remove_api_key'] ) ) {
				$sanitized_settings['api_key'] = '';
			} elseif ( ! empty( $settings['api_key_form'] ) && '' === $sanitized_settings['api_key'] ) {
				$sanitized_settings['api_key'] = (string) aimg_get_settings( 'api_key', '' );
			}
		}

		$model                           = isset( $settings['api_model'] ) ? sanitize_text_field( $settings['api_model'] ) : '';
		$sanitized_settings['api_model'] = array_key_exists( $model, self::get_models() ) ? $model : ( new OpenAI() )->get_default_model();

		$provider                          = isset( $settings['ai_provider'] ) ? sanitize_key( $settings['ai_provider'] ) : '';
		$sanitized_settings['ai_provider'] = array_key_exists( $provider, self::get_providers() ) ? $provider : 'openai';

		$gemini                             = new Gemini();
		$model                              = isset( $settings['gemini_model'] ) ? sanitize_text_field( $settings['gemini_model'] ) : '';
		$sanitized_settings['gemini_model'] = array_key_exists( $model, $gemini->get_models() ) ? $model : $gemini->get_default_model();

		$access                          = isset( $settings['ai_access'] ) ? sanitize_key( $settings['ai_access'] ) : '';
		$sanitized_settings['ai_access'] = array_key_exists( $access, aimg_get_ai_access_levels() ) ? $access : 'authors';

		$sanitized_settings['ai_hourly_limit'] = isset( $settings['ai_hourly_limit'] ) && '' !== $settings['ai_hourly_limit'] ? absint( $settings['ai_hourly_limit'] ) : 20;

		$choices = array(
			'generation_method' => array( array_keys( Generator::get_methods() ), Generator::METHOD_TEMPLATE ),
			'auto_ai_size'      => array( array_keys( self::get_sizes() ), 'landscape' ),
			'ai_size'           => array( array_keys( self::get_sizes() ), 'square' ),
			'ai_quality'        => array( array_keys( self::get_qualities() ), 'auto' ),
			'ai_style'          => array( array_keys( PromptBuilder::get_styles() ), 'photo' ),
		);

		foreach ( $choices as $key => $choice ) {
			$value                      = isset( $settings[ $key ] ) ? sanitize_key( $settings[ $key ] ) : '';
			$sanitized_settings[ $key ] = in_array( $value, $choice[0], true ) ? $value : $choice[1];
		}

		$template_id                               = isset( $settings['default_template_id'] ) ? absint( $settings['default_template_id'] ) : 0;
		$sanitized_settings['default_template_id'] = $template_id && aimg_get_template( $template_id ) ? $template_id : 0;

		// Saved once the post types field is used; until then the 1.x post/page settings above decide.
		if ( isset( $settings['auto_post_types'] ) && is_array( $settings['auto_post_types'] ) ) {
			$sanitized_settings['auto_post_types'] = self::sanitize_post_types( $settings['auto_post_types'] );

			// Kept in step for downgrades to versions that only know these two.
			foreach ( array(
				'post' => 'is_post_thumbnail',
				'page' => 'is_page_thumbnail',
			) as $post_type => $key ) {
				if ( isset( $sanitized_settings['auto_post_types'][ $post_type ] ) ) {
					$sanitized_settings[ $key ] = $sanitized_settings['auto_post_types'][ $post_type ]['enabled'];
				}
			}
		}

		if ( isset( $settings['template_rules'] ) ) {
			$sanitized_settings['template_rules'] = self::sanitize_template_rules( $settings['template_rules'] );
		}

		$sanitized_settings['ai_prompt_template'] = isset( $settings['ai_prompt_template'] ) ? sanitize_textarea_field( $settings['ai_prompt_template'] ) : '';
		$sanitized_settings['ai_negative_prompt'] = isset( $settings['ai_negative_prompt'] ) ? sanitize_textarea_field( $settings['ai_negative_prompt'] ) : PromptBuilder::get_default_negative();

		foreach ( self::extra_providers() as $id => $extra ) {
			$model                                = isset( $settings[ $id . '_model' ] ) ? sanitize_text_field( $settings[ $id . '_model' ] ) : '';
			$sanitized_settings[ $id . '_model' ] = array_key_exists( $model, $extra->get_models() ) ? $model : $extra->get_default_model();
		}

		foreach ( array_merge( array( 'gemini' ), array_keys( self::extra_providers() ), array_keys( StockRegistry::all() ) ) as $id ) {
			$key = $id . '_key';

			if ( defined( 'AIMG_' . strtoupper( $key ) ) && constant( 'AIMG_' . strtoupper( $key ) ) ) {
				$sanitized_settings[ $key ] = '';
				continue;
			}

			$sanitized_settings[ $key ] = isset( $settings[ $key ] ) ? trim( sanitize_text_field( $settings[ $key ] ) ) : '';

			if ( ! empty( $settings[ 'remove_' . $key ] ) ) {
				$sanitized_settings[ $key ] = '';
			} elseif ( '' === $sanitized_settings[ $key ] && ( ! empty( $settings[ $key . '_form' ] ) || ! isset( $settings[ $key ] ) ) ) {
				$sanitized_settings[ $key ] = (string) aimg_get_settings( $key, '' );
			}
		}

		foreach ( array( 'image_filename_pattern', 'image_title_pattern' ) as $key ) {
			$sanitized_settings[ $key ] = isset( $settings[ $key ] ) ? sanitize_text_field( $settings[ $key ] ) : '';
		}

		foreach ( array( 'social_images', 'woo_category_images' ) as $key ) {
			$sanitized_settings[ $key ] = aimg_sanitize_checkbox( isset( $settings[ $key ] ) ? $settings[ $key ] : '' );
		}

		foreach ( array( 'social_template', 'archive_template' ) as $key ) {
			$template_id                = isset( $settings[ $key ] ) ? absint( $settings[ $key ] ) : 0;
			$sanitized_settings[ $key ] = $template_id && aimg_get_template( $template_id ) ? $template_id : 0;
		}

		$sanitized_settings['watermark_text']  = isset( $settings['watermark_text'] ) ? sanitize_text_field( $settings['watermark_text'] ) : '';
		$sanitized_settings['watermark_color'] = Schema::color( isset( $settings['watermark_color'] ) ? $settings['watermark_color'] : '' );
		$sanitized_settings['watermark_logo']  = isset( $settings['watermark_logo'] ) && wp_attachment_is_image( absint( $settings['watermark_logo'] ) ) ? absint( $settings['watermark_logo'] ) : 0;

		foreach ( array(
			'optimise_quality'  => array( 1, 82 ),
			'watermark_size'    => array( 5, 25 ),
			'watermark_opacity' => array( 5, 70 ),
		) as $key => $range ) {
			$value                      = isset( $settings[ $key ] ) && is_numeric( $settings[ $key ] ) ? $settings[ $key ] : $range[1];
			$sanitized_settings[ $key ] = (int) Schema::number( $value, $range[0], 100 );
		}

		$stock_choices = array(
			'optimise_format'    => array( array( 'webp', 'avif' ), 'webp' ),
			'watermark_type'     => array( array( '', 'text', 'logo' ), '' ),
			'watermark_position' => array( aimg_get_overlay_positions(), 'bottom-right' ),
			'stock_provider'     => array( array_merge( array( '' ), array_keys( StockRegistry::all() ) ), '' ),
			'stock_orientation'  => array( array_keys( StockRegistry::orientations() ), 'landscape' ),
			'stock_size'         => array( array_keys( StockRegistry::sizes() ), 'large' ),
		);

		foreach ( $stock_choices as $key => $choice ) {
			$value                      = isset( $settings[ $key ] ) ? sanitize_key( $settings[ $key ] ) : '';
			$sanitized_settings[ $key ] = in_array( $value, $choice[0], true ) ? $value : $choice[1];
		}

		// On by default: only a full settings save (which always sends stock_size) can turn it off by leaving it out.
		if ( isset( $settings['stock_attribution'] ) ) {
			$sanitized_settings['stock_attribution'] = aimg_sanitize_checkbox( $settings['stock_attribution'] );
		} else {
			$sanitized_settings['stock_attribution'] = isset( $settings['stock_size'] ) ? 'no' : 'yes';
		}

		/**
		 * Filter the sanitized plugin settings, e.g. to keep settings an add-on adds to the form.
		 *
		 * @param array $sanitized_settings Sanitized settings.
		 * @param array $settings           Submitted settings.
		 *
		 * @since 1.8.0
		 */
		return (array) apply_filters( 'aimg_sanitize_settings', $sanitized_settings, (array) $settings );
	}
}
