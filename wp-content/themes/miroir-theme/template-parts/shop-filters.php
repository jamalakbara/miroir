<?php
/**
 * Category and featured menus for the sidebar or mobile listing controls.
 */

defined( 'ABSPATH' ) || exit;

$groups = array(
	miroir_filter_group( 'plp-categories', miroir_text( 'shop_title' ), array( 'bottoms', 'dress', 'outerwear', 'tops' ) ),
	miroir_filter_group(
		'plp-featured',
		miroir_text( 'filter_featured' ),
		array(
			'new-collection' => __( 'new arrivals', 'miroir' ),
			'best-seller'    => __( 'best sellers', 'miroir' ),
			'at-the-studio'  => __( 'by miroir collection', 'miroir' ),
		)
	),
);
$groups = array_filter(
	$groups,
	function ( $group ) {
		return ! empty( $group['items'] );
	}
);
$mobile = ! empty( $args['mobile'] );
if ( $mobile && ! $groups ) {
	return;
}
?>
<?php if ( $mobile ) : ?>
	<details class="plp__dd plp__dd--categories" data-dd="categories">
		<summary class="plp__dd-trigger"><span><?php esc_html_e( 'Categories', 'miroir' ); ?></span><?php echo miroir_icon( 'chevron-down', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></summary>
		<div class="plp__dd-panel">
<?php else : ?>
	<aside class="plp__filters" aria-label="<?php esc_attr_e( 'Filter products', 'miroir' ); ?>">
<?php endif; ?>
	<?php foreach ( $groups as $group ) : ?>
		<nav class="filter-group" aria-label="<?php echo esc_attr( $group['title'] ); ?>">
			<p class="filter-group__title"><?php echo esc_html( $group['title'] ); ?></p>
			<ul class="filter-group__items filter-group__items--indent">
				<?php foreach ( $group['items'] as $item ) : ?>
					<li><a href="<?php echo esc_url( $item['url'] ); ?>"<?php echo $item['current'] ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $item['label'] ); ?></a></li>
				<?php endforeach; ?>
			</ul>
		</nav>
	<?php endforeach; ?>
<?php if ( $mobile ) : ?>
		</div>
	</details>
<?php else : ?>
	</aside>
<?php endif; ?>
