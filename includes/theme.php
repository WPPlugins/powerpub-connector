<?php
namespace PowerPubConnector;

defined( 'ABSPATH' ) || exit;

function theme_token_labels(): array {
	return array(
		'fontFamily' => __( 'Body font family', 'powerpub-connector' ),
		'headingFontFamily' => __( 'Heading font family', 'powerpub-connector' ),
		'fontSize' => __( 'Body font size', 'powerpub-connector' ),
		'textColor' => __( 'Text color', 'powerpub-connector' ),
		'backgroundColor' => __( 'Background color', 'powerpub-connector' ),
		'accentColor' => __( 'Link/accent color', 'powerpub-connector' ),
		'headingColor' => __( 'Heading color', 'powerpub-connector' ),
	);
}

/** Accept scalar tokens, never CSS, selectors, scripts, URLs or HTML. */
function valid_theme_tokens( array $tokens ): bool {
	if ( count( $tokens ) !== 7 || array_diff( array_keys( theme_token_labels() ), array_keys( $tokens ) ) ) {
		return false;
	}
	foreach ( $tokens as $key => $value ) {
		if ( ! is_string( $value ) || strlen( $value ) > 240 ) {
			return false;
		}
		if ( in_array( $key, array( 'fontFamily', 'headingFontFamily' ), true ) ) {
			if ( ! preg_match( '/^[a-z0-9 ,\'"-]+$/iD', $value ) || ! preg_match( '/[a-z]/i', $value ) ||
				substr_count( $value, '"' ) % 2 || substr_count( $value, "'" ) % 2 ||
				preg_match( '/expression|url|import|javascript/i', $value ) ) {
				return false;
			}
		} elseif ( 'fontSize' === $key ) {
			if ( ! preg_match( '/^(?:(?:1[2-9]|2[0-4])px|(?:0\.[89]|1(?:\.[0-5])?)rem)$/D', $value ) ) {
				return false;
			}
		} else {
			if ( strlen( $value ) > 120 || ! preg_match( '/^(?:\#(?:[a-f0-9]{3}|[a-f0-9]{4}|[a-f0-9]{6}|[a-f0-9]{8})|(?:rgb|rgba|hsl|hsla|oklch|oklab)\([0-9.,% \/\+\-]+\)|black|white|transparent|inherit|currentColor)$/iD', $value ) ) {
				return false;
			}
			if ( preg_match( '/^rgba?\(/i', $value ) ) {
				preg_match_all( '/\d+(?:\.\d+)?/', $value, $numbers );
				foreach ( array_slice( $numbers[0], 0, 3 ) as $number ) {
					if ( (float) $number > 255 ) {
						return false;
					}
				}
			}
		}
	}
	return true;
}

/**
 * Discover scalar theme values from WordPress global styles and its generated
 * global stylesheet. Never request arbitrary remote CSS or execute page scripts.
 */
function detect_homepage_theme_tokens(): array {
	$global_styles = function_exists( 'wp_get_global_styles' ) ? wp_get_global_styles() : array();
	$global_settings = function_exists( 'wp_get_global_settings' ) ? wp_get_global_settings() : array();
	$styles = is_array( $global_styles['styles'] ?? null ) ? $global_styles['styles'] : $global_styles;
	$preset_values = array();

	$collect_presets = null;
	$collect_presets = static function ( $value ) use ( &$preset_values, &$collect_presets ): void {
		if ( ! is_array( $value ) ) {
			return;
		}
		if ( isset( $value['slug'] ) && is_string( $value['slug'] ) ) {
			foreach ( array( 'color', 'fontFamily', 'size' ) as $field ) {
				if ( isset( $value[ $field ] ) && is_string( $value[ $field ] ) ) {
					$type = array( 'color' => 'color', 'fontFamily' => 'font-family', 'size' => 'font-size' )[ $field ];
					$key = sanitize_title( $value['slug'] );
					if ( '' !== $key ) {
						$preset_values[ $type . ':' . $key ] = trim( $value[ $field ] );
					}
				}
			}
		}
		foreach ( $value as $child ) {
			if ( is_array( $child ) ) {
				$collect_presets( $child );
			}
		}
	};
	$collect_presets( $global_settings );

	$stylesheet = function_exists( 'wp_get_global_stylesheet' ) ? wp_get_global_stylesheet() : '';
	$stylesheet = is_string( $stylesheet ) ? preg_replace( '#/\*.*?\*/#s', '', $stylesheet ) : '';
	// WordPress generates these custom properties from the active theme's
	// theme.json and saved global styles. They are read as values, never run.
	preg_match_all( '/--wp--preset--(color|font-family|font-size)--([a-z0-9-]+)\s*:\s*([^;}]+)/i', $stylesheet, $variables, PREG_SET_ORDER );
	foreach ( $variables as $variable ) {
		$preset_values[ strtolower( $variable[1] ) . ':' . strtolower( $variable[2] ) ] = trim( $variable[3] );
	}

	$resolve = static function ( $value ) use ( &$preset_values ) {
		if ( ! is_string( $value ) || strlen( $value ) > 240 ) {
			return '';
		}
		$value = trim( preg_replace( '/\s*!important\s*$/i', '', $value ) );
		for ( $depth = 0; $depth < 4 && preg_match( '/var\(\s*--wp--preset--(color|font-family|font-size)--([a-z0-9-]+)\s*(?:,\s*([^)]*))?\)/i', $value ); $depth++ ) {
			$value = preg_replace_callback(
				'/var\(\s*--wp--preset--(color|font-family|font-size)--([a-z0-9-]+)\s*(?:,\s*([^)]*))?\)/i',
				static function ( $match ) use ( &$preset_values ) {
					$replacement = $preset_values[ strtolower( $match[1] ) . ':' . strtolower( $match[2] ) ] ?? ( $match[3] ?? '' );
					return is_string( $replacement ) ? $replacement : '';
				},
				$value
			);
		}
		return trim( $value );
	};

	$body = array(
		'fontFamily' => $resolve( $styles['typography']['fontFamily'] ?? '' ),
		'fontSize' => $resolve( $styles['typography']['fontSize'] ?? '' ),
		'textColor' => $resolve( $styles['color']['text'] ?? '' ),
		'backgroundColor' => $resolve( $styles['color']['background'] ?? '' ),
	);
	$heading = array(
		'fontFamily' => $resolve( $styles['elements']['h1']['typography']['fontFamily'] ?? '' ),
		'color' => $resolve( $styles['elements']['h1']['color']['text'] ?? '' ),
	);
	$accent = $resolve( $styles['elements']['link']['color']['text'] ?? '' );

	if ( '' !== $stylesheet ) {
		$css_body = array();
		$css_heading = array();
		$css_link = array();
		preg_match_all( '/([^{}]+)\{([^{}]*)\}/', $stylesheet, $rules, PREG_SET_ORDER );
		foreach ( $rules as $rule ) {
			$selector = trim( strtolower( $rule[1] ) );
			$is_body = (bool) preg_match( '/(?:^|[,\s])(?:body|html|:root|\.wp-site-blocks)(?:$|[\s.#:\[]>)/i', $selector );
			$is_heading = (bool) preg_match( '/(?:^|[,\s])(?:h1|h2|h3|\.wp-block-post-title)(?:$|[\s.#:\[]>)/i', $selector );
			$is_link = (bool) preg_match( '/(?:^|[,\s])a(?:$|[\s.#:\[]>)/i', $selector );
			if ( ! $is_body && ! $is_heading && ! $is_link ) {
				continue;
			}
			preg_match_all( '/(?:^|;)\s*(font-family|font-size|color|background-color)\s*:\s*([^;{}]+)/i', $rule[2], $declarations, PREG_SET_ORDER );
			foreach ( $declarations as $declaration ) {
				$property = strtolower( $declaration[1] );
				$value = $resolve( $declaration[2] );
				if ( '' === $value ) {
					continue;
				}
				if ( $is_body ) {
					$css_body[ $property ] = $value;
				}
				if ( $is_heading ) {
					$css_heading[ $property ] = $value;
				}
				if ( $is_link && 'color' === $property ) {
					$css_link['color'] = $value;
				}
			}
		}
		$body['fontFamily'] = $body['fontFamily'] ?: ( $css_body['font-family'] ?? '' );
		$body['fontSize'] = $body['fontSize'] ?: ( $css_body['font-size'] ?? '' );
		$body['textColor'] = $body['textColor'] ?: ( $css_body['color'] ?? '' );
		$body['backgroundColor'] = $body['backgroundColor'] ?: ( $css_body['background-color'] ?? '' );
		$heading['fontFamily'] = $heading['fontFamily'] ?: ( $css_heading['font-family'] ?? $body['fontFamily'] );
		$heading['color'] = $heading['color'] ?: ( $css_heading['color'] ?? $body['textColor'] );
		$accent = $accent ?: ( $css_link['color'] ?? '' );
	}

	$tokens = array(
		'fontFamily' => $body['fontFamily'],
		'headingFontFamily' => $heading['fontFamily'],
		'fontSize' => $body['fontSize'],
		'textColor' => $body['textColor'],
		'backgroundColor' => $body['backgroundColor'],
		'accentColor' => $accent,
		'headingColor' => $heading['color'],
	);
	if ( ! valid_theme_tokens( $tokens ) ) {
throw new \RuntimeException( esc_html__( 'Automatic detection found incomplete or unsupported theme styles. Review or enter the seven values manually; nothing has been shared.', 'powerpub-connector' ) );
	}
	return $tokens;
}

function theme_capability(): array {
	$value = settings();
	return array(
		'version' => 1,
		'enabled' => ! empty( $value['theme_enabled'] ) && ! empty( $value['token_hash'] ) &&
			valid_theme_tokens( is_array( $value['theme_tokens'] ?? null ) ? $value['theme_tokens'] : array() ),
		'site_id' => $value['site_id'] ?? '',
		'site_domain' => wp_parse_url( home_url( '/' ), PHP_URL_HOST ),
		'source_url' => home_url( '/' ),
		'installation_id' => $value['installation_id'] ?? '',
		'connection_id' => $value['connection_id'] ?? '',
	);
}

function theme_export() {
	$capability = theme_capability();
if ( ! content_can( 'edit_posts' ) || ! $capability['enabled'] ) {
		return failure( __( 'The administrator has not authorized theme sharing for this connection.', 'powerpub-connector' ), 403 );
	}
	$response = new \WP_REST_Response( array_merge( $capability, array( 'tokens' => settings()['theme_tokens'] ) ) );
	$response->header( 'Cache-Control', 'private, no-store' );
	return $response;
}

function save_theme_settings(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Administrator permission is required.', 'powerpub-connector' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'powerpub_connector_theme' );
	$value = settings();
	$enabled = isset( $_POST['pp_theme_enabled'] ) && '1' === $_POST['pp_theme_enabled'];
	$tokens = array();
	if ( $enabled ) {
$input = isset( $_POST['pp_theme_tokens'] ) && is_array( $_POST['pp_theme_tokens'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['pp_theme_tokens'] ) ) : array();
		foreach ( array_keys( theme_token_labels() ) as $key ) {
$tokens[ $key ] = isset( $input[ $key ] ) && is_string( $input[ $key ] ) ? trim( $input[ $key ] ) : '';
		}
		if ( ! valid_theme_tokens( $tokens ) ) {
			wp_die( esc_html__( 'Theme sharing was not saved. Supply seven valid homepage style values, not CSS or HTML. Font size must be 12–24px or 0.8–1.5rem.', 'powerpub-connector' ), '', array( 'response' => 400 ) );
		}
		$value['theme_tokens'] = $tokens;
unset( $value['theme_detected_tokens'], $value['theme_detected_source'], $value['theme_detected_at'], $value['theme_setup_warning'] );
	}
	$value['theme_enabled'] = $enabled;
update_option( connection_option(), $value, false );
wp_safe_redirect( environment_admin_url() );
	exit;
}
add_action( 'admin_post_powerpub_connector_theme', __NAMESPACE__ . '\\save_theme_settings' );

function detect_theme_settings(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Administrator permission is required.', 'powerpub-connector' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'powerpub_connector_detect_theme' );
	try {
		$value = settings();
		$value['theme_detected_tokens'] = detect_homepage_theme_tokens();
		$value['theme_detected_source'] = home_url( '/' );
		$value['theme_detected_at'] = gmdate( 'c' );
update_option( connection_option(), $value, false );
		set_transient( 'powerpub_connector_theme_notice_' . get_current_user_id(), __( 'Homepage styles detected. Review each value and explicitly save to authorize sharing; detection did not enable or send theme data.', 'powerpub-connector' ), 60 );
	} catch ( \Throwable $error ) {
		set_transient( 'powerpub_connector_notice_' . get_current_user_id(), sanitize_text_field( $error->getMessage() ), 60 );
	}
wp_safe_redirect( environment_admin_url(), 303 );
	exit;
}
add_action( 'admin_post_powerpub_connector_detect_theme', __NAMESPACE__ . '\\detect_theme_settings' );

function theme_settings_form(): void {
	$value = settings();
	$connected = ! empty( $value['token_hash'] );
	$theme_notice_key = 'powerpub_connector_theme_notice_' . get_current_user_id();
	$theme_notice = get_transient( $theme_notice_key );
	if ( $theme_notice ) {
		delete_transient( $theme_notice_key );
		echo '<div class="notice notice-success inline"><p>' . esc_html( $theme_notice ) . '</p></div>';
	}
	echo '<div class="notice notice-info inline"><h3>' . esc_html__( 'Next steps', 'powerpub-connector' ) . '</h3><ol>';
	if ( ! $connected ) {
		echo '<li>' . esc_html__( 'Connect this website to your PowerPub account above and confirm the exact website and account. Theme values are not shared until a connection is active.', 'powerpub-connector' ) . '</li>';
	}
echo '<li>' . esc_html__( 'Enable all options & connect automatically detects and authorizes a complete theme profile. Review the seven values below; use Detect homepage theme to refresh them if needed.', 'powerpub-connector' ) . '</li>';
	echo '<li>' . esc_html__( 'If detection misses a value, enter it from your WordPress theme settings. JavaScript-rendered styles and external stylesheets are not read or executed.', 'powerpub-connector' ) . '</li>';
echo '<li>' . esc_html__( 'You can independently disable or update sharing below and select Save theme sharing. These individual changes never change ad delivery or analytics.', 'powerpub-connector' ) . '</li>';
	echo '<li>' . esc_html__( 'In PowerPub, open this website’s settings, test the connection, then run Website theme detection, review the profile and save it.', 'powerpub-connector' ) . '</li>';
	echo '</ol></div>';
	echo '<hr><h2>' . esc_html__( 'Optional homepage theme sharing', 'powerpub-connector' ) . '</h2><p>' .
		esc_html__( 'Default connection setup authorizes sharing and detects this website’s WordPress global theme settings and generated global CSS. It does not run homepage JavaScript, request external stylesheets, or change the theme. Detection may be partial when styles come from JavaScript or external CSS. Only a complete validated profile is shared; review missing values below. Sharing can be disabled independently.', 'powerpub-connector' ) . '</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'powerpub_connector_detect_theme' );
environment_field();
		echo '<input type="hidden" name="action" value="powerpub_connector_detect_theme">';
		submit_button( __( 'Detect homepage theme', 'powerpub-connector' ), 'secondary' );
	echo '</form>';
	if ( ! empty( $value['theme_detected_tokens'] ) && ! empty( $value['theme_detected_at'] ) ) {
		echo '<p><strong>' . esc_html__( 'Last detected:', 'powerpub-connector' ) . '</strong> ' . esc_html( $value['theme_detected_at'] ) .
			' · ' . esc_html( __( 'Review the values below. Detection alone has not shared them.', 'powerpub-connector' ) ) . '</p>';
	}
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'powerpub_connector_theme' );
environment_field();
	echo '<input type="hidden" name="action" value="powerpub_connector_theme"><p><label><input type="checkbox" name="pp_theme_enabled" value="1" ' .
		checked( ! empty( $value['theme_enabled'] ), true, false ) . '> ' .
		esc_html__( 'Authorize sharing these homepage theme tokens with this PowerPub connection', 'powerpub-connector' ) . '</label></p>';
	foreach ( theme_token_labels() as $key => $label ) {
		$current = $value['theme_detected_tokens'][ $key ] ?? $value['theme_tokens'][ $key ] ?? '';
		echo '<p><label>' . esc_html( $label ) . '<br><input class="regular-text" maxlength="240" name="pp_theme_tokens[' .
			esc_attr( $key ) . ']" value="' . esc_attr( is_string( $current ) ? $current : '' ) . '"></label></p>';
	}
	submit_button( __( 'Save theme sharing', 'powerpub-connector' ) );
	echo '</form>';
}

add_action( 'rest_api_init', function (): void {
	register_rest_route( 'powerpub/v1', '/theme', array(
		'methods' => 'GET', 'callback' => __NAMESPACE__ . '\\theme_export',
		'permission_callback' => __NAMESPACE__ . '\\grant_permission',
	) );
} );
