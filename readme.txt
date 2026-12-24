=== Zeeblefoon PDF Embed ===
Contributors: zaydons
Tags: pdf, embed, shortcode, pdf viewer, gview
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Bare-bones PDF embeds with the browser's own PDF viewer. No external services. A drop-in replacement for Google Doc Embedder's [gview] shortcode.

== Description ==

Zeeblefoon PDF Embed shows a PDF on a page with the PDF viewer built into the visitor's browser, with a download link under it. That is all it does.

* **No external services.** PDFs are not sent to Google or anyone else. The plugin makes no remote requests of any kind.
* **Bare bones.** No settings page, no database tables, no options, no JavaScript, no tracking.
* **Download link.** Each embed has a link such as "Download (PDF, 574KB)", so phones that do not show PDFs inline can still open the file. The size is read from disk for files on your own site.
* **Drop-in replacement for Google Doc Embedder.** Google Doc Embedder (GDE) is no longer maintained and relied on Google's unofficial viewer. Existing `[gview]` shortcodes that point to PDF files keep working with this plugin, with no content changes.
* **Media Library insert.** In the Classic Editor, adding a PDF from the Media Library inserts a `[plain_pdf]` shortcode, as GDE did with `[gview]`.

= Usage =

`[plain_pdf file="https://example.com/wp-content/uploads/2024/05/guide.pdf"]`

Attributes:

* `file` (required): URL of the PDF. A path such as `2024/05/guide.pdf` is taken as relative to your uploads folder, as GDE did.
* `width`: in px or %, default `100%`. Percentages are capped at 100%.
* `height`: in px or %, default `500px`.
* `save`: `1` (default) shows the download link, `0` hides it.

Example: `[plain_pdf file="https://example.com/files/menu.pdf" width="600px" height="800px" save="0"]`

= Credits =

Zeeblefoon PDF Embed is a clean rewrite, not a fork. It keeps compatibility with Google Doc Embedder 2.6.4 by Kevin Davis and Dan Lester, whose work made embedding documents in WordPress easy for many years.

== Installation ==

1. If Google Doc Embedder is installed, deactivate it first. While it is active it keeps handling `[gview]`, and Zeeblefoon PDF Embed shows a notice reminding you.
2. In your WordPress admin go to Plugins > Add New, search for "Zeeblefoon PDF Embed", then install and activate it. Or upload the `zeeblefoon-pdf-embed` folder to `/wp-content/plugins/` and activate it on the Plugins screen.
3. Check a few pages that use `[gview]` or `[plain_pdf]`. There is nothing to configure.

== Frequently Asked Questions ==

= How do I use the [plain_pdf] shortcode? =

Add `[plain_pdf file="URL-of-your-PDF"]` to a post or page. In the block editor, use a Shortcode block. Optional attributes are `width` (default `100%`), `height` (default `500px`) and `save` (`1` shows the download link, the default; `0` hides it). Widths and heights take px or %; a plain number means px.

= What do visitors see on phones? =

Most desktop browsers show the PDF inline. Many phone browsers do not show PDFs inside a page and show an empty frame or an "Open" button instead. That is why the download link is shown by default: tapping it opens the PDF in the phone's own viewer. If you hide the link with `save="0"`, some phone visitors may not be able to read the PDF.

= Why only PDFs? =

Browsers have a built-in viewer for PDFs, but not for Word, Excel, PowerPoint or other formats. Showing those inside a page needs a third-party service such as Google's or Microsoft's viewer, which sends your files and your visitors' requests to that service. This plugin avoids that on purpose.

= What happens to shortcodes that point to non-PDF files? =

A `[plain_pdf]` or `[gview]` shortcode whose file is not a PDF (for example a .doc or .xlsx) shows nothing to visitors. Logged-in users who can edit posts see a short notice in its place, so you can find and fix those pages.

To fix one, either replace the shortcode with a normal link to the file (in the block editor, a File block works well), or save the document as PDF, upload the PDF and point the shortcode at it.

= I am migrating from Google Doc Embedder. What do I need to do? =

Deactivate Google Doc Embedder, then activate Zeeblefoon PDF Embed. Existing `[gview file="...pdf"]` shortcodes are handled by Zeeblefoon PDF Embed from then on. You do not need to edit your content, and you can delete Google Doc Embedder once you are happy.

For `[gview]`, the `file`, `width`, `height` and `save` attributes work as before. `profile` is accepted and ignored. `save="0"` hides the download link; any other value, including GDE's `users` and `all`, shows it to everyone. Relative file paths are resolved against your uploads folder, as in GDE.

New content can use `[gview]` or `[plain_pdf]`; they produce the same output. If Google Doc Embedder is still active, it keeps `[gview]` and Zeeblefoon PDF Embed only handles `[plain_pdf]`.

= Does it work with the block editor and the Classic Editor? =

Yes. In the block editor, put the shortcode in a Shortcode block. In the Classic Editor, adding a PDF from the Media Library inserts `[plain_pdf file="..."]`; other file types are inserted as WordPress normally does.

= Does it contact any external service? =

No. The PDF is loaded straight from its URL by the visitor's browser. The plugin makes no HTTP requests, even to look up file sizes.

== Screenshots ==

1. A PDF embedded with `[plain_pdf]`, shown in the browser's own PDF viewer, with the download link under it.
2. A shortcode that points to a non-PDF file shows nothing to visitors. Editors see this notice instead, so they can fix the page.
3. In the Classic Editor, adding a PDF from the Media Library inserts a `[plain_pdf]` shortcode.

== Changelog ==

= 1.0.0 =
* First release: the `[plain_pdf]` shortcode, the `[gview]` alias for Google Doc Embedder content, and the Media Library insert for PDFs.

== Upgrade Notice ==

= 1.0.0 =
First release. If you are replacing Google Doc Embedder, deactivate it before activating this plugin.
