<?php
/**
 * Title: Blog hero
 * Slug: wpessential/blog-hero
 * Categories: wpessential-pages
 * Inserter: no
 *
 * @package WPEssential
 */

?>
<!-- wp:group {"tagName":"section","align":"full","className":"wpe-section wpe-section--sm wpe-page-hero","backgroundColor":"surface-alt","layout":{"type":"constrained","contentSize":"1200px"}} -->
<section class="wp-block-group alignfull wpe-section wpe-section--sm wpe-page-hero has-surface-alt-background-color has-background"><!-- wp:heading {"level":1} -->
<h1 class="wp-block-heading"><?php echo esc_html( __( 'Blog', 'hi-wpessential' ) ); ?></h1>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"is-style-wpe-lead"} -->
<p class="is-style-wpe-lead"><?php echo esc_html( __( 'News and stories from our team.', 'hi-wpessential' ) ); ?></p>
<!-- /wp:paragraph --></section>
<!-- /wp:group -->
