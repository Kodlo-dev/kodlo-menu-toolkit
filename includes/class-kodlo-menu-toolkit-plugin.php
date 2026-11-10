<?php
/**
 * Explicit plugin composition root.
 *
 * @package KodloMenuToolkit
 */

namespace Kodlo\MenuToolkit;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Kodlo\MenuToolkit\Admin\AdminScreen;
use Kodlo\MenuToolkit\Admin\NoticeStore;
use Kodlo\MenuToolkit\Admin\PageUrlSearch;
use Kodlo\MenuToolkit\Admin\RequestController;
use Kodlo\MenuToolkit\Conversion\ConversionService;
use Kodlo\MenuToolkit\Domain\Canonicalizer;
use Kodlo\MenuToolkit\Domain\MenuTree;
use Kodlo\MenuToolkit\Integration\WpmlAdapter;
use Kodlo\MenuToolkit\Menu\ItemDuplicator;
use Kodlo\MenuToolkit\Menu\MenuDuplicator;
use Kodlo\MenuToolkit\Menu\MenuItemFields;
use Kodlo\MenuToolkit\Menu\MenuReplacer;
use Kodlo\MenuToolkit\Menu\MenuWriter;
use Kodlo\MenuToolkit\Menu\MetadataPolicy;
use Kodlo\MenuToolkit\Portability\Exporter;
use Kodlo\MenuToolkit\Portability\Importer;
use Kodlo\MenuToolkit\Portability\ImportTokenStore;
use Kodlo\MenuToolkit\Portability\Migrator;
use Kodlo\MenuToolkit\Portability\Schema;
use Kodlo\MenuToolkit\Portability\Validator;
use Kodlo\MenuToolkit\Security\RequestPolicy;
use Kodlo\MenuToolkit\Url\Resolver;
use Kodlo\MenuToolkit\Url\UrlNormalizer;

final class Plugin {
	/** @var self|null */
	private static $instance;

	/** Boot once after all plugins load. @return void */
	public static function boot() {
		if ( ! is_admin() || null !== self::$instance ) {
			return;
		}

		self::$instance = new self();
		self::$instance->register();
	}

	/** Compose services and register hooks. @return void */
	private function register() {
		$canonicalizer = new Canonicalizer();
		$tree          = new MenuTree();
		$normalizer    = new UrlNormalizer();
		$resolver      = new Resolver( $normalizer );
		$fields        = new MenuItemFields();
		$metadata      = new MetadataPolicy();
		$wpml          = new WpmlAdapter();
		$schema        = new Schema();
		$validator     = new Validator( $schema, new Migrator(), $tree );
		$writer        = new MenuWriter( $fields, $resolver );
		$replacer      = new MenuReplacer( $writer, $metadata, $canonicalizer, $wpml );
		$tokens        = new ImportTokenStore();
		$importer      = new Importer( $validator, $writer, $tokens, $replacer, $wpml );
		$notices       = new NoticeStore();

		$admin_screen = new AdminScreen( $resolver );
		$page_search  = new PageUrlSearch( $resolver );
		$requests     = new RequestController(
			new RequestPolicy(),
			new ItemDuplicator( $fields, $metadata ),
			new MenuDuplicator( $fields, $metadata, $wpml ),
			new Exporter( $fields, $wpml, $validator ),
			$importer,
			new ConversionService( $resolver, $wpml ),
			$notices,
			$schema
		);

		$admin_screen->register_hooks();
		$page_search->register_hooks();
		$requests->register_hooks();
		$notices->register_hooks();
	}

}
