<?php
namespace PowerPubConnector;

defined( 'ABSPATH' ) || exit;

const VERIFICATION_OPTION = 'powerpub_connector_verification';

function verification_option(): string {
	return VERIFICATION_OPTION . ( 'development' === connection_environment() ? '_development' : '' );
}

function local_publisher_id(): string {
	$value = settings();
	$record = get_option( verification_option(), array() );
	if ( empty( $value['token_hash'] ) || ! is_array( $record ) ||
		( $record['siteId'] ?? null ) !== ( $value['site_id'] ?? '' ) ||
		( $record['installationId'] ?? null ) !== ( $value['installation_id'] ?? '' ) ||
		( $record['connectionId'] ?? null ) !== ( $value['connection_id'] ?? '' ) ||
		! is_string( $record['publisherId'] ?? null ) || ! preg_match( '/^ca-pub-\d{16}$/D', $record['publisherId'] ) ) {
		return '';
	}
	return $record['publisherId'];
}

function verification_capability(): array {
	return array( 'version' => 1, 'enabled' => false, 'canManage' => false );
}

function verification_head(): void {
	$id = local_publisher_id();
	if ( '' !== $id && ! empty( settings()['verification_enabled'] ) && user_can( settings()['actor'] ?? 0, 'manage_options' ) ) {
		echo '<meta name="google-adsense-account" content="' . esc_attr( $id ) . '">' . "\n";
	}
}
add_action( 'wp_head', __NAMESPACE__ . '\\verification_head', 2 );

function verification_settings_action(): void {
	if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Administrator access required.', 'powerpub-connector' ), '', array( 'response' => 403 ) ); }
	check_admin_referer( 'powerpub_verification_settings' );
	$value = settings();
	$id = isset( $_POST['pp_publisher_id'] ) ? sanitize_text_field( wp_unslash( $_POST['pp_publisher_id'] ) ) : '';
	if ( empty( $value['token_hash'] ) || ( '' !== $id && ! preg_match( '/^ca-pub-\d{16}$/D', $id ) ) ) {
		wp_die( esc_html__( 'Check the connection and enter a valid publisher ID, or leave the field empty to remove the tag.', 'powerpub-connector' ) );
	}
	if ( '' === $id ) {
		delete_option( verification_option() );
	} else {
		update_option( verification_option(), array( 'siteId' => $value['site_id'], 'installationId' => $value['installation_id'],
			'connectionId' => $value['connection_id'], 'publisherId' => $id ), false );
	}
	$value['verification_enabled'] = '' !== $id && ! empty( $_POST['pp_verification'] );
	update_option( connection_option(), $value, false );
	wp_safe_redirect( environment_admin_url(), 303 );
	exit;
}
add_action( 'admin_post_powerpub_verification_settings', __NAMESPACE__ . '\\verification_settings_action' );

function verification_settings_form(): void {
	echo '<hr><h2>' . esc_html__( 'AdSense verification tag', 'powerpub-connector' ) . '</h2>';
	echo '<p>' . esc_html__( 'Only a signed-in WordPress administrator can change this site-wide tag here. A publishing connection cannot install it remotely. This tag does not load ads. Clear the ID and save to remove the stored tag.', 'powerpub-connector' ) . '</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'powerpub_verification_settings' );
	environment_field();
	echo '<input type="hidden" name="action" value="powerpub_verification_settings"><label>' . esc_html__( 'Publisher ID', 'powerpub-connector' ) . ' <input name="pp_publisher_id" value="' . esc_attr( local_publisher_id() ) . '"></label>';
	echo '<p><label><input type="checkbox" name="pp_verification" value="1" ' . checked( ! empty( settings()['verification_enabled'] ), true, false ) . '> ' . esc_html__( 'Display this verification tag', 'powerpub-connector' ) . '</label></p>';
	submit_button( __( 'Save verification tag', 'powerpub-connector' ) );
	echo '</form>';
}
