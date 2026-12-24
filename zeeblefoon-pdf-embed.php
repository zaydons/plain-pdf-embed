<?php
/**
 * Plugin Name:       Zeeblefoon PDF Embed
 * Plugin URI:        https://wordpress.org/plugins/zeeblefoon-pdf-embed/
 * Description:       Bare-bones PDF embeds using the browser's built-in PDF viewer, with a download link. No external services. Drop-in replacement for Google Doc Embedder's [gview] shortcode for PDF files.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Sal Zaydon
 * Author URI:        https://profiles.wordpress.org/zaydons/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       zeeblefoon-pdf-embed
 *
 * @package ZeeblefoonPdfEmbed
 */

/*
 * Zeeblefoon PDF Embed is a clean rewrite. It keeps the [gview] shortcode and the
 * Media Library insert behavior of Google Doc Embedder 2.6.4 for PDF files,
 * whose original authors were Kevin Davis and Dan Lester (GPLv2). The width and
 * height sanitizing, relative path handling and download link size format follow
 * that plugin so existing content renders the same way, without Google's viewer.
 *
 * This program is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License as published by the Free Software
 * Foundation; either version 2 of the License, or (at your option) any later
 * version.
 *
 * This program is distributed in the hope that it will be useful, but WITHOUT
 * ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS
 * FOR A PARTICULAR PURPOSE. See the GNU General Public License for more details.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ZEEBLEFOON_VERSION', '1.0.0' );
define( 'ZEEBLEFOON_DEFAULT_WIDTH', '100%' );
define( 'ZEEBLEFOON_DEFAULT_HEIGHT', '500px' );

add_action( 'init', 'zeeblefoon_register_shortcodes' );
add_filter( 'media_send_to_editor', 'zeeblefoon_media_insert', 20, 3 );
add_action( 'admin_notices', 'zeeblefoon_gde_notice' );

/**
 * Whether Google Doc Embedder is active (it defines gde_do_shortcode on load).
 *
 * @return bool
 */
function zeeblefoon_gde_active() {
	return function_exists( 'gde_do_shortcode' );
}

/**
 * Register [plain_pdf], and the legacy [gview] alias unless something else owns it.
 *
 * @return void
 */
function zeeblefoon_register_shortcodes() {
	add_shortcode( 'plain_pdf', 'zeeblefoon_shortcode' );

	if ( ! zeeblefoon_gde_active() && ! shortcode_exists( 'gview' ) ) {
		add_shortcode( 'gview', 'zeeblefoon_shortcode' );
	}
}

/**
 * Render the [plain_pdf] and [gview] shortcodes.
 *
 * @param array|string $atts    Shortcode attributes.
 * @param string|null  $content Enclosed content (unused).
 * @param string       $tag     Shortcode tag used.
 * @return string HTML.
 */
function zeeblefoon_shortcode( $atts, $content = null, $tag = 'plain_pdf' ) {
	$atts = shortcode_atts(
		array(
			'file'    => '',
			'width'   => ZEEBLEFOON_DEFAULT_WIDTH,
			'height'  => ZEEBLEFOON_DEFAULT_HEIGHT,
			'save'    => '1',
			'profile' => '', // Accepted for [gview] compatibility and ignored.
		),
		$atts,
		$tag
	);

	$raw_file = trim( (string) $atts['file'] );

	if ( '' === $raw_file ) {
		return zeeblefoon_editor_notice( __( 'No file was given. Add a file="..." attribute with the URL of a PDF.', 'zeeblefoon-pdf-embed' ) );
	}

	$file = zeeblefoon_resolve_url( $raw_file );

	if ( '' === $file || ! zeeblefoon_is_pdf_url( $file ) ) {
		return zeeblefoon_editor_notice(
			sprintf(
				/* translators: %s: the file attribute given in the shortcode. */
				__( 'Only PDF files are supported, so this embed of %s is hidden from visitors. Link to the file instead, or convert it to PDF.', 'zeeblefoon-pdf-embed' ),
				$raw_file
			)
		);
	}

	$width  = zeeblefoon_sanitize_dim( $atts['width'] );
	$height = zeeblefoon_sanitize_dim( $atts['height'] );
	$width  = $width ? $width : ZEEBLEFOON_DEFAULT_WIDTH;
	$height = $height ? $height : ZEEBLEFOON_DEFAULT_HEIGHT;

	// Any value but "0" shows the link, including GDE's old "all" and "users".
	$show_link = ( '0' !== trim( (string) $atts['save'] ) );

	$name = wp_basename( (string) wp_parse_url( $file, PHP_URL_PATH ) );
	$name = rawurldecode( $name );

	// Open the viewer fitted to the frame width, unless the URL already has a fragment.
	$src = ( false === strpos( $file, '#' ) ) ? $file . '#view=FitH' : $file;

	$html  = '<div class="zeeblefoon-pdf-embed">';
	$html .= sprintf(
		'<iframe class="zeeblefoon-pdf-embed-frame" src="%1$s" title="%2$s" style="width:%3$s;height:%4$s;border:none;max-width:100%%;" loading="lazy"></iframe>',
		esc_url( $src ),
		/* translators: %s: PDF file name. */
		esc_attr( sprintf( __( 'PDF: %s', 'zeeblefoon-pdf-embed' ), $name ) ),
		esc_attr( $width ),
		esc_attr( $height )
	);

	if ( $show_link ) {
		$size = zeeblefoon_local_file_size( $file );
		if ( $size > 0 ) {
			/* translators: %s: file size, for example 574KB. */
			$text = sprintf( __( 'Download (PDF, %s)', 'zeeblefoon-pdf-embed' ), zeeblefoon_format_bytes( $size ) );
		} else {
			$text = __( 'Download (PDF)', 'zeeblefoon-pdf-embed' );
		}
		$html .= sprintf(
			'<p class="zeeblefoon-pdf-embed-download"><a href="%1$s">%2$s</a></p>',
			esc_url( $file ),
			esc_html( $text )
		);
	}

	$html .= '</div>';

	return $html;
}

/**
 * Turn the file attribute into an absolute http(s) URL.
 *
 * Like GDE: protocol-relative URLs get the current scheme, and other relative
 * paths are taken as relative to the uploads folder URL.
 *
 * @param string $file The file attribute.
 * @return string Absolute URL, or '' if it is not a usable http(s) URL.
 */
function zeeblefoon_resolve_url( $file ) {
	$file = trim( wp_specialchars_decode( $file, ENT_QUOTES ) );
	$file = str_replace( ' ', '%20', $file );

	if ( '' === $file ) {
		return '';
	}

	if ( 0 === strpos( $file, '//' ) ) {
		$file = ( is_ssl() ? 'https:' : 'http:' ) . $file;
	} elseif ( ! preg_match( '#^[a-z][a-z0-9+.\-]*:#i', $file ) ) {
		$file = zeeblefoon_uploads_base_url() . ltrim( $file, '/' );
	}

	$parts = wp_parse_url( $file );
	if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) ) {
		return '';
	}
	if ( ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) {
		return '';
	}

	return $file;
}

/**
 * The uploads folder URL with a trailing slash, as GDE used for relative paths.
 *
 * @return string
 */
function zeeblefoon_uploads_base_url() {
	$base = get_option( 'upload_url_path' );
	if ( ! $base ) {
		$uploads = wp_get_upload_dir();
		$base    = $uploads['baseurl'];
	}
	return trailingslashit( $base );
}

/**
 * Whether a URL's path ends in .pdf (any case), ignoring query and fragment.
 *
 * @param string $url URL.
 * @return bool
 */
function zeeblefoon_is_pdf_url( $url ) {
	$path = wp_parse_url( $url, PHP_URL_PATH );
	return is_string( $path ) && (bool) preg_match( '/\.pdf$/i', $path );
}

/**
 * Sanitize a width or height the way GDE did: digits plus px or %, at most 100%.
 *
 * @param mixed $dim Width or height from the shortcode.
 * @return string|false Sanitized value, or false if no digits remain.
 */
function zeeblefoon_sanitize_dim( $dim ) {
	$dim = str_replace( ' ', '', trim( (string) $dim ) );

	if ( false === strpos( $dim, '%' ) ) {
		$unit = 'px';
		$num  = preg_replace( '/[^0-9]/', '', $dim );
	} else {
		$unit = '%';
		$num  = preg_replace( '/[^0-9]/', '', $dim );
		if ( '' !== $num && (int) $num > 100 ) {
			$num = '100';
		}
	}

	if ( '' === $num || 0 === (int) $num ) {
		return false;
	}

	return ( (int) $num ) . $unit;
}

/**
 * Size in bytes of a PDF that lives on this site, read from disk. No HTTP requests.
 *
 * @param string $url Absolute file URL.
 * @return int Size in bytes, or 0 if unknown.
 */
function zeeblefoon_local_file_size( $url ) {
	$url  = strtok( $url, '?#' );
	$path = '';

	$attachment_id = attachment_url_to_postid( $url );
	if ( $attachment_id ) {
		$path = get_attached_file( $attachment_id );
	}

	if ( ! $path ) {
		$path = zeeblefoon_uploads_path_for_url( $url );
	}

	if ( $path && is_file( $path ) && is_readable( $path ) ) {
		$size = filesize( $path );
		return ( false === $size ) ? 0 : (int) $size;
	}

	return 0;
}

/**
 * Map a URL inside this site's uploads folder to its file path.
 *
 * @param string $url Absolute file URL without query string.
 * @return string Path inside the uploads folder, or '' if the URL is not there.
 */
function zeeblefoon_uploads_path_for_url( $url ) {
	$uploads = wp_get_upload_dir();
	if ( ! empty( $uploads['error'] ) ) {
		return '';
	}

	// Compare without the scheme so http and https links both match.
	$base = preg_replace( '#^https?:#i', '', trailingslashit( $uploads['baseurl'] ) );
	$rel  = preg_replace( '#^https?:#i', '', $url );

	if ( 0 !== stripos( $rel, $base ) ) {
		return '';
	}

	$rel = rawurldecode( substr( $rel, strlen( $base ) ) );
	if ( '' === $rel || false !== strpos( $rel, '..' ) || false !== strpos( $rel, "\0" ) ) {
		return '';
	}

	$basedir = realpath( $uploads['basedir'] );
	$path    = realpath( trailingslashit( $uploads['basedir'] ) . $rel );
	if ( ! $basedir || ! $path || 0 !== strpos( $path, trailingslashit( $basedir ) ) ) {
		return '';
	}

	return $path;
}

/**
 * Format a byte count as GDE did: "574KB", "1.25MB".
 *
 * @param int $bytes Size in bytes.
 * @return string
 */
function zeeblefoon_format_bytes( $bytes ) {
	$units = array( 'B', 'KB', 'MB', 'GB', 'TB' );
	$pow   = (int) min( floor( log( $bytes ) / log( 1024 ) ), count( $units ) - 1 );
	$value = $bytes / pow( 1024, $pow );

	if ( 'KB' === $units[ $pow ] ) {
		return round( $value ) . 'KB';
	}

	return round( $value, 2 ) . $units[ $pow ];
}

/**
 * A notice for logged-in editors. Visitors get nothing.
 *
 * @param string $message Plain text message.
 * @return string HTML, or '' for users who cannot edit posts.
 */
function zeeblefoon_editor_notice( $message ) {
	if ( ! is_user_logged_in() || ! current_user_can( 'edit_posts' ) ) {
		return '';
	}

	return sprintf(
		'<p class="zeeblefoon-pdf-embed-notice" style="border:1px dashed #b32d2e;padding:0.5em;"><strong>%1$s</strong> %2$s <em>%3$s</em></p>',
		esc_html__( 'Zeeblefoon PDF Embed:', 'zeeblefoon-pdf-embed' ),
		esc_html( $message ),
		esc_html__( '(Only editors see this notice.)', 'zeeblefoon-pdf-embed' )
	);
}

/**
 * Insert [plain_pdf] when a PDF is added from the Media Library (Classic Editor).
 *
 * Mirrors GDE's gde_media_insert(); other file types are left alone.
 *
 * @param string $html       HTML WordPress would insert.
 * @param int    $id         Attachment ID.
 * @param array  $attachment Attachment data sent by the media modal.
 * @return string
 */
function zeeblefoon_media_insert( $html, $id, $attachment ) {
	$url = '';
	if ( is_array( $attachment ) && ! empty( $attachment['url'] ) ) {
		$url = (string) $attachment['url'];
	} elseif ( $id > 0 && get_post( $id ) ) {
		$url = (string) wp_get_attachment_url( $id );
	}

	if ( '' === $url ) {
		return $html;
	}

	$url = esc_url_raw( $url, array( 'http', 'https' ) );
	if ( '' === $url || ! zeeblefoon_is_pdf_url( $url ) ) {
		return $html;
	}

	// Keep the URL from breaking out of the shortcode attribute.
	$url = str_replace( array( '"', '[', ']' ), array( '%22', '%5B', '%5D' ), $url );

	return '[plain_pdf file="' . $url . '"]';
}

/**
 * While Google Doc Embedder is active, explain how to switch [gview] over.
 *
 * @return void
 */
function zeeblefoon_gde_notice() {
	if ( ! zeeblefoon_gde_active() || ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	printf(
		'<div class="notice notice-warning is-dismissible"><p><strong>%1$s</strong> %2$s</p></div>',
		esc_html__( 'Zeeblefoon PDF Embed:', 'zeeblefoon-pdf-embed' ),
		esc_html__( 'Google Doc Embedder is still active, so it keeps handling the [gview] shortcode through Google\'s viewer. Deactivate Google Doc Embedder to switch existing [gview] PDF embeds over to Zeeblefoon PDF Embed. The [plain_pdf] shortcode works either way.', 'zeeblefoon-pdf-embed' )
	);
}
