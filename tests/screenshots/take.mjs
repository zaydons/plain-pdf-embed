// Screenshots for the WordPress.org directory, run by bin/take-screenshots.sh.
//   node tests/screenshots/take.mjs pdf <out.pdf>      Render the sample PDF.
//   node tests/screenshots/take.mjs shoot <state.json> Take the screenshots into assets/.
// Uses Chromium's new headless mode (channel "chromium"), which has the built-in PDF viewer.
import { createRequire } from 'node:module';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const require = createRequire( import.meta.url );
const { chromium } = require( 'playwright' );
const here = path.dirname( fileURLToPath( import.meta.url ) );
const assets = path.resolve( here, '../../assets' );
const [ command, arg ] = process.argv.slice( 2 );

const browser = await chromium.launch( { channel: 'chromium' } );

if ( command === 'pdf' ) {
	const page = await browser.newPage();
	await page.goto( 'file://' + path.join( here, 'sample.html' ) );
	await page.evaluate( () => document.fonts.ready );
	await page.pdf( { path: arg, format: 'Letter', printBackground: true } );
	console.log( arg );
} else if ( command === 'shoot' ) {
	const state = JSON.parse( fs.readFileSync( arg, 'utf8' ) );
	const base = state.home.replace( /\/$/, '' );
	const context = await browser.newContext( { viewport: { width: 1280, height: 1000 }, deviceScaleFactor: 2 } );
	const page = await context.newPage();

	// Clip from the page title down to the bottom of the last element, around the content column.
	async function shootBetween( file, top, bottom, pad = 36 ) {
		await top.scrollIntoViewIfNeeded();
		const a = await top.boundingBox();
		const b = await bottom.boundingBox();
		const column = await page.locator( '.wp-block-post-content p' ).first().boundingBox();
		const x = Math.max( 0, column.x - 48 );
		const y = Math.max( 0, a.y - pad );
		await page.screenshot( {
			path: path.join( assets, file ),
			clip: { x, y, width: Math.min( 1280 - x, column.width + 96 ), height: b.y + b.height + pad - y },
		} );
		console.log( `assets/${ file }` );
	}

	// 1. A visitor sees the PDF in the browser's viewer, with the download link.
	await page.goto( state.embed_page );
	await page.waitForTimeout( 3000 ); // Let the PDF viewer draw.
	await shootBetween( 'screenshot-1.png', page.locator( 'h1' ).first(), page.locator( '.zeeblefoon-pdf-embed-download' ) );

	// Log in for the editor views.
	await page.goto( `${ base }/wp-login.php` );
	await page.fill( '#user_login', 'admin' );
	await page.fill( '#user_pass', 'password' );
	await Promise.all( [ page.waitForURL( /wp-admin/ ), page.click( '#wp-submit' ) ] );

	// 2. An editor sees a notice where a shortcode points at a non-PDF file.
	await page.goto( state.notice_page );
	await shootBetween( 'screenshot-2.png', page.locator( 'h1' ).first(), page.locator( '.zeeblefoon-pdf-embed-notice' ) );

	// 3. Classic Editor: adding the PDF from the Media Library inserts [plain_pdf].
	await page.setViewportSize( { width: 1280, height: 760 } );
	await page.goto( `${ base }/wp-admin/post.php?post=${ state.draft_post }&action=edit` );
	await page.click( '#content-html' );
	await page.locator( '#content' ).press( 'End' );
	await page.locator( '#content' ).press( 'Enter' );
	await page.locator( '#content' ).press( 'Enter' );
	await page.click( '#insert-media-button' );
	const modal = page.locator( '.media-modal:visible' );
	await modal.locator( '.media-menu-item', { hasText: 'Media Library' } ).first().click();
	await modal.locator( `li.attachment[data-id="${ state.pdf_id }"]` ).click();
	await modal.locator( 'button.media-button-insert' ).click();
	await page.waitForFunction( () => document.querySelector( '#content' ).value.includes( '[plain_pdf' ) );
	await page.click( '#content-tmce' ); // Back to the Visual tab for the screenshot.
	await page.waitForTimeout( 800 );
	await page.evaluate( () => window.tinymce.activeEditor.selection.collapse( false ) );
	await page.evaluate( () => document.activeElement && document.activeElement.blur() );
	await page.waitForTimeout( 300 );
	await page.screenshot( { path: path.join( assets, 'screenshot-3.png' ) } );
	console.log( 'assets/screenshot-3.png' );
}

await browser.close();
