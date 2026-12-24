<?php
/**
 * Renders every test PDF through [plain_pdf] and [gview] with the same
 * attributes and reports whether the HTML is identical.
 *
 * Run with: wp eval-file tests/compare.php <state.json>
 * Local test site only; not part of the plugin.
 *
 * @package ZeeblefoonPdfEmbed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$zeeblefoon_state = json_decode( file_get_contents( $args[0] ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
$zeeblefoon_rows  = array();
$zeeblefoon_atts  = array( '', ' save="0" width="300" height="50%"', ' width="120%" height="400"' );

foreach ( $zeeblefoon_state['pdfs'] as $zeeblefoon_pdf ) {
	foreach ( $zeeblefoon_atts as $zeeblefoon_extra ) {
		$zeeblefoon_a      = do_shortcode( '[plain_pdf file="' . $zeeblefoon_pdf['url'] . '"' . $zeeblefoon_extra . ']' );
		$zeeblefoon_b      = do_shortcode( '[gview file="' . $zeeblefoon_pdf['url'] . '"' . $zeeblefoon_extra . ']' );
		$zeeblefoon_rows[] = array(
			'file' => $zeeblefoon_pdf['url'],
			'atts' => trim( $zeeblefoon_extra ),
			'same' => ( $zeeblefoon_a === $zeeblefoon_b && false !== strpos( $zeeblefoon_a, 'zeeblefoon-pdf-embed-frame' ) ),
		);
	}
}

echo wp_json_encode( $zeeblefoon_rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
