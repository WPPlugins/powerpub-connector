<?php
namespace PowerPubConnector;

defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	function (): void {
add_options_page( __( 'PowerPub – AI Blog Writer & Publisher', 'powerpub-connector' ), 'PowerPub', 'manage_options', 'powerpub-connector', __NAMESPACE__ . '\\admin_page' );
	}
);

function pending(): array {
$value = get_transient( pending_option() );
	return is_array( $value ) && ( $value['expires'] ?? 0 ) > time() ? $value : array();
}

function admin_action(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Administrator permission is required.', 'powerpub-connector' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'powerpub_connector_action' );
	$action = isset( $_POST['pp_action'] ) && is_string( $_POST['pp_action'] ) ? sanitize_key( wp_unslash( $_POST['pp_action'] ) ) : '';
	$value  = settings();
	$url    = admin_url( 'options-general.php?page=powerpub-connector' );
if ( 'development' === connection_environment() ) {
$url .= '&pp_environment=development';
}
	try {
if ( 'development_origin' === $action ) {
if ( 'development' !== connection_environment() || empty( $_POST['pp_development_consent'] ) ) {
throw new \RuntimeException( __( 'Explicit administrator consent is required for development access.', 'powerpub-connector' ) );
}
$origin = isset( $_POST['pp_development_origin'] ) && is_string( $_POST['pp_development_origin'] ) ? strtolower( rtrim( trim( sanitize_text_field( wp_unslash( $_POST['pp_development_origin'] ) ) ), '/' ) ) : '';
if ( ! valid_development_origin( $origin ) ) {
throw new \RuntimeException( __( 'Enter the exact HTTPS Replit development origin, without a path, port, query or credentials.', 'powerpub-connector' ) );
}
if ( ( ! empty( $value['token_hash'] ) || ! empty( pending() ) ) && ( $value['service_origin'] ?? '' ) !== $origin ) {
throw new \RuntimeException( __( 'Disconnect or cancel the development connection before changing its address. Production is unchanged.', 'powerpub-connector' ) );
}
$value['service_origin'] = $origin;
update_option( connection_option(), $value, false );
} elseif ( 'connect' === $action ) {
service_origin(); // Fail before creating a development proof without explicit URL approval.
			if ( ! empty( $value['token_hash'] ) ) {
				throw new \RuntimeException( __( 'Disconnect the existing connection before authorizing another account.', 'powerpub-connector' ) );
			}
			if ( ! isset( $_POST['pp_service_consent'] ) ) {
				throw new \RuntimeException( __( 'Approve the external PowerPub service connection first.', 'powerpub-connector' ) );
			}
			if ( 'https' !== wp_parse_url( endpoint(), PHP_URL_SCHEME ) ) {
				throw new \RuntimeException( __( 'Your WordPress public address must use HTTPS.', 'powerpub-connector' ) );
			}
			activate();
			$value    = settings();
			$verifier = rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' );
			$request  = array(
				'id'       => wp_generate_uuid4(),
				'verifier' => $verifier,
				'expires'  => time() + 600,
				'actor'    => get_current_user_id(),
				'enable_all_options' => ! empty( $_POST['pp_enable_all_options'] ),
'reporting_consent' => ! empty( $_POST['pp_reporting_consent'] ),
			);
set_transient( pending_option(), $request, 600 );
			$result = service_request(
				'pairings',
				array(
					'requestId'      => $request['id'],
					'installationId' => $value['installation_id'],
					'endpoint'       => endpoint(),
					'name'           => get_bloginfo( 'name' ),
					'challenge'      => hash( 'sha256', $verifier ),
				)
			);
			$authorization = $result['authorizationUrl'] ?? '';
if ( ! is_string( $authorization ) || ! str_starts_with( $authorization, service_origin() . '/wordpress/connect?' ) ) {
				throw new \RuntimeException( __( 'PowerPub returned an invalid authorization address.', 'powerpub-connector' ) );
			}
// Only the compiled production origin or an explicitly approved development origin.
			add_filter( 'allowed_redirect_hosts', function ( array $hosts ): array {
$hosts[] = wp_parse_url( service_origin(), PHP_URL_HOST );
				return $hosts;
			} );
			wp_safe_redirect( $authorization, 303, 'PowerPub Connector' );
			exit;
		}
		if ( in_array( $action, array( 'refresh', 'confirm' ), true ) ) {
			$request = pending();
			if ( empty( $request ) || $request['actor'] !== get_current_user_id() ) {
				throw new \RuntimeException( __( 'This administrator request expired. Start Connect again.', 'powerpub-connector' ) );
			}
			$result = service_request( 'pairings/' . rawurlencode( $request['id'] ) . '/status', array( 'verifier' => $request['verifier'] ) );
			$request['review'] = $result;
if ( 'connected' === ( $result['status'] ?? '' ) && ! empty( $value['token_hash'] ) &&
	( $value['connection_id'] ?? '' ) === $request['id'] && ( $value['site_id'] ?? '' ) === ( $result['siteId'] ?? '' ) ) {
	// A lost completion response must be recoverable without a new credential.
delete_transient( pending_option() );
} elseif ( 'confirm' === $action ) {
				if ( 'approved' !== ( $result['status'] ?? '' ) || empty( $_POST['pp_confirm_account'] ) ) {
					throw new \RuntimeException( __( 'Review the approved account and website, then confirm the binding.', 'powerpub-connector' ) );
				}
				$request['confirmed'] = true;
set_transient( pending_option(), $request, max( 1, $request['expires'] - time() ) );
				$complete = service_request( 'pairings/' . rawurlencode( $request['id'] ) . '/complete', array( 'verifier' => $request['verifier'] ) );
				if ( 'connected' !== ( $complete['status'] ?? '' ) ) {
					throw new \RuntimeException( __( 'The connection was not confirmed. Retry safely.', 'powerpub-connector' ) );
				}
delete_transient( pending_option() );
			} else {
set_transient( pending_option(), $request, max( 1, $request['expires'] - time() ) );
			}
		} elseif ( 'cancel' === $action ) {
			// Local proof deletion prevents any pending installation; no credentials are activated.
delete_transient( pending_option() );
		} elseif ( 'disconnect' === $action ) {
if ( ! empty( $value['token_hash'] ) ) {
$value['revoked_token_hash'] = $value['token_hash'];
}
			unset( $value['token_hash'], $value['connection_id'] );
			$value['ads_enabled'] = false;
			$value['analytics']   = false;
$value['verification_enabled'] = false;
$value['library_enabled'] = false;
$value['library_folders_enabled'] = false;
update_option( connection_option(), $value, false );
delete_transient( pending_option() );
} elseif ( 'enable_all_options' === $action ) {
if ( empty( $value['token_hash'] ) ) {
throw new \RuntimeException( __( 'Connect and approve this website before enabling options.', 'powerpub-connector' ) );
}
update_option( connection_option(), enable_all_options( $value ), false );
set_transient( 'powerpub_connector_setup_success_' . get_current_user_id(), __( 'Connection features are enabled. Your reporting choice is unchanged. Re-test the saved connection in PowerPub to refresh its capabilities. No articles were published or changed.', 'powerpub-connector' ), 60 );
} elseif ( 'library' === $action ) {
$value['library_enabled'] = ! empty( $_POST['pp_library'] ) && ! empty( $value['token_hash'] );
$value['library_folders_enabled'] = $value['library_enabled'] && ! empty( $_POST['pp_library_folders'] );
update_option( connection_option(), $value, false );
} elseif ( 'ads' === $action ) {
			$value['ads_enabled'] = ! empty( $_POST['pp_ads'] ) && ! empty( $value['token_hash'] );
			$value['analytics']   = $value['ads_enabled'] && ! empty( $_POST['pp_analytics'] );
			$positions           = isset( $_POST['pp_positions'] ) && is_array( $_POST['pp_positions'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['pp_positions'] ) ) : array();
			$value['positions']   = array_values( array_intersect( array( 'below_title', 'after_intro', 'between_sections', 'before_conclusion', 'below_hero', 'above_resources', 'sidebar', 'before_footer' ), $positions ) );
update_option( connection_option(), $value, false );
		}
	} catch ( \Throwable $error ) {
// A failed registration must not leave a local "awaiting approval" screen.
// Keep other environments and any already installed credential untouched.
if ( 'connect' === $action && isset( $request['id'] ) && ( pending()['id'] ?? '' ) === $request['id'] ) {
delete_transient( pending_option() );
}
		set_transient( 'powerpub_connector_notice_' . get_current_user_id(), sanitize_text_field( $error->getMessage() ), 60 );
	}
	wp_safe_redirect( $url, 303 );
	exit;
}
add_action( 'admin_post_powerpub_connector_action', __NAMESPACE__ . '\\admin_action' );

function action_fields( string $action ): void {
	wp_nonce_field( 'powerpub_connector_action' );
	echo '<input type="hidden" name="action" value="powerpub_connector_action"><input type="hidden" name="pp_action" value="' . esc_attr( $action ) . '">';
echo '<input type="hidden" name="pp_environment" value="' . esc_attr( connection_environment() ) . '">';
}

function refresh_approval_on_return( array $request ): array {
// Returning from PowerPub is enough: fetch status without another Refresh click.
// This read can never install a credential or confirm the account for the admin.
if ( current_user_can( 'manage_options' ) && ! empty( $request ) && ( $request['actor'] ?? 0 ) === get_current_user_id() &&
( $request['expires'] ?? 0 ) > time() ) {
try {
$request['review'] = service_request( 'pairings/' . rawurlencode( $request['id'] ) . '/status', array( 'verifier' => $request['verifier'] ) );
set_transient( pending_option(), $request, max( 1, $request['expires'] - time() ) );
} catch ( \Throwable $error ) {
set_transient( 'powerpub_connector_notice_' . get_current_user_id(), __( 'Approval status could not be refreshed automatically. Your pending request is preserved; use Refresh approval status to retry.', 'powerpub-connector' ), 60 );
}
}
return $request;
}

function admin_page(): void {
if ( ! current_user_can( 'manage_options' ) ) {
return;
}
$value   = settings();
$request = refresh_approval_on_return( pending() );
	$notice  = get_transient( 'powerpub_connector_notice_' . get_current_user_id() );
	delete_transient( 'powerpub_connector_notice_' . get_current_user_id() );
echo '<div class="wrap"><h1>' . esc_html__( 'PowerPub – AI Blog Writer & Publisher', 'powerpub-connector' ) . '</h1>';
echo '<p><strong>' . esc_html__( 'PowerPub by SwitchCode', 'powerpub-connector' ) . '</strong> &middot; ' . esc_html__( 'Write and review in PowerPub. This connector gives your workspace permission to publish to this WordPress site.', 'powerpub-connector' ) . ' <a href="' . esc_url( SERVICE_ORIGIN . '/how-to-automate-blogs-using-powerpub' ) . '">' . esc_html__( 'Setup guide', 'powerpub-connector' ) . '</a> &middot; <a href="' . esc_url( SERVICE_ORIGIN . '/contact' ) . '">' . esc_html__( 'Support', 'powerpub-connector' ) . '</a></p>';
echo '<p>' . esc_html__( 'Article URLs are controlled in WordPress. To change their format, review existing links and redirects before saving a custom structure in', 'powerpub-connector' ) . ' <a href="' . esc_url( admin_url( 'options-permalink.php' ) ) . '">' . esc_html__( 'Settings → Permalinks', 'powerpub-connector' ) . '</a>.</p>';
	if ( $notice ) {
		echo '<div class="notice notice-error"><p>' . esc_html( $notice ) . '</p></div>';
	}
$success = get_transient( 'powerpub_connector_setup_success_' . get_current_user_id() );
delete_transient( 'powerpub_connector_setup_success_' . get_current_user_id() );
if ( $success ) {
echo '<div class="notice notice-success"><p>' . esc_html( $success ) . '</p></div>';
}
	echo '<p>' . esc_html__( 'Publish and manage PowerPub articles through a restricted, revocable HTTPS connection. No SSH keys or normal WordPress passwords are needed.', 'powerpub-connector' ) . '</p>';
	echo '<p><strong>' . esc_html__( 'Website:', 'powerpub-connector' ) . '</strong> ' . esc_html( endpoint() ) . '</p>';
echo '<p>' . esc_html__( 'Connector version:', 'powerpub-connector' ) . ' ' . esc_html( VERSION ) . '</p>';
echo '<h2>' . esc_html__( 'Connection environment', 'powerpub-connector' ) . '</h2><p>';
foreach ( array( 'production' => __( 'Production', 'powerpub-connector' ), 'development' => __( 'Development', 'powerpub-connector' ) ) as $environment => $label ) {
echo '<a class="button" href="' . esc_url( admin_url( 'options-general.php?page=powerpub-connector&pp_environment=' . $environment ) ) . '"' . ( connection_environment() === $environment ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a> ';
}
echo '</p><p>' . esc_html__( 'Each environment has its own account approval, credential and optional permissions. Connecting or disconnecting development does not replace production. Article and website records are not copied between PowerPub environments.', 'powerpub-connector' ) . '</p>';
if ( 'development' === connection_environment() ) {
echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
action_fields( 'development_origin' );
echo '<p><label>' . esc_html__( 'Exact PowerPub development HTTPS origin', 'powerpub-connector' ) . ' <input type="url" name="pp_development_origin" required class="regular-text" value="' . esc_attr( $value['service_origin'] ?? '' ) . '"></label></p>';
echo '<p><label><input type="checkbox" name="pp_development_consent" required> ' . esc_html__( 'I trust this specific development environment and authorize a separate connection. It can change WordPress articles only within its approved permissions.', 'powerpub-connector' ) . '</label></p>';
submit_button( __( 'Save development address', 'powerpub-connector' ), 'secondary' );
echo '</form>';
} else {
echo '<p>' . esc_html__( 'Production service:', 'powerpub-connector' ) . ' ' . esc_html( SERVICE_ORIGIN ) . '</p>';
}
if ( ! empty( $value['token_hash'] ) && empty( $request ) ) {
		echo '<h2>' . esc_html__( 'Authorized connection', 'powerpub-connector' ) . '</h2><p>' . esc_html( $value['account_label'] ?? '' ) . ' · ' . esc_html( $value['site_id'] ?? '' ) . '</p>';
		echo '<p>' . esc_html__( 'This website accepts its saved connection credential. PowerPub performs its own read-only connection check. Disconnect here revokes access immediately; existing posts and media are preserved.', 'powerpub-connector' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		action_fields( 'disconnect' );
		submit_button( __( 'Disconnect / reconnect', 'powerpub-connector' ), 'secondary' );
		echo '</form>';
	} elseif ( ! empty( $request ) ) {
		$review = $request['review'] ?? array();
echo '<h2>' . esc_html__( 'Final step: confirm your account', 'powerpub-connector' ) . '</h2><p>' . esc_html__( 'Approval status is checked automatically when you return here. Confirm only if both the account and website are yours. PowerPub verifies the connection automatically after confirmation; no separate Save or Test step is required.', 'powerpub-connector' ) . '</p>';
if ( 'pending' === ( $review['status'] ?? '' ) ) {
echo '<p role="status">' . esc_html__( 'PowerPub is awaiting your approval in the selected environment. Approve the account and website there, then return using its Open WordPress settings button.', 'powerpub-connector' ) . '</p>';
}
		if ( 'approved' === ( $review['status'] ?? '' ) ) {
			echo '<p><strong>' . esc_html__( 'PowerPub account:', 'powerpub-connector' ) . '</strong> ' . esc_html( $review['accountLabel'] ?? '' ) . '<br><strong>' . esc_html__( 'Website ID:', 'powerpub-connector' ) . '</strong> ' . esc_html( $review['siteId'] ?? '' ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			action_fields( 'confirm' );
			echo '<p>' . esc_html__( 'Confirm only if the exact PowerPub account and website shown above are yours. This authorizes the connection and the options selected when you started setup.', 'powerpub-connector' ) . '</p>';
			echo '<input type="hidden" name="pp_confirm_account" value="1">';
			submit_button( __( 'Confirm connection', 'powerpub-connector' ) );
			echo '</form>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		action_fields( 'refresh' );
		submit_button( __( 'Refresh approval status', 'powerpub-connector' ), 'secondary' );
		echo '</form><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		action_fields( 'cancel' );
		submit_button( __( 'Cancel request', 'powerpub-connector' ), 'secondary' );
		echo '</form>';
	} else {
echo '<h2>' . esc_html__( 'Connect to PowerPub', 'powerpub-connector' ) . '</h2><p>' . esc_html__( 'On approval, your website address, installation identifier, article content and selected images are exchanged with the PowerPub service. A PowerPub account and eligible plan are required. Activation alone sends nothing. Review the PowerPub Terms of Service and Privacy Policy below before authorizing.', 'powerpub-connector' ) . '</p>';
echo '<p><a href="' . esc_url( SERVICE_ORIGIN . '/terms' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Terms of Service', 'powerpub-connector' ) . '</a> &middot; <a href="' . esc_url( SERVICE_ORIGIN . '/privacy' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Privacy Policy', 'powerpub-connector' ) . '</a></p>';
if ( 'production' === connection_environment() || valid_development_origin( $value['service_origin'] ?? '' ) ) {
echo '<p><a href="' . esc_url( service_origin() ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Visit the selected PowerPub environment', 'powerpub-connector' ) . '</a></p>';
}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		action_fields( 'connect' );
echo '<p>' . esc_html__( 'This button authorizes PowerPub connection setup and enables homepage theme sharing, existing article/category management (including explicit update and trash actions), and all ad positions. Reporting is optional and off unless selected below. You will still approve the exact account and website. The connection cannot change WordPress settings.', 'powerpub-connector' ) . '</p>';
		echo '<p>' . esc_html__( 'Ads run only on eligible managed public articles. Configure required visitor consent; Google AdSense and Adsterra still require their separate consent-manager signals. No publisher IDs, ad units or verification tags are invented.', 'powerpub-connector' ) . '</p>';
		echo '<input type="hidden" name="pp_service_consent" value="1"><input type="hidden" name="pp_enable_all_options" value="1">';
echo '<p><label><input type="checkbox" name="pp_reporting_consent" value="1"> ' . esc_html__( 'Optional: send article-view, visible-ad-impression and click reporting to PowerPub. This includes article/ad/placement identifiers, acquisition source and a browser visitor identifier stored in browser storage. The service receives normal request information, including IP addresses. Configure any required visitor consent before enabling. You can connect and deliver ads without reporting, and change this choice in Advanced settings.', 'powerpub-connector' ) . '</label></p>';
submit_button( __( 'Enable options & connect', 'powerpub-connector' ) );
		echo '</form>';
	}
if ( ! empty( $value['token_hash'] ) && empty( $request ) ) {
echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
action_fields( 'enable_all_options' );
echo '<p>' . esc_html__( 'Enable theme sharing, existing article/category management and all ad positions. Your reporting choice is unchanged. This preserves your connection and article mappings. Visitor consent and provider setup are still required; no article is published.', 'powerpub-connector' ) . '</p>';
submit_button( __( 'Enable connection features', 'powerpub-connector' ) );
echo '</form>';
}
if ( ! empty( $value['theme_setup_warning'] ) ) {
echo '<div class="notice notice-warning inline"><p>' . esc_html( $value['theme_setup_warning'] ) . '</p></div>';
}
echo '<details><summary><strong>' . esc_html__( 'Advanced settings — review or disable individual options', 'powerpub-connector' ) . '</strong></summary>';
theme_settings_form();
verification_settings_form();
echo '<hr><h2>' . esc_html__( 'Website article management', 'powerpub-connector' ) . '</h2><p>' .
esc_html__( 'Let this connected PowerPub website browse existing posts and categories, import private editing drafts, and explicitly update or remove the originals. WordPress user permissions still apply. Selected by Enable all options & connect; you can disable it here.', 'powerpub-connector' ) . '</p>';
echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
action_fields( 'library' );
echo '<label><input type="checkbox" name="pp_library" value="1" ' . checked( ! empty( $value['library_enabled'] ), true, false ) . '> ' .
esc_html__( 'Allow management of existing website articles', 'powerpub-connector' ) . '</label>';
echo '<p><label><input type="checkbox" name="pp_library_folders" value="1" ' . checked( ! empty( $value['library_folders_enabled'] ), true, false ) . '> ' .
esc_html__( 'Also allow creating WordPress categories from PowerPub (not physical folders)', 'powerpub-connector' ) . '</label></p>';
submit_button( __( 'Save article management permission', 'powerpub-connector' ) );
echo '</form>';
echo '<hr><h2>' . esc_html__( 'Optional ad delivery', 'powerpub-connector' ) . '</h2><p>' . esc_html__( 'No ad script or analytics loads until enabled. Enabled positions are added automatically on linked published PowerPub posts: article anchors, below the featured or inline image (article-start fallback), before Resources, an article-side rail that stacks on mobile, and after the article before comments. Existing explicit slots are preserved. The PowerPub ad block, [powerpub_ad position="sidebar"] shortcode and powerpub_connector_slot theme action remain available for custom layouts. Themes must render normal WordPress post content; custom themes that omit it need a hook. Test your theme and re-test the connection in PowerPub after upgrading or changing these settings. Google AdSense and Adsterra still require their separate visitor consent.', 'powerpub-connector' ) . '</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	action_fields( 'ads' );
	echo '<p><label><input type="checkbox" name="pp_ads" value="1" ' . checked( ! empty( $value['ads_enabled'] ), true, false ) . '> ' . esc_html__( 'Enable PowerPub ads and configured AdSense units on managed public posts', 'powerpub-connector' ) . '</label></p>';
	echo '<p><label><input type="checkbox" name="pp_analytics" value="1" ' . checked( ! empty( $value['analytics'] ), true, false ) . '> ' . esc_html__( 'Enable article-view, visible-impression and click reporting to PowerPub. Configure any required visitor consent before enabling.', 'powerpub-connector' ) . '</label></p>';
	foreach ( array( 'below_title', 'after_intro', 'between_sections', 'before_conclusion', 'below_hero', 'above_resources', 'sidebar', 'before_footer' ) as $position ) {
		echo '<p><label><input type="checkbox" name="pp_positions[]" value="' . esc_attr( $position ) . '" ' . checked( in_array( $position, $value['positions'] ?? array(), true ), true, false ) . '> ' . esc_html( $position ) . '</label></p>';
	}
	submit_button( __( 'Save ad preferences', 'powerpub-connector' ) );
	echo '</form></details></div>';
}
