# Kodlo Menu Toolkit

Place new items exactly where they belong, copy complete menu branches, and repair links after a migration. Kodlo Menu Toolkit adds these tools to Appearance → Menus and keeps the familiar WordPress editing workflow.

This plugin is distributed through GitHub. [Kodlo](https://kodlo.dev/)

## Less dragging and rebuilding in Appearance → Menus

- **Insert items in the right place.** Move the Insert here marker with a pointer or keyboard, then add menu items at that position. The marker stays in the editor.
- **Copy branches and saved menus.** Duplicate an item and its descendants while retaining their hierarchy. Duplicate a saved menu as a separate menu without inheriting theme locations.
- **Find pages by URL.** Search the Pages metabox by a local URL or path. An ancestor path can also return published descendants.
- **Repair and detach links.** Resolve eligible local Custom Links to public WordPress objects. Detach an object into a Custom Link at its current permalink. Use individual or bulk actions.
- **Move menus between sites.** Export a readable `.kodlo-menu.json` file. Import as a new menu or confirm replacement of the current items. Export the current menu before replacement if you need a backup.
- **Preserve selected URLs on multilingual sites.** Optional WPML integration preserves the menu language and the objects selected in the import. Resolve skips targets whose language differs from the menu or cannot be verified.

## Requirements

WordPress 6.6 or later, PHP 7.4 or later, and access to the classic Appearance → Menus screen. WPML is optional.

## Installation

1. On the repository page, select **Code → Download ZIP** and extract the archive.
2. Rename the extracted folder to `kodlo-menu-toolkit`. Upload that folder to `wp-content/plugins/` so `kodlo-menu-toolkit.php` sits directly inside it.
3. In WordPress, go to **Plugins → Installed Plugins** and activate **Kodlo Menu Toolkit**.
4. Open **Appearance → Menus** and choose a classic navigation menu.
5. Use the insertion marker, per-item actions, Bulk Select, or the menu actions at the bottom of the editor. Select **Save Menu** to commit staged item changes.

## Frequently asked questions

### Does it work in the block Navigation editor?

The toolkit extends the classic Appearance → Menus administration screen.

### What happens when I overwrite a menu?

The confirmed import replaces its items while keeping the current menu name, language, and theme locations.

### What if a destination object cannot be found during import?

The importer tries to resolve a supported destination object by URL. If a safe unique object is unavailable, it keeps the URL as a Custom Link.

## Privacy and external services

The plugin loads only in the classic menu administration screen. It sends no telemetry and calls no external service.

## Support and security

Use [GitHub Issues](https://github.com/Kodlo-dev/kodlo-menu-toolkit/issues) for reproducible bugs and feature requests.

Report suspected vulnerabilities privately through the contact option on [Kodlo.dev](https://kodlo.dev/). Include the affected version and reproduction steps with sensitive data removed.

## Donations

- **USDT (TRON (TRC20))** `TZ6pz6UJBqjzQtVLTw4SL2WYQ9owfhAt1H`
- **USDC (Solana)** `H8tHSrYPjQM4K8S3WaXidM3mekqszUWF4LKXPsFecxvV`
- **BTC (Bitcoin)** `14hqnFoLyzNnYqf6849HK2mZqhEnLxKWRm`
- **ZEC (Zcash)** `t1JywZkZjFYwTA6roXhE2EzTAmcUruYHh1L`
- **ETH (Ethereum)** `0xaa7d6941200262354ea3eb286f8252f646f8e3af`

Use the network listed for each asset.

## License

GPL-2.0-or-later.
