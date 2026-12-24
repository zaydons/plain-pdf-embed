<?php
/**
 * Test helper for the local wp-env site only (never shipped): logs every outbound
 * HTTP request WordPress tries to make, and whether a shortcode was rendering.
 *
 * @package ZeeblefoonPdfEmbed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$GLOBALS['zeeblefoon_test_in_shortcode'] = '';

add_filter(
	'pre_do_shortcode_tag',
	static function ( $short, $tag ) {
		$GLOBALS['zeeblefoon_test_in_shortcode'] = $tag;
		return $short;
	},
	10,
	2
);

add_filter(
	'do_shortcode_tag',
	static function ( $output ) {
		$GLOBALS['zeeblefoon_test_in_shortcode'] = '';
		return $output;
	}
);

add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) {
		$line = sprintf(
			"%s\t%s\tshortcode=%s\t%s\n",
			gmdate( 'c' ),
			isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : 'cli',
			'' === $GLOBALS['zeeblefoon_test_in_shortcode'] ? '-' : $GLOBALS['zeeblefoon_test_in_shortcode'],
			$url
		);
		file_put_contents( WP_CONTENT_DIR . '/zeeblefoon-tests/output/http.log', $line, FILE_APPEND ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		return $pre;
	},
	1,
	3
);
