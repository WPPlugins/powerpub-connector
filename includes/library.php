<?php
namespace PowerPubConnector;
defined( 'ABSPATH' ) || exit;

/** Existing grants do not silently acquire access to unrelated posts. */
function library_permission( \WP_REST_Request $request ) {
$permission = grant_permission( $request );
if ( true !== $permission ) { return $permission; }
if ( empty( settings()['library_enabled'] ) ) {
return failure( __( 'Enable Website article management in PowerPub Connector settings first.', 'powerpub-connector' ), 403 );
}
return true;
}

function library_version( array $post ): string {
return hash( 'sha256', wp_json_encode( array(
$post['id'], $post['modified_gmt'], $post['status'], $post['title']['raw'],
$post['content']['raw'], $post['excerpt']['raw'], $post['slug'],
), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
}

function library_create_category( \WP_REST_Request $request ) {
if ( empty( settings()['library_folders_enabled'] ) || ! content_can( 'manage_categories' ) ) {
return failure( __( 'An administrator must explicitly enable category creation for this connection.', 'powerpub-connector' ), 403 );
}
$data = $request->get_json_params();
if ( ! is_array( $data ) || ! is_string( $data['name'] ?? null ) ||
! preg_match( '/^[A-Za-z0-9][A-Za-z0-9._ -]{0,79}$/D', $data['name'] ) ||
preg_match( '/[. ]$/', $data['name'] ) || ! is_int( $data['parent'] ?? 0 ) || ( $data['parent'] ?? 0 ) < 0 ) {
return failure( __( 'Provide a safe child category name and parent. The website root cannot be changed.', 'powerpub-connector' ), 400 );
}
$parent = $data['parent'] ?? 0;
if ( $parent && ! term_exists( $parent, 'category' ) ) { return failure( __( 'Category parent not found.', 'powerpub-connector' ), 400 ); }
$term = wp_insert_term( sanitize_text_field( $data['name'] ), 'category', array( 'parent' => $parent ) );
return is_wp_error( $term ) ? $term : array( 'id' => (int) $term['term_id'], 'name' => $data['name'], 'parent' => $parent );
}

/** Minimal native fields needed by the library. Never forward a privileged core REST request. */
function library_row( \WP_Post $post ): array {
return array( 'id' => $post->ID, 'title' => array( 'raw' => $post->post_title ),
'content' => array( 'raw' => $post->post_content ), 'excerpt' => array( 'raw' => $post->post_excerpt ),
'modified_gmt' => mysql_to_rfc3339( $post->post_modified_gmt ), 'status' => $post->post_status, 'slug' => $post->post_name,
'date' => mysql_to_rfc3339( $post->post_date ), 'date_gmt' => mysql_to_rfc3339( $post->post_date_gmt ),
'author' => (int) $post->post_author, 'featured_media' => (int) get_post_thumbnail_id( $post->ID ),
'comment_status' => $post->comment_status, 'categories' => wp_get_post_categories( $post->ID ),
'tags' => wp_get_post_tags( $post->ID, array( 'fields' => 'ids' ) ), 'link' => get_permalink( $post ) );
}

function library_visible( \WP_Post $post ): bool {
return 'post' === $post->post_type && in_array( $post->post_status, array( 'publish', 'draft', 'pending', 'private', 'future' ), true )
&& content_can( 'edit_post', $post->ID ) && ( ! get_post_meta( $post->ID, '_powerpub_site_id', true )
|| ( get_post_meta( $post->ID, '_powerpub_site_id', true ) === settings()['site_id'] &&
get_post_meta( $post->ID, '_powerpub_installation', true ) === settings()['installation_id'] ) );
}

/**
 * Filter ownership after bounded native post queries, without a postmeta anti-join.
 * Count visible rows, not candidates: foreign/private rows must not truncate pages.
 */
function library_posts( array $args, int $limit, int $page ): array {
$offset = ( $page - 1 ) * $limit;
$visible = 0;
$rows = array();
$batch_size = 100;
for ( $batch = 1; ; $batch++ ) {
$posts = get_posts( array_merge( $args, array( 'numberposts' => $batch_size, 'paged' => $batch ) ) );
foreach ( $posts as $post ) {
if ( ! library_visible( $post ) ) { continue; }
if ( $visible++ < $offset ) { continue; }
$rows[] = library_row( $post );
if ( count( $rows ) === $limit ) { return $rows; }
}
if ( count( $posts ) < $batch_size ) { return $rows; }
}
}

function library_request( \WP_REST_Request $request ) {
$id = absint( $request->get_url_params()['id'] ?? 0 );
if ( ! $id ) {
$route = str_ends_with( $request->get_route(), '/categories' ) ? 'categories' : 'posts';
$limit = min( 100, max( 1, absint( $request['per_page'] ?? 50 ) ) );
$page = min( 100000, max( 1, absint( $request['page'] ?? 1 ) ) );
if ( 'categories' === $route ) {
$terms = get_categories( array( 'hide_empty' => false, 'number' => $limit, 'offset' => ( $page - 1 ) * $limit ) );
return array_map( static fn( $t ) => array( 'id' => $t->term_id, 'name' => $t->name, 'parent' => $t->parent ), $terms );
}
$args = array( 'post_type' => 'post', 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ),
'orderby' => array( 'date' => 'DESC', 'ID' => 'DESC' ) );
if ( ! content_can( 'edit_others_posts' ) ) { $args['author'] = (int) settings()['actor']; }
if ( ! empty( $request['categories'] ) ) { $args['category'] = absint( $request['categories'] ); }
return library_posts( $args, $limit, $page );
}
$original = get_post( $id );
if ( ! $original || ! library_visible( $original ) ) { return failure( __( 'This post is not available to this connection.', 'powerpub-connector' ), 403 ); }
$post = library_row( $original );
if ( 'GET' === $request->get_method() ) { return $post; }
$data = $request->get_json_params();
if ( ! is_array( $data ) || ! is_string( $data['expectedVersion'] ?? null ) ||
! hash_equals( library_version( $post ), $data['expectedVersion'] ) ) {
return failure( __( 'The original changed. Refresh it before proceeding.', 'powerpub-connector' ) );
}
$value = settings();
$bound = get_post_meta( $id, '_powerpub_site_id', true );
if ( $bound && $bound !== ( $value['site_id'] ?? '' ) ) {
return failure( __( 'This post belongs to another PowerPub website.', 'powerpub-connector' ), 403 );
}
if ( 'DELETE' === $request->get_method() ) {
if ( ! content_can( 'delete_post', $id ) || ! EMPTY_TRASH_DAYS ) {
return failure( __( 'You cannot delete this post.', 'powerpub-connector' ), 403 );
}
$trashed = wp_trash_post( $id );
return $trashed ? library_row( get_post( $id ) ) : failure( __( 'WordPress did not confirm Trash.', 'powerpub-connector' ) );
}
if ( str_ends_with( $request->get_route(), '/move' ) ) {
$target = $data['targetFolder'] ?? '';
$source = $data['sourceFolder'] ?? '';
if ( ! is_string( $target ) || ! preg_match( '/^[1-9][0-9]*$/D', $target ) ||
! is_string( $source ) || ( '' !== $source && ! preg_match( '/^[1-9][0-9]*$/D', $source ) ) || $source === $target ) {
return failure( __( 'Choose a different existing category, not the home/root container.', 'powerpub-connector' ), 400 );
}
if ( ! content_can( 'assign_term', (int) $target ) || ! term_exists( (int) $target, 'category' ) ) {
return failure( __( 'You cannot assign this destination category.', 'powerpub-connector' ), 403 );
}
$categories = array_map( 'intval', $post['categories'] ?? array() );
if ( '' !== $source && ! in_array( (int) $source, $categories, true ) ) {
return failure( __( 'The source category changed. Refresh before moving.', 'powerpub-connector' ) );
}
$categories = array_values( array_unique( array_merge( array_filter( $categories, fn( $category ) => $category !== (int) $source ), array( (int) $target ) ) ) );
// Only taxonomy membership changes: content, visibility, slug, comments and media remain untouched.
$saved = wp_set_post_categories( $id, $categories );
return is_wp_error( $saved ) ? $saved : library_row( get_post( $id ) );
}
if ( ! is_string( $data['articleId'] ?? null ) ||
! preg_match( '/^[a-f0-9-]{36}$/', $data['articleId'] ) ) {
return failure( __( 'Invalid PowerPub article identity.', 'powerpub-connector' ), 400 );
}
$original = get_post( $id );
// Seed the managed-update guard only from the exact reviewed content. A read
// between the version check and adoption must not bless a new outside edit.
if ( ! $original || $original->post_title !== $post['title']['raw'] ||
$original->post_content !== $post['content']['raw'] ||
$original->post_excerpt !== $post['excerpt']['raw'] ||
$original->post_name !== $post['slug'] || $original->post_status !== $post['status'] ) {
return failure( __( 'The original changed. Refresh it before proceeding.', 'powerpub-connector' ) );
}
update_post_meta( $id, '_powerpub_site_id', $value['site_id'] );
update_post_meta( $id, '_powerpub_installation', $value['installation_id'] );
// The version was explicitly checked above. Establish the same conflict baseline
// as a managed reservation, without changing the original's content or visibility.
update_post_meta( $id, '_powerpub_fingerprint', fingerprint( $original ) );
// Adoption changes no post content, visibility, slug or comments.
return array( 'id' => $id, 'adopted' => true );
}

add_action( 'rest_api_init', function() {
register_rest_route( 'powerpub/v1', '/library/capabilities', array(
'methods' => 'GET', 'permission_callback' => __NAMESPACE__ . '\\library_permission',
'callback' => function() { return array( 'version' => 1, 'site_id' => settings()['site_id'],
'scopes' => array( 'list', 'read', 'update', 'delete' ),
'moves' => array( 'categories' => true ),
'folders' => array( 'create' => ! empty( settings()['library_folders_enabled'] ) && content_can( 'manage_categories' ), 'kind' => 'category' ) ); },
) );
foreach ( array( '/library/posts', '/library/categories', '/library/posts/(?P<id>[0-9]+)' ) as $route ) {
register_rest_route( 'powerpub/v1', $route, array( 'methods' => 'GET',
'callback' => __NAMESPACE__ . '\\library_request', 'permission_callback' => __NAMESPACE__ . '\\library_permission' ) );
}
register_rest_route( 'powerpub/v1', '/library/posts/(?P<id>[0-9]+)/adopt', array(
'methods' => 'POST', 'callback' => __NAMESPACE__ . '\\library_request',
'permission_callback' => __NAMESPACE__ . '\\library_permission' ) );
register_rest_route( 'powerpub/v1', '/library/posts/(?P<id>[0-9]+)/move', array(
'methods' => 'POST', 'callback' => __NAMESPACE__ . '\\library_request',
'permission_callback' => __NAMESPACE__ . '\\library_permission' ) );
register_rest_route( 'powerpub/v1', '/library/categories', array(
'methods' => 'POST', 'callback' => __NAMESPACE__ . '\\library_create_category',
'permission_callback' => __NAMESPACE__ . '\\library_permission' ) );
register_rest_route( 'powerpub/v1', '/library/posts/(?P<id>[0-9]+)', array(
'methods' => 'DELETE', 'callback' => __NAMESPACE__ . '\\library_request',
'permission_callback' => __NAMESPACE__ . '\\library_permission' ) );
} );
