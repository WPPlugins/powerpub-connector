<?php
namespace PowerPubConnector;

defined( 'ABSPATH' ) || exit;

/** Place native discussion before the footer only for managed public articles. */
function is_managed_article( int $post_id ): bool {
return 'post' === get_post_type( $post_id ) &&
(bool) get_post_meta( $post_id, '_powerpub_site_id', true ) &&
(bool) get_post_meta( $post_id, '_powerpub_installation', true );
}

add_filter( 'comments_open', function ( bool $open, int $post_id ): bool {
return is_managed_article( $post_id ) && 'publish' === get_post_status( $post_id ) ? true : $open;
}, 20, 2 );
add_filter( 'pings_open', function ( bool $open, int $post_id ): bool {
return is_managed_article( $post_id ) ? false : $open;
}, 20, 2 );
add_filter( 'comments_template', function ( string $template ): string {
return ! is_admin() && is_managed_article( (int) get_queried_object_id() ) ? dirname( __DIR__ ) . '/templates/no-comments.php' : $template;
}, 20 );
add_filter( 'render_block', function ( string $content, array $block ): string {
return ! is_admin() && ( $block['blockName'] ?? '' ) === 'core/comments' &&
is_managed_article( (int) get_the_ID() ) ? '' : $content;
}, 20, 2 );

/** Use WordPress's moderation, escaping and form handling; never store comments here. */
function footer_comments(): string {
static $rendered = false;
$post_id = (int) get_queried_object_id();
if ( $rendered || is_admin() || ! is_singular( 'post' ) || is_preview() || is_feed() ||
! is_managed_article( $post_id ) || 'publish' !== get_post_status( $post_id ) ||
post_password_required( $post_id ) ) {
return '';
}
$rendered = true;
ob_start();
echo '<section id="comments" class="comments-area powerpub-comments" aria-label="' . esc_attr__( 'Comments', 'powerpub-connector' ) . '">';
// comments_template prepares the standard approved-comment query, pagination,
// current visitor's pending comments, and the post globals for the native form.
comments_template( '/comments.php' );
echo '</section>';
return (string) ob_get_clean();
}

// Use a dedicated native template here, while suppressing the theme's original
// comments location above. The guard prevents duplication if both hooks run.
add_filter( 'comments_template', function ( string $template ): string {
return ! empty( $GLOBALS['powerpub_footer_comments'] ) ?
dirname( __DIR__ ) . '/templates/footer-comments.php' : $template;
}, 30 );

function render_footer_comments(): string {
$GLOBALS['powerpub_footer_comments'] = true;
try {
return footer_comments();
} finally {
unset( $GLOBALS['powerpub_footer_comments'] );
}
}

add_action( 'get_footer', function (): void {
echo render_footer_comments(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Native WordPress template output.
}, 5 );
add_filter( 'render_block', function ( string $content, array $block ): string {
if ( ( $block['blockName'] ?? '' ) === 'core/template-part' &&
( $block['attrs']['slug'] ?? '' ) === 'footer' ) {
return render_footer_comments() . $content;
}
return $content;
}, 30, 2 );
