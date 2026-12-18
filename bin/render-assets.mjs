// Renders assets-src/*.svg to the WordPress.org directory images in assets/.
// Usage: node bin/render-assets.mjs   (needs Playwright with Chromium, and the Inter
// and JetBrains Mono fonts installed, since the SVGs use them as live text).
import { createRequire } from 'node:module';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const require = createRequire( import.meta.url );
const { chromium } = require( 'playwright' );
const root = path.resolve( path.dirname( fileURLToPath( import.meta.url ) ), '..' );

const jobs = [
	[ 'banner.svg', 'banner-772x250.png', 772, 250, 1 ],
	[ 'banner.svg', 'banner-1544x500.png', 772, 250, 2 ],
	[ 'icon.svg', 'icon-128x128.png', 128, 128, 1 ],
	[ 'icon.svg', 'icon-256x256.png', 256, 256, 1 ],
];

const browser = await chromium.launch();
for ( const [ src, out, w, h, scale ] of jobs ) {
	const page = await browser.newPage( { viewport: { width: w, height: h }, deviceScaleFactor: scale } );
	const svg = fs.readFileSync( path.join( root, 'assets-src', src ), 'utf8' )
		.replace( /width="\d+" height="\d+"/, `width="${ w }" height="${ h }"` );
	await page.setContent( `<!doctype html><html><body style="margin:0">${ svg }</body></html>` );
	await page.evaluate( () => document.fonts.ready );
	await page.screenshot( { path: path.join( root, 'assets', out ), clip: { x: 0, y: 0, width: w, height: h } } );
	await page.close();
	console.log( `assets/${ out }` );
}
await browser.close();
