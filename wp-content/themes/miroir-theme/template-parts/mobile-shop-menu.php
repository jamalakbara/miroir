<?php
/** Shop category disclosure in the mobile drawer. */

defined( 'ABSPATH' ) || exit;
?>
<details class="panel-shop">
	<summary tabindex="0">
		<?php echo esc_html( $args['label'] ); ?>
		<?php echo miroir_icon( 'chevron-down', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static icon. ?>
	</summary>
	<div class="panel-shop__links">
		<a href="<?php echo esc_url( $args['url'] ); ?>"<?php echo is_shop() ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'View all', 'miroir' ); ?></a>
		<?php foreach ( $args['groups'] as $group ) : ?>
			<div role="group" aria-label="<?php echo esc_attr( $group['title'] ); ?>">
				<p class="panel-shop__title"><?php echo esc_html( $group['title'] ); ?></p>
				<ul>
					<?php foreach ( $group['items'] as $item ) : ?>
						<li><a href="<?php echo esc_url( $item['url'] ); ?>"<?php echo $item['current'] ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $item['label'] ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endforeach; ?>
	</div>
</details>
