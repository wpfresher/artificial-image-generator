<?php
/**
 * Sidebar of the plugin pages.
 *
 * @since 1.9.3
 * @package ArtificialImageGenerator\Admin\views
 */

use ArtificialImageGenerator\Admin\Admin;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

$aimg_links   = Admin::links( 'sidebar' );
$aimg_counts  = Admin::sidebar_counts();
$aimg_plugins = array(
	array( __( 'Forming Form Builder', 'artificial-image-generator' ), __( 'Contact forms built from native blocks in the block editor', 'artificial-image-generator' ), 'https://wordpress.org/plugins/forming-form-builder/' ),
	array( __( 'AI Content Writer', 'artificial-image-generator' ), __( 'Automatic Content Generator and Auto Poster', 'artificial-image-generator' ), 'https://wordpress.org/plugins/ai-content-writer/' ),
	array( __( 'Sokket – MCP Server', 'artificial-image-generator' ), __( 'Connect Claude, ChatGPT, Cursor & Any AI Agent to WordPress', 'artificial-image-generator' ), 'https://wordpress.org/plugins/sokket-site-connector-for-mcp/' ),
	array( __( 'Bloqra Blocks', 'artificial-image-generator' ), __( 'Gutenberg Blocks & Page Builder for Block Editor', 'artificial-image-generator' ), 'https://wordpress.org/plugins/bloqra/' ),
	array( __( 'UTM Manager', 'artificial-image-generator' ), __( 'Track UTM Parameters & Lead Sources', 'artificial-image-generator' ), 'https://wordpress.org/plugins/utm-manager/' ),
	array( __( 'Send Emails', 'artificial-image-generator' ), __( 'Newsletters, Automation & Email Marketing for WordPress', 'artificial-image-generator' ), 'https://wordpress.org/plugins/send-emails/' ),
	array( __( 'Bidra', 'artificial-image-generator' ), __( 'Auctions for WooCommerce', 'artificial-image-generator' ), 'https://wordpress.org/plugins/bidra-auctions-for-woocommerce/' ),
);
$aimg_pro     = array(
	__( 'Rating, Progress bar and Badge layers', 'artificial-image-generator' ),
	__( 'Review, sale, course, recipe and price tag designs', 'artificial-image-generator' ),
	__( 'WooCommerce price, sale and rating merge tags', 'artificial-image-generator' ),
	__( 'Priority support and updates', 'artificial-image-generator' ),
);
?>
<aside class="aimg-aside">
	<div class="aimg-aside__card aimg-aside__card--stats">
		<h3><span class="dashicons dashicons-chart-bar" aria-hidden="true"></span><?php esc_html_e( 'At a glance', 'artificial-image-generator' ); ?></h3>
		<ul class="aimg-aside__stats">
			<li>
				<strong><?php echo esc_html( number_format_i18n( $aimg_counts['templates'] ) ); ?></strong>
				<span><?php esc_html_e( 'Templates', 'artificial-image-generator' ); ?></span>
			</li>
			<li>
				<strong><?php echo esc_html( number_format_i18n( $aimg_counts['images'] ) ); ?></strong>
				<span><?php esc_html_e( 'Images made', 'artificial-image-generator' ); ?></span>
			</li>
			<li>
				<strong><?php echo esc_html( number_format_i18n( $aimg_counts['missing'] ) ); ?></strong>
				<span><?php esc_html_e( 'Posts without an image', 'artificial-image-generator' ); ?></span>
			</li>
		</ul>
		<?php if ( $aimg_counts['missing'] > 0 && current_user_can( apply_filters( 'aimg_bulk_capability', 'manage_options' ) ) ) : ?>
			<a class="aimg-aside__more" href="<?php echo esc_url( admin_url( 'admin.php?page=aimg-bulk' ) ); ?>"><?php esc_html_e( 'Fill them with Bulk Generate', 'artificial-image-generator' ); ?> &rarr;</a>
		<?php endif; ?>
	</div>

	<?php if ( ! defined( 'AIMG_PRO_VERSION' ) ) : ?>
		<div class="aimg-aside__card aimg-aside__card--pro">
			<span class="aimg-aside__badge"><span class="dashicons dashicons-star-filled" aria-hidden="true"></span><?php esc_html_e( 'Go Pro', 'artificial-image-generator' ); ?></span>
			<h3><?php esc_html_e( 'Make richer images in fewer clicks', 'artificial-image-generator' ); ?></h3>
			<p><?php esc_html_e( 'Image Generator Pro adds premium layers and ready-made designs to the Template Studio.', 'artificial-image-generator' ); ?></p>
			<ul class="aimg-aside__list">
				<?php foreach ( $aimg_pro as $aimg_feature ) : ?>
					<li><span class="dashicons dashicons-yes" aria-hidden="true"></span><?php echo esc_html( $aimg_feature ); ?></li>
				<?php endforeach; ?>
			</ul>
			<a class="button button-primary aimg-aside__button" href="<?php echo esc_url( $aimg_links['pro'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Upgrade to Pro', 'artificial-image-generator' ); ?></a>
		</div>
	<?php endif; ?>

	<div class="aimg-aside__card">
		<h3><span class="dashicons dashicons-sos" aria-hidden="true"></span><?php esc_html_e( 'Support & Documentation', 'artificial-image-generator' ); ?></h3>
		<p><?php esc_html_e( 'Have a question or run into an issue? Browse the docs or reach out. We are happy to help.', 'artificial-image-generator' ); ?></p>
		<div class="aimg-aside__links">
			<a href="<?php echo esc_url( $aimg_links['docs'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Read the docs', 'artificial-image-generator' ); ?> &rarr;</a>
			<a href="<?php echo esc_url( $aimg_links['support'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get support', 'artificial-image-generator' ); ?> &rarr;</a>
			<a href="<?php echo esc_url( $aimg_links['review'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Leave a review', 'artificial-image-generator' ); ?> &rarr;</a>
		</div>
	</div>

	<div class="aimg-aside__card">
		<h3><span class="dashicons dashicons-admin-plugins" aria-hidden="true"></span><?php esc_html_e( 'Popular plugins you may like', 'artificial-image-generator' ); ?></h3>
		<ul class="aimg-aside__plugins">
			<?php foreach ( $aimg_plugins as $aimg_plugin ) : ?>
				<li>
					<a href="<?php echo esc_url( $aimg_plugin[2] ); ?>" target="_blank" rel="noopener noreferrer">
						<strong><?php echo esc_html( $aimg_plugin[0] ); ?></strong>
						<span><?php echo esc_html( $aimg_plugin[1] ); ?></span>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>
</aside>
