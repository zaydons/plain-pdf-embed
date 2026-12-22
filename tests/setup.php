<?php
/**
 * Creates the test fixtures in the local wp-env site: PDFs and a .doc in the
 * Media Library, and the [plain_pdf] and [gview] test pages.
 *
 * Run with: wp eval-file tests/setup.php
 * Prints a JSON description of what it created, used by tests/check.py.
 *
 * Local test site only; not part of the plugin.
 *
 * @package PlainleafPdfEmbed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';

/**
 * Build a small valid one-page PDF, padded with an unused stream to a target size.
 *
 * @param string $label Text shown on the page.
 * @param int    $bytes Approximate size wanted.
 * @return string PDF bytes.
 */
function plainleaf_test_make_pdf( $label, $bytes ) {
	$text    = 'BT /F1 24 Tf 72 720 Td (' . $label . ') Tj ET';
	$pad_len = max( 0, $bytes - 900 );
	$padding = substr( str_repeat( hash( 'sha256', $label ), (int) ceil( $pad_len / 64 ) + 1 ), 0, $pad_len );
	$objects = array(
		'<< /Type /Catalog /Pages 2 0 R >>',
		'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
		'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
		'<< /Length ' . strlen( $text ) . " >>\nstream\n" . $text . "\nendstream",
		'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
		'<< /Length ' . strlen( $padding ) . " >>\nstream\n" . $padding . "\nendstream",
	);
	$pdf     = "%PDF-1.4\n";
	$offsets = array();
	foreach ( $objects as $i => $obj ) {
		$offsets[] = strlen( $pdf );
		$pdf      .= ( $i + 1 ) . " 0 obj\n" . $obj . "\nendobj\n";
	}
	$xref = strlen( $pdf );
	$pdf .= 'xref' . "\n0 " . ( count( $objects ) + 1 ) . "\n0000000000 65535 f \n";
	foreach ( $offsets as $off ) {
		$pdf .= sprintf( "%010d 00000 n \n", $off );
	}
	$pdf .= 'trailer << /Size ' . ( count( $objects ) + 1 ) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
	return $pdf;
}

/**
 * Add a file to the Media Library without any HTTP request.
 *
 * @param string $name     File name.
 * @param string $contents File bytes.
 * @param string $mime     MIME type.
 * @return int Attachment ID.
 */
function plainleaf_test_add_attachment( $name, $contents, $mime ) {
	$upload = wp_upload_bits( $name, null, $contents );
	if ( ! empty( $upload['error'] ) ) {
		WP_CLI::error( $upload['error'] );
	}
	$id = wp_insert_attachment(
		array(
			'post_mime_type' => $mime,
			'post_title'     => pathinfo( $name, PATHINFO_FILENAME ),
			'post_status'    => 'inherit',
		),
		$upload['file']
	);
	update_post_meta( $id, '_plainleaf_test', 1 );
	return $id;
}

// Remove fixtures from an earlier run.
$plainleaf_old = get_posts(
	array(
		'post_type'   => array( 'attachment', 'page', 'post' ),
		'post_status' => 'any',
		'numberposts' => -1,
		'meta_key'    => '_plainleaf_test', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		'fields'      => 'ids',
	)
);
foreach ( $plainleaf_old as $plainleaf_id ) {
	wp_delete_post( $plainleaf_id, true );
}

// Five PDFs of different sizes (one around 574KB, one over 1MB), and a .doc.
$plainleaf_sizes = array( 3000, 587776, 1363148, 40960, 122880 );
$plainleaf_pdfs  = array();
foreach ( $plainleaf_sizes as $plainleaf_i => $plainleaf_size ) {
	$plainleaf_n  = $plainleaf_i + 1;
	$plainleaf_id = plainleaf_test_add_attachment( "plainleaf-test-{$plainleaf_n}.pdf", plainleaf_test_make_pdf( "Test PDF {$plainleaf_n}", $plainleaf_size ), 'application/pdf' );

	$plainleaf_pdfs[] = array(
		'id'       => $plainleaf_id,
		'url'      => wp_get_attachment_url( $plainleaf_id ),
		'relative' => get_post_meta( $plainleaf_id, '_wp_attached_file', true ),
		'size'     => filesize( get_attached_file( $plainleaf_id ) ),
	);
}
$plainleaf_doc_id = plainleaf_test_add_attachment( 'plainleaf-test.doc', "Not a PDF\n", 'application/msword' );
$plainleaf_doc    = wp_get_attachment_url( $plainleaf_doc_id );

$plainleaf_external = 'https://www.w3.org/WAI/ER/tests/xhtml/testfiles/resources/pdf/dummy.pdf';

// [plain_pdf] page, in block editor markup (Shortcode blocks).
$plainleaf_plain_codes = array(
	'p1'        => '[plain_pdf file="' . $plainleaf_pdfs[0]['url'] . '"]',
	'p2'        => '[plain_pdf file="' . $plainleaf_pdfs[1]['url'] . '"]',
	'p3_custom' => '[plain_pdf file="' . $plainleaf_pdfs[2]['url'] . '" save="0" width="640px" height="80%"]',
	'external'  => '[plain_pdf file="' . $plainleaf_external . '"]',
	'query'     => '[plain_pdf file="' . $plainleaf_pdfs[0]['url'] . '?ver=2&x=1"]',
	'doc'       => '[plain_pdf file="' . $plainleaf_doc . '"]',
);
$plainleaf_content     = '';
foreach ( $plainleaf_plain_codes as $plainleaf_key => $plainleaf_code ) {
	$plainleaf_content .= "<!-- wp:paragraph -->\n<p>CASE {$plainleaf_key}</p>\n<!-- /wp:paragraph -->\n\n";
	$plainleaf_content .= "<!-- wp:shortcode -->\n{$plainleaf_code}\n<!-- /wp:shortcode -->\n\n";
}
$plainleaf_plain_page = wp_insert_post(
	array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Plain PDF test',
		'post_name'    => 'plain-pdf-test',
		'post_content' => $plainleaf_content,
		'meta_input'   => array( '_plainleaf_test' => 1 ),
	)
);

// Legacy [gview] page, in Classic Editor markup (plain text, wpautop).
$plainleaf_gview_codes = array(
	'g1'          => '[gview file="' . $plainleaf_pdfs[0]['url'] . '"]',
	'g2_relative' => '[gview file="' . $plainleaf_pdfs[1]['relative'] . '"]',
	'g3_profile'  => '[gview file="' . $plainleaf_pdfs[2]['url'] . '" profile="2"]',
	'g4_users'    => '[gview file="' . $plainleaf_pdfs[3]['url'] . '" save="users"]',
	'g5'          => '[gview file="' . $plainleaf_pdfs[4]['url'] . '" width="500" height="700px"]',
	'doc'         => '[gview file="' . $plainleaf_doc . '"]',
);
$plainleaf_content     = '';
foreach ( $plainleaf_gview_codes as $plainleaf_key => $plainleaf_code ) {
	$plainleaf_content .= "CASE {$plainleaf_key}\n\n{$plainleaf_code}\n\n";
}
$plainleaf_gview_page = wp_insert_post(
	array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'GView test',
		'post_name'    => 'gview-test',
		'post_content' => $plainleaf_content,
		'meta_input'   => array( '_plainleaf_test' => 1 ),
	)
);

// Draft post used by the Classic Editor media insert test.
$plainleaf_draft = wp_insert_post(
	array(
		'post_type'   => 'post',
		'post_status' => 'draft',
		'post_title'  => 'Media insert test',
		'meta_input'  => array( '_plainleaf_test' => 1 ),
	)
);

$plainleaf_upload_dir = wp_get_upload_dir();

echo wp_json_encode(
	array(
		'home'        => home_url( '/' ),
		'uploads_url' => trailingslashit( $plainleaf_upload_dir['baseurl'] ),
		'pdfs'        => $plainleaf_pdfs,
		'doc'         => array(
			'id'  => $plainleaf_doc_id,
			'url' => $plainleaf_doc,
		),
		'external'    => $plainleaf_external,
		'plain_page'  => get_permalink( $plainleaf_plain_page ),
		'gview_page'  => get_permalink( $plainleaf_gview_page ),
		'plain_codes' => $plainleaf_plain_codes,
		'gview_codes' => $plainleaf_gview_codes,
		'draft_post'  => $plainleaf_draft,
	),
	JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
);
