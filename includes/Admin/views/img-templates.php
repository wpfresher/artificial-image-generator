<?php
/**
 * Image templates: a React card grid (src/js/templates/).
 *
 * @since 1.0.0
 * @since 2.0.0 The list is a React app.
 * @package ArtificialImageGenerator\Admin\views
 */

use ArtificialImageGenerator\Admin\Admin;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.
?>
<div class="wrap aimg-page aimg-templates">
<div class="aimg-layout">
<div class="aimg-layout__main">
	<div class="aimg-page__header">
		<div>
			<h1 class="aimg-page__title"><?php esc_html_e( 'Image Templates', 'artificial-image-generator' ); ?></h1>
			<p class="aimg-page__subtitle"><?php esc_html_e( 'Designs for featured images. Each one is drawn with the post title, image and other details.', 'artificial-image-generator' ); ?></p>
		</div>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=image-generator&add' ) ); ?>" class="button button-primary aimg-page__action">
			<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php esc_html_e( 'Add New Template', 'artificial-image-generator' ); ?>
		</a>
	</div>
	<hr class="wp-header-end">

	<div id="aimg-templates">
		<p class="aimg-templates__loading"><?php esc_html_e( 'Loading templates…', 'artificial-image-generator' ); ?></p>
	</div>
</div>
<?php Admin::sidebar(); ?>
</div>
</div>
