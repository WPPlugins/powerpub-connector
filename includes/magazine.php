<?php
namespace PowerPubConnector;
defined( 'ABSPATH' ) || exit;

// A local, non-tracking enhancement. Never insert scripts into post content,
// where WordPress sanitization could strip them or change the article itself.
add_action( 'wp_enqueue_scripts', function (): void {
  if ( ! is_singular() ) { return; }
  $post = get_queried_object();
  if ( ! ( $post instanceof \WP_Post ) ) { return; }
  $template = false !== strpos( $post->post_content, 'pp-intake-template' );
  if ( $template ) {
    wp_enqueue_style( 'powerpub-article-templates', plugins_url( 'assets/article-templates.css', dirname( __DIR__ ) . '/powerpub-connector.php' ), array(), VERSION );
  }
  if ( ! $template && false === strpos( $post->post_content, 'pp-template-magazine' ) ) { return; }
  wp_enqueue_script(
    'powerpub-magazine-reader',
    plugins_url( 'assets/magazine-reader.js', dirname( __DIR__ ) . '/powerpub-connector.php' ),
    array(),
    VERSION . '-magazine-1',
    true
  );
} );
