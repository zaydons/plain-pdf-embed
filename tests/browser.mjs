// Browser tests for the local wp-env site, run by tests/run-tests.sh.
// Usage: node tests/browser.mjs <command> <state.json> [out.json]
//   media-insert  Classic Editor: insert a PDF and a .doc from the Media Library.
//   gde-activate  Activate Google Doc Embedder from the Plugins screen.
//   gde-deactivate
import { createRequire } from 'node:module';
import fs from 'node:fs';

const require = createRequire( import.meta.url );
const { chromium } = require( 'playwright' );

const [ command, statePath, outPath ] = process.argv.slice( 2 );
const state = JSON.parse( fs.readFileSync( statePath, 'utf8' ) );
const base = state.home.replace( /\/$/, '' );

const browser = await chromium.launch();
const page = await browser.newPage();
const errors = [];
page.on( 'pageerror', ( e ) => errors.push( String( e ) ) );

await page.goto( `${ base }/wp-login.php` );
await page.fill( '#user_login', 'admin' );
await page.fill( '#user_pass', 'password' );
await Promise.all( [ page.waitForURL( /wp-admin/ ), page.click( '#wp-submit' ) ] );

async function insertFromLibrary( attachmentId ) {
	await page.goto( `${ base }/wp-admin/post.php?post=${ state.draft_post }&action=edit` );
	await page.click( '#content-html' ); // Text tab, so #content holds the raw markup.
	await page.fill( '#content', '' );
	await page.click( '#insert-media-button' );
	const modal = page.locator( '.media-modal:visible' );
	await modal.locator( '.media-menu-item', { hasText: 'Media Library' } ).first().click();
	await modal.locator( `li.attachment[data-id="${ attachmentId }"]` ).click();
	await modal.locator( 'button.media-button-insert' ).click();
	await page.waitForFunction( () => document.querySelector( '#content' ).value.trim() !== '' );
	return page.inputValue( '#content' );
}

async function pluginAction( slug, action ) {
	await page.goto( `${ base }/wp-admin/plugins.php` );
	const link = page.locator( `tr[data-plugin^="${ slug }/"] .${ action } a` );
	if ( await link.count() ) {
		await Promise.all( [ page.waitForLoadState( 'load' ), link.click() ] );
	}
	await page.goto( `${ base }/wp-admin/plugins.php` );
	return page.locator( `tr[data-plugin^="${ slug }/"]` ).getAttribute( 'class' );
}

let result = {};
if ( command === 'media-insert' ) {
	result.pdf = await insertFromLibrary( state.pdfs[ 0 ].id );
	result.doc = await insertFromLibrary( state.doc.id );
} else if ( command === 'gde-activate' ) {
	result.row = await pluginAction( 'google-document-embedder', 'activate' );
} else if ( command === 'gde-deactivate' ) {
	result.row = await pluginAction( 'google-document-embedder', 'deactivate' );
}
result.jsErrors = errors;

await browser.close();
const json = JSON.stringify( result, null, 2 );
if ( outPath ) {
	fs.writeFileSync( outPath, json );
}
console.log( json );
