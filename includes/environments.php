<?php
namespace PowerPubConnector;

defined( 'ABSPATH' ) || exit;

/** Only a WordPress administrator can opt in to one exact development origin. */
function valid_development_origin( string $origin ): bool {
return (bool) preg_match( '~^https://(?:[a-z0-9][a-z0-9-]*[.])+replit[.]dev$~iD', $origin );
}

function connection_environment(): string {
if ( isset( $GLOBALS['powerpub_connection_environment'] ) ) {
return $GLOBALS['powerpub_connection_environment'];
}
if ( function_exists( 'is_admin' ) && is_admin() && current_user_can( 'manage_options' ) ) {
// Read-only view selection; each mutating handler independently checks its nonce
// and capability. This never creates or modifies a grant.
// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
$selected = isset( $_POST['pp_environment'] ) && is_string( $_POST['pp_environment'] ) ? sanitize_key( wp_unslash( $_POST['pp_environment'] ) ) :
( isset( $_GET['pp_environment'] ) && is_string( $_GET['pp_environment'] ) ? sanitize_key( wp_unslash( $_GET['pp_environment'] ) ) : 'production' );
// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
return 'development' === $selected ? 'development' : 'production';
}
// Public pages use the connection that owns this managed post, not a URL parameter.
$post_id = function_exists( 'get_queried_object_id' ) ? get_queried_object_id() : 0;
if ( $post_id ) {
$site_id = get_post_meta( $post_id, '_powerpub_site_id', true );
$installation_id = get_post_meta( $post_id, '_powerpub_installation', true );
$dev = get_option( OPTION . '_development', array() );
// Supplemental native publishing uses a rendering-only binding, never adopts
// the post into the plugin's separate content-management contract.
$renderer = get_post_meta( $post_id, '_powerpub_renderer', true );
if ( is_array( $dev ) && is_array( $renderer ) && ! empty( $dev['token_hash'] ) &&
! empty( $dev['connection_id'] ) && ( $renderer['siteId'] ?? null ) === ( $dev['site_id'] ?? null ) &&
( $renderer['installationId'] ?? null ) === ( $dev['installation_id'] ?? null ) &&
( $renderer['connectionId'] ?? null ) === $dev['connection_id'] ) {
return 'development';
}
if ( $site_id && $installation_id && is_array( $dev ) &&
( $dev['site_id'] ?? '' ) === $site_id && ( $dev['installation_id'] ?? '' ) === $installation_id ) {
return 'development';
}
}
return 'production';
}

function connection_option(): string {
return OPTION . ( 'development' === connection_environment() ? '_development' : '' );
}

function pending_option(): string {
return PENDING . ( 'development' === connection_environment() ? '_development' : '' );
}

function environment_field(): void {
echo '<input type="hidden" name="pp_environment" value="' . esc_attr( connection_environment() ) . '">';
}

function environment_admin_url(): string {
return admin_url( 'options-general.php?page=powerpub-connector&pp_environment=' . connection_environment() );
}

function service_origin(): string {
if ( 'development' !== connection_environment() ) {
return SERVICE_ORIGIN;
}
$value = get_option( OPTION . '_development', array() );
$origin = is_array( $value ) ? ( $value['service_origin'] ?? '' ) : '';
if ( ! is_string( $origin ) || ! valid_development_origin( $origin ) ) {
throw new \RuntimeException( esc_html__( 'Save and approve the exact development HTTPS address first.', 'powerpub-connector' ) );
}
return $origin;
}

/** Resolve a pending proof by opaque ID, never by a client-supplied environment. */
function select_pairing_environment( string $id ): void {
unset( $GLOBALS['powerpub_connection_environment'] );
foreach ( array( 'production', 'development' ) as $environment ) {
$value = get_transient( PENDING . ( 'development' === $environment ? '_development' : '' ) );
if ( is_array( $value ) && ( $value['id'] ?? '' ) === $id && ( $value['expires'] ?? 0 ) > time() ) {
$GLOBALS['powerpub_connection_environment'] = $environment;
return;
}
}
}

/** Credential hashes select an independent grant before ordinary authorization. */
function select_token_environment( string $digest, bool $allow_revoked = false ): void {
unset( $GLOBALS['powerpub_connection_environment'] );
foreach ( array( 'production', 'development' ) as $environment ) {
$value = get_option( OPTION . ( 'development' === $environment ? '_development' : '' ), array() );
foreach ( $allow_revoked ? array( 'token_hash', 'revoked_token_hash' ) : array( 'token_hash' ) as $key ) {
if ( is_array( $value ) && ! empty( $value[ $key ] ) && hash_equals( $value[ $key ], $digest ) ) {
$GLOBALS['powerpub_connection_environment'] = $environment;
return;
}
}
}
}
