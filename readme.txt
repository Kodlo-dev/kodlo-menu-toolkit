=== Kodlo Menu Toolkit ===
Contributors: kodlo, imaginary222
Donate link: https://github.com/Kodlo-dev/kodlo-menu-toolkit#donations
Tags: menus, navigation, duplicate, import, export
Requires at least: 6.6
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.1.8
License: GPL-2.0+
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Build and maintain complex WordPress navigation menus with precise placement, duplication, link conversion, URL search, and portable import and export.

== Description ==

**Build complex navigation menus faster without leaving the familiar WordPress menu editor.**

Kodlo Menu Toolkit extends **Appearance -> Menus** with practical tools for menus that are too large or repetitive to maintain item by item. Place new items exactly where they belong, duplicate complete branches, repair internal Custom Links, find pages by URL, and move validated menu structures between sites.

The tools fit into the native WordPress workflow instead of replacing it with a separate menu builder. The plugin uses WordPress, PHP, jQuery, and browser APIs, includes no third-party libraries or external services, and loads no assets on the frontend.

### Why Use Kodlo Menu Toolkit?

* **Edit large menus with less drag and drop:** Move the **Insert here** marker to the destination before adding new items.
* **Reuse complete menu branches:** Duplicate a parent item together with all of its descendants while preserving their hierarchy.
* **Repair imported or migrated links:** Resolve eligible internal Custom Links to WordPress objects or detach objects into stable Custom Links.
* **Find pages from the URL you already have:** Search the native Pages metabox by a complete local URL, a partial path, or an ancestor path.
* **Move menus between sites:** Export readable JSON and import it as a separate menu or as a confirmed replacement for the current menu.
* **Keep control of every change:** Review staged item operations before saving, confirm destructive imports, and optionally download the current menu first.
* **Stay inside familiar WordPress screens:** Per-item tools, Bulk Select actions, notices, dialogs, and footer actions follow the classic menu editor workflow.
* **Open the editor directly:** Use the Menus shortcut beside Deactivate on the Plugins screen.

### Precise Menu Placement

* Move the temporary **Insert here** marker by drag and drop or keyboard controls.
* Add Core or third-party metabox items at the selected position.
* Preserve the relative order and hierarchy of items added together.
* Keep the marker browser-only so it is never saved or displayed on the frontend.
* Hide the marker and per-item toolkit actions through the native **Screen Options** panel when the standard menu workflow is preferred.

### Duplicate Items and Complete Menus

* Duplicate one item together with its complete descendant tree.
* Keep standard menu fields, supported unsaved editor values, and safe same-site metadata.
* Create a separate copy of an entire saved menu without copying its theme-location assignment.

### Page URL Search

* Search the native Pages metabox with a complete local page URL or its path.
* Enter an ancestor path such as `/section/` to find that page and its published descendants.
* Keep ordinary title searches and searches in other menu metaboxes unchanged.

### Repair and Detach Menu Links

* Resolve an internal Custom Link to a unique public WordPress object.
* Detach a WordPress object into a static Custom Link at its current permalink.
* Apply eligible actions to one item or through WordPress Bulk Select, with skipped items explained in WordPress notices.
* Review redirected local links before they are resolved to their canonical WordPress objects.
* Keep successful item conversions staged in the editor until **Save Menu** is selected.
* Skip Resolve targets whose WPML language differs from the selected menu or cannot be verified, preventing incompatible items from disappearing on save.

### Portable, Validated Import and Export

* Export deterministic, readable, versioned `.kodlo-menu.json` files.
* Validate file structure, hierarchy, URLs, limits, and extension namespaces before writing.
* Import as a separate menu or replace the items in the current menu after explicit confirmation.
* Preserve the object, URL, order, and hierarchy specified by the file; WPML does not silently substitute linked content with another translation.
* Use source object IDs only as diagnostics. Destination objects are resolved safely from their URLs, with a Custom Link fallback when a unique supported object is unavailable.

### Confirmed Replacement with an Optional Backup

Overwriting keeps the existing menu term, name, language, and theme locations while replacing its items with the validated file contents. The final confirmation offers a direct export of the current menu as a backup. Downloading the backup is optional and does not block the import.

### Built for WordPress, with Optional WPML Awareness

Kodlo Menu Toolkit loads only on the classic menu administration screen. WPML remains optional. When it is active, the plugin uses documented WPML hooks to preserve menu-language visibility while leaving every linked object chosen in the import file unchanged.

### Deactivation and Uninstall

Deactivation stops the administration tools without changing saved menus. Deleting the plugin through the WordPress Plugins screen removes plugin-owned temporary data. WordPress navigation menus and their normal menu items remain intact.

= Donations =

Use the address for the asset and network listed below.

* **USDT (TRC20)** `TZ6pz6UJBqjzQtVLTw4SL2WYQ9owfhAt1H`
* **USDC (Solana)** `H8tHSrYPjQM4K8S3WaXidM3mekqszUWF4LKXPsFecxvV`
* **BTC (Bitcoin)** `14hqnFoLyzNnYqf6849HK2mZqhEnLxKWRm`
* **ZEC (Zcash)** `t1JywZkZjFYwTA6roXhE2EzTAmcUruYHh1L`
* **ETH (Ethereum)** `0xaa7d6941200262354ea3eb286f8252f646f8e3af`

== Installation ==

1. Upload the `kodlo-menu-toolkit` directory to `/wp-content/plugins/`, or install the plugin through the WordPress Plugins screen.
2. Activate **Kodlo Menu Toolkit**.
3. Open **Appearance -> Menus** and select or create a classic navigation menu.
4. Use the per-item actions, native Bulk Select controls, or the Export, Import, and Duplicate actions in the lower menu bar.
5. Test import, overwrite, and theme-specific menu fields on a staging site before changing a production menu.

== Frequently Asked Questions ==

= Does the Insert here marker get saved? =

No. It exists only in the editor, has no enabled named form field, and never becomes a frontend menu item.

= Does Duplicate save the menu immediately? =

Item and subtree duplication is staged in the current editor. Select **Save Menu** to keep it. Whole-menu duplication creates a separate saved menu immediately and does not inherit theme locations.

= Can I find a page by its URL? =

Yes. In the Pages metabox Search tab, enter a complete local URL such as `https://example.com/section/page/` or a local path such as `/section/page/`. Searching for an existing ancestor path also returns its published descendants, up to 50 results. External URLs and unsafe or unknown paths return no URL matches.

= What happens to third-party menu-item metadata? =

Same-site duplication copies safe serializable metadata. Core bookkeeping, edit locks, transient values, and plugin-owned keys are excluded. Portable JSON excludes arbitrary third-party metadata unless an explicit extension namespace handles it.

= How should I protect the current menu before overwrite? =

Use **Download backup** in the final overwrite confirmation. It exports the current menu before replacement. The download is optional, but it is recommended before changing a production menu.

= Does import change a German page into its English translation? =

No. The importer preserves the object and URL selected in the JSON file. On WPML sites, language metadata is assigned to the imported menu item so it remains visible in the destination menu; the linked page or term is not replaced.

= Are destination object IDs imported from JSON? =

No. Source IDs are diagnostic only. Public destination objects are resolved from normalized URLs. If a unique safe object cannot be found, the original URL is retained as a Custom Link.

= Does this require WPML? =

No. WPML support is optional and uses documented hooks without direct writes to WPML database tables.

== Security ==

Kodlo Menu Toolkit checks WordPress capabilities and nonces for state-changing requests, validates uploaded JSON before applying it, and restricts temporary import data to authorized users.

Report suspected vulnerabilities privately through the **Contact** button at [https://kodlo.dev/](https://kodlo.dev/). Start the message with `Security report: Kodlo Menu Toolkit` and include reproducible steps, affected versions, required user role, and the potential impact. Do not publish exploit details or include passwords, access tokens, personal data, or other secrets.

== Privacy ==

Kodlo Menu Toolkit sends no telemetry and calls no external services. Short-lived import tokens are stored only on the current WordPress site. Export files are downloaded directly by the authorized administrator.

== Screenshots ==

1. The movable Insert here marker and per-item actions in the classic WordPress menu editor.
2. Native Bulk Select controls with Resolve, Detach, and removal actions.
3. The compact import dialog with new-menu and confirmed-overwrite modes.

== Changelog ==

= 1.1.8 =
* Added a native Screen Options control for the insertion marker and per-item toolkit actions.
* Added a direct Menus action link beside Deactivate on the Plugins screen.
* Added a native View details modal link when WordPress does not provide one for the plugin row.
* Refined footer spacing, mobile item and Bulk Select actions, marker contrast, and viewport-bounded dialogs.

= 1.1.7 =
* Added fail-closed WPML language checks for direct, redirected, and bulk Resolve operations so incompatible items remain unchanged.
* Refined the product description around practical large-menu workflows, portability, and WordPress integration.

= 1.1.6 =
* Replaced internal overwrite restoration with an optional current-menu backup download in the final confirmation.
* Removed obsolete overwrite storage, endpoints, interface controls, and cleanup paths.

= 1.1.5 =
* Raised the Insert here tooltip above adjacent menu-item settings with an isolated opaque stacking layer.

= 1.1.4 =
* Kept compact footer actions and mobile Bulk Select links aligned in a single row.
* Corrected vertical centering for mobile action icons.

= 1.1.3 =
* Added compact accessible Dashicon actions for menu items and footer tools on mobile screens.
* Kept Bulk Resolve and Detach labels in one responsive WordPress-style button row.

= 1.1.2 =
* Refined redirected-link confirmation into compact WordPress-style URL comparison blocks.
* Matched unsaved Resolve type labels to native WordPress post states, including Elementor.

= 1.1.1 =
* Moved Bulk Resolve redirect progress into a modal dialog.
* Added a shared maximum dialog height with fixed headers and footers and scrollable content.

= 1.1.0 =
* Vertically aligned Bulk Resolve progress with the native bulk-action row.
* Restored native Save Menu and Delete Menu actions to the left while keeping toolkit actions on the right.
* Simplified item error highlighting to the red marker and standard WordPress notice.

= 1.0.9 =
* Added bounded local page URL and ancestor-path search to the native Pages menu metabox.
* Restored item actions after a cancelled redirect confirmation and marked the affected items with an actionable error.
* Made the Duplicate hover description mention child items only when the selected item currently has children.
* Moved Export, Import, and Duplicate actions into the native footer publishing bar.

= 1.0.8 =
* Made Bulk Resolve and Detach action-first while preserving item-level error explanations.
* Added one grouped confirmation for internal redirected links during Bulk Resolve.
* Made original and canonical redirect URLs safely open in a new window.
* Standardized title-bar spacing across all plugin dialogs.

= 1.0.7 =
* Added item-level error indicators with accessible error details for Duplicate, Resolve, and Detach.
* Added confirmed resolution of internal redirected Custom Links to matching WordPress objects.

= 1.0.6 =
* Preserved explicit cross-language destinations as Custom Links during WPML imports.
* Refined menu-deletion and import dialog states to follow the native WordPress lifecycle.

= 1.0.5 =
* Reorganized runtime files and aligned plugin metadata and minimum requirements with other Kodlo plugins.

= 1.0.4 =
* Restored native spacing around the Remove and Cancel separator.

= 1.0.3 =
* Added reversible unsaved Resolve and Detach conversions with native WordPress notices.
* Fixed Insert here action spacing and help tooltip visibility.
* Shortened Bulk Select conversion labels and added hover explanations.

= 1.0.2 =
* Fixed item duplication and JSON import failures caused by menu class serialization.
* Improved Resolve compatibility with customized WordPress menu editor walkers.
* Matched bulk action visibility and spacing to the selected-item state.

= 1.0.1 =
* Refined the insertion marker, native header actions, import dialog, and lower Bulk Select action layout.
* Removed the Menu Tools metabox, Detach icon, and obsolete action separators.

= 1.0.0 =
* Initial release with insertion, duplication, JSON portability, Resolve and Detach, WPML awareness, and English, Ukrainian, and German interfaces.
