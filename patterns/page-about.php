<?php
/**
 * Title: About page
 * Slug: wpessential/page-about
 * Categories: wpessential-pages
 * Post Types: page
 * Block Types: core/post-content
 * Viewport Width: 1440
 *
 * @package WPEssential
 */

?>
<!-- wp:group {"tagName":"section","align":"full","className":"wpe-section wpe-section--sm wpe-page-hero wpe-center","backgroundColor":"surface-alt","layout":{"type":"constrained","contentSize":"760px"}} -->
<section class="wp-block-group alignfull wpe-section wpe-section--sm wpe-page-hero wpe-center has-surface-alt-background-color has-background"><!-- wp:paragraph {"className":"wpe-crumbs","fontSize":"small"} -->
<p class="wpe-crumbs has-small-font-size"><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Home', 'hi-wpessential' ); ?></a> / <?php esc_html_e( 'About', 'hi-wpessential' ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":1,"fontSize":"h1"} -->
<h1 class="wp-block-heading has-h-1-font-size"><?php esc_html_e( 'Meet the people behind the studio', 'hi-wpessential' ); ?></h1>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"is-style-wpe-lead"} -->
<p class="is-style-wpe-lead"><?php esc_html_e( 'We bring designers, writers and developers together under one roof.', 'hi-wpessential' ); ?></p>
<!-- /wp:paragraph --></section>
<!-- /wp:group -->

<!-- wp:pattern {"slug":"wpessential/about-story"} /-->

<!-- wp:pattern {"slug":"wpessential/values-grid"} /-->

<!-- wp:pattern {"slug":"wpessential/team"} /-->
