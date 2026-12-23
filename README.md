<p align="center">
  <img src=".github/assets/banner-1544x500.png" alt="QuickGrid – Quick & Bulk Product Editor for WooCommerce" width="100%" />
</p>

<h1 align="center">QuickGrid – Quick & Bulk Product Editor for WooCommerce</h1>

<p align="center">
  <strong>Edit WooCommerce products at spreadsheet speed — with Free Offline QR Codes, GS1 EAN-13 Barcodes (GTIN) &amp; Thermal SVG Labels, a Built-in MCP Server (Claude &amp; ChatGPT), BYOK AI, Bulk Pricing, UTF-8 CSV &amp; 14 Languages.</strong>
</p>

<p align="center">
  <a href="https://wordpress.org/plugins/quickgrid-product-editor/"><img src="https://img.shields.io/wordpress/plugin/v/quickgrid-product-editor?label=WordPress.org&color=2563eb" alt="WordPress.org Version" /></a>
  <a href="https://wordpress.org/plugins/quickgrid-product-editor/?preview=1"><img src="https://img.shields.io/badge/Live%20Preview-WordPress%20Playground-16a34a" alt="Try Live Preview" /></a>
  <a href="https://www.vdpman.com/"><img src="https://img.shields.io/badge/Website-vdpman.com-4f46e5" alt="Official Website" /></a>
  <img src="https://img.shields.io/badge/MCP%20Server-Built--in-7c3aed" alt="Built-in MCP Server" />
  <img src="https://img.shields.io/badge/WooCommerce-HPOS%20Compatible-9333ea" alt="WooCommerce HPOS Ready" />
  <img src="https://img.shields.io/badge/License-GPLv2%2B-0f172a" alt="License GPL-2.0-or-later" />
</p>

<p align="center">
  <a href="https://demo.vdpman.com/?qg_demo_login=1"><strong>▶ Launch 1-Click Live Pro Demo (No Signup)</strong></a>
  &nbsp;·&nbsp;
  <a href="https://wordpress.org/plugins/quickgrid-product-editor/?preview=1"><strong>Free Playground Preview</strong></a>
  &nbsp;·&nbsp;
  <a href="https://wordpress.org/plugins/quickgrid-product-editor/"><strong>Download Free on WordPress.org</strong></a>
  &nbsp;·&nbsp;
  <a href="https://www.vdpman.com/"><strong>Docs &amp; 7-Day Pro Free Trial</strong></a>
</p>

<p align="center">
  Created &amp; maintained by <a href="https://www.vdpman.com/mahdiyar-shabpiray"><strong>Mahdiyar Shabpiray</strong></a> (<a href="https://profiles.wordpress.org/mahdiyarshabpiray/">WordPress.org</a> · <a href="https://github.com/mahdiarsh">GitHub</a> · <a href="https://bsky.app/profile/mahdiyarshbpiray.bsky.social">Bluesky</a>)
</p>

---

## Screenshots

<p align="center">
  <img src=".github/assets/screenshot-1.png" alt="QuickGrid 3.0 Spreadsheet Product Editor with AI & More Filters" width="100%" />
</p>

<details>
  <summary><strong>View More Screenshots (Full Product Modal &amp; 12-Rule SEO Suite)</strong></summary>
  <br />
  <img src=".github/assets/screenshot-2.png" alt="Full Product Editor Modal with Inline AI Suggest" width="100%" />
  <br /><br />
  <img src=".github/assets/screenshot-3.png" alt="12-Rule SEO Analyzer & Google Search Preview" width="100%" />
</details>

---

## Why QuickGrid?

Managing hundreds or thousands of WooCommerce products through default WordPress screens means endless page reloads. **QuickGrid** replaces that workflow with a fast, spreadsheet-style workspace right inside WordPress — with **zero row caps** in the free core edition.

### Built-in MCP Server (Connect Claude, ChatGPT & Cursor to WooCommerce)

QuickGrid 3.0 ships with a **strictly opt-in Model Context Protocol (MCP) Server** at `/wp-json/quickgrid/v1/mcp`, protected by a salted Bearer token, `manage_woocommerce` permission checks, and 60 req/min rate limiting.

- **Free Edition MCP Tools (Read & Analytics):**
  - `search_products` — Search products by keyword, SKU, category, stock status, or price range
  - `get_product` — Inspect full product details, pricing, stock, SKU, and metadata
  - `find_missing_data` — Audit products missing SKU, featured image, sale price, description, or low stock
  - `sales_inventory_analytics` — HPOS-compatible sales velocity & stock runway analysis
  - `get_catalog_summary` — Instant store overview (counts by status, stock, and type)
- **Pro Edition MCP Tools (Write & Bulk Automation):**
  - `preview_bulk_price_update` & `apply_bulk_price_update` (preview-first with automatic batch logging)
  - `update_product` & `create_product`
  - `bulk_update_seo` & `rollback_batch` (1-click batch undo)

#### Quick MCP Setup
1. Go to **QuickGrid → Settings → AI & MCP**.
2. Enable the **MCP Server** toggle and generate your Bearer token.
3. Point any MCP client (Claude Desktop, Cursor, ChatGPT Developer Mode, or custom agent) to:
   - **Endpoint:** `https://yourstore.com/wp-json/quickgrid/v1/mcp`
   - **Header:** `Authorization: Bearer <YOUR_QUICKGRID_MCP_TOKEN>`

---

### Built-in Offline QR Codes, GS1 EAN-13 Barcodes (GTIN) & Thermal SVG Labels (100% Free Core)

Unlike BEAR (WOOBE), PW Bulk Edit, or Smart Manager — which require purchasing separate barcode and QR code plugins — QuickGrid includes a complete retail barcode & QR toolkit directly inside the free core edition:

- **Instant Offline Vector QR Codes (Every Product Row):** Powered by a zero-dependency ISO/IEC 18004 SVG generator (no external API calls or tracking). Click any product's QR button to preview, **download crisp SVG**, **download 512×512 PNG**, **print**, or **copy the product URL**.
- **GS1 EAN-13 Barcode (GTIN) Bulk Generator:** Generate mathematically valid 13-digit EAN-13 barcodes with modulo-10 checksums directly into WooCommerce's native `_global_unique_id` field (supports custom prefixes like `200`, simple & variable products, safe non-overwrite mode, optional copy-to-SKU, inline GTIN column editing, and 1-click barcode SVG download).
- **Pattern-Based Auto SKU Builder:** Bulk-generate clean SKUs using tokens (`{CAT}`, `{ID}`, `{PID}`, `{SLUG}`, `{ATTR}`, `{RAND}`) with live preview and case formatting.
- **Pure-SVG Thermal & A4 Barcode Label Printer:** Print crisp vector barcode labels directly from your browser for thermal label printers (**40×25 mm**, **50×30 mm**, **60×40 mm**) and **A4 sticker sheets** — customize Store Name, Title, Price, SKU, Variations, fixed copies or live stock quantity, and auto-create missing EAN-13 codes on the fly.
- *(Pro also adds **Branded A4 PDF Price List Catalogs** with scannable offline vector QR codes for every product.)*

---

## Core Features Included in Free (`v3.0.3`)

- **Spreadsheet Inline Editor:** Edit titles, regular & sale prices, stock quantity, stock status, SKU, tax status, tax class, backorders, categories, brands, shipping, dates, and thumbnails without page reloads.
- **Smart Bulk Price Editor:** Increase, decrease, set fixed prices, clear sales, or calculate **Relative Sale Prices (`Sale = Regular - X`)** by percentage or flat amount — with local `Ctrl+Z` / `Ctrl+Y` Undo & Redo.
- **Collapsible Advanced Filters (`More Filters`):** Filter by Missing SKU, Missing Image, Missing Sale Price, Missing Description, Low Stock, and Min/Max Price range alongside brand, category, type, and stock status.
- **BYOK AI Assistant:** Connect your own **OpenAI, Google Gemini, Anthropic Claude, or OpenAI-compatible** API key directly from your WordPress server — inline `✨ AI` suggest buttons inside the Full Product Modal for titles, descriptions, specs, and SEO fields.
- **Full Product Edit Modal:** Manage featured images, product galleries, custom technical specifications, reusable presets, and variable product attributes & variations in one window.
- **Auto EAN-13 Barcode (GTIN), Auto SKU & QR Codes:** Generate valid check-digit EAN-13 barcodes, pattern-based SKUs, instant QR codes, and print pure-SVG thermal barcode labels.
- **UTF-8 BOM CSV Export & Import:** Clean RFC 4180 CSV streaming & parsing with automatic `,` / `;` / tab detection, Product ID + SKU fallback matching, and full international/RTL character support.
- **Complete Change History Log:** Every inline edit, bulk update, and CSV import is logged with timestamps, before/after values, user attribution, and CSV export.
- **14 Built-in Languages + Full RTL & Jalali Calendar:**
  English (`en_US`), Dutch (`nl_NL`), German (`de_DE`), Spanish (`es_ES`), French (`fr_FR`), Italian (`it_IT`), Portuguese (`pt_BR`), Polish (`pl_PL`), Turkish (`tr_TR`), Japanese (`ja`), Simplified Chinese (`zh_CN`), Korean (`ko_KR`), Persian (`fa_IR` with native Jalali calendar & Toman), and Arabic (`ar`).

---

## Optional Pro Edition

Need agency-scale automation? **[QuickGrid Pro](https://www.vdpman.com/#pricing)** builds directly on top of the Free core with:
- **Bulk AI 100-Score SEO & Image-to-Product Vision AI** (BYOK — use your own API key)
- **Full MCP Write Tools** (preview-first bulk pricing, product creation/updates, bulk SEO & 1-click batch rollback)
- **Scheduled Bulk Price Campaigns** via WP-Cron with automatic original-price backup & auto-revert
- **12-Rule 100-Point SEO Suite**, Dynamic Title Templates (`%%title%%`, `%%brand%%`, `%%sku%%`), Local SEO JSON-LD, XML Sitemap & 1-click Yoast/Rank Math migrator
- **Native Excel `.xlsx` Import/Export**, Bulk Text Find/Replace, Bulk Categories/Brands/Attributes, Price Rounding (`.99`, `.95`, `.00`), Inline Variations Editor & 1-Click Server-Side Batch Rollback

---

## Installation

### Recommended (WordPress.org)
1. In your WordPress admin, go to **Plugins → Add New**.
2. Search for **`QuickGrid`**.
3. Click **Install Now** and **Activate**.

### From GitHub
1. Download the latest release ZIP or clone this repository into `wp-content/plugins/quickgrid-product-editor/`.
2. Activate **QuickGrid – Quick & Bulk Product Editor for WooCommerce** under **Plugins**.
3. Open **QuickGrid** from your WordPress admin sidebar.

### Requirements
- WordPress `6.0+`
- WooCommerce `7.0+` (HPOS & Blocks compatible)
- PHP `7.4+` (tested up to PHP `8.3` & WordPress `7.2`)

---

## Author & Links

- **Creator:** [Mahdiyar Shabpiray](https://www.vdpman.com/mahdiyar-shabpiray) ([WordPress.org Profile](https://profiles.wordpress.org/mahdiyarshabpiray/) · [GitHub](https://github.com/mahdiarsh) · [Bluesky](https://bsky.app/profile/mahdiyarshbpiray.bsky.social))
- **1-Click Live Pro Demo:** https://demo.vdpman.com/?qg_demo_login=1
- **Free Browser Preview (Playground):** https://wordpress.org/plugins/quickgrid-product-editor/?preview=1
- **WordPress.org Plugin Page:** https://wordpress.org/plugins/quickgrid-product-editor/
- **Official Website & Pricing:** https://www.vdpman.com/
- **Support Forum:** https://wordpress.org/support/plugin/quickgrid-product-editor/

## License

QuickGrid Free Edition is open-source software licensed under the **GNU General Public License v2.0 or later** — see [LICENSE](LICENSE) for details.
