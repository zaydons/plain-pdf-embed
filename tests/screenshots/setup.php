<?php
/**
 * Creates the demo content for the WordPress.org screenshots in the local
 * wp-env site: a sample PDF in the Media Library, a page embedding it, a page
 * with a non-PDF shortcode, and a draft post for the Media Library insert.
 *
 * Run with: wp eval-file tests/screenshots/setup.php <sample.pdf>
 * Local test site only; not part of the plugin.
 *
 * @package ZeeblefoonPdfEmbed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Remove demo content from an earlier run.
$zeeblefoon_old = get_posts(
	array(
		'post_type'   => array( 'attachment', 'page', 'post' ),
		'post_status' => 'any',
		'numberposts' => -1,
		'meta_key'    => '_zeeblefoon_demo', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		'fields'      => 'ids',
	)
);
foreach ( $zeeblefoon_old as $zeeblefoon_id ) {
	wp_delete_post( $zeeblefoon_id, true );
}

// A site name that matches the sample PDF.
update_option( 'blogname', 'Riverside Library' );

$zeeblefoon_upload  = wp_upload_bits( 'winter-program-guide.pdf', null, file_get_contents( $args[0] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
$zeeblefoon_pdf_id  = wp_insert_attachment(
	array(
		'post_mime_type' => 'application/pdf',
		'post_title'     => 'Winter Program Guide',
		'post_status'    => 'inherit',
		'meta_input'     => array( '_zeeblefoon_demo' => 1 ),
	),
	$zeeblefoon_upload['file']
);
$zeeblefoon_pdf_url = wp_get_attachment_url( $zeeblefoon_pdf_id );

$zeeblefoon_embed_page = wp_insert_post(
	array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Winter Programs',
		'post_name'    => 'winter-programs',
		'post_content' => "<!-- wp:paragraph -->\n<p>Here is everything happening at the library this winter. Read the guide below, or download it to keep on your phone.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:shortcode -->\n[plain_pdf file=\"{$zeeblefoon_pdf_url}\" height=\"620px\"]\n<!-- /wp:shortcode -->",
		'meta_input'   => array( '_zeeblefoon_demo' => 1 ),
	)
);

$zeeblefoon_notice_page = wp_insert_post(
	array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Board Meeting Agenda',
		'post_name'    => 'board-meeting-agenda',
		'post_content' => "<!-- wp:paragraph -->\n<p>The agenda for the January board meeting is below.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:shortcode -->\n[gview file=\"https://example.org/files/board-agenda-january.docx\"]\n<!-- /wp:shortcode -->",
		'meta_input'   => array( '_zeeblefoon_demo' => 1 ),
	)
);

$zeeblefoon_draft = wp_insert_post(
	array(
		'post_type'    => 'post',
		'post_status'  => 'draft',
		'post_title'   => 'Winter programs are here',
		'post_content' => 'Our winter program guide is out. Take a look:',
		'meta_input'   => array( '_zeeblefoon_demo' => 1 ),
	)
);

echo wp_json_encode(
	array(
		'home'        => home_url( '/' ),
		'pdf_id'      => $zeeblefoon_pdf_id,
		'embed_page'  => get_permalink( $zeeblefoon_embed_page ),
		'notice_page' => get_permalink( $zeeblefoon_notice_page ),
		'draft_post'  => $zeeblefoon_draft,
	),
	JSON_UNESCAPED_SLASHES
);
