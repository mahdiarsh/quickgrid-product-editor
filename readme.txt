=== QuickGrid – Quick & Bulk Product Editor for WooCommerce ===
Contributors: mahdiyarshabpiray, freemius
Tags: woocommerce, bulk edit, spreadsheet, barcode, qr code
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 3.0.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Fast WooCommerce spreadsheet bulk editor with inline pricing, offline QR codes, EAN-13 barcodes, thermal SVG labels, CSV/Excel, SEO & MCP AI.

== Description ==

**QuickGrid** turns WooCommerce product management into a fast, clean spreadsheet workspace directly inside WordPress — with **zero row limits**, **free built-in offline Vector QR Codes, GS1 EAN-13 Barcodes (GTIN), Auto SKU & Thermal SVG Label Printing**, bulk pricing, UTF-8 CSV/Excel, change history, and a built-in **MCP Server for Claude & ChatGPT**.

Learn more, try the [Live Pro Demo Store](https://demo.vdpman.com/), or start a **7-Day Pro Free Trial (no credit card required)** at [QuickGrid Official Website](https://www.vdpman.com/).

### Built-in Offline QR Codes, GS1 EAN-13 Barcodes (GTIN) & Thermal SVG Labels (100% Free)

Unlike other WooCommerce bulk editors that require buying separate barcode or QR plugins, QuickGrid ships a complete, offline retail barcode & QR toolkit natively in the free core edition:

* **Instant Offline Vector QR Codes (Every Row)**: Every product row has a 1-click QR Code button powered by a standards-compliant offline ISO/IEC 18004 SVG generator (zero external APIs or tracking). Preview, **download SVG**, **download 512×512 PNG**, **print**, or **copy the product link** instantly.
* **Valid GS1 EAN-13 Barcode (GTIN) Generator**: Bulk-generate valid 13-digit EAN-13 barcodes with modulo-10 checksums directly into WooCommerce's native `_global_unique_id` (GTIN/EAN) field, with custom prefixes (e.g. `200`), variation support, non-overwrite safety, optional copy-to-SKU, inline GTIN editing, and 1-click barcode SVG download.
* **Pattern-Based Auto SKU Builder**: Bulk-generate consistent SKUs using dynamic tokens (`{CAT}`, `{ID}`, `{PID}`, `{SLUG}`, `{ATTR}`, `{RAND}`) with live preview and case control.
* **Pure-SVG Thermal & A4 Barcode Label Printer**: Print razor-sharp vector barcode labels straight from your browser for thermal label printers (`40×25mm`, `50×30mm`, `60×40mm`) and A4 sticker sheets — toggle Store Name, Title, Price, SKU, Variations, fixed copies or match stock quantity, and auto-create missing EAN-13 barcodes on the fly.

### Included Free Features

* **Fast Spreadsheet Product Table**: Inline edit Regular Price, Sale Price, Stock Quantity, Stock Status, Manage Stock, SKU, Status, Brand, Weight, Dimensions, Shipping Class, Visibility, Reviews, Publish Date, and Product Thumbnail.
* **Smart Search & Instant AJAX Filters**: Search by product name, ID, or SKU, and filter by Category, Brand, Stock Status, Product Type (Simple/Variable), and Post Status (All, Published, Draft, Private, Trash).
* **Full Product Edit Modal**: Edit descriptions, short descriptions, gallery images, categories, tags, brands, custom technical specification tables with reusable presets, and variable product attributes & variations.
* **Quick Bulk Price Editor**: Increase, decrease, set fixed prices, or clear regular/sale prices on selected rows (flat amount or percentage).
* **Undo / Redo Stack**: Local Ctrl+Z / Ctrl+Y undo & redo support while editing in the spreadsheet.
* **Two-Stage Safe Delete & Restore**: Move products to Trash, restore them individually or in bulk, or permanently delete from Trash.
* **UTF-8 BOM CSV Export & Import**: Export filtered products with custom column selection and re-import CSV updates (Excel-safe UTF-8 with BOM for Persian, Arabic, and international alphabets).
* **Auto EAN-13 Barcode (GTIN), Auto SKU & Thermal Label Printer**: Generate mathematically valid GS1 EAN-13 barcodes with modulo-10 checksums, create pattern-based SKUs (`{CAT}-{ID}-{ATTR}`), and print razor-sharp pure-SVG barcode labels ready for thermal label printers (`40×25mm`, `50×30mm`, `60×40mm`) and A4 sheets.
* **Change History Log**: Track full product change history with timestamps, user attribution, old/new values, and CSV export.
* **Full Multilingual & RTL Support**: Built-in translations for 14 languages: English, Dutch, German, Spanish, French, Italian, Portuguese (Brazil), Polish, Turkish, Japanese, Chinese (Simplified), Korean, Persian (Farsi with Jalali date support), and Arabic.
* **Built-in MCP Server for Claude & ChatGPT (Opt-In)**: Connect AI assistants directly to your WooCommerce catalog over a Bearer-token-protected REST MCP endpoint (`/wp-json/quickgrid/v1/mcp`) for product search, missing-data audits, and HPOS sales & stock velocity analytics.
* **BYOK AI Product Copywriter (Opt-In)**: Connect your own OpenAI, Google Gemini, Anthropic Claude, or OpenAI-compatible API key to generate product descriptions and technical specs inside the Full Product Modal with zero subscription markup.
* **Advanced Filters & Tax/Backorder Columns**: Filter by Missing Data (no SKU/image/description/price/low stock) & Min/Max Price inside a clean collapsible filter drawer, and inline-edit Tax Status, Tax Class, and Allow Backorders.
* **Safe Uninstall**: Keeps your change history and settings intact by default during updates/reinstalls, with an optional opt-in cleanup toggle in Settings.

### Optional Pro Add-on (QuickGrid Pro)

Need enterprise bulk workflows and advanced store automation? The standalone **QuickGrid Pro** add-on seamlessly extends QuickGrid Free with:

* **Spreadsheet UX Superpowers**: Freeze Panes (sticky title column), Full-Screen Focus Mode, Excel Keyboard Navigation (`↑ ↓ ← → / Enter`), Inline Two-Way Discount % column, Featured ★ & Menu Order columns, and opt-in Push Out-of-Stock to Bottom storefront sorting.
* **Native Excel (.xlsx) Export & Import** with Excel formulas, variation rows, RTL worksheet support, ACF & Wholesale columns.
* **Auto-Detection & Inline/Bulk Editing for ACF, Wholesale Prices & Currency Rate Meta Fields** (including formula bulk actions like `Regular Price = Meta × Exchange Rate`).
* **All-in-One Chunked Bulk Engine**: Bulk update thousands of filtered products & variations with Smart Price Rounding, Attribute-Targeted Variation Bulk Edit, Bulk Stock/Categories/Status/Find & Replace, Bulk Add Attributes & Clone Variations, Bulk Digital Files Manager, and Sale Countdown Timer scheduling.
* **Inline Expandable Variation Sub-rows** directly inside the product table.
* **Direct Copy & Paste from Excel / Google Sheets** into the product grid.
* **One-Click Rollback & Catalog Snapshots**: Single-Row/Batch Rollback, Auto-Cron retention, plus named point-in-time Catalog Price & Stock Snapshots with chunked full restore.
* **EU Omnibus Directive (30-Day Lowest Price)**: Opt-in European price transparency notice powered by your change log + `[qpe_omnibus_price]` shortcode.
* **Google Shopping Feed & Branded PDF QR Catalog**: Live XML/CSV Google Merchant Center feed + Branded A4 PDF Price List Catalog with offline SVG QR codes.
* **Complete SEO Suite & XML Sitemap**: Product SEO tab & live score column, Posts/Pages/CPT 3-tab SEO Optimizer (Google SERP Desktop/Mobile preview, 12-rule live score analyzer, Social/Open Graph & Twitter cards, Robots/Canonical, Schema.org JSON-LD), sortable & filterable SEO Score column, Quick Edit SEO fields, Bulk Image ALT Repair, and XML Sitemap generator.
* **MCP Write, Bulk & Rollback Tools**: Let Claude or ChatGPT preview bulk price updates, edit/create products, and roll back batches by `batch_id` with full Change History auditing.
* **Bulk AI 100-Score SEO & Image-to-Product Vision AI**: Batch-generate SEO titles, meta descriptions, focus keywords, image ALT text, and product descriptions (or draft complete products directly from product photos).
* **Scheduled Bulk Price Campaigns (WP-Cron)**: Schedule future flash sales or seasonal price rules with automatic original-price backup and auto-revert when the campaign ends.
* **Storefront Enhancements**: Native Variation Color Swatches, "Last Price Updated" badge (`[qpe_price_updated]`), and Custom Empty Price text ("Call for Price").

== Installation ==

1. Upload the `quickgrid-product-editor` folder to the `/wp-content/plugins/` directory, or install the plugin directly through the WordPress Plugins screen.
2. Ensure **WooCommerce** is installed and active.
3. Activate **QuickGrid – Quick & Bulk Product Editor for WooCommerce** through the Plugins screen.
4. Go to **QuickGrid** in your WordPress admin sidebar to start editing products.

== Frequently Asked Questions ==

= Does QuickGrid require WooCommerce? =
Yes, WooCommerce must be installed and activated.

= Does QuickGrid generate WooCommerce QR codes, EAN-13 barcodes (GTIN), and printable thermal labels? =
Yes! Unlike BEAR, PW Bulk Edit, or Smart Manager, QuickGrid includes the complete Barcode & QR toolkit in the 100% free core plugin: an offline ISO/IEC 18004 Vector QR Code generator on every product row (SVG, 512px PNG & Print, zero external API), bulk GS1 EAN-13 (GTIN) barcode generation with modulo-10 checksum validation, pattern-based Auto SKU generation, and pure-SVG thermal/A4 barcode label printing (40×25mm, 50×30mm, 60×40mm & A4). QuickGrid Pro also exports branded A4 PDF price catalogs with scannable offline QR codes.

= Does QuickGrid work with RTL languages like Persian and Arabic? =
Yes! QuickGrid includes native RTL styling, Persian/Arabic digit normalization, and built-in Jalali (Shamsi) calendar formatting when Persian is selected.

= Will my data be deleted if I deactivate or update the plugin? =
No. By default, QuickGrid keeps your change history and settings safe during deactivation, updates, or reinstallation. If you want to erase all plugin data on uninstall, you can enable the opt-in cleanup checkbox under QuickGrid → Settings → General.

= How does QuickGrid Pro work with the free version? =
QuickGrid Pro is distributed as a separate premium package via Freemius with automatic updates and zero data migration needed.

== Third-Party Services & Privacy ==

* **Freemius**: Used for optional diagnostic telemetry (strictly opt-in — you can skip it and still use 100% of free features) and optional Pro license management & updates. See [Freemius Privacy Policy](https://freemius.com/privacy/) and [Terms of Service](https://freemius.com/terms/).
* **Optional BYOK AI Providers (OpenAI, Google Gemini, Anthropic Claude, or Custom Endpoint)**: Strictly opt-in and completely inactive unless an administrator explicitly enters their own API key in QuickGrid → Settings → AI & MCP and triggers an AI generation action. Only the selected product text (and optionally a selected product image for Pro Vision AI) is transmitted directly from your WordPress server to your chosen provider. See [OpenAI Privacy](https://openai.com/policies/privacy-policy), [Google AI Privacy](https://ai.google.dev/gemini-api/terms), and [Anthropic Privacy](https://www.anthropic.com/legal/privacy).

== Screenshots ==

1. Lightning-fast WooCommerce spreadsheet product editor with inline editing, bulk pricing, QR codes, live SEO scores, and instant AJAX filters.
2. Full Product Editor modal for editing pricing, featured image, gallery, categories, tags, attributes, and specifications without page reloads.
3. Built-in SEO analyzer with dynamic title templates, variable chips, 12-rule live score, and real-time Google Search preview.

== Changelog ==

= 3.0.3 =
* Fixed Pro General Settings form validation on fresh installations where the Change History max record limit input defaulted to 0 while requiring a minimum of 100, preventing Save Settings from submitting until manually edited.

= 3.0.2 =
* Fixed vertical icon alignment inside toolbar action buttons (Tools, Columns, Auto Barcode / SKU / Labels, and Full Screen) so Dashicons sit centered directly opposite their text labels in both LTR and RTL layouts.

= 3.0.1 =
* Enabled 7-day Pro Free Trial (no credit card required) in Freemius SDK configuration so store owners can evaluate Pro features risk-free directly inside WordPress.

= 3.0.0 =
* Added opt-in Built-in MCP Server (`/wp-json/quickgrid/v1/mcp`) with Bearer token auth, rate limiting, product search, missing-data audits, and HPOS sales/stock velocity analytics (Pro adds preview-first bulk price updates, product edits, creation & batch rollback).
* Added opt-in BYOK AI Assistant (OpenAI, Google Gemini, Anthropic Claude & OpenAI-compatible endpoints) for single-product copy generation in Free and Bulk 100-Score SEO + Image-to-Product Vision AI in Pro.
* Added Pro Scheduled Bulk Price Campaigns powered by WP-Cron with automatic original-price backup and auto-revert.
* Added Relative Sale Price (`Sale = Regular - X`), collapsible Missing-Data & Min/Max Price filters, and inline Tax Status / Tax Class / Backorders columns.
* Upgraded row Save button from checkmark to a crisp SVG floppy-disk Save icon and polished toolbar UI/UX.

= 2.8.1 =
* Added 6 new built-in interface languages: Dutch (nl_NL), Japanese (ja), Simplified Chinese (zh_CN), Korean (ko_KR), Turkish (tr_TR), and Polish (pl_PL) — 14 built-in languages total with automatic WordPress locale detection.
* Added official plugin website URI (https://www.vdpman.com/).

= 2.8.0 =
* Initial release on the WordPress.org Plugin Directory.
* Lightning-fast WooCommerce spreadsheet product editor with inline editing for prices, sale prices, stock, SKU, categories, brands, shipping, dates, and thumbnails.
* Full Product Edit Modal with gallery manager, custom technical specifications, reusable presets, and variable product attribute & variation generator.
* Quick Bulk Price Editor (increase, decrease, fixed price, or clear regular/sale prices by flat amount or percentage) with local Ctrl+Z / Ctrl+Y Undo & Redo.
* Auto EAN-13 Barcode (GTIN) generator, pattern-based Auto SKU builder, instant QR Code column, and pure-SVG thermal barcode label printer.
* UTF-8 BOM CSV export & import with custom column selection (full support for Persian, Arabic, and international alphabets).
* Full Change History log with filters, timestamps, user attribution, and CSV export.
* Customizable "Tools" & "Columns" visibility dropdowns for a clean workspace.
* Full multilingual & RTL support with 8 built-in languages (EN, FA with Jalali calendar, AR, DE, ES, FR, IT, PT-BR) and WooCommerce HPOS & Blocks compatibility.
