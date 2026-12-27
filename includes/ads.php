<?php
namespace PowerPubConnector;

defined( 'ABSPATH' ) || exit;

/** Native REST publishes still belong to their original CMS post and author. */
function native_renderer_matches( int $post_id, array $value ): bool {
$binding = get_post_meta( $post_id, '_powerpub_renderer', true );
return is_array( $binding ) && ! empty( $value['token_hash'] ) &&
! empty( $value['site_id'] ) && ! empty( $value['installation_id'] ) && ! empty( $value['connection_id'] ) &&
( $binding['siteId'] ?? null ) === $value['site_id'] &&
( $binding['installationId'] ?? null ) === $value['installation_id'] &&
( $binding['connectionId'] ?? null ) === $value['connection_id'] &&
user_can( $value['actor'] ?? 0, 'edit_post', $post_id );
}

add_action( 'init', function (): void {
register_post_meta( 'post', '_powerpub_renderer', array(
'single' => true, 'type' => 'object',
'show_in_rest' => array( 'schema' => array(
'type' => 'object', 'context' => array( 'edit' ), 'additionalProperties' => false,
'required' => array( 'siteId', 'installationId', 'connectionId' ),
'properties' => array(
'siteId' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 100 ),
'installationId' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 100 ),
'connectionId' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 100 ),
),
) ),
'auth_callback' => function ( $allowed, $key, $post_id ): bool { return current_user_can( 'edit_post', $post_id ); },
) );
} );

function ads_allowed(): bool {
	$value = settings();
	return ! empty( $value['token_hash'] ) && ! empty( $value['ads_enabled'] ) &&
		is_singular( 'post' ) && ! is_preview() && ! is_feed() &&
'publish' === get_post_status() && (
( get_post_meta( get_queried_object_id(), '_powerpub_site_id', true ) === ( $value['site_id'] ?? '' ) &&
get_post_meta( get_queried_object_id(), '_powerpub_installation', true ) === ( $value['installation_id'] ?? '' ) ) ||
native_renderer_matches( get_queried_object_id(), $value ) ) &&
		(bool) apply_filters( 'powerpub_connector_visitor_consent', true );
}

function adsense_consent_allowed(): bool {
// The site owner must explicitly connect this to their consent manager.
return (bool) apply_filters( 'powerpub_connector_adsense_consent_granted', false );
}

function adsterra_consent_allowed(): bool {
// Separate provider consent: Google consent alone never enables Adsterra.
return (bool) apply_filters( 'powerpub_connector_adsterra_consent_granted', false );
}

/** Read only public, article-specific configuration from the approved service.
 * Never accept executable code, arbitrary URLs, cookies or a publisher from post HTML.
 */
function article_adsense_publisher( array $value ): string {
$url = service_origin() . '/api/public/sites/' . rawurlencode( $value['site_domain'] ?? '' ) . '/adsense';
$url = add_query_arg( array(
'articleSlug' => get_post_field( 'post_name', get_queried_object_id() ),
'availablePositions' => implode( ',', $value['positions'] ?? array() ),
), $url );
$response = wp_safe_remote_get( $url, array(
'timeout' => 4, 'redirection' => 0, 'limit_response_size' => 65536,
'headers' => array( 'Accept' => 'application/json', 'Origin' => endpoint(), 'Cache-Control' => 'no-cache' ),
) );
if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) { return ''; }
$config = json_decode( wp_remote_retrieve_body( $response ), true );
if ( ! is_array( $config ) || empty( $config['enabled'] ) ||
! preg_match( '/^ca-pub-[0-9]{16}$/D', $config['publisherId'] ?? '' ) ) { return ''; }
return $config['publisherId'];
}

/** Request-local ownership; never persist placement decisions in post content. */
function claim_ad_slot( string $position ): bool {
$key = get_queried_object_id() . ':' . $position;
if ( isset( $GLOBALS['powerpub_ad_slots'][ $key ] ) ) { return false; }
$GLOBALS['powerpub_ad_slots'][ $key ] = true;
return true;
}

function article_has_ad_slot( string $content, string $position ): bool {
if ( 'sidebar' === $position ) {
preg_match_all( '/\[powerpub_ad\b([^\]]*)\]/i', $content, $shortcodes );
foreach ( $shortcodes[1] as $attributes ) {
if ( ! preg_match( '/\bposition\s*=/i', $attributes ) ) { return true; }
}
preg_match_all( '/<!--\s+wp:powerpub\/ad-slot\b(.*?)-->/is', $content, $blocks );
foreach ( $blocks[1] as $attributes ) {
if ( ! preg_match( '/"position"\s*:/', $attributes ) ) { return true; }
}
}
return (bool) preg_match( '/\bdata-pp-slot\s*=\s*(["\'])' . preg_quote( $position, '/' ) . '\1/i', $content ) ||
(bool) preg_match( '/\[powerpub_ad\b[^\]]*\bposition\s*=\s*(?:["\']' . preg_quote( $position, '/' ) . '["\']|' . preg_quote( $position, '/' ) . '(?=\s|\]))/i', $content ) ||
(bool) preg_match( '/<!--\s+wp:powerpub\/ad-slot\s+\{[^}]*"position"\s*:\s*"' . preg_quote( $position, '/' ) . '"/i', $content );
}

function slot( string $position ): string {
	$value = settings();
if ( ! ads_allowed() || ! in_array( $position, $value['positions'] ?? array(), true ) || ! claim_ad_slot( $position ) ) {
		return '';
	}
	return '<div class="pp-ad-slot" data-pp-slot="' . esc_attr( $position ) . '" hidden></div>';
}
add_shortcode( 'powerpub_ad', function ( $attrs ): string {
	$attrs = shortcode_atts( array( 'position' => 'sidebar' ), $attrs, 'powerpub_ad' );
	return slot( sanitize_key( $attrs['position'] ) );
} );
add_action( 'powerpub_connector_slot', function ( string $position ): void {
	// Markup is generated locally with an allowlisted position and escaped attributes.
	echo slot( $position ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
} );
add_action( 'init', function (): void {
	register_block_type( 'powerpub/ad-slot', array(
		'api_version' => 3,
		'attributes' => array( 'position' => array( 'type' => 'string', 'default' => 'sidebar' ) ),
		'render_callback' => function ( array $attrs ): string { return slot( sanitize_key( $attrs['position'] ?? 'sidebar' ) ); },
		'editor_script' => 'powerpub-connector-editor',
	) );
	wp_register_script( 'powerpub-connector-editor', plugins_url( '../assets/editor.js', __FILE__ ), array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-i18n' ), VERSION, true );
} );
/** Classic and core block featured images both pass through this filter.
 * A stored/manual hero slot takes precedence. Never attach to related thumbnails.
 */
add_filter( 'post_thumbnail_html', function ( string $html, $post_id ): string {
if ( '' === trim( $html ) || ! ads_allowed() || ! in_the_loop() || ! is_main_query() ||
(int) $post_id !== (int) get_queried_object_id() ||
article_has_ad_slot( (string) get_post_field( 'post_content', $post_id ), 'below_hero' ) ) {
return $html;
}
return $html . slot( 'below_hero' );
}, 20, 2 );

/** Layout wrappers are transparent; editorial blocks (tables/code/quotes) are atomic.
 * Preserve byte offsets and never reserialize or insert inside an editorial block.
 */
function article_slot_offsets( string $content ): array {
$blocks = array();
$stack = array();
$wrappers = array( 'article', 'section', 'div', 'main' );
preg_match_all( '/<!--[\s\S]*?-->|<\/?([a-z][\w:-]*)\b[^>]*>/i', $content, $tokens, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
foreach ( $tokens as $token ) {
if ( empty( $token[1][0] ) ) { continue; }
$tag = strtolower( $token[1][0] );
if ( str_starts_with( $token[0][0], '</' ) ) {
$at = false;
for ( $i = count( $stack ) - 1; $i >= 0; $i-- ) {
if ( $stack[$i]['tag'] === $tag ) { $at = $i; break; }
}
if ( false === $at ) { continue; }
$entry = $stack[$at];
$stack = array_slice( $stack, 0, $at );
if ( $entry['editorial'] ) {
$end = $token[0][1] + strlen( $token[0][0] );
$blocks[] = array( 'tag' => $tag, 'start' => $entry['start'], 'end' => $end,
'text' => wp_strip_all_tags( substr( $content, $entry['start'], $end - $entry['start'] ) ) );
}
} else {
$eligible = true;
foreach ( $stack as $ancestor ) { if ( ! $ancestor['transparent'] ) { $eligible = false; break; } }
$owned_slot = (bool) preg_match( '/\bdata-pp-(?:slot|embedded)\s*=/i', $token[0][0] );
$transparent = ! $owned_slot && in_array( $tag, $wrappers, true );
$editorial = $eligible && ! $transparent && ! $owned_slot &&
! in_array( $tag, array( 'aside', 'header', 'footer', 'nav', 'script', 'style' ), true );
if ( $editorial && 'img' === $tag ) {
$blocks[] = array( 'tag' => 'img', 'start' => $token[0][1], 'end' => $token[0][1] + strlen( $token[0][0] ), 'text' => '' );
}
if ( ! preg_match( '/^(area|base|br|col|embed|hr|img|input|link|meta|param|source|track|wbr)$/', $tag ) && ! str_ends_with( $token[0][0], '/>' ) ) {
$stack[] = array( 'tag' => $tag, 'transparent' => $transparent, 'editorial' => $editorial, 'start' => $token[0][1] );
}
}
}
$intro = $blocks[0]['end'] ?? 0;
foreach ( $blocks as $block ) { if ( 'p' === $block['tag'] && '' !== trim( html_entity_decode( $block['text'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ), " \t\n\r\0\x0B\xc2\xa0" ) ) { $intro = $block['end']; break; } }
$headings = array_values( array_filter( $blocks, function ( $block ) { return 'h2' === $block['tag']; } ) );
$conclusion = null;
foreach ( array_reverse( $headings ) as $heading ) {
if ( preg_match( '/conclusion|final thoughts|summary|wrapping up/i', $heading['text'] ) ) { $conclusion = $heading['start']; break; }
}
$resources = null;
$hero = 0;
foreach ( $blocks as $block ) {
if ( null === $resources && 'h2' === $block['tag'] && preg_match( '/resources|references|further reading/i', $block['text'] ) ) { $resources = $block['start']; }
if ( ! $hero && ( 'img' === $block['tag'] || ( 'figure' === $block['tag'] &&
preg_match( '/<img\b/i', substr( $content, $block['start'], $block['end'] - $block['start'] ) ) ) ) ) { $hero = $block['end']; }
}
$sections = array_values( array_filter( $headings, function ( $block ) use ( $intro, $conclusion, $resources ) {
return $block['start'] >= $intro && $block['start'] !== $conclusion && $block['start'] !== $resources;
} ) );
return array(
'below_title' => ( array_values( array_filter( $blocks, fn( $block ) => 'h1' === $block['tag'] ) )[0]['end'] ?? 0 ),
'below_hero' => $hero,
'after_intro' => $intro,
'between_sections' => $sections ? $sections[(int) floor( count( $sections ) / 2 )]['start'] : $intro,
'before_conclusion' => max( $intro, $conclusion ?? ( end( $sections )['start'] ?? end( $blocks )['start'] ?? strlen( $content ) ) ),
'above_resources' => $resources ?? strlen( $content ),
'before_footer' => strlen( $content ),
);
}

add_filter( 'the_content', function ( string $content ): string {
if ( ! ads_allowed() || ! in_the_loop() || ! is_main_query() ||
(int) get_the_ID() !== (int) get_queried_object_id() ) {
		return $content;
	}
$positions = array_intersect( array( 'below_title', 'below_hero', 'after_intro', 'between_sections', 'before_conclusion', 'above_resources', 'before_footer' ), settings()['positions'] ?? array() );
$offsets = article_slot_offsets( $content );
$insertions = array();
	foreach ( $positions as $position ) {
if ( article_has_ad_slot( $content, $position ) ) {
// Shortcodes/blocks claim their position when WordPress renders them later.
if ( preg_match( '/\bdata-pp-slot\s*=\s*(["\'])' . preg_quote( $position, '/' ) . '\1/i', $content ) ) { claim_ad_slot( $position ); }
			continue;
		}
		$markup = slot( $position );
		if ( '' === $markup ) {
			continue;
		}
$insertions[] = array( 'at' => $offsets[ $position ], 'markup' => $markup, 'order' => count( $insertions ) );
}
usort( $insertions, function ( $a, $b ) { return ( $b['at'] <=> $a['at'] ) ?: ( $b['order'] <=> $a['order'] ); } );
foreach ( $insertions as $item ) {
$content = substr( $content, 0, $item['at'] ) . $item['markup'] . substr( $content, $item['at'] );
	}
// A real theme slot or an explicit stored sidebar wins. Otherwise use a
// scoped article-side rail, not a site-wide widget or a second theme sidebar.
if ( article_has_ad_slot( $content, 'sidebar' ) ) {
if ( preg_match( '/\bdata-pp-slot\s*=\s*(["\'])sidebar\1/i', $content ) ) { claim_ad_slot( 'sidebar' ); }
} else {
$sidebar = slot( 'sidebar' );
if ( '' !== $sidebar ) {
// Keep the footer anchor after the rail and before WordPress comments.
$footer = '';
$content = preg_replace_callback( '/<div class="pp-ad-slot" data-pp-slot="before_footer" hidden><\/div>$/', function ( $match ) use ( &$footer ) { $footer = $match[0]; return ''; }, $content );
$content = '<div class="pp-connector-ad-layout"><div class="pp-connector-ad-body">' . $content .
'</div><aside class="pp-connector-ad-sidebar" aria-label="Advertisement">' . $sidebar . '</aside></div>' . $footer;
}
}
	return $content;
}, 8 );
add_action( 'wp_enqueue_scripts', function (): void {
	if ( ! ads_allowed() ) {
		return;
	}
	$value = settings();
wp_register_style( 'powerpub-ad-layout', plugins_url( '../assets/ad-layout.css', __FILE__ ), array(), VERSION );
wp_enqueue_style( 'powerpub-ad-layout' );
$dependencies = array();
// Use WordPress's script registry for Google's loader. The runtime still
// validates article-specific IDs, CMP consent and one initialization per unit.
if ( adsense_consent_allowed() ) {
$publisher = article_adsense_publisher( $value );
if ( '' !== $publisher ) {
wp_enqueue_script( 'powerpub-google-adsense',
'https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=' . rawurlencode( $publisher ),
array(), VERSION, array( 'in_footer' => false, 'strategy' => 'async' ) );
}
}
	// The only remote executable is the documented PowerPub ad-delivery service.
$runtime = service_origin() . '/api/public/sites/' . rawurlencode( $value['site_domain'] ) . '/runtime.js';
	$runtime = add_query_arg( array(
		'articleSlug' => get_post_field( 'post_name', get_queried_object_id() ),
		'tracking' => ! empty( $value['analytics'] ) ? '1' : '0',
	), $runtime );
wp_enqueue_script( 'powerpub-ad-runtime', $runtime, $dependencies, VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
wp_add_inline_script( 'powerpub-ad-runtime', 'window.__powerPubConnector = ' . wp_json_encode( array(
'version' => VERSION, 'positions' => array_values( $value['positions'] ?? array() ),
'postId' => get_queried_object_id(),
'advancedLayout' => null !== saved_ad_layout(),
) ) . ';', 'before' );
if ( adsense_consent_allowed() ) {
wp_add_inline_script( 'powerpub-ad-runtime', 'window.__powerPubAdConsent = true;', 'before' );
}
if ( adsterra_consent_allowed() ) {
wp_add_inline_script( 'powerpub-ad-runtime', 'window.__powerPubAdsterraConsent = true;', 'before' );
}
} );
add_filter( 'script_loader_tag', function ( string $tag, string $handle ): string {
if ( 'powerpub-google-adsense' !== $handle || str_contains( $tag, 'crossorigin=' ) ) { return $tag; }
return str_replace( '<script ', '<script crossorigin="anonymous" ', $tag );
}, 10, 2 );
add_action( 'admin_init', function (): void {
	if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
		wp_add_privacy_policy_content( 'PowerPub Connector', '<p>' . esc_html__( 'This site may connect to PowerPub for administrator-authorized article publishing. If ad delivery is enabled, visitors may load ads from PowerPub. Optional analytics reports page views, visible ad impressions and clicks, article/placement identifiers and acquisition source, and may store a visitor identifier in browser storage. Administrators must document their configuration and applicable consent requirements.', 'powerpub-connector' ) . '</p>' );
	}
} );
