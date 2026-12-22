<?php
/**
 * Renders every test PDF through [plain_pdf] and [gview] with the same
 * attributes and reports whether the HTML is identical.
 *
 * Run with: wp eval-file tests/compare.php <state.json>
 * Local test site only; not part of the plugin.
 *
 * @package PlainleafPdfEmbed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$plainleaf_state = json_decode( file_get_contents( $args[0] ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
$plainleaf_rows  = array();
$plainleaf_atts  = array( '', ' save="0" width="300" height="50%"', ' width="120%" height="400"' );

foreach ( $plainleaf_state['pdfs'] as $plainleaf_pdf ) {
	foreach ( $plainleaf_atts as $plainleaf_extra ) {
		$plainleaf_a      = do_shortcode( '[plain_pdf file="' . $plainleaf_pdf['url'] . '"' . $plainleaf_extra . ']' );
		$plainleaf_b      = do_shortcode( '[gview file="' . $plainleaf_pdf['url'] . '"' . $plainleaf_extra . ']' );
		$plainleaf_rows[] = array(
			'file' => $plainleaf_pdf['url'],
			'atts' => trim( $plainleaf_extra ),
			'same' => ( $plainleaf_a === $plainleaf_b && false !== strpos( $plainleaf_a, 'plainleaf-pdf-embed-frame' ) ),
		);
	}
}

echo wp_json_encode( $plainleaf_rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
