<?php
namespace PowerPubConnector;

defined( 'ABSPATH' ) || exit;

function failure( string $message, int $status = 409 ): \WP_Error {
	return new \WP_Error( 'powerpub_rejected', $message, array( 'status' => $status ) );
}

function pairing_public( \WP_REST_Request $request ) {
select_pairing_environment( (string) $request['id'] );
	$pending = pending();
	if ( empty( $pending ) || $request['id'] !== $pending['id'] ) {
		return failure( __( 'Connection request not found or expired.', 'powerpub-connector' ), 404 );
	}
	return array(
		'protocol'       => 1,
'apiOrigin'      => service_origin(),
		'installationId' => settings()['installation_id'],
		'challenge'      => hash( 'sha256', $pending['verifier'] ),
		'endpoint'       => endpoint(),
		'expiresAt'      => $pending['expires'],
	);
}

function pairing_install( \WP_REST_Request $request ) {
select_pairing_environment( (string) $request['id'] );
	$pending = pending();
	$data    = $request->get_json_params();
	if ( ! is_array( $data ) || empty( $pending['confirmed'] ) || $request['id'] !== $pending['id'] ||
		! is_string( $data['verifier'] ?? null ) || ! hash_equals( $pending['verifier'], $data['verifier'] ) ||
( $data['apiOrigin'] ?? '' ) !== service_origin() || ( $data['installationId'] ?? '' ) !== ( settings()['installation_id'] ?? '' ) ||
		( $data['siteId'] ?? '' ) !== ( $pending['review']['siteId'] ?? null ) ||
		( $data['accountLabel'] ?? '' ) !== ( $pending['review']['accountLabel'] ?? null ) ||
		( $data['connectionId'] ?? '' ) !== $pending['id'] ||
		! is_string( $data['token'] ?? null ) || ! preg_match( '/^[A-Za-z0-9_-]{43}$/', $data['token'] ) ||
		( $data['siteDomain'] ?? '' ) !== wp_parse_url( endpoint(), PHP_URL_HOST ) ||
		! user_can( $pending['actor'], 'manage_options' ) ) {
		return failure( __( 'Administrator approval or installation proof is invalid.', 'powerpub-connector' ), 403 );
	}
	$value = settings();
	if ( ! empty( $value['token_hash'] ) && ( $value['connection_id'] ?? '' ) !== $pending['id'] ) {
		return failure( __( 'A different connection already exists. Disconnect it explicitly before replacing.', 'powerpub-connector' ) );
	}
$new_grant = empty( $value['token_hash'] );
$value['token_hash']    = hash( 'sha256', $data['token'] );
	$value['connection_id'] = $pending['id'];
	$value['site_id']       = sanitize_text_field( $data['siteId'] );
if ( $new_grant ) {
$value['theme_enabled'] = false; // Consent applies to this exact new grant.
$value['library_enabled'] = false; // Existing-post access requires a separate administrator opt-in.
$value['library_folders_enabled'] = false;
$value['verification_enabled'] = false; // Header management is separately authorized for each grant.
$value['ads_enabled'] = false;
$value['analytics'] = false;
if ( ! empty( $pending['enable_all_options'] ) ) {
// Consent is held in this administrator's server-side pairing proof, never
// accepted from the incoming credential installation request.
$value = enable_all_options( $value );
}
// Only the initiating administrator's saved choice authorizes reporting.
// Ignore incoming installation payload flags and preserve choices on replay.
$value['analytics'] = ! empty( $pending['reporting_consent'] );
}
	$value['site_domain']   = sanitize_text_field( $data['siteDomain'] );
	$value['account_label'] = sanitize_text_field( $data['accountLabel'] );
	$value['actor']         = $pending['actor'];
update_option( connection_option(), $value, false );
	return array( 'connectionId' => $value['connection_id'] );
}

function grant_permission( \WP_REST_Request $request ) {
	$header = $request->get_header( 'authorization' );
if ( ! is_string( $header ) || ! preg_match( '/^Bearer ([A-Za-z0-9_-]{43})$/', $header, $match ) ) {
return failure( __( 'A connector credential is required.', 'powerpub-connector' ), 403 );
}
select_token_environment( hash( 'sha256', $match[1] ) );
$value = settings();
if (
empty( $value['site_id'] ) || empty( $value['installation_id'] ) || empty( $value['connection_id'] ) ||
empty( $value['token_hash'] ) || ! hash_equals( $value['token_hash'], hash( 'sha256', $match[1] ) ) ||
		! user_can( $value['actor'] ?? 0, 'edit_posts' ) ) {
		return failure( __( 'The PowerPub connection is revoked or lacks permission.', 'powerpub-connector' ), 403 );
	}
	return true;
}

/** Check the grantor's current content permissions without authenticating as that user. */
function content_can( string $cap, ...$args ): bool {
return in_array( $cap, array( 'edit_posts', 'edit_others_posts', 'publish_posts', 'edit_post', 'delete_post', 'upload_files', 'edit_post_meta', 'assign_term', 'manage_categories' ), true )
&& user_can( settings()['actor'] ?? 0, $cap, ...$args );
}

function seo_fields(): array {
// Site code may deliberately add registered SEO fields. Never accept a
// client-selected arbitrary post meta key (including renderer or template meta).
return array_diff( (array) apply_filters( 'powerpub_connector_seo_fields', array(
'seo_title', 'seo_description', '_yoast_wpseo_title', '_yoast_wpseo_metadesc', 'rank_math_title', 'rank_math_description',
) ), array( '_wp_page_template', '_wp_attached_file', '_wp_attachment_metadata' ) );
}

/** Only our own fixed placement shortcode is executable in imported editorial content. */
function static_article_markup( string $html, bool $allow_slots = false ): string {
$html = str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), $html );
return $allow_slots ? preg_replace( '/&#91;powerpub_ad position="(below_title|after_intro|between_sections|before_conclusion|below_hero|above_resources|sidebar|before_footer)"&#93;/', '[powerpub_ad position="$1"]', $html ) : $html;
}

function revocation_permission( \WP_REST_Request $request ) {
	$header = $request->get_header( 'authorization' );
	if ( ! is_string( $header ) || ! preg_match( '/^Bearer ([A-Za-z0-9_-]{43})$/', $header, $match ) ) {
		return failure( __( 'A connector credential is required for revocation.', 'powerpub-connector' ), 403 );
	}
	$digest = hash( 'sha256', $match[1] );
select_token_environment( $digest, true );
	$value = settings();
	foreach ( array( 'token_hash', 'revoked_token_hash' ) as $key ) {
		if ( ! empty( $value[ $key ] ) && hash_equals( $value[ $key ], $digest ) ) {
			return true;
		}
	}
	return failure( __( 'This credential has no revocation receipt.', 'powerpub-connector' ), 403 );
}

function revoke_connection( \WP_REST_Request $request ): array {
	$value = settings();
	$digest = hash( 'sha256', substr( $request->get_header( 'authorization' ), 7 ) );
	if ( ! empty( $value['token_hash'] ) && hash_equals( $value['token_hash'], $digest ) ) {
		$value['revoked_token_hash'] = $value['token_hash'];
		unset( $value['token_hash'], $value['connection_id'] );
		$value['ads_enabled'] = false;
		$value['analytics'] = false;
$value['theme_enabled'] = false;
$value['library_enabled'] = false;
$value['library_folders_enabled'] = false;
$value['verification_enabled'] = false;
update_option( connection_option(), $value, false );
	}
	// Replaying the previous key's receipt cannot revoke a newer active key.
	return array( 'disconnected' => true );
}

function permalink_report(): array {
$value = settings();
return array(
'structure' => (string) get_option( 'permalink_structure', '' ),
'canManage' => false,
'siteId' => $value['site_id'],
'installationId' => $value['installation_id'],
'connectionId' => $value['connection_id'],
);
}

function connection_report(): array {
	$value   = settings();
	$choices = array();
	foreach ( get_categories( array( 'hide_empty' => false, 'number' => 100 ) ) as $category ) {
		$choices[] = array( 'kind' => 'category', 'id' => (string) $category->term_id, 'name' => $category->name );
	}
$tags = get_tags( array( 'hide_empty' => false, 'number' => 100 ) );
if ( ! is_wp_error( $tags ) ) {
foreach ( $tags as $tag ) {
$choices[] = array( 'kind' => 'tag', 'id' => (string) $tag->term_id, 'name' => $tag->name );
}
}
	foreach ( get_users( array( 'capability' => 'edit_posts', 'number' => 100 ) ) as $author ) {
if ( content_can( 'edit_others_posts' ) || (int) $author->ID === (int) $value['actor'] ) {
			$choices[] = array( 'kind' => 'author', 'id' => (string) $author->ID, 'name' => $author->display_name );
		}
	}
	foreach ( get_registered_meta_keys( 'post', 'post' ) as $key => $schema ) {
if ( in_array( $key, seo_fields(), true ) && ! empty( $schema['show_in_rest'] ) && 'string' === $schema['type'] ) {
			$choices[] = array( 'kind' => 'seo_field', 'id' => $key, 'name' => $key );
		}
	}
	return array(
		'protocol'       => 1,
		'version'        => VERSION,
'apiOrigin'      => service_origin(),
		'installationId' => $value['installation_id'],
		'connectionId'   => $value['connection_id'],
		'siteId'         => $value['site_id'],
'canEdit'        => content_can( 'edit_posts' ),
'canPublish'     => content_can( 'publish_posts' ),
'trashOnUnpublish' => true,
'googleDocs'     => true,
'nativeRenderer' => true,
'adLayoutRenderer' => array( 'version' => 1, 'placements' => ad_layout_positions(), 'providers' => array( 'local' ) ),
'powerpub_theme' => site_code_theme_export() ?? theme_capability(),
'powerpub_verification' => verification_capability(),
		'adsEnabled'     => ! empty( $value['ads_enabled'] ),
		'positions'      => ! empty( $value['ads_enabled'] ) ? $value['positions'] : array(),
		'choices'        => $choices,
		'notes'          => array( __( 'Configured ad positions are administrator-declared slots, not proof that a theme rendered them. Analytics requires a separate opt-in.', 'powerpub-connector' ) ),
	);
}

/** Site-owned code explicitly opts in; content credentials alone do not authorize a theme. */
function site_code_theme_export() {
$tokens = apply_filters( 'powerpub_theme_tokens', null );
if ( ! is_array( $tokens ) ) {
return null;
}
$keys = array( 'fontFamily', 'headingFontFamily', 'fontSize', 'textColor', 'backgroundColor', 'accentColor', 'headingColor' );
if ( count( $tokens ) !== count( $keys ) || array_diff( $keys, array_keys( $tokens ) ) ) {
return null;
}
foreach ( $tokens as $token ) {
if ( ! is_string( $token ) || strlen( $token ) > 160 ) {
return null;
}
}
$value = settings();
return array(
'version' => 1, 'enabled' => true,
'site_id' => $value['site_id'], 'site_domain' => $value['site_domain'],
'source_url' => trailingslashit( home_url( '/' ) ),
'installation_id' => $value['installation_id'] ?? '',
'connection_id' => $value['connection_id'] ?? '',
'tokens' => $tokens,
);
}

function managed_post( int $id ) {
	$post  = get_post( $id );
	$value = settings();
	if ( ! $post || 'post' !== $post->post_type || get_post_meta( $id, '_powerpub_site_id', true ) !== ( $value['site_id'] ?? '' ) ||
get_post_meta( $id, '_powerpub_installation', true ) !== $value['installation_id'] || ! content_can( 'edit_post', $id ) ) {
		return failure( __( 'This article is not managed by this PowerPub website.', 'powerpub-connector' ), 403 );
	}
	return $post;
}

function post_item( \WP_Post $post ): array {
return array( 'id' => (string) $post->ID, 'slug' => $post->post_name,
'categories' => wp_get_post_categories( $post->ID ), 'tags' => wp_get_post_tags( $post->ID, array( 'fields' => 'ids' ) ),
'status' => $post->post_status, 'url' => get_permalink( $post ),
'previewUrl' => 'publish' === $post->post_status ? null : get_preview_post_link( $post ) );
}

/** Authenticated, connection-owned read-back; never grants access to other posts. */
function article_read( \WP_REST_Request $request ) {
$post = managed_post( absint( $request['id'] ) );
if ( is_wp_error( $post ) ) { return $post; }
$response = rest_ensure_response( post_item( $post ) + array(
'docsFingerprint' => docs_fingerprint( $post ),
'modified' => $post->post_modified_gmt,
) );
$response->header( 'Cache-Control', 'private, no-store' );
return $response;
}

function docs_fingerprint( \WP_Post $post ): string {
return hash( 'sha256', wp_json_encode( array( fingerprint( $post ), wp_get_post_tags( $post->ID, array( 'fields' => 'ids' ) ) ) ) );
}

function fingerprint( \WP_Post $post ): string {
	$seo = get_post_meta( $post->ID, '_powerpub_seo_snapshot', true );
	$seo = is_array( $seo ) ? array_map( function ( $key ) use ( $post ) { return get_post_meta( $post->ID, $key, true ); }, array_keys( $seo ) ) : array();
	return hash( 'sha256', wp_json_encode( array( $post->post_title, $post->post_content, $post->post_excerpt, $post->post_name, $post->post_status,
		$post->post_author, wp_get_post_categories( $post->ID ), get_post_thumbnail_id( $post->ID ), $seo ) ) );
}

function reservation( \WP_REST_Request $request ) {
	$token = (string) $request['token'];
	if ( ! preg_match( '/^[a-f0-9-]{36}$/i', $token ) ) {
		return failure( __( 'Invalid article reservation identity.', 'powerpub-connector' ), 400 );
	}
	$value = settings();
	$key   = 'powerpub_reservation_' . hash( 'sha256', $value['site_id'] . ':' . $token );
	$state = get_option( $key );
	if ( $state && ! empty( $state['post_id'] ) ) {
		$post = managed_post( (int) $state['post_id'] );
		return is_wp_error( $post ) ? $post : ( 'GET' === $request->get_method() ? array( 'article' => post_item( $post ) ) : post_item( $post ) );
	}
	if ( $state ) {
		return failure( __( 'An earlier reservation is unresolved. No duplicate article was created; ask the administrator to inspect the private reservation.', 'powerpub-connector' ) );
	}
	if ( 'GET' === $request->get_method() ) {
		return array( 'article' => null );
	}
	// Atomic option insertion is the cross-process reservation claim.
	if ( ! add_option( $key, array( 'post_id' => 0 ), '', false ) ) {
		return failure( __( 'This reservation is already in progress. Retry without creating another article.', 'powerpub-connector' ) );
	}
	$id = wp_insert_post(
		array(
			'post_type'    => 'post',
			'post_status'  => 'draft',
'comment_status' => 'closed',
'ping_status' => 'closed',
'post_author'  => (int) $value['actor'],
			'post_title'   => 'PowerPub draft ' . $token,
			'post_name'    => 'powerpub-' . $token,
			'post_content' => '',
			'meta_input'   => array( '_powerpub_site_id' => $value['site_id'], '_powerpub_installation' => $value['installation_id'] ),
		),
		true
	);
	if ( is_wp_error( $id ) ) {
		delete_option( $key );
		return $id;
	}
	update_option( $key, array( 'post_id' => $id ), false );
	$post = get_post( $id );
	update_post_meta( $id, '_powerpub_fingerprint', fingerprint( $post ) );
	return post_item( $post );
}

function copy_image( string $url, string $alt, int $parent ) {
if ( ! content_can( 'upload_files' ) || '' === trim( $alt ) || strlen( $alt ) > 500 ||
		'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) || ! wp_http_validate_url( $url ) ) {
		return failure( __( 'Images require upload permission, a public HTTPS address and meaningful alternative text.', 'powerpub-connector' ), 400 );
	}
	$key = '_powerpub_image_' . hash( 'sha256', $url );
	$id  = (int) get_post_meta( $parent, $key, true );
	if ( $id && wp_attachment_is_image( $id ) && (int) get_post( $id )->post_parent === $parent ) {
		update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $alt ) );
		return $id;
	}
	$response = wp_safe_remote_get( $url, array( 'timeout' => 15, 'redirection' => 0, 'limit_response_size' => 15000001 ) );
	if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
		return failure( __( 'Image download failed. The live article was not changed.', 'powerpub-connector' ), 400 );
	}
	$bytes = wp_remote_retrieve_body( $response );
	if ( ! $bytes || strlen( $bytes ) > 15000000 ) {
		return failure( __( 'Image must be smaller than 15 MB.', 'powerpub-connector' ), 400 );
	}
	$size = @getimagesizefromstring( $bytes );
	$exts = array( 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif', 'image/avif' => 'avif' );
	if ( ! $size || ! isset( $exts[ $size['mime'] ] ) ) {
		return failure( __( 'The downloaded content is not a supported image.', 'powerpub-connector' ), 400 );
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$tmp = wp_tempnam( 'powerpub-image' );
	if ( ! $tmp || false === file_put_contents( $tmp, $bytes ) ) {
		return failure( __( 'WordPress could not stage the image.', 'powerpub-connector' ), 500 );
	}
$id = media_handle_sideload( array( 'name' => 'powerpub-' . substr( hash( 'sha256', $url ), 0, 16 ) . '.' . $exts[ $size['mime'] ], 'tmp_name' => $tmp ), $parent, null, array( 'post_author' => (int) settings()['actor'] ) );
	if ( is_wp_error( $id ) ) {
		wp_delete_file( $tmp );
		return $id;
	}
	update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $alt ) );
	update_post_meta( $parent, $key, $id );
	return $id;
}

function article_update( \WP_REST_Request $request ) {
	$id   = (int) $request['id'];
	$post = managed_post( $id );
	if ( is_wp_error( $post ) ) {
		return $post;
	}
	$data = $request->get_json_params();
if ( is_array( $data ) && isset( $data['adLayout'] ) ) {
  $layout = validate_ad_layout( $data['adLayout'] );
  if ( is_wp_error( $layout ) ) { return $layout; }
}
	if ( ! is_array( $data ) || ! is_string( $data['revisionKey'] ?? null ) || strlen( $data['revisionKey'] ) > 160 ||
! is_string( $data['slug'] ?? null ) ||
// Preserve an existing native slug (including WordPress percent-encoded
// Unicode); newly chosen slugs still use the restricted PowerPub contract.
! ( ( '' !== $post->post_name && $data['slug'] === $post->post_name && strlen( $data['slug'] ) <= 200 ) ||
( strlen( $data['slug'] ) <= 180 && preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $data['slug'] ) ) ) ||
! is_string( $data['title'] ?? null ) || '' === trim( $data['title'] ) ||
		! is_string( $data['content'] ?? null ) || strlen( $data['content'] ) > 1000000 ||
		! in_array( $data['mode'] ?? '', array( 'draft', 'publish' ), true ) ) {
		return failure( __( 'Invalid article content, slug or operation identity.', 'powerpub-connector' ), 400 );
	}
	foreach ( array( 'excerpt', 'authorId', 'categoryId', 'featuredMediaId', 'seoTitleField', 'seoDescriptionField', 'seoTitle', 'seoDescription', 'heroImageUrl', 'heroImageAlt' ) as $key ) {
		if ( isset( $data[ $key ] ) && ( ! is_string( $data[ $key ] ) || strlen( $data[ $key ] ) > 3000 ) ) {
			return failure( __( 'An article setting contains invalid data.', 'powerpub-connector' ), 400 );
		}
	}
	if ( strlen( $data['title'] ) > 300 ) {
		return failure( __( 'Article title is too long.', 'powerpub-connector' ), 400 );
	}
	foreach ( array( 'authorId', 'categoryId', 'featuredMediaId' ) as $key ) {
		if ( ! empty( $data[ $key ] ) && ! preg_match( '/^[1-9][0-9]*$/', $data[ $key ] ) ) {
			return failure( __( 'Article author, category and media identifiers must be positive integers.', 'powerpub-connector' ), 400 );
		}
	}
	$lock = 'powerpub_post_lock_' . $id;
	if ( ! add_option( $lock, time(), '', false ) ) {
		return failure( __( 'Another update is in progress or unresolved. No second write was made.', 'powerpub-connector' ) );
	}
	$slug_lock = 'powerpub_slug_' . hash( 'sha256', settings()['site_id'] . ':' . $data['slug'] );
	if ( ! add_option( $slug_lock, time(), '', false ) ) {
		delete_option( $lock );
		return failure( __( 'Another article operation is using this slug. Retry after it completes.', 'powerpub-connector' ) );
	}
	try {
		$post = get_post( $id );
		$hash = hash( 'sha256', wp_json_encode( $data ) );
		$last = get_post_meta( $id, '_powerpub_last_operation', true );
		if ( $last && $last['key'] === $data['revisionKey'] ) {
			return hash_equals( $last['hash'], $hash ) ? $last['result'] : failure( __( 'This operation identity was already used for different content.', 'powerpub-connector' ) );
		}
		$saved = get_post_meta( $id, '_powerpub_fingerprint', true );
$docs_expected = $data['docsExpectedVersion'] ?? null;
if ( null !== $docs_expected && ( ! is_string( $docs_expected ) || ! hash_equals( docs_fingerprint( $post ), $docs_expected ) ) ) {
return failure( __( 'The reviewed WordPress revision changed. Read the post again before updating.', 'powerpub-connector' ) );
}
if ( null === $docs_expected && ( ! $saved || ! hash_equals( $saved, fingerprint( $post ) ) ) ) {
			return failure( __( 'This article was edited outside PowerPub. Reconcile those changes before publishing.', 'powerpub-connector' ) );
		}
if ( 'publish' === $data['mode'] && ! content_can( 'publish_posts' ) ) {
			return failure( __( 'This account cannot publish posts.', 'powerpub-connector' ), 403 );
		}
		if ( 'publish' === $post->post_status && 'draft' === $data['mode'] ) {
			return failure( __( 'Keep edits local or explicitly unpublish before saving a remote draft.', 'powerpub-connector' ) );
		}
		$collision = get_posts( array( 'name' => $data['slug'], 'post_type' => 'post', 'post_status' => array( 'draft', 'publish', 'future', 'pending', 'private' ), 'numberposts' => 2 ) );
		foreach ( $collision as $other ) {
			if ( $other->ID !== $id ) {
				return failure( __( 'Another post already uses this slug. It was not overwritten.', 'powerpub-connector' ) );
			}
		}
		$author = empty( $data['authorId'] ) ? (int) $post->post_author : absint( $data['authorId'] );
if ( ! user_can( $author, 'edit_posts' ) || ( $author !== (int) settings()['actor'] && ! content_can( 'edit_others_posts' ) ) ) {
			return failure( __( 'The selected author is not permitted.', 'powerpub-connector' ), 403 );
		}
		$categories = empty( $data['categoryId'] ) ? wp_get_post_categories( $id ) : array( absint( $data['categoryId'] ) );
if ( isset( $data['categoryIds'] ) ) {
if ( ! is_array( $data['categoryIds'] ) || count( $data['categoryIds'] ) > 20 ) {
return failure( __( 'Choose up to 20 permitted categories.', 'powerpub-connector' ), 400 );
}
$categories = array();
foreach ( $data['categoryIds'] as $category ) {
if ( ! is_int( $category ) || $category < 1 ) {
return failure( __( 'A category identifier is invalid.', 'powerpub-connector' ), 400 );
}
$categories[] = $category;
}
}
		foreach ( $categories as $category ) {
if ( ! term_exists( $category, 'category' ) || ! content_can( 'assign_term', (int) $category ) ) {
				return failure( __( 'The selected category does not exist.', 'powerpub-connector' ), 400 );
			}
		}
$tags = null;
if ( isset( $data['tagIds'] ) ) {
if ( ! is_array( $data['tagIds'] ) || count( $data['tagIds'] ) > 50 ) {
return failure( __( 'Choose up to 50 permitted existing tags.', 'powerpub-connector' ), 400 );
}
$tags = array();
foreach ( $data['tagIds'] as $tag ) {
if ( ! is_int( $tag ) || $tag < 1 || ! term_exists( $tag, 'post_tag' ) || ! content_can( 'assign_term', $tag ) ) {
return failure( __( 'The selected tag does not exist.', 'powerpub-connector' ), 400 );
}
$tags[] = $tag;
}
}
$seo = array();
foreach ( array( 'seoTitleField' => 'seoTitle', 'seoDescriptionField' => 'seoDescription' ) as $field => $source ) {
			if ( empty( $data[ $field ] ) ) {
				continue;
			}
			$key    = sanitize_key( $data[ $field ] );
			$schema = get_registered_meta_keys( 'post', 'post' )[ $key ] ?? null;
if ( ! in_array( $key, seo_fields(), true ) || str_starts_with( $key, '_powerpub_' ) || ! $schema || empty( $schema['show_in_rest'] ) || 'string' !== $schema['type'] || ! content_can( 'edit_post_meta', $id, $key ) ) {
				return failure( __( 'This SEO field is not registered and writable through the WordPress REST API.', 'powerpub-connector' ), 400 );
			}
			$seo[ $key ] = sanitize_text_field( $data[ $source ] ?? '' );
		}
		$html = wp_kses_post( $data['content'] );
// Imported editorial HTML is static content, not an instruction to execute
// dynamic blocks or arbitrary shortcodes registered by other plugins.
$html = preg_replace( '/<!--.*?(?:-->|$)/s', '', $html );
		if ( str_contains( $html, '<img' ) ) {
			if ( ! class_exists( '\\DOMDocument' ) ) {
				return failure( __( 'PHP DOM support is required for article images.', 'powerpub-connector' ), 400 );
			}
			$dom = new \DOMDocument();
			$old = libxml_use_internal_errors( true );
			$dom->loadHTML( '<?xml encoding="UTF-8"><div id="pp-body">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET );
			libxml_clear_errors();
			libxml_use_internal_errors( $old );
			$images = $dom->getElementsByTagName( 'img' );
			if ( $images->length > 10 ) {
				return failure( __( 'Use at most ten inline images per article.', 'powerpub-connector' ), 400 );
			}
			foreach ( $images as $image ) {
				$media = copy_image( $image->getAttribute( 'src' ), $image->getAttribute( 'alt' ), $id );
				if ( is_wp_error( $media ) ) {
					return $media;
				}
				$image->setAttribute( 'src', wp_get_attachment_url( $media ) );
				$image->removeAttribute( 'srcset' );
			}
			$html = '';
			foreach ( $dom->getElementById( 'pp-body' )->childNodes as $child ) {
				$html .= $dom->saveHTML( $child );
			}
		}
		$featured = empty( $data['featuredMediaId'] ) ? 0 : absint( $data['featuredMediaId'] );
		if ( ! empty( $data['heroImageUrl'] ) ) {
			$featured = copy_image( (string) $data['heroImageUrl'], (string) ( $data['heroImageAlt'] ?? '' ), $id );
			if ( is_wp_error( $featured ) ) {
				return $featured;
			}
} elseif ( $featured && ( ! wp_attachment_is_image( $featured ) || ! content_can( 'edit_post', $featured ) ) ) {
			return failure( __( 'The featured image is not accessible.', 'powerpub-connector' ), 403 );
		}
$result = wp_update_post( wp_slash( array( 'ID' => $id, 'post_title' => static_article_markup( sanitize_text_field( $data['title'] ) ), 'post_name' => $data['slug'],
'post_content' => static_article_markup( $html, true ), 'post_excerpt' => static_article_markup( sanitize_textarea_field( $data['excerpt'] ?? '' ) ), 'post_status' => 'publish' === $data['mode'] ? 'publish' : 'draft',
'comment_status' => 'open', 'ping_status' => 'closed',
'post_author' => $author, 'post_category' => $categories ) ), true );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( $featured ) {
			set_post_thumbnail( $id, $featured );
		}
if ( null !== $tags ) {
$tag_result = wp_set_post_terms( $id, $tags, 'post_tag' );
if ( is_wp_error( $tag_result ) ) { return $tag_result; }
}
		foreach ( $seo as $key => $text ) {
			update_post_meta( $id, $key, $text );
		}
		update_post_meta( $id, '_powerpub_seo_snapshot', $seo );
if ( isset( $layout ) ) { update_post_meta( $id, '_powerpub_ad_layout', wp_slash( wp_json_encode( $layout ) ) ); }
		update_post_meta( $id, '_powerpub_fingerprint', fingerprint( get_post( $id ) ) );
		$item = post_item( get_post( $id ) );
		update_post_meta( $id, '_powerpub_last_operation', array( 'key' => $data['revisionKey'], 'hash' => $hash, 'result' => $item ) );
		return $item;
	} finally {
		delete_option( $lock );
		delete_option( $slug_lock );
	}
}

function article_unpublish( \WP_REST_Request $request ) {
	$post = managed_post( (int) $request['id'] );
	if ( is_wp_error( $post ) ) {
		return $post;
	}
// Legacy callers retain draft semantics; the new client explicitly requests Trash.
$trash = 'trash' === $request->get_param( 'status' );
if ( $trash && ( ! defined( 'EMPTY_TRASH_DAYS' ) || EMPTY_TRASH_DAYS < 1 ) ) {
return failure( __( 'WordPress Trash is disabled. No post was permanently deleted.', 'powerpub-connector' ) );
}
if ( $trash && ! content_can( 'delete_post', $post->ID ) ) {
return failure( __( 'This account cannot move this post to Trash.', 'powerpub-connector' ), 403 );
}
if ( ( $trash ? 'trash' : 'draft' ) === $post->post_status ) {
		return array( 'unpublished' => true );
	}
	$lock = 'powerpub_post_lock_' . $post->ID;
	if ( ! add_option( $lock, time(), '', false ) ) {
		return failure( __( 'Another article operation is unresolved.', 'powerpub-connector' ) );
	}
	try {
		if ( ! hash_equals( (string) get_post_meta( $post->ID, '_powerpub_fingerprint', true ), fingerprint( get_post( $post->ID ) ) ) ) {
			return failure( __( 'The remote article changed outside PowerPub. No content was overwritten.', 'powerpub-connector' ) );
		}
$result = $trash ? wp_trash_post( $post->ID ) : wp_update_post( array( 'ID' => $post->ID, 'post_status' => 'draft' ), true );
if ( ! $result ) {
return failure( __( 'WordPress did not move the post to Trash.', 'powerpub-connector' ) );
}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		delete_post_meta( $post->ID, '_powerpub_last_operation' );
		update_post_meta( $post->ID, '_powerpub_fingerprint', fingerprint( get_post( $post->ID ) ) );
		return array( 'unpublished' => true );
	} finally {
		delete_option( $lock );
	}
}

/** A narrow taxonomy API under the existing administrator-approved connection. */
function taxonomy_terms( \WP_REST_Request $request ) {
$taxonomy = 'categories' === $request['kind'] ? 'category' : 'post_tag';
if ( 'POST' === $request->get_method() ) {
if ( ! content_can( 'manage_categories' ) ) {
return failure( __( 'This account cannot create categories or tags.', 'powerpub-connector' ), 403 );
}
$data = $request->get_json_params();
if ( ! is_array( $data ) || ! is_string( $data['name'] ?? null ) || '' === trim( $data['name'] ) || strlen( $data['name'] ) > 240 ) {
return failure( __( 'Choose a valid term name.', 'powerpub-connector' ), 400 );
}
$name = sanitize_text_field( $data['name'] );
$existing = term_exists( $name, $taxonomy );
if ( ! $existing ) { $existing = wp_insert_term( $name, $taxonomy ); }
if ( is_wp_error( $existing ) ) { return $existing; }
$term = get_term( (int) ( is_array( $existing ) ? $existing['term_id'] : $existing ), $taxonomy );
if ( is_wp_error( $term ) || ! $term ) { return failure( __( 'Term creation was not confirmed.', 'powerpub-connector' ) ); }
return array( 'id' => (int) $term->term_id, 'name' => $term->name, 'slug' => $term->slug,
'description' => $term->description, 'parent' => (int) $term->parent );
}
$page = max( 1, (int) $request->get_param( 'page' ) );
$terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false, 'number' => 100, 'offset' => ( $page - 1 ) * 100, 'orderby' => 'term_id', 'order' => 'ASC' ) );
if ( is_wp_error( $terms ) ) { return $terms; }
return array_map( function ( $term ) {
return array( 'id' => (int) $term->term_id, 'name' => $term->name, 'slug' => $term->slug,
'description' => $term->description, 'parent' => (int) $term->parent );
}, $terms );
}

add_action(
	'rest_api_init',
	function (): void {
		register_rest_route( 'powerpub/v1', '/pairings/(?P<id>[a-f0-9-]{36})', array( 'methods' => 'GET', 'callback' => __NAMESPACE__ . '\\pairing_public', 'permission_callback' => '__return_true' ) );
		register_rest_route( 'powerpub/v1', '/pairings/(?P<id>[a-f0-9-]{36})/install', array( 'methods' => 'POST', 'callback' => __NAMESPACE__ . '\\pairing_install', 'permission_callback' => '__return_true' ) );
		register_rest_route( 'powerpub/v1', '/connection', array( 'methods' => 'GET', 'callback' => __NAMESPACE__ . '\\connection_report', 'permission_callback' => __NAMESPACE__ . '\\grant_permission' ) );
register_rest_route( 'powerpub/v1', '/taxonomy/(?P<kind>categories|tags)', array( 'methods' => 'GET,POST', 'callback' => __NAMESPACE__ . '\\taxonomy_terms', 'permission_callback' => __NAMESPACE__ . '\\grant_permission' ) );
register_rest_route( 'powerpub/v1', '/permalinks', array( 'methods' => 'GET', 'callback' => __NAMESPACE__ . '\\permalink_report', 'permission_callback' => __NAMESPACE__ . '\\grant_permission' ) );
		register_rest_route( 'powerpub/v1', '/reservations/(?P<token>[a-f0-9-]{36})', array( 'methods' => 'GET,POST', 'callback' => __NAMESPACE__ . '\\reservation', 'permission_callback' => __NAMESPACE__ . '\\grant_permission' ) );
		register_rest_route( 'powerpub/v1', '/posts/(?P<id>[0-9]+)', array( 'methods' => 'POST', 'callback' => __NAMESPACE__ . '\\article_update', 'permission_callback' => __NAMESPACE__ . '\\grant_permission' ) );
register_rest_route( 'powerpub/v1', '/posts/(?P<id>[0-9]+)', array( 'methods' => 'GET', 'callback' => __NAMESPACE__ . '\\article_read', 'permission_callback' => __NAMESPACE__ . '\\grant_permission' ) );
		register_rest_route( 'powerpub/v1', '/posts/(?P<id>[0-9]+)/unpublish', array( 'methods' => 'POST', 'callback' => __NAMESPACE__ . '\\article_unpublish', 'permission_callback' => __NAMESPACE__ . '\\grant_permission' ) );
	register_rest_route( 'powerpub/v1', '/disconnect', array( 'methods' => 'POST', 'callback' => __NAMESPACE__ . '\\revoke_connection', 'permission_callback' => __NAMESPACE__ . '\\revocation_permission' ) );
	}
);
