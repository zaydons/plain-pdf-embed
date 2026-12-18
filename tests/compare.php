<?php
/**
 * Renders every test PDF through [plain_pdf] and [gview] with the same
 * attributes and reports whether the HTML is identical.
 *
 * Run with: wp eval-file tests/compare.php <state.json>
 * Local test site only; not part of the plugin.
 *
 * @package PlainPdfEmbed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$plainpdf_state = json_decode( file_get_contents( $args[0] ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
$plainpdf_rows  = array();
$plainpdf_atts  = array( '', ' save="0" width="300" height="50%"', ' width="120%" height="400"' );

foreach ( $plainpdf_state['pdfs'] as $plainpdf_pdf ) {
	foreach ( $plainpdf_atts as $plainpdf_extra ) {
		$plainpdf_a      = do_shortcode( '[plain_pdf file="' . $plainpdf_pdf['url'] . '"' . $plainpdf_extra . ']' );
		$plainpdf_b      = do_shortcode( '[gview file="' . $plainpdf_pdf['url'] . '"' . $plainpdf_extra . ']' );
		$plainpdf_rows[] = array(
			'file' => $plainpdf_pdf['url'],
			'atts' => trim( $plainpdf_extra ),
			'same' => ( $plainpdf_a === $plainpdf_b && false !== strpos( $plainpdf_a, 'plain-pdf-embed-frame' ) ),
		);
	}
}

echo wp_json_encode( $plainpdf_rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
