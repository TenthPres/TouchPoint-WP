<?php
/**
 * @package TouchPointWP
 */

namespace tp\TouchPointWP;

use JsonException;
use stdClass;
use tp\TouchPointWP\Blocks\BlocksController;
use tp\TouchPointWP\Utilities\Cleanup;
use tp\TouchPointWP\Utilities\Http;
use tp\TouchPointWP\Utilities\Session;
use WP;
use WP_Error;
use WP_Http;
use WP_Term;
use WP_User;


if ( ! defined('ABSPATH')) {
	exit;
}


/**
 * Main plugin class.
 *
 * @api
 */
class TouchPointWP
{
	/**
	 * Version number
	 */
	public const VERSION = "0.2.1";

	/**
	 * The Token
	 */
	public const TOKEN = "TouchPointWP";
	public const SLUG = "touchpoint-wp";

	public const DOCS_URL = "https://github.com/TenthPres/TouchPoint-WP/wiki";

	/**
	 * API Endpoint prefix, and specific endpoints.  All must be lower-case.
	 */
	public const API_ENDPOINT = "touchpoint-api";
	public const API_ENDPOINT_APP_EVENTS = "app-events";
	public const API_ENDPOINT_INVOLVEMENT = "inv";
	public const API_ENDPOINT_GLOBAL = "global";
	public const API_ENDPOINT_PERSON = "person";
	public const API_ENDPOINT_MEETING = "mtg";
	public const API_ENDPOINT_ADMIN = "admin";
	public const API_ENDPOINT_STATS = "stats";
	public const API_ENDPOINT_AUTH = "auth";
	public const API_ENDPOINT_LOOKUP = "lookup";
	public const API_ENDPOINT_REPORT = "report";
	public const API_ENDPOINT_ADMIN_SCRIPTZIP = "admin/scriptzip";
	public const API_ENDPOINT_CLEANUP = "cleanup";
	public const API_ENDPOINT_BLOCKS = "blocks";
	public const API_ENDPOINT_GEOLOCATE = "geolocate";

	/**
	 * Prefix to use for all shortcodes.
	 *
	 * @api
	 */
	public const SHORTCODE_PREFIX = "TP-";

	/**
	 * Prefix to use for all filters and hooks.
	 *
	 * @api
	 */
	public const HOOK_PREFIX = "tp_";

	public const INIT_ACTION_HOOK = "tp_init";  // Note that this is also hard-coded where the action is called.

	/**
	 * Prefix to use for all settings.
	 *
	 * @api
	 */
	public const SETTINGS_PREFIX = "tp_";

	/**
	 * Table Names
	 */
	public const TABLE_PREFIX = "tp_";
	public const TABLE_IP_GEO = self::TABLE_PREFIX . "ipGeo";
	public const TABLE_STATS = self::TABLE_PREFIX . "stats";

	/**
	 * Typical amount of time in seconds for metadata to last (e.g. genders and resCodes).
	 */
	public const CACHE_TTL = 8 * 3600;
	public const CACHE_TTL_SHORT = 120;

	public const TTL_IP_GEO = 5;  // years until deleted
	public const TTU_IP_GEO = 180; // days until updated

	/**
	 * Caching
	 *
	 * @api
	 */
	public const CACHE_PUBLIC = 0;
	/**
	 * Caching level: content that varies by visitor, and may be cached privately (e.g. in the browser), but not by shared caches.
	 *
	 * @api
	 */
	public const CACHE_PRIVATE = 10;
	/**
	 * Caching level: content that must never be cached.
	 *
	 * @api
	 */
	public const CACHE_NONE = 20;
	private static int $cacheLevel = self::CACHE_PUBLIC;


	public const INVOLVEMENT_META_KEY = TouchPointWP::SETTINGS_PREFIX . "invId";


	/**
	 * @var string Used for imploding arrays together in human-friendly formats.
	 * @api
	 */
	public static string $joiner = " &nbsp;&#9702;&nbsp; ";

	/**
	 * The singleton.
	 */
	private static ?TouchPointWP $_instance = null;

	/**
	 * The admin object.
	 */
	protected ?TouchPointWP_AdminAPI $admin = null;

	/**
	 * Settings object
	 *
	 * @api
	 */
	public ?Settings $settings = null;

	/**
	 * API object
	 */
	public ?Api $api = null;

	/**
	 * The main plugin file.
	 */
	public string $file;

	/**
	 * The main plugin directory.
	 *
	 * @api
	 */
	public static string $dir;

	/**
	 * The plugin assets directory.
	 */
	public string $assets_dir;

	/**
	 * The plugin assets URL, with trailing slash.
	 */
	public string $assets_url;

	/**
	 * Suffix for JavaScripts.
	 */
	public string $script_ext;

	/**
	 * @var ?bool True after the RSVP feature is loaded.
	 */
	protected ?bool $rsvp = null;

	/**
	 * @var ?bool The Auth object for the Authentication tool, if feature is enabled.
	 */
	protected ?bool $auth = null;

	/**
	 * @var ?bool True after the Involvements feature is loaded.
	 */
	protected ?bool $involvements = null;

	/**
	 * @var ?bool True after the Reports feature is loaded.
	 */
	protected ?bool $reports = null;

	/**
	 * @var ?bool True after the Global feature is loaded.
	 */
	protected ?bool $global = null;

	/**
	 * @var ?bool True after the Meeting/Events Calendar feature is loaded.
	 */
	protected ?bool $meeting = null;

	/**
	 * @var ?bool True after the People feature is loaded.
	 */
	protected ?bool $people = null;

	/**
	 * @var ?WP_Http Object for API requests.
	 */
	private ?WP_Http $httpClient = null;

	/** @var string Used to denote requests made in special circumstances, such as through the TouchPoint-WP API */
	protected static string $context = "";

	public bool $debug;

	protected static string $apiVersion = "";

	/**
	 * Indicates that the current request is being processed through the API.
	 *
	 * @return bool
	 */
	public static function isApi(): bool
	{
		return self::$context === "api";
	}

	/**
	 * Constructor function.
	 *
	 * @param string $file
	 */
	protected function __construct(string $file = '')
	{
		// Load plugin environment variables.
		$this->file       = $file ?? __FILE__;
		self::$dir        = dirname($this->file);
		$this->assets_dir = trailingslashit(self::$dir) . 'assets';
		$this->assets_url = esc_url(trailingslashit(plugins_url('/assets/', $this->file)));

		$this->debug      = get_option(TouchPointWP::SETTINGS_PREFIX . "DEBUG", "") === "true";
		$this->script_ext = ($this->debug || !file_exists($this->assets_dir . "/js/base-defer.min.js")) ? '.js' : '.min.js';

		$this->api = Api::instance($this);

		register_activation_hook($this->file, [$this, 'activation']);
		register_deactivation_hook($this->file, [$this, 'deactivation']);
		register_uninstall_hook($this->file, [self::class, 'uninstall']);

		// Register frontend JS & CSS.
		add_action('init', [$this, 'registerScriptsAndStyles'], 0);

		// Register blocks
		add_action('init', [BlocksController::class, 'init']);

		add_action('wp_print_footer_scripts', [$this, 'printDynamicFooterScripts'], 1000);
		add_action('admin_print_footer_scripts', [$this, 'printDynamicFooterScripts'], 1000);

		add_action('admin_print_styles', [$this, 'adminPrintStyleOverrides'], 1000);

		// Load admin JS & CSS.
//		add_action( 'admin_enqueue_scripts', [$this, 'admin_enqueue_scripts'], 10, 1 ); // TODO restore?
//		add_action( 'admin_enqueue_scripts', [$this, 'admin_enqueue_styles'], 10, 1 ); // TODO restore?

		// Load API for generic admin functions.
//		if (is_admin()) {
//			$this->admin(); // SOMEDAY if we ever need to interact with other post types, this should be uncommented.
//		}

		add_filter('do_parse_request', [$this, 'parseRequest'], 10, 3);

		// Adds async and defer attributes to script tags.
		add_filter('script_loader_tag', [$this, 'filterByTag'], 10, 2);

		add_filter('terms_clauses', [Taxonomies::class, 'getTermsClauses'], 10, 3);

		add_filter('site_transient_update_plugins', [Utilities::class, 'checkForUpdate_transient']);

		add_filter('cron_schedules', [self::class, 'cronAdd15Minutes']);

		add_filter('plugin_row_meta', [self::class, 'pluginRowMeta'], 10, 3);

		self::scheduleCleanup();
	}

	/**
	 * @param $schedules
	 *
	 * @return mixed
	 */
	public static function cronAdd15Minutes($schedules)
	{
		// Adds once weekly to the existing schedules.
		$schedules['tp_every_15_minutes'] = [
			'interval' => 15 * 60,
			'display'  => __('Every 15 minutes', 'TouchPoint-WP')
		];

		return $schedules;
	}

	/**
	 * Adjust the meta info in the Plugin list with better information.
	 *
	 * @param $pluginMeta array The links and stuff that gets joined by pipes.
	 * @param $pluginFile string Not used here, but points to the root plugin file.
	 * @param $pluginData array metadata from the plugin header.
	 *
	 * @return array
	 * @noinspection PhpUnusedParameterInspection
	 */
	public static function pluginRowMeta(array $pluginMeta, string $pluginFile, array $pluginData): array
	{
		if (isset($pluginData['slug']) && $pluginData['slug'] === self::SLUG) {

			// Remove default View Details link.
			foreach ($pluginMeta as $k => $m) {
				if (str_contains($m, 'plugin-install.php?tab=plugin-information') ||
				    str_contains($m, 'github.com/jkrrv')) {
					unset($pluginMeta[$k]);
				}
			}

			// Made with X in Philly by Tenth
			$madeWiths = [
				"🥪" => _x("Sandwiches (probably cheesesteaks)", "Explanation for the sandwich emoji in \"Made with (emoji) in Philly by Tenth\"", "TouchPoint-WP"),
				"❤️" => _x("love. obviously.", "Explanation for the heart emoji in \"Made with (emoji) in Philly by Tenth\"", "TouchPoint-WP"),
				"🥨" => _x("Soft Pretzels", "Explanation for the pretzel emoji in \"Made with (emoji) in Philly by Tenth\"", "TouchPoint-WP"),
				"🍩" => _x("Donuts (preferably Federal)", "Explanation for the Donut emoji in \"Made with (emoji) in Philly by Tenth\"", "TouchPoint-WP"),
			];
			$madeWithK = array_rand($madeWiths);
			/** @noinspection HtmlUnknownTarget */
			$pluginMeta[] = sprintf(
				'<a href="%s" target="_blank">%s</a>',
				"https://www.tenth.org/tech/wp",
				sprintf(
					// translators: This placeholder is filled by a food emoji. The food varies.
					__("Made with %s in Philly by Tenth", "TouchPoint-WP"),
					sprintf(
						'<span title="%s">%s</span>',
						$madeWiths[$madeWithK],
						$madeWithK
					)
			    )
			);

			// View details link
			// note for i18n: these deliberately don't have the domain in order to use the WordPress defaults.
			/** @noinspection HtmlUnknownTarget */
			$pluginMeta[] = sprintf(
				'<a href="%s" target="_blank" aria-label="%s">%s</a>',
				$pluginData['PluginURI'],
				esc_attr(sprintf(__('More information about %s'), $pluginData['Name'])),
				__('View details')
			);

			// Documentation link
			/** @noinspection HtmlUnknownTarget */
			$pluginMeta[] = sprintf(
				'<a href="%s" target="_blank">%s</a>',
				self::DOCS_URL,
				__('Documentation', "TouchPoint-WP")
			);
		}
		return $pluginMeta;
	}

	/**
	 * Find and replace links to /pyscript with their more functional brother, /PyScript.  That small typo makes bad
	 * things happen.
	 *
	 * @param string|mixed $text The text to be modified. (should be a string, but this is WordPress, so maybe not.)
	 *
	 * @return string The modified text.
	 * @since 0.0.23 Added
	 *
	 */
	public static function capitalPyScript(mixed $text): string
	{
		if ( ! self::instance()->settings->hasValidApiSettings()) {
			return $text;
		}

		return str_ireplace(
			self::instance()->settings->host . "/pyscript/",
			self::instance()->settings->host . "/PyScript/",
			$text
		);
	}


	public function admin(): TouchPointWP_AdminAPI
	{
		if ($this->admin === null) {
			if ( ! TOUCHPOINT_COMPOSER_ENABLED) {
				require_once 'TouchPointWP_AdminAPI.php';
				require_once 'StatusWidget.php';
			}
			$this->admin = new TouchPointWP_AdminAPI();
			StatusWidget::init();
		}

		return $this->admin;
	}


	public static function scheduleCleanup(): void
	{
		// Setup cron for daily cleanup task.
		add_action(Cleanup::CRON_HOOK, [Cleanup::class, 'cronCleanup']);
		if ( ! wp_next_scheduled(Cleanup::CRON_HOOK)) {
			// Runs at 3am EST (8am UTC)
			wp_schedule_event(
				date('U', strtotime('tomorrow') + 3600 * 8),
				'daily',
				Cleanup::CRON_HOOK
			);
		}
	}


	public static function setCaching(int $level): void
	{
		self::$cacheLevel = max(self::$cacheLevel, $level);
	}


	/**
	 * Spit out headers that prevent caching.  Useful for API calls.
	 *
	 * @api
	 */
	public static function doCacheHeaders(?int $cacheLevel = null): void
	{
		if ($cacheLevel !== null) {
			self::setCaching($cacheLevel);
		}

		switch (self::$cacheLevel) {
			case self::CACHE_NONE:
				header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
				header("Cache-Control: post-check=0, pre-check=0", false);
				header("Pragma: no-cache");
				break;
			case self::CACHE_PRIVATE:
				header("Cache-Control: max-age=300, must-revalidate, private");
				break;
		}
	}


	public static function postHeadersAndFiltering(): string
	{
		header('Content-Type: application/json');
		TouchPointWP::doCacheHeaders(TouchPointWP::CACHE_NONE);

		if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
			echo json_encode([
								 'error'      => 'Only POST requests are allowed.',
								 'error_i18n' => __("Only POST requests are allowed.", 'TouchPoint-WP')
							 ]);
			exit;
		}

		$inputData = file_get_contents('php://input');
		if ($inputData[0] !== '{') {
			echo json_encode([
								 'error'      => 'Invalid data provided.',
								 'error_i18n' => __("Invalid data provided.", 'TouchPoint-WP')
							 ]);
			exit;
		}

		return $inputData;
	}


	/**
	 * @param bool         $continue Whether to parse the request
	 * @param WP           $wp Current WordPress environment instance
	 * @param array|string $extraVars Passed query variables
	 *
	 * @return bool Whether other request parsing functions should be allowed to function.
	 *
	 * @noinspection PhpMissingParamTypeInspection
	 * @noinspection PhpUnusedParameterInspection WordPress API
	 */
	public function parseRequest($continue, $wp, $extraVars): bool
	{
		if ($continue) {
			$reqUri         = parse_url(trim($_SERVER['REQUEST_URI'], '/'));
			$reqUri['path'] = $reqUri['path'] ?? "";

			// Remove trailing slash if it exists (and, it probably does)
			if (str_ends_with($reqUri['path'], '/')) {
				$reqUri['path'] = substr($reqUri['path'], 0, -1);
			}

			if (isset($_GET['locale']) && strlen($_GET['locale']) > 1) {
				$l = $_GET['locale'];
				add_filter('locale', fn() => $l, 1);
				do_action( 'wpml_switch_language', substr($l, 0, 2));
			}

			// Explode by slashes
			$reqUri['path'] = explode("/", $reqUri['path'] ?? "");

			// Skip requests that categorically don't match
			if (count($reqUri['path']) < 2 || strtolower($reqUri['path'][0]) !== self::API_ENDPOINT) {
				return $continue;
			}

			// Parse parameters
			parse_str($reqUri['query'] ?? '', $queryParams);
			$reqUri['query'] = $queryParams;
			unset($queryParams);

			self::$context = "api";

			// App Events Endpoint
			if ($reqUri['path'][1] === TouchPointWP::API_ENDPOINT_APP_EVENTS &&
				TouchPointWP::useTribeOrMeetingCalendars()
			) {
				if ( ! EventsCalendar::api($reqUri)) {
					return $continue;
				}
			}

			// Involvement endpoint
			if ($reqUri['path'][1] === TouchPointWP::API_ENDPOINT_INVOLVEMENT &&
				$this->settings->enable_involvements === "on"
			) {
				if ( ! Involvement::api($reqUri)) {
					return $continue;
				}
			}

			// Global Partner endpoint
			if ($reqUri['path'][1] === TouchPointWP::API_ENDPOINT_GLOBAL &&
				$this->settings->enable_global === "on"
			) {
				if ( ! Partner::api($reqUri)) {
					return $continue;
				}
			}

			// Person endpoint
			if ($reqUri['path'][1] === TouchPointWP::API_ENDPOINT_PERSON) {
				if ( ! Person::api($reqUri)) {
					return $continue;
				}
			}

			// Meeting endpoints
			if ($reqUri['path'][1] === TouchPointWP::API_ENDPOINT_MEETING) {
				if ( ! Meeting::api($reqUri)) {
					return $continue;
				}
			}

			// Report endpoints
			if ($reqUri['path'][1] === TouchPointWP::API_ENDPOINT_REPORT) {
				if ( ! Report::api($reqUri)) {
					return $continue;
				}
			}

			// Auth endpoints
			if ($reqUri['path'][1] === TouchPointWP::API_ENDPOINT_AUTH &&
				$this->settings->enable_authentication === "on"
			) {
				if ( ! Auth::api($reqUri)) {
					return $continue;
				}
			}

			// Lookup endpoints
			if ($reqUri['path'][1] === TouchPointWP::API_ENDPOINT_LOOKUP) {
				if ( ! Lookup::api($reqUri)) {
					return $continue;
				}
			}

			// Admin endpoints
			if ($reqUri['path'][1] === TouchPointWP::API_ENDPOINT_ADMIN) {
				self::admin(); // initialize the instance.
				if ( ! TouchPointWP_AdminAPI::api($reqUri)) {
					return $continue;
				}
			}

			// Stats endpoints
			if ($reqUri['path'][1] === TouchPointWP::API_ENDPOINT_STATS) {
				if ( ! Stats::api($reqUri)) {
					return $continue;
				}
			}

			// Cleanup endpoints
			if ($reqUri['path'][1] === TouchPointWP::API_ENDPOINT_CLEANUP) {
				Cleanup::api($reqUri);
			}

			// Geolocate via IP
			if ($reqUri['path'][1] === TouchPointWP::API_ENDPOINT_GEOLOCATE &&
				count($reqUri['path']) === 2) {
				$this->ajaxGeolocate();
			}

			// Blocks
			if ($reqUri['path'][1] === TouchPointWP::API_ENDPOINT_BLOCKS) {
			    if ( ! BlocksController::api($reqUri)) {
				    return $continue;
			    }
			}
		}

		self::$context = "";

		return $continue;
	}

	/**
	 * Whether the current user is an admin.
	 *
	 * @return bool
	 */
	public static function currentUserIsAdmin(): bool
	{
		if ( ! function_exists('current_user_can')) {
			return false;
		}

		if ( ! function_exists('wp_get_current_user')) {
			return false;
		}

		return current_user_can('manage_options');
	}


	/**
	 * Determine if the current user can edit *anything* and therefore may need access to wp-admin.
	 *
	 * @param ?WP_User $user
	 *
	 * @return bool
	 */
	public static function userHasEditingPermissions(?WP_User $user = null): bool
	{
		if (!function_exists('get_current_user_id')) {
			return false;
		}

		if ($user === null) {
			$user = get_user(get_current_user_id());
		}

		if (!$user) {
			return false;
		}

		foreach ($user->caps as $cap => $enabled) {
			if (!$enabled) {
				continue;
			}

			// if cap starts with any of several terms "edit", "Manage", etc, return true.
			if (str_starts_with($cap, 'edit_') ||
			    str_starts_with($cap, 'manage_') ||
			    str_starts_with($cap, 'publish_') ||
			    str_starts_with($cap, 'delete_') ||
			    str_starts_with($cap, 'create_') ||
			    str_starts_with($cap, 'switch_') ||
			    str_contains($cap, 'admin') || // various admin-like stuff.
			    str_contains($cap, "translat") // various WPML capabilities
			) {
				return true;
			}
		}

		foreach ($user->roles as $role) {
			$role = get_role($role);
			if ($role === null) {
				continue;
			}
			foreach ($role->capabilities as $cap => $enabled) {
				if (!$enabled) {
					continue;
				}

				// if cap starts with any of several terms "edit", "Manage", etc, return true.
				if (str_starts_with($cap, 'edit_') ||
				    str_starts_with($cap, 'manage_') ||
				    str_starts_with($cap, 'publish_') ||
				    str_starts_with($cap, 'delete_') ||
				    str_starts_with($cap, 'create_') ||
				    str_starts_with($cap, 'switch_')
				) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Print Dynamic Instantiation scripts.
	 *
	 * @return void
	 */
	public function printDynamicFooterScripts(): void
	{
		if (self::isApi() || !self::$hasRenderedBaseInlineScript) {
			return;
		}

		echo "<script defer id=\"TP-Dynamic-Instantiation\">\n";
		if ($this->debug) {
			echo "\tif (tpvm) tpvm.DEBUG = true;\n";
		}

		// TODO this should possibly be moved to ajax for better caching -- especially if only used for RSVP.
		echo Person::getJsInstantiationString();

		if ($this->involvements !== null) {
			echo Involvement::getJsInstantiationString();
		}

		if ($this->global !== null) {
			echo Partner::getJsInstantiationString();
		}
		echo "\n</script>\n";

		if ($this->involvements !== null) {
			Involvement::printJsonLd();
		}
	}

	/**
	 * Force some styling overrides into admin views.
	 *
	 * @return void
	 */
	public function adminPrintStyleOverrides(): void
	{
		if (is_admin()) {
			$screen = get_current_screen();

			echo "<style>";

			// Hide Bio field if it's likely to be loaded from TouchPoint
			if ($screen->base === "user-edit" && $this->settings->people_ev_bio !== '') { // We're on the user-edit page.
				global $user_id;
				if ($user_id !== null) {
					$peopleId = get_user_meta($user_id, Person::META_PEOPLEID, true);
					if ($peopleId !== null && $peopleId !== '') {
						// There is a PeopleId, which means Bio can be imported. Therefore, hide the bio.
						echo "table.form-table tr.user-description-wrap {display: none;}";
					}
				}
			}

			echo file_get_contents(TouchPointWP::$dir . "/assets/template/admin-style.css");

			echo "</style>";
		}
	}

	/**
	 * @return string
	 */
	public function getJsLocalizationDir(): string
	{
		$dir = dirname(plugin_basename($this->file));

		return path_join(WP_PLUGIN_DIR, $dir) . '/i18n/';
	}

	/**
	 * Load plugin textdomain
	 */
	public function loadLocalizations(): void
	{
		$locale = apply_filters('plugin_locale', get_locale(), 'TouchPoint-WP');

		$dir = dirname(plugin_basename($this->file));

		load_textdomain(
			'TouchPoint-WP',
			path_join(WP_PLUGIN_DIR, $dir) . '/i18n/TouchPoint-WP-' . $locale . '.mo'
		);

		load_plugin_textdomain('TouchPoint-WP', false, $dir . '/i18n/');
	}

	/**
	 * A few things are only relevant for the mother ship.  This is particularly for setting up telemetry.
	 *
	 * @return bool
	 */
	public static function isTenth(): bool
	{
		return site_url() === "https://www.tenth.org";
	}

	/**
	 * Create or update database tables
	 */
	protected function createTables(): void
	{
		global $wpdb;
		require_once(ABSPATH . 'wp-admin/includes/upgrade.php');

		// IP Geo Caching table
		$tableName = $wpdb->base_prefix . TouchPointWP::TABLE_IP_GEO;
		$sql = "CREATE TABLE $tableName (
			id int(10) unsigned NOT NULL auto_increment,
			ip varbinary(16) NOT NULL UNIQUE,
			updatedDT datetime DEFAULT NOW(),
			data text NOT NULL,
			PRIMARY KEY  (id)
		)";
		dbDelta($sql);

		// Table for receiving info from other sites that use this plugin
		if (self::isTenth()) {
			$tableName = $wpdb->base_prefix . TouchPointWP::TABLE_STATS;
			// LEGACY-GROUPING: The meetingGroupingApproach column is telemetry for retiring the previous grouping behavior.
			// It can be dropped with that behavior.  (This isn't commented in the SQL, which dbDelta parses.)
			// 0 means it wasn't reported, which is what versions that don't send it get.  1 is the previous approach, and
			// 2 is the current one.  It replaces meetingGroupingLegacy, which dbDelta leaves in place and can be dropped.
			$sql = "CREATE TABLE $tableName (
				installId varchar(36) NOT NULL,
				privateKey varchar(36) NOT NULL,
				siteId varchar(36) NOT NULL,
				site varchar(255) NOT NULL,
				plugin varchar(255) NOT NULL,
				version varchar(10) NOT NULL,
				php varchar(10) NOT NULL,
				wp varchar(10) NOT NULL,
				wpLocale varchar(10) NOT NULL,
				wpTimezone varchar(50) NOT NULL,
				adminEmail varchar(255) NOT NULL,
				siteName varchar(255) NOT NULL,
				siteLogo varchar(512) NOT NULL,

				createdDT datetime DEFAULT NOW(),
				updatedDT datetime DEFAULT NOW() ON UPDATE NOW(),
				
				listPublicly tinyint(1) DEFAULT 1,
				lastQueryDT datetime DEFAULT NULL,
				lastQueryStatus int(3) DEFAULT NULL,
				siteLogoStatus int(3) DEFAULT NULL,
				
				involvementJoins int(10) DEFAULT 0,
				involvementContacts int(10) DEFAULT 0,
				involvementPosts int(10) DEFAULT 0,
				reportPosts int(10) DEFAULT 0,
				meetings int(10) DEFAULT 0,
				rsvps int(10) DEFAULT 0,
				people int(10) DEFAULT 0,
				partnerPosts int(10) DEFAULT 0,
				userAuths int(10) DEFAULT 0,
				softAuths int(10) DEFAULT 0,
				meetingGroupingApproach tinyint(1) DEFAULT 0,

				PRIMARY KEY  (installId)
			)";
			dbDelta($sql);
		}
	}

	/**
	 * Compare the version numbers to determine if a migration is needed.
	 */
	public function migrate($force = false): void
	{
		if ($this->settings->version === self::VERSION && !$force) {
			return;
		}

		$this->createTables();

		if (self::$_hasBeenInited) {
			Taxonomies::insertTerms($this);
		} else {
			add_action(self::INIT_ACTION_HOOK, [Taxonomies::class, 'insertTerms']);
		}

		$this->settings->migrate();
	}

	/**
	 * Load the settings, connect the references, and check that there aren't pending migrations.
	 *
	 * @param $file
	 *
	 * @return TouchPointWP
	 */
	public static function load($file): TouchPointWP
	{
		$instance = self::instance($file);

		register_shutdown_function([$instance, 'handlePhpShutdown']);

		if (is_null($instance->settings)) {
			$instance->settings = Settings::instance($instance);
			if (is_admin()) {
				if (!function_exists('get_user_by')) {
					add_action("init", fn() => $instance->migrate(), 0);
				} else {
					$instance->migrate();
				}
			}
		}

		Stats::load();

		// Load Auth tool if enabled.
		if ($instance->settings->enable_authentication === "on") {
			if ( ! TOUCHPOINT_COMPOSER_ENABLED) {
				require_once 'Auth.php';
			}
			$instance->auth = Auth::load();
		}

		// Load RSVP tool if enabled.
		if ($instance->settings->enable_rsvp === "on") {
			if ( ! TOUCHPOINT_COMPOSER_ENABLED) {
				require_once 'Rsvp.php';
			}
			$instance->rsvp = Rsvp::load();
		}

		// Load Involvements tool if enabled.
		if ($instance->settings->enable_involvements === "on" ||
			$instance->settings->enable_meeting_cal === "on") {
			$instance->involvements = Involvement::load();
		}

		// Load Global Partners tool if enabled.
		if ($instance->settings->enable_global === "on") {
			if ( ! TOUCHPOINT_COMPOSER_ENABLED) {
				require_once 'Partner.php';
			}
			$instance->global = Partner::load();
		}

		// Load Person for People Indexes.
		if ($instance->settings->enable_people_lists === "on") {
			$instance->people = Person::load();
		}

		// Load Meetings / Events Calendar
		if ($instance->settings->enable_meeting_cal === "on") {
			$instance->meeting = Meeting::load();
		}

		// Load Tribe module if enabled (by presence of Events Calendar plugin)
		if (self::useTribeOrMeetingCalendars()
			&& !class_exists("tp\TouchPointWP\EventsCalendar")) {
			if ( ! TOUCHPOINT_COMPOSER_ENABLED) {
				require_once 'EventsCalendar.php';
			}
		}

		// Load Reports (feature is always enabled)
		$instance->reports = Report::load();

		add_action('init', [self::class, 'init'], 10);

		add_filter('the_content', [self::class, 'capitalPyScript'], 11);
		add_filter('widget_text_content', [self::class, 'capitalPyScript'], 11);

		return $instance;
	}

	/**
	 * @var bool True of the init process has run.  False if not.  Prevents things from happening twice, which can cause errors.
	 */
	private static bool $_hasBeenInited = false;

	/**
	 * Initialize the plugin.
	 *
	 * @return void
	 */
	public static function init(): void
	{
		if (self::$_hasBeenInited)
			return;

		// If log in/out is happening, cron can make bad things happen.
		$uri = $_SERVER['REQUEST_URI'] ?? '';
		if (!defined('DISABLE_WP_CRON') &&
		    (str_contains($uri, 'login') || str_contains($uri, 'logout'))) {
			define('DISABLE_WP_CRON', true);
		}

		self::instance()->loadLocalizations();

		Taxonomies::registerTaxonomies(self::instance());

		// If any slugs have changed, flush.  Only executes if already enqueued.
		self::instance()->flushRewriteRules(false);

		// If the scripts need to be updated, do that.
		self::instance()->updateDeployedScripts();

		self::$_hasBeenInited = true;

		self::requireScript("base");

		/**
		 * Fires after the plugin has been initialized.
		 */
		do_action("tp_init"); // needs to be hard-coded for documenter
	}

	/**
	 * Prints the inline 'base' script.  This is meant to be called in the wp_head and admin_head, and should only be
	 * called once on a page, but that is not automatically validated.
	 *
	 * @return void
	 */
	public static function renderBaseInlineScript(): void
	{
		include_once self::instance()->assets_dir . '/js/base-inline.php';
		self::$hasRenderedBaseInlineScript = true;
	}
	protected static $hasRenderedBaseInlineScript = false;

	public function registerScriptsAndStyles(): void
	{
		// Register scripts that exist for all modules.
		wp_register_script(
			self::SHORTCODE_PREFIX . 'base',
			'',
			[],
			self::VERSION,
			false
		);

		wp_register_script(
			self::SHORTCODE_PREFIX . 'base-defer',
			$this->assets_url . 'js/base-defer' . $this->script_ext,
			[self::SHORTCODE_PREFIX . 'base', 'wp-i18n'],
			self::VERSION,
			true
		);
		wp_set_script_translations(
			self::SHORTCODE_PREFIX . 'base-defer',
			'TouchPoint-WP',
			$this->getJsLocalizationDir()
		);

		wp_register_script(
			self::SHORTCODE_PREFIX . 'swal2-defer',
			"https://cdn.jsdelivr.net/npm/sweetalert2@10",
			[],
			'2@10',
			true
		);

		wp_register_script(
			self::SHORTCODE_PREFIX . "knockout-defer",
			"https://ajax.aspnetcdn.com/ajax/knockout/knockout-3.5.0.js",
			[],
			'3.5.0',
			true
		);

		wp_register_style(
			self::SHORTCODE_PREFIX . "select2-css",
			"https://cdnjs.cloudflare.com/ajax/libs/select2/4.0.13/css/select2.min.css",
			[],
			'4.0.13',
			'screen'
		);
		wp_register_script(
			self::SHORTCODE_PREFIX . "select2-defer",
			"https://cdnjs.cloudflare.com/ajax/libs/select2/4.0.13/js/select2.min.js",
			['jquery'],
			'4.0.13',
			true
		);

		$lang = strtolower(get_locale());
		wp_register_script(
			TouchPointWP::SHORTCODE_PREFIX . "googleMaps",
			sprintf(
				"https://maps.googleapis.com/maps/api/js?key=%s&v=3&loading=async&libraries=geometry,marker&language=$lang",
				TouchPointWP::instance()->settings->google_maps_api_key
			),
			[TouchPointWP::SHORTCODE_PREFIX . "base-defer"],
			null,
			true
		);

		if ( ! ! $this->involvements) {
			Involvement::registerScriptsAndStyles();
		}

		if ( ! ! $this->global) {
			Partner::registerScriptsAndStyles();
		}

//		if ( ! ! $this->auth) {
//			Auth::registerScriptsAndStyles();
//		}

		if ( ! ! $this->rsvp || ! ! $this->involvements) {
			Meeting::registerScriptsAndStyles();
		}
	}

	private static array $enqueuedScripts = [];
	private static array $enqueuedStyles = [];

	/**
	 * Enqueue TouchPoint Scripts.  Also, always adds Base if it hasn't been added yet.
	 *
	 * @param string $name The name of the script, as registered (without the plugin's prefix).
	 */
	public static function requireScript(string $name): void
	{
		$name = strtolower($name);

		$includeScript = true;

		/**
		 * Filter to determine if a given script (which comes with TouchPoint-WP) should be included.  The dynamic
		 * portion of the hook name is the script's name, in lowercase.
		 *
		 * @param bool $includeScript Whether to include the script.  Default true = include.
		 *
		 * @noinspection PhpConditionAlreadyCheckedInspection
		 */
		if ( ! apply_filters("tp_include_script_$name", $includeScript)) {
			return;
		}

		if ( ! in_array("base", self::$enqueuedScripts)) {
			self::$enqueuedScripts[] = "base";
			if (is_admin()) {
				add_action('admin_head', [self::class, "renderBaseInlineScript"]);
			} else {
				add_action('wp_head', [self::class, "renderBaseInlineScript"]);
			}
		}

		if ($name !== "base") {
			if ( ! in_array($name, self::$enqueuedScripts)) {
				self::$enqueuedScripts[] = $name;
				wp_enqueue_script(TouchPointWP::SHORTCODE_PREFIX . $name);
			}
		}
	}

	/**
	 * Enqueue TouchPoint Styles.
	 *
	 * @param string $name The name of the stylesheet, as registered (without the plugin's prefix).
	 */
	public static function requireStyle(string $name): void
	{
		$name = strtolower($name);

		$includeStyle = true;

		/**
		 * Filter to determine if a given stylesheet (which comes with TouchPoint-WP) should be included.  The dynamic
		 * portion of the hook name is the stylesheet's name, in lowercase.
		 *
		 * @param bool $includeStyle Whether to include the stylesheet.  Default true = include.
		 *
		 * @noinspection PhpConditionAlreadyCheckedInspection
		 */
		if ( ! apply_filters("tp_include_style_$name", $includeStyle)) {
			return;
		}

		if ( ! in_array($name, self::$enqueuedStyles)) {
			self::$enqueuedStyles[] = $name;
			wp_enqueue_style(TouchPointWP::SHORTCODE_PREFIX . $name);
		}
	}

	/**
	 * Adds async/defer attributes to enqueued / registered scripts.  If -defer or -async is present in the script's
	 * handle, the respective attribute is added.
	 *
	 * DOES apply to ALL scripts, not just those in the template.
	 *
	 * @param ?string $tag The script tag.
	 * @param ?string $handle The script handle.
	 *
	 * @return string The HTML string.
	 *
	 * @noinspection DuplicatedCode  This functionality is also added by Tenth's Themes.
	 */
	public function filterByTag(?string $tag, ?string $handle): string
	{
		if (!str_contains($tag, ' async') &&
		    strpos($handle, '-async')
		) {
			$tag = str_replace(' src=', ' async="async" src=', $tag);
		}
		if (!str_contains($tag, ' defer') &&
		    strpos($handle, '-defer') > 0
		) {
			$tag = str_replace('<script ', '<script defer ', $tag);
		}

		return $tag;
	}

	// TODO move to somewhere more conducive to the API data model. (Utilities, probably?) -- Is this ever actually called?
	public function ajaxGeolocate(): void
	{
		header('Content-Type: application/json');

		if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
			http_response_code(Http::METHOD_NOT_ALLOWED);
			echo json_encode([
								 'error'      => 'Only GET requests are allowed.',
								 'error_i18n' => __("Only GET requests are allowed.", 'TouchPoint-WP')
							 ]);
			exit;
		}

		// TODO validate that request is only coming from allowed referrers... or something like that.

		echo json_encode($this->geolocate());

		exit;
	}

	/**
	 * @param bool $useApi Set false to only use cached data, and not the IP API.
	 *
	 * @return Geo|false An object with 'lat', 'lng', and 'human' attributes, if a location could be identified.
	 *	 Or, false if not available.
	 * @api
	 */
	public function geolocate(bool $useApi = true, bool $includeRaw = false): false|Geo
	{
		$ip = Utilities::getClientIp();

		// If no IP, we can't go any further.
		if ($ip === '' || $ip === null) {
			return false;
		}

		$return = Location::getLocationForIP($ip);

		if ($return !== null && $return->lat !== null && $return->lng !== null) {
			return $return->getGeo('loc');
		}

		try {
			$return = $this->getIpData($ip, $useApi);
		} catch (TouchPointWP_WPError|TouchPointWP_Exception) {
			return false;
		}

		if ($return === false || !is_string($return)) {
			return false;
		}

		$d = json_decode($return);

		if (!is_object($d)) {
			new TouchPointWP_Exception("Geolocation Object is Invalid", 178004);
			return false;
		}

		if (property_exists($d, 'error')) {
			new TouchPointWP_Exception("Geolocation Error: " . $d->reason ?? "", 178002);
			return false;
		}

		if (!isset($d->latitude) || !isset($d->longitude) || !isset($d->city)) {
			new TouchPointWP_Exception("Geolocation Data Not Provided", 178003);
			return false;
		}

		/** @see self::reverseGeocode  Formatting needs to remain consistent */
		if ($d->country === "US") {
			$human = $d->city . ", " . $d->postal;
		} else {
			$human = $d->city . ", " . $d->country_name;
		}

		$r = new Geo(
			$d->latitude,
			$d->longitude,
			$human,
			'ip'
		);

		if ($includeRaw) {
			$r->raw = $d;
		}

		return $r;
	}

	/**
	 * Get Reverse Geocode information based on a provided lat/lng.
	 *
	 * @param float   $lat Latitude
	 * @param float   $lng Longitude
	 * @param bool    $includeIpLoc  Whether to use IP geolocation as a fallback data source.
	 *
	 * @return Geo|false An object with a 'human' attribute, if a location could be identified. Or, false if not
	 *	 available.
	 */
	public function reverseGeocode(float $lat, float $lng, bool $includeIpLoc = true): bool|Geo
	{
		if ($lat === 0.0 && $lng === 0.0) {
			return false; // avoiding an easy error case.
		}

		$r = Location::getLocationForLatLng($lat, $lng);
		if ($r !== null) {
			return $r->getGeo('loc');
		}

		if ($includeIpLoc) {
			$r = Location::getLocationForIP();
			if ($r !== null) {
				return $r->getGeo('ip');
			}
		}

		if ($this->settings->google_geo_api_key !== "") {
			$reqData = [
				'key'      => $this->settings->google_geo_api_key,
				'latlng'   => "$lat,$lng",
				'language' => str_replace("_", "-", get_locale())
			];

			try {
				$apiData = $this->extGet("https://maps.googleapis.com/maps/api/geocode/json", $reqData);
			} catch (TouchPointWP_WPError) {
				return false;
			}

			$apiData = json_decode($apiData['body']);

			$leadResult = $apiData->results[0]->address_components ?? false;
			if ($leadResult !== false) {
				$out = [];
				foreach ($leadResult as $r) {
					$out[$r->types[0]] = $r->short_name;
					if ($r->short_name !== $r->long_name) {
						$out[$r->types[0] . "_long"] = $r->long_name;
					}
				}

				/** @see self::geolocate  Formatting needs to remain consistent */
				$human = "";
				if (isset($out['country']) && $out['country'] === "US" && isset($out['locality']) && isset($out['postal_code'])) {
					$human = $out['locality'] . ", " . $out['postal_code'];
				} elseif (isset($out['locality']) && isset($out['country_long'])) {
					$human = $out['locality'] . ", " . $out['country_long'];
				}

				return new Geo(
					$lat,
					$lng,
					$human,
					'nav',
				);
			}
		}

		return false;
	}

	/**
	 * Cache the ip Data to reduce database/API hits
	 *
	 * @var stdClass|false  IP Object if already loaded.  False if not in the database but API has not been attempted.
	 */
	private $ipData = null;

	/**
	 * The underlying IP Data function, which handles caching.
	 *
	 * @param string $ip The IP address to lookup
	 * @param bool   $useApi If false, this won't query the API and will only used cached results.
	 *
	 * @return string|false The JSON data.  False if not available
	 * @throws TouchPointWP_WPError    For API Errors
	 * @throws TouchPointWP_Exception  For Errors reported by API
	 */
	protected function getIpData(string $ip, bool $useApi = true)
	{
		if ($this->ipData !== null || ( ! $useApi && $this->ipData === false)) {
			return $this->ipData;
		}

		$ip_pton = inet_pton($ip);
		if ($ip_pton === false) {
			return false;
		}

		// The packed address is binary, so it's passed as hex to avoid quoting/escaping problems.  (IPv6 addresses are
		// 16 bytes, so they're much more likely than IPv4 to contain bytes that would break a quoted literal.)
		$ip_hex = bin2hex($ip_pton);

		global $wpdb;
		$tableName = $wpdb->base_prefix . self::TABLE_IP_GEO;
		$days = self::TTU_IP_GEO;
		/** @noinspection SqlResolve */
		$q = $wpdb->prepare("SELECT * FROM $tableName WHERE ip = UNHEX(%s) and updatedDt > (NOW() - INTERVAL $days DAY)", $ip_hex);
		$cache = $wpdb->get_row($q);
		if ($cache) {
			$this->ipData = $cache->data;

			return $cache->data;
		}

		if ( ! $useApi) {
			$this->ipData = false;

			return false;
		}

		// Private or reserved IP.  Don't bother with API lookup.
		if ( ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
			return false;
		}

		if (intval($this->settings->ipapi_ratelimit_exp) > time()) {
			// Rate limited.
			return false;
		}

		$ipapi_key = $this->settings->ipapi_key;
		if ($ipapi_key !== "") {
			$ipapi_key = [
				'key' => $ipapi_key
			];
		} else {
			$ipapi_key = [];
		}

		$return = self::instance()->extGet("https://ipapi.co/" . $ip . "/json/", $ipapi_key); // Exceptions thrown here.

		$return = $return['body'];

		if (str_contains($return, 'Too many rapid requests')) {
			$this->settings->set('ipapi_ratelimit_exp', time() + 10);  // defer for 10 seconds.
			throw new TouchPointWP_Exception("IP Geolocation Error: Too many requests. Backing off for 10 seconds.", 178001);
		}

		if (str_contains($return, 'RateLimited')) {
			$this->settings->set('ipapi_ratelimit_exp', time() + 300);  // defer for 5 minutes.
			throw new TouchPointWP_Exception("IP Geolocation Error: Rate Limited. Backing off for 5 minutes.", 178001);
		}

		$decoded = json_decode($return);

		if ( ! is_object($decoded)) {
			// Probably a block or error page rather than an API response.  Back off, so that this isn't repeated
			// (and logged) on every request while the service is unavailable.
			$this->settings->set('ipapi_ratelimit_exp', time() + 60);
			throw new TouchPointWP_Exception("IP Geolocation Error: Invalid JSON. Backing off for 1 minute.", 178001);
		}

		if (property_exists($decoded, 'error')) {
			throw new TouchPointWP_Exception("IP Geolocation Error: " . ($decoded->reason ?? ""), 178001);
		}

		$this->ipData = $return;

		/** @noinspection SqlResolve */
		$q = $wpdb->prepare( "
			INSERT INTO $tableName (ip, updatedDt, data)
			VALUES (UNHEX(%s), NOW(), %s) ON DUPLICATE KEY UPDATE updatedDt = NOW(), data = %s;",
			$ip_hex, $return, $return);
		$wpdb->query($q);

		return $return;
	}


	private static array $divisionTerms = [];

	/**
	 * @param int $divId
	 *
	 * @return int|false Returns the term ID number or false (or 0) if the division is not found, or not enabled.
	 */
	public static function getDivisionTermIdByDivId(int $divId): int
	{
		if ( ! isset(self::$divisionTerms['d' . $divId])) {
			$t = get_terms(
				[
					'taxonomy'   => Taxonomies::TAX_DIV,
					'hide_empty' => false,
					'number'	 => 1,
					'fields'	 => 'ids',
					'meta_key'   => self::SETTINGS_PREFIX . 'divId',
					'meta_value' => $divId
				]
			);
			if (is_array($t) && count($t) > 0) {
				self::$divisionTerms['d' . $divId] = $t[0];
			} else { // not found, or division is not enabled for syncing.
				self::$divisionTerms['d' . $divId] = false;
			}
		}

		return self::$divisionTerms['d' . $divId];
	}

	/**
	 * Main TouchPointWP Instance
	 *
	 * Ensures only one instance of TouchPointWP is loaded or can be loaded.
	 *
	 * @return TouchPointWP instance
	 * @see TouchPointWP()
	 * @api
	 */
	public static function instance($file = ''): TouchPointWP
	{
		if (is_null(self::$_instance)) {
			self::$_instance = new self($file);
		}

		return self::$_instance;
	}

	/**
	 * Don't clone.
	 */
	public function __clone()
	{
		_doing_it_wrong(
			__FUNCTION__,
			esc_html(__('Cloning TouchPointWP is questionable.  Don\'t do it.')),
			esc_attr(self::VERSION)
		);
	}

	/**
	 * Don't deserialize.
	 */
	public function __wakeup()
	{
		_doing_it_wrong(
			__FUNCTION__,
			esc_html(__('Deserializing TouchPointWP is questionable.  Don\'t do it.')),
			esc_attr(self::VERSION)
		);
	}

	/**
	 * Activation. Runs on activation.
	 */
	public function activation(): void
	{
		self::queueFlushRewriteRules();

		$this->migrate(true);

		Stats::migrate();
	}

	/**
	 * Deactivation. Runs on deactivation.
	 */
	public function deactivation(): void
	{
		$this->logVersion();

		Stats::migrate();

		self::clearScheduledHooks();

		self::flushRewriteRules();
	}

	/**
	 * Runs on uninstallation.
	 */
	public static function uninstall(): void
	{
		// TODO remove all options.
		// TODO remove all taxonomies (maybe)
		// TODO remove all posts

		Stats::migrate();

		self::clearScheduledHooks();

		self::dropTables();
	}

	/**
	 * Clear the scheduled crons.
	 *
	 * @return void
	 */
	protected static function clearScheduledHooks(): void
	{
		// Partner is only loaded when the Global feature is enabled, but its cron may still be scheduled.
		if ( ! TOUCHPOINT_COMPOSER_ENABLED) {
			require_once 'Partner.php';
		}

		wp_clear_scheduled_hook(Involvement::CRON_HOOK);
		wp_clear_scheduled_hook(Partner::CRON_HOOK);
		wp_clear_scheduled_hook(Person::CRON_HOOK);
		wp_clear_scheduled_hook(Report::CRON_HOOK);
		wp_clear_scheduled_hook(Stats::CRON_HOOK);
		wp_clear_scheduled_hook(Cleanup::CRON_HOOK);
	}

	/**
	 * Drop database tables at uninstallation.
	 */
	protected static function dropTables(): void
	{
		if ( ! defined('WP_UNINSTALL_PLUGIN')) {
			// just to be really sure we want to do this.
			return;
		}

		global $wpdb;

		// IP Geo Caching table
		$tableName = $wpdb->base_prefix . self::TABLE_IP_GEO;
		$wpdb->query("DROP TABLE IF EXISTS $tableName");
	}

	/**
	 * Log the plugin version number.
	 */
	private function logVersion(): void
	{
		update_option(self::TOKEN . '_version', self::VERSION, true);
	}

	/**
	 * Indicates that Tribe Calendar Pro is enabled.
	 *
	 * @return bool
	 *
	 * @since 0.0.90 Deprecated
	 * @deprecated since 0.0.90  Will not be necessary once mobile 3.0 exists.
	 */
	public static function useTribeCalendarPro(): bool
	{
		if ( ! function_exists('is_plugin_active')) {
			require_once(ABSPATH . 'wp-admin/includes/plugin.php');
		}

		return is_plugin_active('events-calendar-pro/events-calendar-pro.php');
	}


	/**
	 * Indicates that Tribe Calendar is enabled.
	 *
	 * @return bool
	 *
	 * @since 0.0.90 Deprecated
	 * @deprecated since 0.0.90  Will not be necessary once mobile 3.0 exists.
	 */
	public static function useTribeCalendar(): bool
	{
		if ( ! function_exists('is_plugin_active')) {
			require_once(ABSPATH . 'wp-admin/includes/plugin.php');
		}
		return self::useTribeCalendarPro() || is_plugin_active('the-events-calendar/the-events-calendar.php');
	}


	/**
	 * Indicates that a calendar function is available, especially for the 2.0 mobile app option.
	 *
	 * @return bool
	 *
	 * @since 0.0.90 Added & Deprecated.  Will be removed once version 2.0 of the mobile app is fully retired.
	 * @deprecated 0.0.90. Will be removed once version 2.0 of the mobile app is fully retired.
	 */
	public static function useTribeOrMeetingCalendars(): bool
	{
		return self::useTribeCalendar() || get_option(TouchPointWP::SETTINGS_PREFIX . 'enable_meeting_cal') === "on";
	}


	/**
	 * Sort a list of hierarchical terms into a list in which each parent is immediately followed by its children.
	 *
	 * This is for taxonomies that have two levels, such as Programs and Divisions.  Only top-level terms and their direct
	 * children are included in the result.  Terms that are deeper than that, and terms whose parent isn't in the list,
	 * are left out.  Top-level terms are sorted by name without regard to case, and so are the children of each.
	 *
	 * @param WP_Term[] $terms              Terms with term_id, parent, and name properties.
	 * @param bool      $noChildlessParents If true, top-level terms that have no children in the list are also left out.
	 *
	 * @return WP_Term[]
	 */
	public static function orderHierarchicalTerms(array $terms, bool $noChildlessParents = false): array
	{
		$lineage = [[]];
		foreach ($terms as $t) {
			if ( ! isset($lineage[$t->parent])) {
				$lineage[$t->parent] = [];
			}
			$lineage[$t->parent][] = $t;
		}

		// Remove parents that have no children
		if ($noChildlessParents) {
			foreach ($lineage[0] as $i => $term) {
				if (!isset($lineage[$term->term_id])) {
					unset($lineage[0][$i]);
				}
			}
		}

		usort($lineage[0], fn($a, $b) => strcasecmp($a->name, $b->name));

		$out = [];
		foreach ($lineage[0] as $t) {
			$out[] = $t;
			if (isset($lineage[$t->term_id])) {
				usort($lineage[$t->term_id], fn($a, $b) => strcasecmp($a->name, $b->name));

				foreach ($lineage[$t->term_id] as $t2) {
					$out[] = $t2;
				}
			}
		}

		return $out;
	}

	/**
	 * @return ?string The URL of the TouchPoint instance.  Null if not set.
	 */
	public function host(): ?string
	{
		$host = $this->settings->host;
		if ($host === false || $host === '') {
			return null;
		}

		return "https://" . $host;
	}

	/**
	 * Get the member types currently in use for the given involvements.
	 *
	 * @param string[] $involvements
	 *
	 * @return array
	 */
	public function getMemberTypesForInvolvements(array $involvements = []): array
	{
		// sort involvements
		sort($involvements);

		$cacheKey = "tp_memTypesForInv_" . implode(",", $involvements);

		// check transients for cache.
		$cached = get_transient($cacheKey);
		if ($cached !== false) {
			return $cached;
		}

		// if not in cache, get from API and cache.  If API fails, return empty array (probably better than nothing).
		$mts = $this->getMemberTypesForInvolvements_fromApi($involvements);

		// Cache for a very short period.
		set_transient($cacheKey, $mts, self::CACHE_TTL_SHORT);
		return $mts;
	}

	/**
	 * Get the member types currently in use for the named divisions.
	 *
	 * @param string[] $divisions
	 * @param bool $shortCache Set to true to make it much more likely that the division cache will refresh.
	 *
	 * @return array
	 */
	public function getMemberTypesForDivisions(array $divisions = [], bool $shortCache = false): array
	{
		$divisions = implode(",", $divisions);
		$divisions = str_replace('div', '', $divisions);

		$mtObj       = $this->settings->get('meta_memberTypes');
		$needsUpdate = false;
		$divKey      = "div" . str_replace(",", "_", $divisions);

		if ($mtObj === false) {
			$needsUpdate = true;
			$mtObj       = (object)[];
		} else {
			$mtObj = json_decode($mtObj);
			$cacheTime = $shortCache ? self::CACHE_TTL_SHORT : self::CACHE_TTL;
			if ( ! isset($mtObj->$divKey)) {
				$needsUpdate = true;
			} else if (strtotime($mtObj->$divKey->_updated) < time() - $cacheTime || ! is_array($mtObj->$divKey->memTypes)) {
				$needsUpdate = true;
			}
		}

		if ($needsUpdate) {  // potentially move to cron
			$mts = $this->getMemberTypesForDivisions_fromApi($divisions);
			if ($mts !== false) {
				$mtObj->$divKey = $mts; // If the API update fails, don't overwrite existing value.  Existing is probably better than nothing.
				$this->settings->set('meta_memberTypes', json_encode($mtObj));
			} else {
				return [];
			}
		}

		return $mtObj->$divKey->memTypes;
	}

	/**
	 * Format the list of divisions into an array with form-name-friendly IDs as the key.
	 *
	 * @return string[]
	 */
	public function getDivisionsAsKVArray(bool $shortCache = false): array
	{
		return self::flattenArrayToKV($this->getDivisions($shortCache), 'id', 'name', 'div');
	}

	/**
	 * Returns an array of objects that correspond to divisions that are actively being imported as a taxonomy.  Each
	 * Division has a name and an id.  The name is both the Program and Division.
	 *
	 * @return object[]
	 */
	public function getImportedDivisions(): array
	{
		$enabledDivisions = $this->settings->dv_divisions;
		$enabled = [];
		foreach ($this->getDivisions() as $d) {
			if (!$d->pName || !$d->dName) {
				continue;
			}
			if (in_array('div' . $d->id, $enabledDivisions)) {
				$enabled[] = $d;
			}
		}
		return $enabled;
	}

	/**
	 * Returns an array of objects that correspond to divisions.  Each Division has a name and an id.  The name is both
	 * the Program and Division.
	 *
	 * @param bool $shortCache Set to true to make it much more likely that the division cache will refresh.
	 *
	 * @returns object[]
	 */
	public function getDivisions(bool $shortCache = false): array
	{
		$divsObj = $this->settings->get('meta_divisions');

		$needsUpdate = false;
		if ($divsObj === false) {
			$needsUpdate = true;
		} else {
			$divsObj = json_decode($divsObj);
			$cacheTime = $shortCache ? self::CACHE_TTL_SHORT : self::CACHE_TTL;
			if (strtotime($divsObj->_updated) < time() - $cacheTime || ! is_array($divsObj->divs)) {
				$needsUpdate = true;
			}
		}

		// Get update if needed.
		if ($needsUpdate) {
			$update = $this->updateDivisions();
			if ($update !== false) { // If it didn't work, we'll return the non-updated thing.
				$divsObj = $update;
			}
		}

		return $divsObj->divs;
	}

	/**
	 * @return false|object Update the divisions if they're stale.
	 */
	private function updateDivisions(): object|bool
	{
		try {
			$data = $this->api->pyGet('Divisions');
		} catch (TouchPointWP_Exception) {
			return false;
		}

		$obj = (object)[
			'_updated' => date('c'),
			'divs'     => $data->divs
		];

		$this->settings->set("meta_divisions", json_encode($obj));

		return $obj;
	}

	/**
	 * Get new MemberTypes for a Division.  Does not cache them.
	 *
	 * @param $divisions
	 *
	 * @return false|object False on failure.  An object with memTypes otherwise.
	 */
	private function getMemberTypesForDivisions_fromApi($divisions): object|bool
	{
		try {
			$return = $this->api->pyGet('MemTypes', ['divs' => $divisions]);
		} catch (TouchPointWP_Exception) {
			return false;
		}

		return (object)[
			'_updated' => date('c'),
			'memTypes' => $return->memTypes
		];
	}

	/**
	 * Get new MemberTypes for a list of Involvements.  Does not cache them.
	 *
	 * @param array $involvements
	 *
	 * @return stdClass[] An array of member types.  Empty array on failure.
	 */
	private function getMemberTypesForInvolvements_fromApi(array $involvements): array
	{
		try {
			$return = $this->api->pyGet('MemTypes', ['invs' => implode(",", $involvements)]);
		} catch (TouchPointWP_Exception) {
			return [];
		}

		return $return->memTypes ?? [];
	}


	/**
	 * Returns an array of objects that correspond to resident codes.  Each ResCode has a name, a code, and an id.
	 *
	 * @returns object[]
	 */
	public function getResCodes(bool $shortCache = false): array
	{
		$rcObj = $this->settings->get('meta_resCodes');

		$needsUpdate = false;
		if ($rcObj === false || $rcObj === null) {
			$needsUpdate = true;
		} else {
			$rcObj = json_decode($rcObj);
			$cacheTime = $shortCache ? self::CACHE_TTL_SHORT : self::CACHE_TTL;
			if (strtotime($rcObj->_updated) < time() - $cacheTime || ! is_array($rcObj->resCodes)) {
				$needsUpdate = true;
			}
		}

		// Get update if needed.
		if ($needsUpdate) {
			$update = $this->updateResCodes();
			if ($update !== false) {
				$rcObj = $update;
			}
		}

		if ($rcObj === false) {
			return [];
		}

		return $rcObj->resCodes;
	}


	/**
	 * Returns an array of objects that correspond to campuses.  Each Campus has a name, a code, and an id.
	 *
	 * @param bool $shortCache Set to true to shorten the expiry on the campus cache.
	 *
	 * @returns object[]
	 */
	public function getCampuses(bool $shortCache = false): array
	{
		$cObj = $this->settings->get('meta_campuses');

		$needsUpdate = false;
		if ($cObj === false || $cObj === null) {
			$needsUpdate = true;
		} else {
			$cObj = json_decode($cObj);
			$cacheTime = $shortCache ? self::CACHE_TTL_SHORT : self::CACHE_TTL;
			if (strtotime($cObj->_updated) < time() - $cacheTime || ! is_array($cObj->campuses)) {
				$needsUpdate = true;
			}
		}

		// Get update if needed.
		if ($needsUpdate) {
			$update = $this->updateCampuses();
			if ($update !== false) {
				$cObj = $update;
			}
		}

		if ($cObj === false) {
			return [];
		}

		return $cObj->campuses;
	}


	/**
	 * Returns an array of objects that correspond to TouchPoint Involvement Types.  Each Involvement Type has an id and
	 * a description.
	 *
	 * @since 0.2.1 Added
	 *
	 * @returns object[]
	 */
	public function getInvolvementTypes(): array
	{
		try {
			return Lookup::getLookup('OrganizationTypes');
		} catch (TouchPointWP_Exception) {
			return [];
		}
	}


	/**
	 * @return false|object Update the resident codes if they're stale.
	 */
	private function updateCampuses()
	{
		try {
			$data = $this->api->pyGet('Campuses');
		} catch (TouchPointWP_Exception) {
			return false;
		}

		if ( ! is_array($data->campuses)) {
			return false;
		}

		$obj = (object)[
			'_updated' => date('c'),
			'campuses' => $data->campuses
		];

		$this->settings->set("meta_campuses", json_encode($obj));

		return $obj;
	}


	/**
	 * @return false|object Update the resident codes if they're stale.
	 */
	private function updateResCodes()
	{
		try {
			$data = $this->api->pyGet('ResCodes');
		} catch (TouchPointWP_Exception) {
			return false;
		}

		if ( ! is_array($data->resCodes)) {
			return false;
		}

		$obj = (object)[
			'_updated' => date('c'),
			'resCodes' => $data->resCodes
		];

		$this->settings->set("meta_resCodes", json_encode($obj));

		return $obj;
	}


	/**
	 * Returns an array of objects that correspond to the genders.  Each Gender has a name and an id.
	 *
	 * @since 0.0.0 Added
	 * @since 0.0.96 'Description' is now the human-readable version of the gender name.
	 *
	 * @returns object[]
	 */
	public function getGenders(): array
	{
		try {
			return Lookup::getLookup('Genders');
		} catch (TouchPointWP_Exception) {
			return [];
		}
	}

	/**
	 * Returns an array of objects that correspond to keywords.  Each Keyword has a name and an id.
	 *
	 * @param bool $shortCache Set to true to make it much more likely that the division cache will refresh.
	 *
	 * @returns object[]
	 */
	public function getKeywords(bool $shortCache = false): array
	{
		$kObj = $this->settings->get('meta_keywords');

		$needsUpdate = false;
		if ($kObj === false || $kObj === null) {
			$needsUpdate = true;
		} else {
			$kObj = json_decode($kObj);
			$cacheTime = $shortCache ? self::CACHE_TTL_SHORT : self::CACHE_TTL;
			if (strtotime($kObj->_updated) < time() - $cacheTime || ! is_array($kObj->keywords)) {
				$needsUpdate = true;
			}
		}

		// Get update if needed.
		if ($needsUpdate) {
			$update = $this->updateKeywords();
			if ($update !== false) {
				$kObj = $update;
			}
		}

		// If update failed, show a notice on the admin interface.
		if ($kObj === false) {
			return [];
		}

		return $kObj->keywords;
	}

	/**
	 * Format the list of divisions into an array with form-name-friendly IDs as the key.
	 *
	 * @return string[]
	 */
	public function getKeywordsAsKVArray(): array
	{
		return self::flattenArrayToKV($this->getKeywords(), 'id', 'name', 'key');
	}

	/**
	 * Returns an array of objects that correspond to Person Extra Value Fields.  Each has a name and a type.
	 *
	 * @param array|null $matches Provide an array of items that should be matched. If provided, only matches are
	 *	 returned.
	 *
	 * @return array
	 */
	public function getPersonEvFields(?array $matches = null): array
	{
		$pevObj = $this->settings->get('meta_personEvFields');

		$needsUpdate = false;
		if ($pevObj === false || $pevObj === null) {
			$needsUpdate = true;
		} else {
			$pevObj = json_decode($pevObj);
			if (strtotime($pevObj->_updated) < time() - self::CACHE_TTL || ! is_array($pevObj->personEvFields)) {
				$needsUpdate = true;
			}
		}

		// Get update if needed.
		if ($needsUpdate) {
			$update = $this->updatePersonEvFields();
			if ($update !== false) {
				$pevObj = $update;
			}
		}

		if ($pevObj === false) {
			return [];
		}

		if ($matches !== null) {
			return array_values(
				array_filter(
					$pevObj->personEvFields,
					fn($f) => in_array($f->hash, $matches) ||
					          in_array($f->field . " | " . $f->type, $matches)
				)
			);
		}

		return $pevObj->personEvFields;
	}

	/**
	 * Format the list of Person Extra Value Fields into an array with form-name-friendly IDs as the key.
	 *
	 * @param string|null $type To limit the list to a particular data type, provide the name of the datatype.
	 *                              Needs to match the type in TouchPoint.
	 * @param bool        $addNone Set true to add a "none" option to the list.
	 *
	 * @return string[]
	 */
	public function getPersonEvFieldsAsKVArray(?string $type = null, bool $addNone = false): array
	{
		return self::standardizeExtraValuesForKVArray($this->getPersonEvFields(), $type, $addNone);
	}

	/**
	 * Returns an array of objects that correspond to Family Extra Value Fields.  Each has a name and a type.
	 *
	 * @param array|null $matches Provide an array of items that should be matched. If provided, only matches are
	 *     returned.
	 *
	 * @return array
	 */
	public function getFamilyEvFields(?array $matches = null): array
	{
		$fevObj = $this->settings->get('meta_familyEvFields');

		$needsUpdate = false;
		if ($fevObj === false || $fevObj === null) {
			$needsUpdate = true;
		} else {
			$fevObj = json_decode($fevObj);
			if (strtotime($fevObj->_updated) < time() - self::CACHE_TTL || ! is_array($fevObj->familyEvFields)) {
				$needsUpdate = true;
			}
		}

		// Get update if needed.
		if ($needsUpdate) {
			try {
				$update = $this->updateFamilyEvFields();
			} catch (TouchPointWP_Exception) {
				$update = false;
			}
			if ($update !== false) {
				$fevObj = $update;
			}
		}

		// If there's no update and no existing data, return empty array.
		if ($fevObj === false) {
			return [];
		}

		if ($matches !== null) {
			return array_values(
				array_filter(
					$fevObj->familyEvFields,
					fn($f) => in_array($f->hash, $matches) ||
							  in_array($f->field . " | " . $f->type, $matches)
				)
			);
		}

		return $fevObj->familyEvFields;
	}

	/**
	 * Format the list of Family Extra Value Fields into an array with form-name-friendly IDs as the key.
	 *
	 * @param string|null $type To limit the list to a particular data type, provide the name of the datatype.
	 *                              Needs to match the type in TouchPoint.
	 * @param bool        $addNone Set true to add a "none" option to the list.
	 *
	 * @return string[]
	 */
	public function getFamilyEvFieldsAsKVArray(?string $type = null, bool $addNone = false): array
	{
		return self::standardizeExtraValuesForKVArray($this->getFamilyEvFields(), $type, $addNone);
	}


	/**
	 * @param stdClass[] $fields
	 * @param ?string    $type
	 * @param bool       $addNone
	 *
	 * @return string[]
	 */
	private static function standardizeExtraValuesForKVArray(array $fields, ?string $type = null, bool $addNone = false): array
	{
		$r = [];
		if ($addNone) {
			$r[''] = '';
		}
		if ($type !== null) {
			$type = strtolower(trim($type));
		}
		foreach ($fields as $ev) {
			if ($ev->field == '') { // Apparently blank EV Fields exist.
				continue;
			}
			if ($type === null) { // not filtered by type
				if ($ev->type === "") {
					$ev->type = __("Unknown Type", "TouchPoint-WP");
				}
				$r[$ev->hash] = $ev->field . " (" . $ev->type . ")";
			} elseif ($type === strtolower($ev->type)) {
				$r[$ev->hash] = $ev->field;
			}
		}

		return $r;
	}


	/**
	 * Get the person that corresponds to the current user, if the current user is authenticated, and the user is
	 * associated with a PeopleId.
	 *
	 * @return Person|null
	 */
	public static function currentUserPerson(): ?Person
	{
		$wpUserId = get_current_user_id();
		if ($wpUserId > 0) {
			return Person::fromId($wpUserId);
		}

		return null;
	}


	/**
	 * Get a list of saved searches pertinent to the current user.  These are grouped by type: User's searches, Public,
	 * and Flags.
	 *
	 * Because these are user-specific and relatively volatile, they are NOT cached in WordPress.
	 *
	 * @return string[][]
	 */
	public function getSavedSearches(?int $peopleId = null, $includeValue = null): array
	{
		if (intval($peopleId) === 0) {
			$peopleId = self::currentUserPerson()->peopleId;
		}

		try {
			$data = $this->api->pyGet('SavedSearches', ['PeopleId' => $peopleId]);
		} catch (TouchPointWP_Exception) {
			return [];
		}

		$r = [];
		foreach ((array)$data->savedSearches as $group => $sArr) {
			$kv = self::flattenArrayToKV($sArr, 'QueryId', 'Name');
			if ($includeValue != null && isset($kv[$includeValue])) { // required value is included
				$includeValue = null;
			}
			switch ($group) {
				case "user":
					$r[__("Your Searches", "TouchPoint-WP")] = $kv;
					break;
				case "public":
					$r[__("Public Searches", "TouchPoint-WP")] = $kv;
					break;
				case "flags":
					$r[__("Status Flags", "TouchPoint-WP")] = $kv;
					break;
			}
		}
		if ($includeValue != null) {
			$r[__("Current Value", "TouchPoint-WP")] = [
				$includeValue => __("Current Value", "TouchPoint-WP")
			];
		}

		return $r;
	}

	/**
	 * @param array  $array
	 * @param string $kField
	 * @param string $vField
	 * @param string $kPrefix
	 *
	 * @return array
	 */
	public static function flattenArrayToKV(array $array, string $kField, string $vField, string $kPrefix = ''): array
	{
		$r = [];
		foreach ($array as $e) {
			$e                         = (array)$e;
			$r[$kPrefix . $e[$kField]] = $e[$vField];
		}

		return $r;
	}

	/**
	 * @return false|object Update the keywords if they're stale.
	 */
	private function updateKeywords()
	{
		try {
			$data = $this->api->pyGet('Keywords');
		} catch (TouchPointWP_Exception) {
			return false;
		}

		if ( ! property_exists($data, 'keywords') || ! is_array($data->keywords)) {
			return false;
		}

		usort($data->keywords, fn($a, $b) => strcasecmp($a->name, $b->name));

		$obj = (object)[
			'_updated' => date('c'),
			'keywords' => $data->keywords
		];

		$this->settings->set("meta_keywords", json_encode($obj));

		return $obj;
	}

	/**
	 * Update the Person Extra Values if they're stale.
	 *
	 * @return false|object False on failure
	 */
	public function updatePersonEvFields()
	{
		try {
			$data = $this->api->pyGet('PersonEvFields');
		} catch (TouchPointWP_Exception) {
			return false;
		}

		if ( ! is_array($data->personEvFields)) {
			return false;
		}

		usort($data->personEvFields, fn($a, $b) => strcasecmp($a->field, $b->field));

		$obj = (object)[
			'_updated'       => date('c'),
			'personEvFields' => $data->personEvFields
		];

		$this->settings->set("meta_personEvFields", json_encode($obj));

		return $obj;
	}

	/**
	 * Update the Person Extra Values if they're stale.
	 *
	 * @return false|object False on failure.
	 */
	public function updateFamilyEvFields()
	{
		try {
			$data = $this->api->pyGet('FamilyEvFields');
		} catch (TouchPointWP_Exception) {
			return false;
		}

		if ( ! is_array($data->familyEvFields)) {
			return false;
		}

		usort($data->familyEvFields, fn($a, $b) => strcasecmp($a->field, $b->field));

		$obj = (object)[
			'_updated'       => date('c'),
			'familyEvFields' => $data->familyEvFields
		];

		$this->settings->set("meta_familyEvFields", json_encode($obj));

		return $obj;
	}

	/**
	 * @param string $command The thing to get
	 * @param ?array $parameters URL parameters to be added.
	 * @param int    $timeout Amount of time in sec to wait before timing out.
	 *
	 * @return stdClass|array An array with headers, body, and other keys
	 * Data is generally in json_decode($response['body'])->data
	 *
	 * @deprecated 0.0.95 Use Api::pyGet instead.
	 *
	 * @throws TouchPointWP_Exception Thrown if the API credentials are incomplete.
	 */
	public function apiGet(string $command, ?array $parameters = null, int $timeout = 5, $verbose = false): array|stdClass
	{
		// TODO obviate a notice that a deprecated function is being used.
		return $this->api->pyGet($command, $parameters, $timeout, $verbose);
	}

	/**
	 * @param string $command The thing to post
	 * @param ?mixed $data Data to post
	 * @param int    $timeout Amount of time in sec to wait before timing out.
	 *
	 * @return stdClass|array An object that corresponds to the Data python object in TouchPoint.
	 *
	 * @deprecated 0.0.95 Use Api::pyPost instead.
	 *
	 * @throws TouchPointWP_Exception  If anything went wrong.
	 */
	public function apiPost(string $command, mixed $data = null, int $timeout = 5): array|stdClass
	{
		// TODO obviate a notice that a deprecated function is being used.
		return $this->api->pyPost($command, $data, $timeout);
	}

	/**
	 * @param string $url The destination of the request.
	 * @param ?array $parameters URL parameters to be added.
	 *
	 * @return array An array with headers, body, and other keys.
	 * @throws TouchPointWP_WPError If there's an issue.
	 */
	public function extGet(string $url, ?array $parameters = null): array
	{
		if ( ! is_array($parameters)) {
			$parameters = (array)$parameters;
		}

		$r = $this->getExtHttpClient()->request(
			$url . "?" . http_build_query($parameters),
			[
				'method' => 'GET'
			]
		);

		if ($r instanceof WP_Error) {
			throw new TouchPointWP_WPError($r);
		}

		return $r;
	}

	/**
	 * Submit a person query to TouchPoint with a structured array with the parameters.
	 *
	 * @param array $q
	 * @param int   $timeout
	 *
	 * @return int  The number of people returned.
	 * @throws TouchPointWP_Exception  Upon failure.
	 */
	public function doPersonCount(array $q, int $timeout = 5): int
	{
		set_time_limit($timeout + 2);
		$data = TouchPointWP::instance()->api->pyPost('people_count', $q, $timeout);
		// An exception may already be thrown.

		// Validate that the API returned something
		if (!$data->success) {
			throw new TouchPointWP_Exception(__("People Count Failed", "TouchPoint-WP"), 179004);
		}

		return intval($data->count);
	}

	/**
	 * Submit a person query to TouchPoint with a structured array with the parameters.
	 *
	 * @param array $q
	 * @param bool  $verbose
	 * @param int   $timeout
	 *
	 * @return stdClass  The people objects are contained within ->people.
	 * @throws TouchPointWP_Exception  Upon failure.
	 */
	public function doPersonQuery(array $q, bool $verbose = false, int $timeout = 5): stdClass
	{
		set_time_limit($timeout + 2);
		$data = TouchPointWP::instance()->api->pyPost('people_get', $q, $timeout);
		// An exception may already be thrown.

		// Validate that the API returned something
		if (!$data->success || !isset($data->people) || (!is_array($data->people) && ! is_object($data->people))) {
			throw new TouchPointWP_Exception(__("People Query Failed", "TouchPoint-WP"), 179004);
		}

		/** @noinspection PhpCastIsUnnecessaryInspection -- It actually is necessary. */
		$data->people = (array)$data->people;

		if ($verbose) {
			echo "Found " . count($data->people) . " people or groups of people";
		}

		return $data;
	}

	/**
	 * Gets a WP_HTTP object intended for external/third-party API access.
	 *
	 * @return WP_Http
	 */
	private function getExtHttpClient(): WP_Http
	{
		if ($this->httpClient === null) {
			$this->httpClient = new WP_Http();
		}

		return $this->httpClient;
	}

	/**
	 * Cause a script update on next load.
	 */
	public static function queueUpdateDeployedScripts(): void
	{
		$s                                  = Session::instance();
		$s->updateDeployedScriptsOnNextLoad = true;
	}

	/**
	 * @param bool $force
	 *
	 * @return void
	 * @see queueUpdateDeployedScripts
	 */
	public function updateDeployedScripts(bool $force = false): void
	{
		$s = Session::instance();
		if ($s->updateDeployedScriptsOnNextLoad || $force) {
			try {
				$this->settings->updateDeployedScripts();
			} catch (TouchPointWP_Exception $e) {
				TouchPointWP_AdminAPI::showError($e->getMessage());
			}
			$s->updateDeployedScriptsOnNextLoad = null;
		}
	}

	/**
	 * Cause a flushing of rewrite rules on next load.
	 */
	public static function queueFlushRewriteRules(): void
	{
		$s                         = Session::instance();
		$s->flushRewriteOnNextLoad = true;
	}

	/**
	 * Execute a flushing of the rewrite rules, if either absolutely necessary ($force = true) or enqueued by queuing
	 * function.
	 *
	 * @param bool $force
	 *
	 * @see queueFlushRewriteRules()
	 */
	public function flushRewriteRules(bool $force = true): void
	{
		$s = Session::instance();
		if ($s->flushRewriteOnNextLoad || $force) {
			flush_rewrite_rules();
			$s->flushRewriteOnNextLoad = null;
		}
	}

	/**
	 * This function enqueues the stylesheet for the default templates, to avoid registering the style on sites where
	 * custom templates exist.
	 *
	 * @api
	 */
	public static function enqueuePartialsStyle(?string $context = null): void
	{
		if (self::includePartialsStyle($context)) {
			wp_enqueue_style(
				TouchPointWP::SHORTCODE_PREFIX . 'partials-template-style',
				self::instance()->assets_url . 'template/partials-template-style.css',
				[],
				TouchPointWP::VERSION
			);
		}
	}

	/**
	 * Determines if the partials style should be rendered.
	 *
	 * @param string|null $context
	 *
	 * @return bool
	 *
	 * @since 0.0.97 Added
	 */
	public static function includePartialsStyle(?string $context = null): bool
	{
		$includePartialsStyle = true;

		/**
		 * Filter to determine if the stylesheet that provides default styling for overrideable theme elements should
		 * be included.
		 *
		 * @params bool $includePartialsStyle Whether to include the styles.  Default true = include.
		 * @params ?string $context a string that may be provided to clarify where the style is being called from.
		 *
		 * @noinspection PhpConditionAlreadyCheckedInspection
		 * @noinspection PhpUnnecessaryLocalVariableInspection
		 */
		$includePartialsStyle = !!apply_filters("tp_include_partials_style", $includePartialsStyle, $context);
		return $includePartialsStyle;
	}

	/**
	 * This function enqueues the stylesheet for actions (swal, basically).
	 *
	 * @param string $action This string identifies which action is being used.  This should be passed to the filter so
	 * the filter can make an informed decision about whether to exclude the stylesheet.
	 */
	public static function enqueueActionsStyle(string $action): void
	{
		if (self::includeActionsStyle($action)) {
			wp_enqueue_style(
				TouchPointWP::SHORTCODE_PREFIX . 'actions-style',
				self::instance()->assets_url . 'template/actions-style.css',
				[],
				TouchPointWP::VERSION
			);
		}
	}

	/**
	 * Determines if the actions style should be rendered.
	 *
	 * @param string $action
	 *
	 * @return bool
	 *
	 * @since 0.0.97 Added
	 */
	public static function includeActionsStyle(string $action): bool
	{
		$includeActionsStyle = true;

		/**
		 * Filter to determine if the stylesheet that adjusts SWAL and other action-related items should be included.
		 *
		 * @params bool $includeActionsStyle Whether to include the styles.  Default true = include.
		 * @params string $action The action that is being performed.
		 *
		 * @noinspection PhpConditionAlreadyCheckedInspection
		 * @noinspection PhpUnnecessaryLocalVariableInspection
		 */
		$includeActionsStyle = !!apply_filters("tp_include_actions_style", $includeActionsStyle, $action);
		return $includeActionsStyle;
	}

	/**
	 * Create a basic parameter array for doPersonQuery
	 *
	 * @return array
	 *
	 * @see doPersonQuery
	 */
	public static function newQueryObject(): array
	{
		return [
			'pid'     => [],
			'inv'     => [],
			'src'     => [],
			'meta'    => [],
			'groupBy' => null,
			'context' => null,
			'perPage' => 1000000,
			'offset'  => 0,
		];
	}

	protected const TPWP_USER = 'touchpoint-wp';

	/**
	 * @throws TouchPointWP_WPError
	 */
	public function validateThatTpWpUserExists(): bool
	{
		$displayName = 'TouchPoint-WP Service';
		$email = 'tpwp@tenth.org';

		// Check if the user already exists
		if (username_exists(self::TPWP_USER)) {
			return true; // User already exists, no need to create
		}

		// Generate a random password
		$password = wp_generate_password(50, false);

		// Create the user
		$user_id = wp_create_user(self::TPWP_USER, $password, $email);

		if (is_wp_error($user_id)) {
			throw new TouchPointWP_WPError($user_id);
		}

		// Set the role to administrator
		$user = new WP_User($user_id);
		$user->set_role('administrator');
		$user->display_name = $displayName;
		wp_update_user($user);

		return true;
	}

	/**
	 * A variable to hold the actual user, if there is one while we temporarily swap to the TPWP user.
	 *
	 * @var WP_User|null
	 */
	protected ?WP_User $priorUser = null;


	/**
	 * Make the TPWP user the active one, so permissions are not dependent on whoever happens to be running things
	 * at the moment.
	 *
	 * @return void
	 */
	public function setTpWpUserAsCurrent(): void
	{
		try {
			$this->validateThatTpWpUserExists();
		} catch (TouchPointWP_WPError) {
		}

		$priorUser = wp_get_current_user();

		$tpUser = self::getTpUser();
		if ($tpUser && $tpUser !== $priorUser) {
			$this->priorUser = $priorUser;
			wp_set_current_user($tpUser->ID, $tpUser->user_login);
		}
	}



	/**
	 * If the current user is somehow making requests as the TouchPoint service, log out (or switch back to the proper user)
	 *
	 * @return void
	 */
	public function logoutServiceMaybe(): void
	{
		$currentUser = wp_get_current_user();
		$tpUser = self::getTpUser();

		if ($tpUser && $currentUser && $currentUser->ID === $tpUser->ID) {
			$this->unsetTpWpUserAsCurrent();
		}
	}


	/**
	 * Returns the TouchPoint-WP Service user, or false if it doesn't exist.
	 *
	 * @return false|WP_User
	 */
	protected static function getTpUser(): false|WP_User
	{
		return get_user_by('login', 'touchpoint-wp');
	}


	/**
	 * Restore the actual user to the user position.
	 *
	 * @return void
	 */
	public function unsetTpWpUserAsCurrent(): void
	{
		$tpUser = self::getTpUser();

		if ($this->priorUser && (!$tpUser || $this->priorUser->ID !== $tpUser->ID)) {
			wp_set_current_user($this->priorUser->ID, $this->priorUser->user_login);
			$this->priorUser = null;
		} else {
			wp_set_current_user(0);
		}
	}


	/**
	 * Deal with the fallout should PHP timeout, probably on a sync operation.  This needs to be very VERY
	 * graceful since its tied into fatal error handling.
	 *
	 * @return void
	 */
	public static function handlePhpShutdown(): void
	{
		$e = error_get_last();
		if ($e == null)
			return;

		$tpwp = self::$_instance;
		if (!$tpwp) {
			return;
		}

		// Logout the TPWP user if active.
		if (function_exists('wp_get_current_user')) {
			if (self::TPWP_USER === wp_get_current_user()?->user_login) {
				$tpwp->unsetTpWpUserAsCurrent();
			}
		}
	}
}