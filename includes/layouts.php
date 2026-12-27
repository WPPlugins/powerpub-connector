<?php
namespace PowerPubConnector;
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Template positions are never fabricated by narrowing the article column. */
function ad_layout_positions(): array {
  $known = array( 'inline', 'below_title', 'article_end', 'bottom_anchor', 'transition',
    'above_title', 'above_navigation', 'left_rail', 'right_rail' );
  return array_values( array_intersect( $known, (array) apply_filters(
    'powerpub_connector_layout_positions',
    array( 'inline', 'below_title', 'article_end', 'bottom_anchor', 'transition' )
  ) ) );
}

/** Public configuration only; no executable markup, scripts or credentials. */
function validate_ad_layout( $input ) {
  if ( is_string( $input ) ) {
    if ( strlen( $input ) > 500000 ) { return failure( __( 'Ad layout is too large.', 'powerpub-connector' ), 400 ); }
    $input = json_decode( $input, true );
  }
  if ( ! is_array( $input ) || 1 !== ( $input['version'] ?? null ) || ! is_bool( $input['enabled'] ?? null ) ||
    ! is_array( $input['slots'] ?? null ) || count( $input['slots'] ) > 12 ||
    ! is_array( $input['creatives'] ?? null ) || count( $input['creatives'] ) > 72 ) {
    return failure( __( 'Ad layout has invalid settings.', 'powerpub-connector' ), 400 );
  }
  $formats = array(
    'banner' => array( 'inline' ), 'native' => array( 'inline' ),
    'outstream' => array( 'inline' ), 'docked_video' => array( 'inline' ),
    'sticky_sidebar' => array( 'left_rail', 'right_rail' ), 'half_page' => array( 'left_rail', 'right_rail' ),
    'bottom_anchor' => array( 'bottom_anchor' ), 'interstitial' => array( 'transition' ),
    'leaderboard' => array( 'below_title', 'above_title', 'above_navigation' ),
    'recommendations' => array( 'article_end' ),
  );
  $ids = array();
  $overlays = array();
  $slot_fields = array( 'id', 'format', 'placement', 'provider', 'creativeIds', 'device', 'afterBlock', 'size', 'sticky', 'enabled', 'sessionCap', 'videoUrl' );
  foreach ( $input['slots'] as $slot ) {
    if ( ! is_array( $slot ) || ! is_string( $slot['id'] ?? null ) || ! is_string( $slot['format'] ?? null ) ||
      ! is_string( $slot['placement'] ?? null ) || ! is_string( $slot['videoUrl'] ?? null ) ||
      array_diff( array_keys( $slot ), $slot_fields ) ||
      ( isset( $slot['afterBlock'] ) && ( ! is_string( $slot['afterBlock'] ) || ! preg_match( '/^[a-f0-9]{8}-[1-9][0-9]*$/D', $slot['afterBlock'] ) ) ) ||
      ! preg_match( '/^[a-zA-Z0-9_-]{8,64}$/D', $slot['id'] ?? '' ) ||
      isset( $ids[ $slot['id'] ] ) || 'local' !== ( $slot['provider'] ?? '' ) ||
      ! in_array( $slot['placement'] ?? '', $formats[ $slot['format'] ?? '' ] ?? array(), true ) ||
      ! in_array( $slot['device'] ?? '', array( 'all', 'desktop', 'mobile' ), true ) ||
      ! in_array( $slot['size'] ?? '', array( 'fluid', '300x250', '300x600' ), true ) ||
      ! is_bool( $slot['enabled'] ?? null ) || ! is_bool( $slot['sticky'] ?? null ) ||
      ! is_array( $slot['creativeIds'] ?? null ) || count( $slot['creativeIds'] ) > ( 'recommendations' === $slot['format'] ? 6 : 1 ) ||
      ! is_int( $slot['sessionCap'] ?? null ) || $slot['sessionCap'] < 1 || $slot['sessionCap'] > 5 ) {
      return failure( __( 'Ad slot has incompatible settings.', 'powerpub-connector' ), 400 );
    }
    if ( in_array( $slot['format'], array( 'sticky_sidebar', 'half_page' ), true ) &&
      ( 'desktop' !== $slot['device'] || ( 'half_page' === $slot['format'] && '300x600' !== $slot['size'] ) ) ) {
      return failure( __( 'Rail ads require a compatible desktop rail.', 'powerpub-connector' ), 400 );
    }
    foreach ( $slot['creativeIds'] as $id ) {
      if ( ! is_string( $id ) || ! preg_match( '/^[a-f0-9-]{36}$/iD', $id ) ) { return failure( __( 'Invalid creative identifier.', 'powerpub-connector' ), 400 ); }
    }
    if ( ! empty( $slot['enabled'] ) && ! in_array( $slot['placement'], ad_layout_positions(), true ) ) {
      return failure( __( 'The theme no longer exposes a selected ad position.', 'powerpub-connector' ), 409 );
    }
    if ( in_array( $slot['format'], array( 'bottom_anchor', 'docked_video', 'interstitial' ), true ) && $slot['enabled'] ) {
      if ( isset( $overlays[ $slot['format'] ] ) ) { return failure( __( 'Only one overlay of each kind is allowed.', 'powerpub-connector' ), 400 ); }
      $overlays[ $slot['format'] ] = true;
    }
    if ( ! empty( $slot['videoUrl'] ) && ! preg_match( '~^https://[^/@\s]+/[^#]*\.(mp4|webm)(\?[^#]*)?$~iD', $slot['videoUrl'] ) ) {
      return failure( __( 'Choose an HTTPS MP4 or WebM video.', 'powerpub-connector' ), 400 );
    }
    $ids[ $slot['id'] ] = true;
  }
  // The DOM renderer accepts text and checked URLs/styles only. Still strip all
  // unknown creative fields so this public manifest cannot disclose private data.
  $creatives = array();
  $fields = array( 'id', 'name', 'title', 'description', 'text', 'ctaLabel', 'disclosureType', 'imageUrl', 'imageAlt', 'destinationUrl' );
  foreach ( $input['creatives'] as $creative ) {
    if ( ! is_array( $creative ) || ! is_string( $creative['id'] ?? null ) || ! preg_match( '/^[a-f0-9-]{36}$/iD', $creative['id'] ) ) { return failure( __( 'Invalid ad creative.', 'powerpub-connector' ), 400 ); }
    $clean = array();
    foreach ( $fields as $field ) {
      $clean[ $field ] = is_string( $creative[ $field ] ?? null ) ? substr( $creative[ $field ], 0, 4000 ) : '';
    }
    $clean['style'] = array_intersect_key( (array) ( $creative['style'] ?? array() ),
      array_flip( array( 'backgroundColor', 'color', 'borderColor', 'textAlign', 'padding', 'borderRadius', 'maxWidth' ) ) );
    $creatives[] = $clean;
  }
  return array( 'version' => 1, 'enabled' => $input['enabled'], 'slots' => $input['slots'], 'creatives' => $creatives );
}

add_action( 'init', function (): void {
  register_post_meta( 'post', '_powerpub_ad_layout', array(
    'type' => 'string', 'single' => true, 'default' => '',
    'show_in_rest' => array( 'schema' => array( 'type' => 'string', 'context' => array( 'edit' ), 'maxLength' => 500000 ) ),
    'auth_callback' => function ( $allowed, $key, $post_id ) { return current_user_can( 'edit_post', $post_id ); },
    'sanitize_callback' => function ( $input ) {
      $value = validate_ad_layout( $input );
      return is_wp_error( $value ) ? '' : wp_json_encode( $value );
    },
  ) );
} );
add_filter( 'rest_pre_insert_post', function ( $post, $request ) {
  $meta = $request->get_param( 'meta' );
  if ( is_array( $meta ) && array_key_exists( '_powerpub_ad_layout', $meta ) ) {
    $layout = validate_ad_layout( $meta['_powerpub_ad_layout'] );
    if ( is_wp_error( $layout ) ) { return $layout; }
  }
  return $post;
}, 10, 2 );

function saved_ad_layout(): ?array {
  $input = get_post_meta( get_queried_object_id(), '_powerpub_ad_layout', true );
  $layout = is_string( $input ) && '' !== $input ? json_decode( $input, true ) : null;
  return is_array( $layout ) && 1 === ( $layout['version'] ?? null ) && ! empty( $layout['enabled'] ) ? $layout : null;
}

/** Themes call this only at real, tested template boundaries/rails. */
add_action( 'powerpub_connector_layout_slot', function ( string $position ): void {
  if ( ! ads_allowed() || ! in_array( $position, ad_layout_positions(), true ) ) { return; }
  $layout = saved_ad_layout();
  if ( ! $layout ) { return; }
  foreach ( $layout['slots'] as $slot ) {
    if ( empty( $slot['enabled'] ) || $slot['placement'] !== $position || ! claim_ad_slot( 'layout:' . $slot['id'] ) ) { continue; }
    echo '<div class="pp-layout-slot" data-pp-layout-slot="' . esc_attr( $slot['id'] ) . '"></div>';
  }
} );

add_action( 'wp_enqueue_scripts', function (): void {
  if ( ! ads_allowed() ) { return; }
  $layout = saved_ad_layout();
  if ( ! $layout ) { return; }
  $value = settings();
  $ids = array_column( $layout['creatives'], 'id' );
  $layout['eligibilityUrl'] = add_query_arg( array(
    'articleSlug' => get_post_field( 'post_name', get_queried_object_id() ), 'ids' => implode( ',', $ids ),
  ), service_origin() . '/api/public/sites/' . rawurlencode( $value['site_domain'] ) . '/layout-eligible' );
  $layout['postId'] = (string) get_queried_object_id();
  $layout['consent'] = (bool) apply_filters( 'powerpub_connector_visitor_consent', true );
  $layout['eligibility'] = 'pending';
  wp_enqueue_style( 'powerpub-advanced-layout', plugins_url( '../assets/layout-v2.css', __FILE__ ), array(), VERSION );
  wp_enqueue_script( 'powerpub-advanced-layout', plugins_url( '../assets/layout-runtime.js', __FILE__ ), array(), VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
  wp_add_inline_script( 'powerpub-advanced-layout', 'window.__powerpubLayouts = [' .
    wp_json_encode( $layout, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '];', 'before' );
} );
