<?php
/**
 * Plugin Name: PowerPub – AI Blog Writer & Publisher
 * Description: Connect WordPress to PowerPub by SwitchCode to review, schedule and publish articles from your PowerPub workspace.
 * Plugin URI: https://powerpub.io
 * Version: 1.0.29
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Author: SwitchCode
 * Author URI: https://switchcode.io
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: powerpub-connector
 */

namespace PowerPubConnector;

defined( 'ABSPATH' ) || exit;

const VERSION = '1.0.29';
const SERVICE_ORIGIN = 'https://powerpub.io';
const OPTION = 'powerpub_connector';
const PENDING = 'powerpub_connector_pending';
require_once __DIR__ . '/includes/environments.php';

function settings(): array {
$value = get_option( connection_option(), array() );
	return is_array( $value ) ? $value : array();
}

/** Called only after an explicit, nonce-protected administrator action.
 * Installation/upgrades never widen an existing grant or start third-party ads.
 */
function enable_all_options( array $value ): array {
foreach ( array( 'theme_enabled', 'library_enabled', 'library_folders_enabled', 'ads_enabled' ) as $key ) {
$value[ $key ] = true;
}
// Reporting is never bundled with feature activation. Preserve an existing
// explicit choice; new grants apply their separately captured consent.
$value['analytics'] = ! empty( $value['analytics'] );
$value['positions'] = array( 'below_title', 'after_intro', 'between_sections', 'before_conclusion', 'below_hero', 'above_resources', 'sidebar', 'before_footer' );
unset( $value['theme_setup_warning'] );
if ( ! valid_theme_tokens( is_array( $value['theme_tokens'] ?? null ) ? $value['theme_tokens'] : array() ) ) {
try {
$value['theme_tokens'] = detect_homepage_theme_tokens();
} catch ( \Throwable $error ) {
// Missing theme evidence must not block publishing or invent a design profile.
$value['theme_setup_warning'] = __( 'Theme sharing is selected, but automatic detection needs review. Open Advanced settings to enter the missing theme values; no incomplete profile is exported.', 'powerpub-connector' );
}
}
return $value;
}

function activate(): void {
	$value = settings();
	if ( empty( $value['installation_id'] ) ) {
		$value['installation_id'] = wp_generate_uuid4();
		$value['ads_enabled']     = false;
		$value['analytics']       = false;
		$value['positions']       = array();
update_option( connection_option(), $value, false );
	}
}
register_activation_hook( __FILE__, __NAMESPACE__ . '\\activate' );

function endpoint(): string {
	return untrailingslashit( home_url() );
}

function service_request( string $path, array $data ): array {
	$response = wp_safe_remote_post(
service_origin() . '/api/wordpress/' . $path,
		array(
			'timeout'     => 30,
			'redirection' => 0,
			'headers'     => array( 'Content-Type' => 'application/json', 'Accept' => 'application/json' ),
			'body'        => wp_json_encode( $data ),
		)
	);
	if ( is_wp_error( $response ) ) {
throw new \RuntimeException( esc_html( service_origin() . ': ' . __( 'PowerPub could not be reached securely. No response was confirmed. Check HTTPS access and try again.', 'powerpub-connector' ) ) );
	}
	$body = json_decode( wp_remote_retrieve_body( $response ), true );
	$code = wp_remote_retrieve_response_code( $response );
	if ( $code < 200 || $code > 299 || ! is_array( $body ) ) {
// Only the trusted service's structured error is displayed, never an HTML body,
// cookies, verifier, token, raw socket exception or full request URL.
$detail = isset( $body['error'] ) && is_string( $body['error'] ) ? sanitize_text_field( $body['error'] ) : __( 'PowerPub did not return a successful API JSON response.', 'powerpub-connector' );
throw new \RuntimeException( esc_html( service_origin() . ' — HTTP ' . absint( $code ) . ': ' . $detail ) );
	}
	return $body;
}

require_once __DIR__ . '/includes/theme.php';
require_once __DIR__ . '/includes/verification.php';
require_once __DIR__ . '/includes/admin.php';
require_once __DIR__ . '/includes/rest.php';
require_once __DIR__ . '/includes/library.php';
require_once __DIR__ . '/includes/ads.php';
require_once __DIR__ . '/includes/layouts.php';
require_once __DIR__ . '/includes/comments.php';
require_once __DIR__ . '/includes/magazine.php';
