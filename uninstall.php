<?php
/**
 * Remove local access and preferences; never delete published articles or media.
 */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
delete_option( 'powerpub_connector' );
delete_option( 'powerpub_connector_development' );
delete_option( 'powerpub_connector_verification' );
delete_option( 'powerpub_connector_verification_development' );
delete_transient( 'powerpub_connector_pending' );
delete_transient( 'powerpub_connector_pending_development' );
// Reservation identities on retained articles intentionally remain. Removing these
// mappings could make an uncertain retry create a duplicate after reinstallation.
