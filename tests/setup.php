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
 * @package PlainPdfEmbed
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
function plainpdf_test_make_pdf( $label, $bytes ) {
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
function plainpdf_test_add_attachment( $name, $contents, $mime ) {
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
	update_post_meta( $id, '_plainpdf_test', 1 );
	return $id;
}

// Remove fixtures from an earlier run.
$plainpdf_old = get_posts(
	array(
		'post_type'   => array( 'attachment', 'page', 'post' ),
		'post_status' => 'any',
		'numberposts' => -1,
		'meta_key'    => '_plainpdf_test', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		'fields'      => 'ids',
	)
);
foreach ( $plainpdf_old as $plainpdf_id ) {
	wp_delete_post( $plainpdf_id, true );
}

// Five PDFs of different sizes (one around 574KB, one over 1MB), and a .doc.
$plainpdf_sizes = array( 3000, 587776, 1363148, 40960, 122880 );
$plainpdf_pdfs  = array();
foreach ( $plainpdf_sizes as $plainpdf_i => $plainpdf_size ) {
	$plainpdf_n  = $plainpdf_i + 1;
	$plainpdf_id = plainpdf_test_add_attachment( "plainpdf-test-{$plainpdf_n}.pdf", plainpdf_test_make_pdf( "Test PDF {$plainpdf_n}", $plainpdf_size ), 'application/pdf' );

	$plainpdf_pdfs[] = array(
		'id'       => $plainpdf_id,
		'url'      => wp_get_attachment_url( $plainpdf_id ),
		'relative' => get_post_meta( $plainpdf_id, '_wp_attached_file', true ),
		'size'     => filesize( get_attached_file( $plainpdf_id ) ),
	);
}
$plainpdf_doc_id = plainpdf_test_add_attachment( 'plainpdf-test.doc', "Not a PDF\n", 'application/msword' );
$plainpdf_doc    = wp_get_attachment_url( $plainpdf_doc_id );

$plainpdf_external = 'https://www.w3.org/WAI/ER/tests/xhtml/testfiles/resources/pdf/dummy.pdf';

// [plain_pdf] page, in block editor markup (Shortcode blocks).
$plainpdf_plain_codes = array(
	'p1'        => '[plain_pdf file="' . $plainpdf_pdfs[0]['url'] . '"]',
	'p2'        => '[plain_pdf file="' . $plainpdf_pdfs[1]['url'] . '"]',
	'p3_custom' => '[plain_pdf file="' . $plainpdf_pdfs[2]['url'] . '" save="0" width="640px" height="80%"]',
	'external'  => '[plain_pdf file="' . $plainpdf_external . '"]',
	'query'     => '[plain_pdf file="' . $plainpdf_pdfs[0]['url'] . '?ver=2&x=1"]',
	'doc'       => '[plain_pdf file="' . $plainpdf_doc . '"]',
);
$plainpdf_content     = '';
foreach ( $plainpdf_plain_codes as $plainpdf_key => $plainpdf_code ) {
	$plainpdf_content .= "<!-- wp:paragraph -->\n<p>CASE {$plainpdf_key}</p>\n<!-- /wp:paragraph -->\n\n";
	$plainpdf_content .= "<!-- wp:shortcode -->\n{$plainpdf_code}\n<!-- /wp:shortcode -->\n\n";
}
$plainpdf_plain_page = wp_insert_post(
	array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Plain PDF test',
		'post_name'    => 'plain-pdf-test',
		'post_content' => $plainpdf_content,
		'meta_input'   => array( '_plainpdf_test' => 1 ),
	)
);

// Legacy [gview] page, in Classic Editor markup (plain text, wpautop).
$plainpdf_gview_codes = array(
	'g1'          => '[gview file="' . $plainpdf_pdfs[0]['url'] . '"]',
	'g2_relative' => '[gview file="' . $plainpdf_pdfs[1]['relative'] . '"]',
	'g3_profile'  => '[gview file="' . $plainpdf_pdfs[2]['url'] . '" profile="2"]',
	'g4_users'    => '[gview file="' . $plainpdf_pdfs[3]['url'] . '" save="users"]',
	'g5'          => '[gview file="' . $plainpdf_pdfs[4]['url'] . '" width="500" height="700px"]',
	'doc'         => '[gview file="' . $plainpdf_doc . '"]',
);
$plainpdf_content     = '';
foreach ( $plainpdf_gview_codes as $plainpdf_key => $plainpdf_code ) {
	$plainpdf_content .= "CASE {$plainpdf_key}\n\n{$plainpdf_code}\n\n";
}
$plainpdf_gview_page = wp_insert_post(
	array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'GView test',
		'post_name'    => 'gview-test',
		'post_content' => $plainpdf_content,
		'meta_input'   => array( '_plainpdf_test' => 1 ),
	)
);

// Draft post used by the Classic Editor media insert test.
$plainpdf_draft = wp_insert_post(
	array(
		'post_type'   => 'post',
		'post_status' => 'draft',
		'post_title'  => 'Media insert test',
		'meta_input'  => array( '_plainpdf_test' => 1 ),
	)
);

$plainpdf_upload_dir = wp_get_upload_dir();

echo wp_json_encode(
	array(
		'home'        => home_url( '/' ),
		'uploads_url' => trailingslashit( $plainpdf_upload_dir['baseurl'] ),
		'pdfs'        => $plainpdf_pdfs,
		'doc'         => array(
			'id'  => $plainpdf_doc_id,
			'url' => $plainpdf_doc,
		),
		'external'    => $plainpdf_external,
		'plain_page'  => get_permalink( $plainpdf_plain_page ),
		'gview_page'  => get_permalink( $plainpdf_gview_page ),
		'plain_codes' => $plainpdf_plain_codes,
		'gview_codes' => $plainpdf_gview_codes,
		'draft_post'  => $plainpdf_draft,
	),
	JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
);
