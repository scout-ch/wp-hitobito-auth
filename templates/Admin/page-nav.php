<?php
/**
 * Navigation between the plugin's admin pages, with a link to the documentation site.
 *
 * Context:
 * - array  $context['items']    Each page's link: string 'label', string 'url', bool 'current'.
 * - string $context['docs_url'] The documentation site's home.
 *
 * @package AuthFlowSync_Oidc
 */

defined( 'ABSPATH' ) || exit;

/**
 * The template's values, as listed above.
 *
 * @var array{items: list<array{label: string, url: string, current: bool}>, docs_url: string} $context
 */
?>
<nav class="authflowsync--admin-nav" aria-label="<?php esc_attr_e( 'OpenID Connect Client pages', 'authflowsync-hitobito' ); ?>">
	<div class="authflowsync--admin-nav-pages">
		<?php foreach ( $context['items'] as $authflowsync_item ) : ?>
			<a href="<?php echo esc_url( $authflowsync_item['url'] ); ?>"<?php if ( $authflowsync_item['current'] ) : ?> class="current" aria-current="page"<?php endif; ?>><?php echo esc_html( $authflowsync_item['label'] ); ?></a>
		<?php endforeach; ?>
	</div>
	<a class="authflowsync--admin-nav-docs" href="<?php echo esc_url( $context['docs_url'] ); ?>" target="_blank" rel="noopener noreferrer">
		<span class="authflowsync--admin-nav-docs-text"><?php esc_html_e( 'Documentation', 'authflowsync-hitobito' ); ?></span>
		<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'authflowsync-hitobito' ); ?></span>
		<span class="dashicons dashicons-external" aria-hidden="true"></span>
	</a>
</nav>
