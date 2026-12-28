<?php
/**
 * @package TouchPointWP
 */

namespace tp\TouchPointWP;

if ( ! defined('ABSPATH')) {
	exit;
}

/**
 * The Settings class - most settings are available through the default getter.
 *
 * @property-read string       version            The plugin version.  Used for tracking updates.
 * @property-read ?bool        DEBUG              Used to make some debugging stuff more obvious
 *
 * @property-read string       enable_authentication  Whether the Authentication module is included.
 * @property-read string       enable_involvements  Whether the Involvement module is included.
 * @property-read string       enable_meeting_cal  Whether the Meeting Calendar module is included.
 * @property-read string       enable_people_lists  Whether to allow public People Lists.
 * @property-read string       enable_rsvp        Whether the RSVP module is included.
 * @property-read string       enable_global      Whether to import Global partners.
 * @property-read string       enable_campuses    Whether to import campuses.
 *
 * @property-read string|false host               The domain for the TouchPoint instance
 * @property-read string       host_deeplink      The domain for mobile deep linking to the Custom Mobile App
 * @property-read string       system_name        What the church calls TouchPoint
 * @property-read string       api_user           Username of a user account with API access
 * @property-read string       api_pass           Password for a user account with API access
 * @property-read string       api_pat            The Personal Access Token, as stored by earlier versions.
 * @property-read string       api_pat_expires    The date/time when that PAT is expected to expire.
 * @property-read array|false  api_pat_record     The Personal Access Token used for newer API calls, with its details.
 * @property-read string       api_script_name    The name of the script loaded into TouchPoint for API Interfacing
 * @property-read string       google_maps_api_key Google Maps API Key for embedded maps
 * @property-read string       google_geo_api_key Google Maps API Key for geocoding
 * @property-read string       ipapi_key          The API key for ipapi.co for geolocation.
 * @property-read ?int         ipapi_ratelimit_exp The time at which the rate limit for ipapi.co will expire.
 *
 * @property-read string 	   enable_public_listing Whether to allow the site to be listed as using TouchPoint-WP
 *
 * @property-read array        people_contact_keywords Keywords to use for the generic Contact person button.
 * @property-read string       people_ev_bio      Extra Value field that should be imported as a User bio.
 * @property-read string       people_ev_wpId     The name of the extra value field where the WordPress User ID will be stored.
 * @property-read array        people_ev_custom   Custom Extra values that are copied as user meta fields
 *
 * @property-read string       global_name_plural What global partners should be called, plural (e.g. "Missionaries" or "Ministry Partners")
 * @property-read string       global_name_plural_decoupled What global partners should be called when they're Secure, plural (e.g. "Secure Partners")
 * @property-read string       global_name_singular What a global partner should be called, singular (e.g. "Missionary" or "Ministry Partner")
 * @property-read string       global_name_singular_decoupled What a secure global partner should be called, singular (e.g. "Secure Partner")
 * @property-read string       global_slug        Slug for global partners (e.g. "partners" for church.org/partners)
 * @property-read string       global_search      The uid for the saved search to use for global partners
 * @property-read string       global_description A Family Extra Value to import as the body of a global partner's post.
 * @property-read string       global_summary     A Family Extra Value to import as the summary of a global partner.
 * @property-read string       global_geo_lat     A Family Extra Value to import as an overriding latitude.
 * @property-read string       global_geo_lng     A Family Extra Value to import as an overriding longitude.
 * @property-read string       global_location    A Family Extra Value to import as a location label.
 * @property-read array        global_fev_custom  Custom Family Extra values that are copied as post meta fields
 * @property-read string       global_primary_tax A Family Extra Value that should be used as the primary taxonomy for partners
 *
 * @property-read int|false    global_cron_last_run Timestamp of the last time the Partner syncing task ran.  (No setting UI.)
 *
 * @property-read string       auth_default       Enabled when TouchPoint should be used as the primary authentication method
 * @property-read string       auth_change_profile_urls Enabled to indicate the profiles should be located on TouchPoint
 * @property-read string       auth_auto_provision Enabled to indicate that new users should be created automatically.
 * @property-read string       auth_prevent_admin_bar Enabled to prevent Admin Bar to appearing on webpages for users who don't have special roles.
 * @property-read string       auth_full_logout   Enabled to indicate that logging out of WordPress should also log the user out of TouchPoint.
 *
 * @property-read int|false    person_cron_last_run Timestamp of the last time the Person syncing task ran.  (No setting UI.)
 *
 * @property-read int|false    inv_cron_last_run  Timestamp of the last time the Involvement syncing task ran.  (No setting UI.)
 * @property-read string       inv_json           JSON string describing how Involvements should be handled.  (No direct setting UI.)
 *
 * @property-read string       locations_json     JSON string describing fixed locations.
 *
 * @property-read string       ec_app_cal_provider The provider of the calendar data for the mobile app. Either "meetings" or "tribe".
 * @property-read string       ec_use_standardizing_style Whether to insert the standardizing stylesheet into mobile app requests.
 *
 * @property-read string       mc_name_plural     What Meetings should be called, plural (e.g. "Events" or "Meetings")
 * @property-read string       mc_name_singular   What a Meeting code should be called, singular (e.g. "Event" or "Meeting")
 * @property-read string       mc_slug            Slug for meetings in the meeting calendar (e.g. "events" for church.org/events)
 * @property-read int          mc_future_days     Number of days into the future to import.
 * @property-read int          mc_archive_days    Number of days to wait to move something to history.
 * @property-read int|string   mc_hist_days       Number of days of history to keep.  (Can be '' if module isn't enabled.)
 * @property-read string       mc_grouping_method Previous behavior for collecting meetings into groups.  Superseded by mc_grouping_json, but still used when the "previous behavior" option is selected.  (No setting UI.)
 * @property-read string       mc_grouping_json   JSON string describing how Meetings are grouped, by Involvement Type.  (No direct setting UI.)
 *
 * @property-read string       rc_name_plural     What resident codes should be called, plural (e.g. "Resident Codes" or "Zones")
 * @property-read string       rc_name_singular   What a resident code should be called, singular (e.g. "Resident Code" or "Zone")
 * @property-read string       rc_slug            Slug for resident code taxonomy (e.g. "zones" for church.org/zones)
 * @property-read array        rc_additional_post_types  Which post types should have the division taxonomy.
 *
 * @property-read string       camp_name_plural   What campuses should be called, plural (e.g. "Campuses" or "Languages")
 * @property-read string       camp_name_singular What a campus should be called, singular (e.g. "Campus" or "Language")
 * @property-read string       camp_slug          Slug for campus taxonomy (e.g. "campuses" for church.org/campuses)
 *
 * @property-read string       dv_name_plural     What divisions should be called, plural (e.g. "Divisions" or "Ministries")
 * @property-read string       dv_name_singular   What a division should be called, singular (e.g. "Division" or "Ministry")
 * @property-read string       dv_slug            Slug for division taxonomy (e.g. "ministries" for church.org/ministries)
 * @property-read array        dv_divisions       Which divisions should be imported
 * @property-read array        dv_additional_post_types  Which post types should have the division taxonomy.
 */
class Settings
{

	/**
	 * The singleton of TouchPointWP_Settings.
	 */
	private static ?Settings $_instance = null;

	/**
	 * The main plugin object.
	 */
	public ?TouchPointWP $parent = null;

	/**
	 * Available settings for plugin.
	 */
	protected array $settings = [];

	/**
	 * Indicates whether strings are included in the settings parameters.
	 *
	 * @var bool
	 */
	protected bool $hasStrings = false;

	public const UNDEFINED_PLACEHOLDER = INF;

	/**
	 * Defaults for settings that are read by features other than the one they belong to.  A setting's field, and so its
	 * default, is only defined when its own feature is enabled, so without these, a setting that hasn't been saved would
	 * be false for those other features.  For example, signing in with TouchPoint imports people, and that reads which
	 * of their Extra Values to import, even if the People Lists feature (which has the setting) is off.  And Involvements
	 * that import meetings use the number of days after which meetings are archived, even if the Meeting Calendar
	 * feature (which has the setting) is off.
	 *
	 * These should match the defaults in the fields' definitions.
	 *
	 * @var array<string, mixed>
	 */
	private const DEFAULTS_WITHOUT_FIELD = [
		'people_ev_custom' => [],
		'mc_archive_days'  => 7,
	];

	/**
	 * Constructor function.
	 *
	 * @param TouchPointWP $parent Parent object.
	 */
	public function __construct(TouchPointWP $parent)
	{
		$this->parent = $parent;

		$this->initSettings();

		// Register plugin settings.
		add_action('admin_init', [$this, 'registerSettings']);

		// Add settings page to menu.
		add_action('admin_menu', [$this, 'addMenuItems']);

		// Add settings link to plugins page.
		add_filter('plugin_action_links_' . plugin_basename($this->parent->file), [$this, 'addSettingsLink']);

		// Configure placement of plugin settings page. See readme for implementation.
		add_filter(TouchPointWP::SETTINGS_PREFIX . 'menu_settings', [$this, 'configureSettings']);
	}

	/**
	 * Main TouchPointWP_Settings Instance
	 *
	 * Ensures only one instance of TouchPointWP_Settings is loaded or can be loaded.
	 *
	 * @param ?TouchPointWP $parent Object instance.
	 *
	 * @return Settings instance
	 * @since 0.0.37 Added
	 * @static
	 * @see TouchPointWP()
	 */
	public static function instance(?TouchPointWP $parent = null): Settings
	{
		if (is_null($parent)) {
			$parent = TouchPointWP::instance();
		}

		if (is_null(self::$_instance)) {
			self::$_instance = new self($parent);
		}

		return self::$_instance;
	}

	/**
	 * Initialize settings
	 *
	 * @param bool $withStrings Indicates that labels need to be included
	 *
	 * @return void
	 */
	public function initSettings(bool $withStrings = false): void
	{
		$this->settings = $this->settingsFields($withStrings);
	}

	/**
	 * Indicates whether there are adequate settings in place for API calls.
	 *
	 * @return bool
	 */
	public function hasValidApiSettings(): bool
	{
		$host = $this->getWithoutDefault('host');

		return ! ($this->getWithoutDefault('api_script_name') === Settings::UNDEFINED_PLACEHOLDER ||
		          $host === Settings::UNDEFINED_PLACEHOLDER || $host === '' ||
		          $this->getWithoutDefault('api_user') === Settings::UNDEFINED_PLACEHOLDER ||
		          $this->getWithoutDefault('api_pass') === Settings::UNDEFINED_PLACEHOLDER);
	}

	/**
	 * Used internally to determine if a particular setting should be auto-loaded.
	 *
	 * @param string $settingName
	 *
	 * @return bool
	 */
	private function settingShouldBeAutoLoaded(string $settingName): bool
	{
		if (str_contains($settingName, '_cron_last_run')
			|| $settingName === "DEBUG"
			|| $settingName === "meta_familyEvFields" // because it's used when registering the taxonomies on every init.
		) {
			return true;
		}
		foreach ($this->settings as $page) {
			foreach ($page['fields'] as $f) {
				if ($f['id'] === $settingName) {
					if (isset($f['autoload'])) {
						return !!$f['autoload'];
					}
					return false;
				}
			}
		}
		return false;
	}

	/**
	 * @param $fieldId
	 *
	 * @return ?array
	 */
	private function getFieldMeta($fieldId): ?array
	{
		foreach ($this->settings as $category) {
			foreach ($category['fields'] as $field) {
				if ($field['id'] === $fieldId) {
					return $field;
				}
			}
		}
		return null;
	}

	/**
	 * A wrapper for the usual WordPress translation function, in order to make sure translations aren't called too early.
	 *
	 * @param string $text
	 * @param string $domain
	 *
	 * @see __()
	 *
	 * @return string
	 */
	protected function __(string $text, string $domain): string
	{
		if (! $this->hasStrings) {
			// If the init function hasn't been called yet, we can't use the translation function.
			return "";
		}

		return __($text, $domain);
	}

	/**
	 * Build settings fields
	 *
	 * @param bool|string $includeDetail Set to true to get options from TouchPoint, likely including the API calls. Set
	 *	                  to the key of a specific page to only load options for that page.
	 *
	 * @return array[] Fields to be displayed on settings page
	 */
	private function settingsFields(bool $withStrings, bool|string $includeDetail = false): array
	{
		// Don't call API if we don't have API credentials
		if ( ! $this->hasValidApiSettings()) {
			$includeDetail = false;
		}

		if (count($this->settings) > 0 && ($this->hasStrings >= $withStrings) && $includeDetail === false) {
			// Settings are already loaded.
			return $this->settings;
		}

		$settings = [];

		if ($withStrings) {
			$this->hasStrings = true;
		}

		$settings['basic'] = [
			'title'       => $this->__('Basic Settings', 'TouchPoint-WP'),
			'description' => $this->__('Connect to TouchPoint and choose which features you wish to use.', 'TouchPoint-WP'),
			'fields'      => [
				[
					'id'          => 'enable_authentication',
					'label'       => $this->__('Enable Authentication', 'TouchPoint-WP'),
					'description' => $this->__(
						'Allow TouchPoint users to sign into this website with TouchPoint.',
						'TouchPoint-WP'
					),
					'type'        => 'checkbox',
					'default'     => '',
					'autoload'    => true,
					'callback'    => fn($new) => $this->validation_updateScriptsIfChanged($new, 'enable_authentication'),
				],
				[
					'id'          => 'enable_rsvp',
					'label'       => $this->__('Enable RSVP Tool', 'TouchPoint-WP'),
					'description' => $this->__('Add a crazy-simple RSVP button to WordPress event pages.', 'TouchPoint-WP'),
					'type'        => 'checkbox',
					'default'     => '',
					'autoload'    => true,
				],
				[
					'id'          => 'enable_involvements',
					'label'       => $this->__('Enable Involvements', 'TouchPoint-WP'),
					'description' => $this->__(
						'Load Involvements from TouchPoint for involvement listings and entries native in your website.',
						'TouchPoint-WP'
					),
					'type'        => 'checkbox',
					'default'     => '',
					'autoload'    => true,
				],
				[
					'id'          => 'enable_meeting_cal',
					'label'       => $this->__('Enable Meeting Calendar', 'TouchPoint-WP'),
					'description' => $this->__(
						'Load Meetings from TouchPoint for a calendar, native in your website.',
						'TouchPoint-WP'
					),
					'type'        => 'checkbox',
					'default'     => '',
					'autoload'    => true,
				],
				[
					'id'          => 'enable_people_lists',
					'label'       => $this->__('Enable Public People Lists', 'TouchPoint-WP'),
					'description' => $this->__(
						'Import public people listings from TouchPoint (e.g. staff or elders)',
						'TouchPoint-WP'
					),
					'type'        => 'checkbox',
					'default'     => '',
					'autoload'    => true,
				],
				[
					'id'          => 'enable_global',
					'label'       => $this->__('Enable Global Partner Listings', 'TouchPoint-WP'),
					'description' => $this->__(
						'Import ministry partners from TouchPoint to list publicly.',
						'TouchPoint-WP'
					),
					'type'        => 'checkbox',
					'default'     => '',
					'autoload'    => true,
				],
				[
					'id'          => 'enable_campuses',
					'label'       => $this->__('Enable Campuses', 'TouchPoint-WP'),
					'description' => $this->__(
						"Import campuses as a taxonomy. (You probably want to do this if you're multi-campus.)",
						'TouchPoint-WP'
					),
					'type'        => 'checkbox',
					'default'     => '',
					'autoload'    => true,
				],
				[
					'id'          => 'system_name',
					'label'       => $this->__('Display Name', 'TouchPoint-WP'),
					'description' => $this->__(
						'What your church calls your TouchPoint database.',
						'TouchPoint-WP'
					),
					'type'        => 'text',
					'default'     => 'TouchPoint',
					'placeholder' => 'TouchPoint'
				],
				[
					'id'          => 'host',
					'label'       => $this->__('TouchPoint Host Name', 'TouchPoint-WP'),
					'description' => $this->__(
						'The domain for your TouchPoint database, without the https or any slashes.',
						'TouchPoint-WP'
					),
					'type'        => 'text',
					'default'     => '',
					'autoload'    => true,
					'placeholder' => 'mychurch.tpsdb.com',
					'callback'    => function ($new) {
						$new = $this->validation_lowercase($new);
						return $this->validation_invalidatePATIfChanged($new, "host");
					}
				],
				[
					'id'          => 'host_deeplink',
					'label'       => $this->__('Custom Mobile App Deeplink Host Name', 'TouchPoint-WP'),
					'description' => $this->__(
						"The domain for your mobile app deeplinks, without the https or any slashes.  If you aren't using the custom mobile app, leave this blank.",
						'TouchPoint-WP'
					),
					'type'        => 'text',
					'default'     => '',
					'placeholder' => 'mychurch.app.tpsdb.co',
					'callback'    => [$this, 'validation_lowercase']
				],
				[
					'id'          => 'api_user',
					'label'       => $this->__('TouchPoint API Username', 'TouchPoint-WP'),
					'description' => $this->__(
						'The username of a user account in TouchPoint with API permissions.  It is strongly recommended that you create a separate person/user for this purpose, rather than using a staff member\'s account.',
						'TouchPoint-WP'
					),
					'type'        => 'text',
					'default'     => '',
					'autoload'    => true,
					'placeholder' => '',
					'callback'    => fn($new) => $this->validation_invalidatePATIfChanged($new, 'api_user')
				],
				[
					'id'          => 'api_pass',
					'label'       => $this->__('TouchPoint API User Password', 'TouchPoint-WP'),
					'description' => $this->__(
						'The password of a user account in TouchPoint with API permissions.',
						'TouchPoint-WP'
					),
					'type'        => 'text_secret',
					'default'     => '',
					'autoload'    => true,
					'placeholder' => $this->passwordPlaceholder('api_pass'),
					'callback'    => function($new) {
						$new = $this->validation_secret($new, 'api_pass');
						return $this->validation_invalidatePATIfChanged($new, 'api_pass');
					}
				],
				[
					'id'          => 'api_script_name',
					'label'       => $this->__('TouchPoint API Script Name', 'TouchPoint-WP'),
					'description' => $this->__(
						'The name of the Python script loaded into TouchPoint.  Don\'t change this unless you know what you\'re doing.',
						'TouchPoint-WP'
					),
					'type'        => 'text',
					'default'     => 'WebApi',
					'autoload'    => true,
					'placeholder' => '',
				],
				[
					'id'          => 'google_maps_api_key',
					'label'       => $this->__('Google Maps Javascript API Key', 'TouchPoint-WP'),
					'description' => $this->__(
						'Required for embedding maps.',
						'TouchPoint-WP'
					),
					'type'        => 'text',
					'default'     => '',
					'autoload'    => true,
					'placeholder' => '',
				],
				[
					'id'          => 'google_geo_api_key',
					'label'       => $this->__('Google Maps Geocoding API Key', 'TouchPoint-WP'),
					'description' => $this->__(
						'Optional.  Allows for reverse geocoding of user locations.',
						'TouchPoint-WP'
					),
					'type'        => 'text',
					'default'     => '',
					'placeholder' => '',
				],
				[
					'id'          => 'ipapi_key',
					'label'       => $this->__('ipapi.co API Key', 'TouchPoint-WP'),
					'description' => $this->__(
						'Optional. Allows for geolocation of user IP addresses.  This generally will work without a key, but may be rate limited.',
						'TouchPoint-WP'
					),
					'type'        => 'text',
					'default'     => '',
					'placeholder' => '',
				],
				[
					'id'          => 'enable_public_listing',
					'label'       => $this->__('List Site in Directory', 'TouchPoint-WP'),
					'description' => $this->__(
						"Allow the TouchPoint-WP developers to publicly list your site/church as using TouchPoint-WP. Helps other prospective churches see what can be done by combining WordPress with the best ChMS on the planet.  Only applies if this site is accessible on the public internet.",
						'TouchPoint-WP'
					),
					'type'        => 'checkbox',
					'default'     => 'on',
				],
			],
		];

		// Add Script generation section if necessary settings are established.
		if ($includeDetail
			&& $this->getWithoutDefault('system_name') !== self::UNDEFINED_PLACEHOLDER
			&& $this->hasValidApiSettings()) {
			/** @noinspection HtmlUnknownTarget */
			$settings['basic']['fields'][] = [
				'id'          => 'generate-scripts',
				'label'       => $this->__('Generate Scripts', 'TouchPoint-WP'),
				'type'        => 'instructions',
				'description' => strtr(
					'<p>' . $this->__('Once your settings on this page are set and saved, use this tool to generate the scripts needed for TouchPoint in a convenient installation package.', 'TouchPoint-WP') .
					'  <a href="{uploadUrl}">' . $this->__('Upload the package to {tpName} here', 'TouchPoint-WP') . '</a>.</p>
<p><a href="{apiUrl}" class="button-secondary" target="tp_zipIfr">' . $this->__('Generate Scripts', 'TouchPoint-WP') . '</a></p>
<iframe name="tp_zipIfr" style="width:0; height:0; opacity:0;"></iframe>',
					[
						'{apiUrl}'    => "/" . TouchPointWP::API_ENDPOINT . "/" . TouchPointWP::API_ENDPOINT_ADMIN_SCRIPTZIP,
						'{tpName}'    => $this->get('system_name'),
						'{uploadUrl}' => "https://" . $this->get('host') . "/InstallPyScriptProject"
					]
				),
			];
		}

		if (get_option(TouchPointWP::SETTINGS_PREFIX . 'enable_people_lists') === "on") { // TODO MULTI
			$includeThis              = $includeDetail === true || $includeDetail === 'people';
			$urlParts = wp_parse_url(home_url());
			$defaultUserPev = $urlParts['host'] . " User ID";
			$settings['people'] = [
				'title'       => $this->__('People', 'TouchPoint-WP'),
				'description' => $this->__('Manage how people are synchronized between TouchPoint and WordPress.', 'TouchPoint-WP'),
				'fields'      => [
					[
						'id'          => 'people_contact_keywords',
						'label'       => $this->__('Contact Keywords', 'TouchPoint-WP'),
						'description' => $this->__(
							'These keywords will be used when someone clicks the "Contact" button on a Person\'s listing or profile.',
							'TouchPoint-WP'
						),
						'type'        => 'checkbox_multi',
						'formClass'   => 'column-wrap',
						'options'     => $includeThis ? $this->parent->getKeywordsAsKVArray() : [],
						'default'     => [],
					],
					[
						'id'          => 'people_ev_wpId',
						'label'       => $this->__('Extra Value for WordPress User ID', 'TouchPoint-WP'),
						'description' => $this->__(
							'The name of the extra value to use for the WordPress User ID.  If you are using multiple WordPress instances with one TouchPoint database, you will need these values to be unique between WordPress instances.  In most cases, the default is fine.',
							'TouchPoint-WP'
						),
						'type'        => 'text',
						'default'     => $defaultUserPev,
						'placeholder' => $defaultUserPev
					],
					[
						'id'          => 'people_ev_bio',
						'label'       => $this->__('Extra Value: Biography', 'TouchPoint-WP'),
						'description' => $this->__(
							'Import a Bio from a Person Extra Value field.  Can be an HTML or Text Extra Value.  This will overwrite any values set by WordPress.  Leave blank to not import.',
							'TouchPoint-WP'
						),
						'type'        => 'select',
						'options'     => $includeThis ? $this->parent->getPersonEvFieldsAsKVArray('text', true) : [],
						'default'     => '',
					],
					[
						'id'          => 'people_ev_custom',
						'label'       => $this->__('Extra Values to Import', 'TouchPoint-WP'),
						'description' => $this->__(
							'Import People Extra Value fields as User Metadata.',
							'TouchPoint-WP'
						),
						'type'        => 'checkbox_multi',
						'formClass'   => 'column-wrap',
						'options'     => $includeThis ? $this->parent->getPersonEvFieldsAsKVArray() : [],
						'default'     => [],
					],
				],
			];
		}

		if (get_option(TouchPointWP::SETTINGS_PREFIX . 'enable_authentication') === "on") { // TODO MULTI
//			$includeThis = $includeDetail === true || $includeDetail === 'authentication';
			$settings['authentication'] = [
				'title'       => $this->__('Authentication', 'TouchPoint-WP'),
				'description' => $this->__('Allow users to log into WordPress using TouchPoint.', 'TouchPoint-WP'),
				'fields'      => [
					[
						'id'          => 'auth_default',
						'label'       => $this->__('Make TouchPoint the default authentication method.', 'TouchPoint-WP'),
						'description' => $this->__(
							'By checking this box, the TouchPoint login page will become the default.  To prevent the redirect and reach the standard WordPress login page, add \'tp_no_redirect\' as a URL parameter.',
							'TouchPoint-WP'
						),
						'type'        => 'checkbox',
						'default'     => '',
					],
					[
						'id'          => 'auth_auto_provision',
						'label'       => $this->__('Enable Auto-Provisioning', 'TouchPoint-WP'),
						'description' => $this->__(
							'Automatically create WordPress users, if needed, to match authenticated TouchPoint users.',
							'TouchPoint-WP'
						),
						'type'        => 'checkbox',
						'default'     => 'on',
					],
					[
						'id'          => 'auth_change_profile_urls',
						'label'       => $this->__('Change Profile Links', 'TouchPoint-WP'),
						'description' => $this->__(
							'"Edit Profile" links will take the user to their TouchPoint profile, instead of their WordPress profile.',
							'TouchPoint-WP'
						),
						'type'        => 'checkbox',
						'default'     => 'on',
					],
					[
						'id'          => 'auth_full_logout',
						'label'       => $this->__('Enable full logout', 'TouchPoint-WP'),
						'description' => $this->__('Logout of TouchPoint when logging out of WordPress.', 'TouchPoint-WP'),
						'type'        => 'checkbox',
						'default'     => 'on',
					],
					[
						'id'          => 'auth_prevent_admin_bar',
						'label'       => $this->__('Prevent Subscriber Admin Bar', 'TouchPoint-WP'),
						'description' => $this->__(
							'By enabling this option, users who can\'t edit anything won\'t see the Admin bar.',
							'TouchPoint-WP'
						),
						'type'        => 'checkbox',
						'default'     => '',
					],
				],
			];
		}

		if (get_option(TouchPointWP::SETTINGS_PREFIX . 'enable_involvements') === "on") {  // TODO MULTI
			$includeThis                    = $includeDetail === true || $includeDetail === 'involvements';
			$settings['involvements'] = [
				'title'       => $this->__('Involvements', 'TouchPoint-WP'),
				'description' => $this->__('Import Involvements from TouchPoint to list them on your website, for Small Groups, Classes, and more.  Select the division(s) that immediately correspond to the type of Involvement you want to list.  For example, if you want a Small Group list and have a Small Group Division, only select the Small Group Division.  If you want Involvements to be filterable by additional Divisions, select those Divisions on the Divisions tab, not here.', 'TouchPoint-WP'),
				'fields'      => [
					[
						'id'          => 'inv_json', // involvement settings json (stored as a json string)
						'type'        => 'textarea',
						'label'       => $this->__('Involvement Post Types', 'TouchPoint-WP'),
						'default'     => '[]',
						'autoload'    => true,
						'hidden'      => true,
						'description' => !$includeThis ? "" : function () {
							TouchPointWP::requireScript("base");
							TouchPointWP::requireScript("knockout-defer");
							TouchPointWP::requireScript("select2-defer");
							TouchPointWP::requireStyle("select2-css");

							foreach (Involvement_PostTypeSettings::instance() as $it) {
								if (is_numeric($it->taskOwner)) {
									Person::enqueueForJS_byPeopleId(intval($it->taskOwner));
								}
							}

							ob_start();
							include TouchPointWP::$dir . "/src/templates/admin/invKoForm.php";

							return ob_get_clean();
						},
						'callback'    => fn($new) => Involvement_PostTypeSettings::validateNewSettings($new)
					],
				],
			];
		}

		if (get_option(TouchPointWP::SETTINGS_PREFIX . 'enable_global') === "on") { // TODO MULTI
			$includeThis              = $includeDetail === true || $includeDetail === 'global';
			$settings['global'] = [
				'title'       => $this->__('Global Partners', 'TouchPoint-WP'),
				'description' => $this->__('Manage how global partners are imported from TouchPoint for listing on WordPress.  Partners are grouped by family, and content is provided through Family Extra Values.  This works for both People and Business records.', 'TouchPoint-WP'),
				'fields'      => [
					[
						'id'          => 'global_name_plural',
						'label'       => $this->__('Global Partner Name (Plural)', 'TouchPoint-WP'),
						'description' => $this->__(
							'What you call Global Partners at your church',
							'TouchPoint-WP'
						),
						'type'        => 'text',
						'default'     => 'Partners',
						'placeholder' => 'Partners'
					],
					[
						'id'          => 'global_name_singular',
						'label'       => $this->__('Global Partner Name (Singular)', 'TouchPoint-WP'),
						'description' => $this->__(
							'What you call a Global Partner at your church',
							'TouchPoint-WP'
						),
						'type'        => 'text',
						'default'     => 'Partner',
						'placeholder' => 'Partner'
					],
					[
						'id'          => 'global_name_plural_decoupled',
						'label'       => $this->__('Global Partner Name for Secure Places (Plural)', 'TouchPoint-WP'),
						'description' => $this->__(
							'What you call Secure Global Partners at your church',
							'TouchPoint-WP'
						),
						'type'        => 'text',
						'default'     => 'Secure Partners',
						'placeholder' => 'Secure Partners'
					],
					[
						'id'          => 'global_name_singular_decoupled',
						'label'       => $this->__('Global Partner Name for Secure Places (Singular)', 'TouchPoint-WP'),
						'description' => $this->__(
							'What you call a Secure Global Partner at your church',
							'TouchPoint-WP'
						),
						'type'        => 'text',
						'default'     => 'Secure Partner',
						'placeholder' => 'Secure Partner'
					],
					[
						'id'          => 'global_slug',
						'label'       => $this->__('Global Partner Slug', 'TouchPoint-WP'),
						'description' => $this->__(
							'The root path for Global Partner posts',
							'TouchPoint-WP'
						),
						'type'        => 'text',
						'default'     => 'partners',
						'autoload'    => true,
						'placeholder' => 'partners',
						'callback'    => fn($new) => $this->validation_slug($new, 'global_slug')
					],
					[
						'id'          => 'global_search',
						'label'       => $this->__('Saved Search', 'TouchPoint-WP'),
						'description' => $this->__(
							'Anyone who is included in this saved search will be included in the listing.',
							'TouchPoint-WP'
						),
						'type'        => 'select_grouped',
						'options'     => $includeThis ? $this->parent->getSavedSearches(null, $this->global_search) : [],
						'default'     => '',
					],
					[
						'id'          => 'global_description',
						'label'       => $this->__('Extra Value: Description', 'TouchPoint-WP'),
						'description' => $this->__(
							'Import a description from a Family Extra Value field.  Can be an HTML or Text Extra Value.  This becomes the body of the Global Partner post.',
							'TouchPoint-WP'
						),
						'type'        => 'select',
						'options'     => $includeThis ? $this->parent->getFamilyEvFieldsAsKVArray('text', true) : [],
						'default'     => '',
					],
					[
						'id'          => 'global_summary',
						'label'       => $this->__('Extra Value: Summary', 'TouchPoint-WP'),
						'description' => $this->__(
							'Optional. Import a short description from a Family Extra Value field.  Can be an HTML or Text Extra Value.  If not provided, the full bio will be truncated.',
							'TouchPoint-WP'
						),
						'type'        => 'select',
						'options'     => $includeThis ? $this->parent->getFamilyEvFieldsAsKVArray('text', true) : [],
						'default'     => '',
					],
					[
						'id'          => 'global_geo_lat',
						'label'       => $this->__('Latitude Override', 'TouchPoint-WP'),
						'description' => $this->__(
							'Designate a text Family Extra Value that will contain a latitude that overrides any locations on the partner\'s profile for the partner map.  Both latitude and longitude must be provided for an override to take place.',
							'TouchPoint-WP'
						),
						'type'        => 'select',
						'options'     => $includeThis ? $this->parent->getFamilyEvFieldsAsKVArray('text', true) : [],
						'default'     => '',
					],
					[
						'id'          => 'global_geo_lng',
						'label'       => $this->__('Longitude Override', 'TouchPoint-WP'),
						'description' => $this->__(
							'Designate a text Family Extra Value that will contain a longitude that overrides any locations on the partner\'s profile for the partner map.  Both latitude and longitude must be provided for an override to take place.',
							'TouchPoint-WP'
						),
						'type'        => 'select',
						'options'     => $includeThis ? $this->parent->getFamilyEvFieldsAsKVArray('text', true) : [],
						'default'     => '',
					],
					[
						'id'          => 'global_location',
						'label'       => $this->__('Public Location', 'TouchPoint-WP'),
						'description' => $this->__(
							'Designate a text Family Extra Value that will contain the partner\'s location, as you want listed publicly.  For partners who have DecoupleLocation enabled, this field will be associated with the map point, not the list entry.',
							'TouchPoint-WP'
						),
						'type'        => 'select',
						'options'     => $includeThis ? $this->parent->getFamilyEvFieldsAsKVArray('text', true) : [],
						'default'     => '',
					],
					[
						'id'          => 'global_fev_custom',
						'label'       => $this->__('Extra Values to Import', 'TouchPoint-WP'),
						'description' => $this->__(
							'Import Family Extra Value fields as Metadata on the partner\'s post',
							'TouchPoint-WP'
						),
						'type'        => 'checkbox_multi',
						'formClass'   => 'column-wrap',
						'options'     => $includeThis ? $this->parent->getFamilyEvFieldsAsKVArray() : [],
						'default'     => [],
					],
					[
						'id'          => 'global_primary_tax',
						'label'       => $this->__('Primary Taxonomy', 'TouchPoint-WP'),
						'description' => $this->__(
							'Import a Family Extra Value as the primary means by which partners are organized.',
							'TouchPoint-WP'
						),
						'type'        => 'select',
						'options'     => $includeThis ? $this->parent->getFamilyEvFieldsAsKVArray('code', true) : [],
						'default'     => "",
						'autoload'    => true,
					],
				],
			];
		}

		if (TouchPointWP::useTribeOrMeetingCalendars()) {
			$options = [];
			$default = '';
			if (TouchPointWP::useTribeCalendar()) {
				$options['tribe'] = $this->__('Events Calendar plugin by Modern Tribe', 'TouchPoint-WP');
				$default = 'tribe';
			}
			if (get_option(TouchPointWP::SETTINGS_PREFIX . 'enable_meeting_cal') === "on") {
				$options['meetings'] = $this->__('TouchPoint Meetings', 'TouchPoint-WP');
				$default = 'meetings';
			}

			/** @noinspection HtmlUnknownTarget */
			$settings['events_calendar'] = [
				'title'       => $this->__('App 2.0 Calendar', 'TouchPoint-WP'),
				'description' => $this->__('Integrate Custom Mobile app version 2.0 with The Events Calendar from Modern Tribe.', 'TouchPoint-WP'),
				'fields'      => [
					[
						'id'          => 'ec_app_cal_provider',
						'label'       => $this->__('Events Provider', 'TouchPoint-WP'),
						'description' => $this->__(
							'The source of events for version 2.0 of the Custom Mobile App.',
							'TouchPoint-WP'
						),
						'type'        => 'select',
						'options'     => $options,
						'default'     => $default,
					],
					[
						'id'          => 'ec_app_cal_url',
						'label'       => $this->__('Events for Custom Mobile App', 'TouchPoint-WP'),
						'type'        => 'instructions',
						'description' => strtr(
							'<p>' . $this->__("To use your Events Calendar events in the Custom mobile app, set the Provider to <code>Wordpress Plugin - Modern Tribe</code> (regardless of which provider you're using above) and use this url:", 'TouchPoint-WP') . '</p>' .
							'<input type="url" value="{apiUrl}" readonly style="width: 100%;" />' .
							'<a href="{previewUrl}" class="btn">' . $this->__('Preview', 'TouchPoint-WP') . '</a>',
							[
								'{apiUrl}'	   => get_site_url() . "/" .
												  TouchPointWP::API_ENDPOINT . "/" .
												  TouchPointWP::API_ENDPOINT_APP_EVENTS . "?v=" .
												  TouchPointWP::VERSION,
								'{previewUrl}' => get_site_url() . "/" .
												  TouchPointWP::API_ENDPOINT . "/" .
												  TouchPointWP::API_ENDPOINT_APP_EVENTS . "/preview/?v=" .
												  TouchPointWP::VERSION
							]
						),
					],
					[
						'id'          => 'ec_use_standardizing_style',
						'label'       => $this->__('Use Standardizing Stylesheet', 'TouchPoint-WP'),
						'description' => $this->__( 'Inserts some basic CSS into the events feed to clean up display', 'TouchPoint-WP' ),
						'type'        => 'checkbox',
						'default'     => 'on',
					],
				],
			];
		}

		if (get_option(TouchPointWP::SETTINGS_PREFIX . 'enable_meeting_cal') === "on") { // TODO MULTI
			$includeThis = $includeDetail === true || $includeDetail === 'meetCal';
			$tribe = TouchPointWP::useTribeCalendar();
			$settings['meetCal'] = [
				'title'       => $this->__('Meeting Calendars', 'TouchPoint-WP'),
				'description' => $this->__('Import Meetings from TouchPoint to a calendar on your website.', 'TouchPoint-WP'),
				'fields'      => [
					[
						'id'          => 'mc_name_plural',
						'label'       => $this->__('Meeting Name (Plural)', 'TouchPoint-WP'),
						'description' => $this->__(
							'What you call Meetings at your church',
							'TouchPoint-WP'
						),
						'type'        => 'text',
						'default'     => $tribe ? $this->__('Meetings', 'TouchPoint-WP') : $this->__('Events', 'TouchPoint-WP'),
						'autoload'    => true,
						'placeholder' => $tribe ? $this->__('Meetings', 'TouchPoint-WP') : $this->__('Events', 'TouchPoint-WP'),
					],
					[
						'id'          => 'mc_name_singular',
						'label'       => $this->__('Meeting Name (Singular)', 'TouchPoint-WP'),
						'description' => $this->__(
							'What you call a Meeting at your church',
							'TouchPoint-WP'
						),
						'type'        => 'text',
						'default'     => $tribe ? $this->__('Meeting', 'TouchPoint-WP') : $this->__('Event', 'TouchPoint-WP'),
						'autoload'    => true,
						'placeholder' => $tribe ? $this->__('Meeting', 'TouchPoint-WP') : $this->__('Event', 'TouchPoint-WP'),
					],
					[
						'id'          => 'mc_slug',
						'label'       => $this->__('Meetings Slug', 'TouchPoint-WP'),
						'description' => $this->__(
							'The root path for Meetings',
							'TouchPoint-WP'
						),
						'type'        => 'text',
						'default'     => $tribe ? 'meetings' : 'events',
						'autoload'    => true,
						'placeholder' => $tribe ? 'meetings' : 'events',
						'callback'    => fn($new) => $this->validation_slug($new, 'mc_slug')
					],
					[
						'id'          => 'mc_future_days',
						'label'       => $this->__('Days of Future', 'TouchPoint-WP'),
						'description' => $this->__(
							'Meetings more than this many days in the future will not be imported.',
							'TouchPoint-WP'
						),
						'type'        => 'number',
						'default'     => 365,
						'placeholder' => 365,
						'max'         => 1825,
						'min'         => 0
					],
					[
						'id'          => 'mc_archive_days',
						'label'       => $this->__('Archive After Days', 'TouchPoint-WP'),
						'description' => $this->__(
							'Meetings more than this many days in the past will no longer update from TouchPoint, allowing you to keep some historical event information on the calendar for reference, even if you reuse and update the information in the Involvement.',
							'TouchPoint-WP'
						),
						'type'        => 'number',
						'default'     => 7,
						'placeholder' => 7,
						'max'         => 365,
						'min'         => 0
					],
					[
						'id'          => 'mc_hist_days',
						'label'       => $this->__('Days of History', 'TouchPoint-WP'),
						'description' => $this->__(
							// for reference: https://github.com/TenthPres/TouchPoint-WP/issues/224
							"Meetings will be kept on the calendar until the event is this many days in the past.  Once an event is older than this, it'll be deleted.  Strongly recommend either very little history (less than a month) or a lot of history (at least 15 months).",
							'TouchPoint-WP'
						),
						'type'        => 'number',
						'default'     => 1825,
						'placeholder' => 1825,
						'max'         => 3650,
						'min'         => 0,
						'auto'
					],
					[
						'id'          => 'mc_grouping_json', // meeting grouping settings json (stored as a json string)
						'type'        => 'textarea',
						'label'       => $this->__('Meeting Grouping', 'TouchPoint-WP'),
						'default'     => '',
						'autoload'    => false,
						'hidden'      => true,
						'description' => !$includeThis ? "" : function () {
							TouchPointWP::requireScript("base");
							TouchPointWP::requireScript("knockout-defer");

							ob_start();
							include TouchPointWP::$dir . "/src/templates/admin/mtgGroupingKoForm.php";

							return ob_get_clean();
						},
						'callback'    => fn($new) => Meeting_GroupingSettings::validateNewSettings($new)
					],
				],
			];
		}

		$includeThis = $includeDetail === true || $includeDetail === 'divisions';
		$settings['divisions'] = [
			'title'       => $this->__('Divisions', 'TouchPoint-WP'),
			'description' => $this->__('Import Divisions from TouchPoint to your website as a taxonomy.  These are used to classify users and involvements.', 'TouchPoint-WP'),
			'fields'      => [
				[
					'id'          => 'dv_name_plural',
					'label'       => $this->__('Division Name (Plural)', 'TouchPoint-WP'),
					'description' => $this->__(
						'What you call Divisions at your church',
						'TouchPoint-WP'
					),
					'type'        => 'text',
					'default'     => 'Divisions',
					'autoload'    => true,
					'placeholder' => 'Divisions'
				],
				[
					'id'          => 'dv_name_singular',
					'label'       => $this->__('Division Name (Singular)', 'TouchPoint-WP'),
					'description' => $this->__(
						'What you call a Division at your church',
						'TouchPoint-WP'
					),
					'type'        => 'text',
					'default'     => 'Division',
					'autoload'    => true,
					'placeholder' => 'Division'
				],
				[
					'id'          => 'dv_slug',
					'label'       => $this->__('Division Slug', 'TouchPoint-WP'),
					'description' => $this->__(
						'The root path for the Division Taxonomy',
						'TouchPoint-WP'
					),
					'type'        => 'text',
					'default'     => 'div',
					'autoload'    => true,
					'placeholder' => 'div',
					'callback'    => fn($new) => $this->validation_slug($new, 'dv_slug')
				],
				[
					'id'          => 'dv_divisions',
					'label'       => $this->__('Divisions to Import', 'TouchPoint-WP'),
					'description' => $this->__(
						'These Divisions will be imported for the taxonomy',
						'TouchPoint-WP'
					),
					'type'        => 'checkbox_multi',
					'options'     => $includeThis ? $this->parent->getDivisionsAsKVArray(true) : [],
					'default'     => [],
					'callback'    => function($new) { sort($new); return $new; }
				],
				[
					'id'          => 'dv_additional_post_types',
					'label'       => $this->__('Post Types', 'TouchPoint-WP'),
					'description' => $this->__(
						'Select post types which should have Divisions available as a native taxonomy.',
						'TouchPoint-WP'
					),
					'type'        => 'checkbox_multi',
					'options'     => $includeThis ? Utilities::getRegisteredPostTypesAsKVArray() : [],
					'autoload'    => true,
					'default'     => [],
					'callback'    => fn($new) => $this->validation_postTypes($new)
				],
			],
		];

		$settings['locations'] = [
			'title'       => $this->__('Locations', 'TouchPoint-WP'),
			'description' => $this->__('Locations are physical places, probably campuses.  None are required, but they can help present geographic information clearly.', 'TouchPoint-WP'),
			'fields'      => [
				[
					'id'          => 'locations_json', // involvement settings json (stored as a json string)
					'type'        => 'textarea',
					'label'       => $this->__('Locations', 'TouchPoint-WP'),
					'default'     => '[]',
					'hidden'      => true,
					'description' => function () {
						TouchPointWP::requireScript("base");
						TouchPointWP::requireScript("knockout-defer");

						ob_start();
						include TouchPointWP::$dir . "/src/templates/admin/locationsKoForm.php";

						return ob_get_clean();
					},
					'callback'    => fn($new) => Location::validateSetting($new)
				],
			],
		];

		if (get_option(TouchPointWP::SETTINGS_PREFIX . 'enable_campuses') === "on") { // TODO MULTI
			$settings['campuses'] = [
				'title'       => $this->__('Campuses', 'TouchPoint-WP'),
				'description' => $this->__(
					'Import Campuses from TouchPoint to your website as a taxonomy.  These are used to classify users and involvements.',
					'TouchPoint-WP'
				),
				'fields'      => [
					[
						'id'          => 'camp_name_plural',
						'label'       => $this->__('Campus Name (Plural)', 'TouchPoint-WP'),
						'description' => $this->__(
							'What you call Campuses at your church',
							'TouchPoint-WP'
						),
						'type'        => 'text',
						'default'     => 'Campuses',
						'autoload'    => true,
						'placeholder' => 'Campuses'
					],
					[
						'id'          => 'camp_name_singular',
						'label'       => $this->__('Campus Name (Singular)', 'TouchPoint-WP'),
						'description' => $this->__(
							'What you call a Campus at your church',
							'TouchPoint-WP'
						),
						'type'        => 'text',
						'default'     => 'Campus',
						'autoload'    => true,
						'placeholder' => 'Campus'
					],
					[
						'id'          => 'camp_slug',
						'label'       => $this->__('Campus Slug', 'TouchPoint-WP'),
						'description' => $this->__(
							'The root path for the Campus Taxonomy',
							'TouchPoint-WP'
						),
						'type'        => 'text',
						'default'     => 'campus',
						'autoload'    => true,
						'placeholder' => 'campus',
						'callback'    => fn($new) => $this->validation_slug($new, 'camp_slug')
					]
				],
			];
		}

		$includeThis = $includeDetail === true || $includeDetail === 'resident_codes';
		$settings['resident_codes'] = [
			'title'       => $this->__('Resident Codes', 'TouchPoint-WP'),
			'description' => $this->__('Import Resident Codes from TouchPoint to your website as a taxonomy.  These are used to classify users and involvements that have locations.', 'TouchPoint-WP'),
			'fields'      => [
				[
					'id'          => 'rc_name_plural',
					'label'       => $this->__('Resident Code Name (Plural)', 'TouchPoint-WP'),
					'description' => $this->__(
						'What you call Resident Codes at your church',
						'TouchPoint-WP'
					),
					'type'        => 'text',
					'default'     => 'Resident Codes',
					'autoload'    => true,
					'placeholder' => 'Resident Codes'
				],
				[
					'id'          => 'rc_name_singular',
					'label'       => $this->__('Resident Code Name (Singular)', 'TouchPoint-WP'),
					'description' => $this->__(
						'What you call a Resident Code at your church',
						'TouchPoint-WP'
					),
					'type'        => 'text',
					'default'     => 'Resident Code',
					'autoload'    => true,
					'placeholder' => 'Resident Code'
				],
				[
					'id'          => 'rc_slug',
					'label'       => $this->__('Resident Code Slug', 'TouchPoint-WP'),
					'description' => $this->__(
						'The root path for the Resident Code Taxonomy',
						'TouchPoint-WP'
					),
					'type'        => 'text',
					'default'     => 'rescodes',
					'autoload'    => true,
					'placeholder' => 'rescodes',
					'callback'    => fn($new) => $this->validation_slug($new, 'rc_slug')
				],
				[
					'id'          => 'rc_additional_post_types',
					'label'       => $this->__('Post Types', 'TouchPoint-WP'),
					'description' => $this->__(
						'Select post types which should have Resident Codes available as a native taxonomy.',
						'TouchPoint-WP'
					),
					'type'        => 'checkbox_multi',
					'options'     => $includeThis ? Utilities::getRegisteredPostTypesAsKVArray() : [],
					'autoload'    => true,
					'default'     => [],
					'callback'    => fn($new) => $this->validation_postTypes($new)
				],
			],
		];

		/*	$settings['general'] = [
				'title'       => __( 'Standard', 'TouchPoint-WP' ),
				'description' => __( 'These are fairly standard form input fields.', 'TouchPoint-WP' ),
				'fields'      => [
					[
						'id'          => 'text_field',
						'label'       => __( 'Some Text', 'TouchPoint-WP' ),
						'description' => __( 'This is a standard text field.', 'TouchPoint-WP' ),
						'type'        => 'text',
						'default'     => '',
						'placeholder' => __( 'Placeholder text', 'TouchPoint-WP' ),
					],
					[
						'id'          => 'password_field',
						'label'       => __( 'A Password', 'TouchPoint-WP' ),
						'description' => __( 'This is a standard password field.', 'TouchPoint-WP' ),
						'type'        => 'password',
						'default'     => '',
						'placeholder' => __( 'Placeholder text', 'TouchPoint-WP' ),
					],
					[
						'id'          => 'secret_text_field',
						'label'       => __( 'Some Secret Text', 'TouchPoint-WP' ),
						'description' => __( 'This is a secret text field - any data saved here will not be displayed after the page has reloaded, but it will be saved.', 'TouchPoint-WP' ),
						'type'        => 'text_secret',
						'default'     => '',
						'placeholder' => __( 'Placeholder text', 'TouchPoint-WP' ),
					],
					[
						'id'          => 'text_block',
						'label'       => __( 'A Text Block', 'TouchPoint-WP' ),
						'description' => __( 'This is a standard text area.', 'TouchPoint-WP' ),
						'type'        => 'textarea',
						'default'     => '',
						'placeholder' => __( 'Placeholder text for this textarea', 'TouchPoint-WP' ),
					],
					[
						'id'          => 'single_checkbox',
						'label'       => __( 'An Option', 'TouchPoint-WP' ),
						'description' => __( 'A standard checkbox - if you save this option as checked then it will store the option as \'on\', otherwise it will be an empty string.', 'TouchPoint-WP' ),
						'type'        => 'checkbox',
						'default'     => '',
					],
					[
						'id'          => 'select_box',
						'label'       => __( 'A Select Box', 'TouchPoint-WP' ),
						'description' => __( 'A standard select box.', 'TouchPoint-WP' ),
						'type'        => 'select',
						'options'     => [
							'drupal'    => 'Drupal',
							'joomla'    => 'Joomla',
							'wordpress' => 'WordPress',
						],
						'default'     => 'wordpress',
					],
					[
						'id'          => 'radio_buttons',
						'label'       => __( 'Some Options', 'TouchPoint-WP' ),
						'description' => __( 'A standard set of radio buttons.', 'TouchPoint-WP' ),
						'type'        => 'radio',
						'options'     => [
							'superman' => 'Superman',
							'batman'   => 'Batman',
							'ironman'  => 'Iron Man',
						],
						'default'     => 'batman',
					],
					[
						'id'          => 'multiple_checkboxes',
						'label'       => __( 'Some Items', 'TouchPoint-WP' ),
						'description' => __( 'You can select multiple items and they will be stored as an array.', 'TouchPoint-WP' ),
						'type'        => 'checkbox_multi',
						'options'     => [
							'square'    => 'Square',
							'circle'    => 'Circle',
							'rectangle' => 'Rectangle',
							'triangle'  => 'Triangle',
						],
						'default'     => [ 'circle', 'triangle' ],
					],
				],
			];

			$settings['extra'] = array(
				'title'       => __( 'Extra', 'TouchPoint-WP' ),
				'description' => __( "These are some extra input fields that maybe aren't as common as the others.", 'TouchPoint-WP' ),
				'fields'      => array(
					array(
						'id'          => 'number_field',
						'label'       => __( 'A Number', 'TouchPoint-WP' ),
						'description' => __( 'This is a standard number field - if this field contains anything other than numbers then the form will not be submitted.', 'TouchPoint-WP' ),
						'type'        => 'number',
						'default'     => '',
						'placeholder' => __( '42', 'TouchPoint-WP' ),
					),
					array(
						'id'          => 'colour_picker',
						'label'       => __( 'Pick a colour', 'TouchPoint-WP' ),
						'description' => __( 'This uses WordPress\' built-in colour picker - the option is stored as the colour\'s hex code.', 'TouchPoint-WP' ),
						'type'        => 'color',
						'default'     => '#21759B',
					),
					array(
						'id'          => 'an_image',
						'label'       => __( 'An Image', 'TouchPoint-WP' ),
						'description' => __( 'This will upload an image to your media library and store the attachment ID in the option field. Once you have uploaded an image the thumbnail will display above these buttons.', 'TouchPoint-WP' ),
						'type'        => 'image',
						'default'     => '',
						'placeholder' => '',
					),
					array(
						'id'          => 'multi_select_box',
						'label'       => __( 'A Multi-Select Box', 'TouchPoint-WP' ),
						'description' => __( 'A standard multi-select box - the saved data is stored as an array.', 'TouchPoint-WP' ),
						'type'        => 'select_multi',
						'options'     => array(
							'linux'   => 'Linux',
							'mac'     => 'Mac',
							'windows' => 'Windows',
						),
						'default'     => array( 'linux' ),
					),
				),
			); */

		/**
		 * Adjust the settings array before it's returned.
		 *
		 * @since 0.0.90 Added
		 *
		 * @params array $settings The settings array.
		 */
		return apply_filters('tp_settings_fields', $settings);
	}

	/**
	 * Returns a placeholder for a password setting field that doesn't expose the password itself.
	 *
	 * @param string $settingName
	 *
	 * @return string
	 * @noinspection PhpSameParameterValueInspection
	 */
	private function passwordPlaceholder(string $settingName): string
	{
		$pass = $this->getWithoutDefault($settingName);
		if ($pass === '' || $pass === self::UNDEFINED_PLACEHOLDER) {
			return '';
		}

		return $this->__('password saved', 'TouchPoint-WP');
	}

	/**
	 * Add settings page to admin menu
	 *
	 * @return void
	 */
	public function addMenuItems(): void
	{
		$args = $this->menuSettings();

		// Do nothing if wrong location key is set.
		if (is_array($args) && isset($args['location']) && function_exists('add_' . $args['location'] . '_page')) {
			switch ($args['location']) {
				case 'options':
				case 'submenu':
					add_submenu_page(
						$args['parent_slug'],
						$args['page_title'],
						$args['menu_title'],
						$args['capability'],
						$args['menu_slug'],
						$args['function']
					);
					break;
				case 'menu':
					add_menu_page(
						$args['page_title'],
						$args['menu_title'],
						$args['capability'],
						$args['menu_slug'],
						$args['function'],
						$args['icon_url'],
						$args['position']
					);
					break;
				default:
					return;
			}
			// add_action('admin_print_styles-' . $page, [$this, 'settings_assets']);  TODO SOMEDAY MAYBE if needing to upload media through interface, uncomment this.
		}
	}

	/**
	 * Prepare default settings page arguments
	 *
	 * @return mixed|void
	 */
	private function menuSettings()
	{
		$settings = [
			'location'    => 'options', // Possible settings: options, menu, submenu.
			'parent_slug' => 'options-general.php',
			'page_title'  => __('TouchPoint-WP', 'TouchPoint-WP'),
			'menu_title'  => __('TouchPoint-WP', 'TouchPoint-WP'),
			'capability'  => 'manage_options',
			'menu_slug'   => $this->parent::TOKEN . '_Settings',
			'function'    => [$this, 'settingsPage'],
			'icon_url'    => '',
			'position'    => null,
		];

		/**
		 * Allows for manipulation of menu settings for the plugin.
		 *
		 * @param array $settings The settings array.  Default values below.
		 *
		 * 'location'    => 'options', // Possible settings: options, menu, submenu.
		 * 'parent_slug' => 'options-general.php',
		 * 'page_title'  => __('TouchPoint-WP', 'TouchPoint-WP'),
		 * 'menu_title'  => __('TouchPoint-WP', 'TouchPoint-WP'),
		 * 'capability'  => 'manage_options',
		 * 'menu_slug'   => $this->parent::TOKEN . '_Settings',
		 * 'function'    => [$this, 'settingsPage'],
		 * 'icon_url'    => '',
		 * 'position'    => null,
		 *
		 */
		return apply_filters('tp_menu_settings', $settings);
	}

	/**
	 * Container for settings page arguments
	 *
	 * @param ?array $settings Settings array.
	 *
	 * @return array
	 */
	public function configureSettings(?array $settings = []): array
	{
		return $settings;
	}

	/**
	 * Add settings link to plugin list table
	 *
	 * @param array $links Existing links.
	 *
	 * @return array        Modified links.
	 */
	public function addSettingsLink(array $links): array
	{
		$settings_link = '<a href="options-general.php?page=' . $this->parent::TOKEN . '_Settings">' . __(
				'Settings',
				'TouchPoint-WP'
			) . '</a>';
		$links[]       = $settings_link;

		return $links;
	}

	/**
	 * @param string $what The field to get a value for
	 *
	 * @return string|false  The value, if set.  False if not set.
	 * @api
	 */
	public function __get(string $what)
	{
		return $this->get($what);
	}

	/**
	 * Returns the setting, including default values.  Returns false if the value is undefined.
	 *
	 * @param string $what
	 *
	 * @return false|string|array
	 */
	public function get(string $what): mixed
	{
		$v = $this->getWithoutDefault($what);

		$meta = $this->getFieldMeta($what); // $meta can be null if option isn't in settings (e.g. cached meta fields)

		if ($v === self::UNDEFINED_PLACEHOLDER && $meta !== null) {
			$v = $this->getDefaultValueForSetting($what, $meta);
		}
		if ($v === self::UNDEFINED_PLACEHOLDER && $meta === null && array_key_exists($what, self::DEFAULTS_WITHOUT_FIELD)) {
			$v = self::DEFAULTS_WITHOUT_FIELD[$what];
		}
		if ($v === self::UNDEFINED_PLACEHOLDER) {
			$v = false;
		} else {
			if (isset($meta['type'])) {
				switch ($meta['type']) {
					case "number":
						$v = intval($v);
				}
			} elseif ($meta === null && is_int(self::DEFAULTS_WITHOUT_FIELD[$what] ?? null)) {
				// Without the field, there's no type to say the setting is a number.
				$v = intval($v);
			}
		}

		return $v;
	}

	/**
	 * @param string $what The field to get a value for
	 * @param mixed  $default Default value to use.  Defaults to UNDEFINED_PLACEHOLDER
	 *
	 * @return mixed  The value, if set.  UNDEFINED_PLACEHOLDER if not set.
	 */
	protected function getWithoutDefault(string $what, mixed $default = self::UNDEFINED_PLACEHOLDER): mixed
	{
		$opt = get_option(TouchPointWP::SETTINGS_PREFIX . $what, $default); // TODO MULTI

		if ($opt === '') {
			return self::UNDEFINED_PLACEHOLDER;
		}

		return $opt;
	}

	/**
	 * @param string $what
	 * @param mixed  $value
	 * @param ?bool  $autoload
	 *
	 * @return bool
	 */
	public function set(string $what, mixed $value, ?bool $autoload = null): bool
	{
		if ($autoload === null) {
			$autoload = $this->settingShouldBeAutoLoaded($what);
		}
		return update_option(TouchPointWP::SETTINGS_PREFIX . $what, $value, $autoload); // TODO MULTI
	}


	/**
	 * Migrate settings from version to version.  This may be called even when a migration isn't necessary.
	 */
	public function migrate(): void
	{
		global $wpdb;

		try {
			$this->updateDeployedScripts();
		} catch (TouchPointWP_Exception $e) {
			if (is_admin()) {
				TouchPointWP_AdminAPI::showError($e->getMessage());
			}
		}

		// 0.2.1 -- Meeting Grouping is set by Involvement Type.  Existing sites that had collections from the previous
		// behavior keep it until it's changed; new sites, and existing sites that didn't have any, start with Clusters.
		// LEGACY-GROUPING: The detection is in Meeting_GroupingSettings::defaultsForExistingSite(), and goes when the
		// previous behavior is retired.
		if ($this->getWithoutDefault('mc_grouping_json') === self::UNDEFINED_PLACEHOLDER) {
			$isNewSite = $this->getWithoutDefault('version') === self::UNDEFINED_PLACEHOLDER;
			$grouping  = $isNewSite ? Meeting_GroupingSettings::defaultsForNewSite() : Meeting_GroupingSettings::toObject();
			$this->set('mc_grouping_json', json_encode($grouping), false);
		}

		// 0.0.97 -- Remove the old Genders meta
		delete_option(TouchPointWP::SETTINGS_PREFIX . 'meta_genders');

		// 0.0.95 -- Make sure the TpWp user exists
		try {
			TouchPointWP::instance()->validateThatTpWpUserExists();
		} catch (TouchPointWP_WPError) {}

		// 0.0.4 to 0.0.5 -- Merging Small Groups and Courses Components into a single Involvement Component
		$sgEnabled = $this->getWithoutDefault('enable_small_groups') === "on";
		$csEnabled = $this->getWithoutDefault('enable_courses') === "on";
		if ($sgEnabled || $csEnabled) {
			$this->set('enable_involvements', 'on');

			$invSettings = [];

			// Migrate Smallgroup settings
			if ($sgEnabled) {
				$settings      = [
					'nameSingular' => $this->get('sg_name_singular'),
					'namePlural'   => $this->get('sg_name_plural'),
					'slug'         => $this->get('sg_slug'),
					'importDivs'   => $this->get('sg_divisions'),
					'useGeo'       => true,
					'leaderTypes'  => $this->get('sg_leader_types'),
					'hostTypes'    => $this->get('sg_host_types'),
					'filters'      => $this->get('sg_filter_defaults'),
					'postType'     => "smallgroup"
				];
				$invSettings[] = (object)$settings;
			}

			// Migrate Course settings
			if ($csEnabled) {
				$settings      = [
					'nameSingular' => $this->get('cs_name_singular'),
					'namePlural'   => $this->get('cs_name_plural'),
					'slug'         => $this->get('cs_slug'),
					'importDivs'   => $this->get('cs_divisions'),
					'useGeo'       => false,
					'leaderTypes'  => $this->get('cs_leader_types'),
					'hostTypes'    => [],
					'filters'      => $this->get('cs_filter_defaults'),
					'postType'     => "course"
				];
				$invSettings[] = (object)$settings;
			}

			// Save Smallgroup & Course settings
			$this->set('inv_json', json_encode($invSettings), true);

			// Remove the old settings
			foreach (wp_load_alloptions() as $option => $value) {
				if (str_starts_with($option, TouchPointWP::SETTINGS_PREFIX . 'sg_') ||
				    str_starts_with($option, TouchPointWP::SETTINGS_PREFIX . 'cs_')) {
					delete_option($option); // TODO MULTI
				}
			}

			delete_option(TouchPointWP::SETTINGS_PREFIX . 'enable_courses');
			delete_option(TouchPointWP::SETTINGS_PREFIX . 'enable_small_groups');
		}

		// Remove former smallgroup cron hook.  New cron is scheduled elsewhere.
		if (wp_next_scheduled(TouchPointWP::HOOK_PREFIX . "sg_cron_hook")) {
			wp_clear_scheduled_hook(TouchPointWP::HOOK_PREFIX . "sg_cron_hook");
		}

		// Replace SgNearby shortcode with newer Inv-Nearby
		$oldShortcode = "[" . TouchPointWP::SHORTCODE_PREFIX . "SgNearby";
		$newShortcode = "[" . Involvement::SHORTCODE_NEARBY;
		if ($sgEnabled) {
			$newShortcode .= " type=smallgroup";
		}
		/** @noinspection SqlResolve */
		$wpdb->query("
			UPDATE $wpdb->posts
			SET post_content = REPLACE(post_content, '$oldShortcode', '$newShortcode') 
			WHERE post_content LIKE '%$oldShortcode%'
		");

		// 0.0.19 - Rebuilding Authentication
		// Remove settings no longer relevant
		delete_option(TouchPointWP::SETTINGS_PREFIX . 'api_secret_key');
		delete_option(TouchPointWP::SETTINGS_PREFIX . 'auth_background');

		// 0.0.23 - Changing Involvement Schedule meta structure
		$metaKeys = [
			TouchPointWP::HOOK_PREFIX . "meetingSchedule",
			TouchPointWP::HOOK_PREFIX . "nextMeeting"
		];
		foreach ($metaKeys as $k) {
			/** @noinspection SqlResolve */
			$wpdb->query("DELETE FROM $wpdb->postmeta WHERE meta_key = '$k'");
		}

		// 0.0.24 - Removing old options (#110)
		delete_option('tp_copy-app-endpoint-address');
		delete_option('tp_sg_cron_last_run');

		// 0.0.25 - Involvement Leaders are now Users and Involvement Images
		delete_post_meta_by_key('tp_leaders');
		delete_post_meta_by_key('tp_imageUrl');

		// 0.0.25 - Adjust to lower case of plugin main file
		$activePlugins = get_option('active_plugins');
		$new           = "touchpoint-wp/touchpoint-wp.php";
		/** @noinspection SpellCheckingInspection */
		if (($k = array_search($new, array_map('strtolower', $activePlugins))) !== false) {
			if ($activePlugins[$k] !== $new) {
				$activePlugins[$k] = $new;
				update_option('active_plugins', $activePlugins);
			}
		}
		if (file_exists("../../touchpoint-wp/TouchPoint-WP.php") && !file_exists("../../touchpoint-wp/touchpoint-wp.php")) {
			rename("../../touchpoint-wp/TouchPoint-WP.php", "../../touchpoint-wp/touchpoint-wp.php");
		}

		// 0.0.31 - Add lookup IDs to ResCodes
		// 0.0.90 - Cleanup possible duplicate terms
		Taxonomies::$forceTermLookupIdUpdate = true;

		// 0.0.90 - Remove an option that was only briefly used.
		delete_option(TouchPointWP::SETTINGS_PREFIX . 'mc_cron_last_run');

		// 0.0.94 - Cleanup old IP Geo data
		$tableName = $wpdb->base_prefix . TouchPointWP::TABLE_IP_GEO;
		$years = TouchPointWP::TTL_IP_GEO;
		$wpdb->query("DELETE FROM $tableName WHERE `updatedDT` < NOW() - INTERVAL $years YEAR OR `data` LIKE '%error\": true%';");

		// 0.0.95 - Remove never-really-used option for deletion handling
		delete_option('tp_mc_deletion_method');

		// 0.0.96 - Remove old API key settings -- all options that start with tp_api_key
		/** @noinspection SqlResolve */
		$wpdb->query("DELETE FROM $wpdb->options WHERE option_name LIKE 'tp_api_key%'");

		// Update version string
		$this->set('version', TouchPointWP::VERSION);
	}

	/**
	 * Generate new scripts and deploy to TouchPoint.
	 *
	 * @return void
	 * @throws TouchPointWP_Exception
	 */
	public function updateDeployedScripts(): void
	{
		$scripts = ["WebApi"];

		$scriptContent = TouchPointWP::instance()->admin()->generatePython(false, $scripts);
		$data          = TouchPointWP::instance()->api->pyPost('updateScripts', $scriptContent, 60);
		$updates       = $data->scriptsUpdated ?? 0;

		if (count($scriptContent) !== $updates) {
			throw new TouchPointWP_Exception(__("Script Update Failed", "TouchPoint-WP"), 170004);
		}
	}

	/**
	 * Register plugin settings
	 *
	 * @return void
	 */
	public function registerSettings(): void
	{
		$currentSection = 'basic'; // basic is the default.
		if (isset($_POST['tab']) && $_POST['tab']) {
			$currentSection = $_POST['tab'];
		} elseif (isset($_GET['tab']) && $_GET['tab']) {
			$currentSection = $_GET['tab'];
		}

		$this->settings = $this->settingsFields(true, $currentSection);
		foreach ($this->settings as $section => $data) {
			// Check posted/selected tab.
			if ($currentSection !== $section) {
				continue;
			}

			// Add section to page.
			add_settings_section(
				$section,
				$data['title'],
				[$this, 'settings_section'],
				$this->parent::TOKEN . '_Settings'
			);

			foreach ($data['fields'] as $field) {
				// Validation callback for field.
				$args = [];
				if (isset($field['callback'])) {
					$args['sanitize_callback'] = $field['callback'];
				}

				// Register field.  Don't save a value for instruction types.
				if ($field['type'] == 'instructions') {
					$args['sanitize_callback'] = fn($new) => null;
				}

				if ($field['type'] == 'number' && !isset($args['sanitize_callback'])) {
					$args['sanitize_callback'] = function($new) {
						$new = intval($new);
						if (isset($field['min'])) {
							$new = max($new, $field['min']);
						}
						if (isset($field['max'])) {
							$new = min($new, $field['max']);
						}
						return $new;
					};
				}

				$option_name = TouchPointWP::SETTINGS_PREFIX . $field['id'];
				register_setting($this->parent::TOKEN . '_Settings', $option_name, $args);

				// Add field to page.
				add_settings_field(
					$field['id'],
					$field['label'],
					[$this->parent->admin(), 'displayField'],
					$this->parent::TOKEN . '_Settings',
					$section,
					[
						'field'     => $field,
						'prefix'    => TouchPointWP::SETTINGS_PREFIX,
						'label_for' => $field['id']
					]
				);
			}
		}
	}

	/**
	 * Gets the default value for a setting field, if one exists.  Otherwise, the UNDEFINED_PLACEHOLDER is returned.
	 *
	 * @param string $id
	 * @param array  $meta
	 *
	 * @return mixed
	 */
	protected function getDefaultValueForSetting(string $id, array $meta): mixed
	{
		if (substr($id, 0, 7) === "enable") {
			// Prevents settings content from needing to be generated for these settings.
			return '';
		}

		if (array_key_exists('default', $meta)) {
			return $meta['default'];
		}

		return self::UNDEFINED_PLACEHOLDER;
	}

	/**
	 * Settings section.
	 *
	 * @param array $section Array of section ids.
	 *
	 * @return void
	 */
	public function settings_section(array $section): void
	{
		$html = '<p> ' . $this->settings[$section['id']]['description'] . '</p>' . "\n";
		echo $html;
	}

	/**
	 * Load settings page content.
	 *
	 * @return void
	 */
	public function settingsPage(): void
	{
		// Build page HTML.
		$html = '<div class="wrap" id="' . $this->parent::TOKEN . '_Settings">' . "\n";
		$html .= '<h2>' . __('TouchPoint-WP Settings', 'TouchPoint-WP') . '</h2>' . "\n";

		$tab = '';

		if (isset($_GET['tab']) && $_GET['tab']) {
			$tab .= $_GET['tab'];
		}

		// Show page tabs.
		if (count($this->settings) > 1) {
			$html .= '<h2 class="nav-tab-wrapper">' . "\n";

			$c = 0;
			foreach ($this->settings as $section => $data) {
				// Set tab class.
				$class = 'nav-tab';
				if ( ! isset($_GET['tab']) && 0 === $c) {
					$class .= ' nav-tab-active';
				} elseif (isset($_GET['tab']) && $section == $_GET['tab']) {
					$class .= ' nav-tab-active';
				}

				// Set tab link.
				$tab_link = add_query_arg(array('tab' => $section));
				if (isset($_GET['settings-updated'])) {
					$tab_link = remove_query_arg('settings-updated', $tab_link);
				}

				// Output tab.
				$html .= '<a href="' . $tab_link . '" class="' . esc_attr($class) . '">' . esc_html(
						$data['title']
					) . '</a>' . "\n";

				++$c;
			}

			$html .= '</h2>' . "\n";
		}

		/** @noinspection HtmlUnknownTarget */
		$html .= '<form method="post" action="options.php" enctype="multipart/form-data">' . "\n";

		// Get settings fields.
		ob_start();
		settings_fields($this->parent::TOKEN . '_Settings');
		do_settings_sections($this->parent::TOKEN . '_Settings');
		$html .= ob_get_clean();

		$html .= '<p class="submit">' . "\n";
		$html .= '<input type="hidden" name="tab" value="' . esc_attr($tab) . '" />' . "\n";
		$html .= '<input type="submit" name="Submit" class="button-primary" value="' . esc_attr(
				__('Save Settings', 'TouchPoint-WP')
			) . '" />' . "\n";
		$html .= '</p>' . "\n";
		$html .= '</form>' . "\n";
		$html .= '</div>' . "\n";

		echo $html;
	}

	/**
	 * Validator for Secret settings, like API keys.  If a new value is not provided, the old value is kept intact.
	 *
	 * @param string $new
	 * @param string $field
	 *
	 * @return string
	 */
	protected function validation_secret(string $new, string $field): string
	{
		if ($new === '') { // If there is no value, submit the already-saved one.
			return $this->$field;
		}

		return $new;
	}

	/**
	 * Slug validator.  Also, (more importantly) tells WP that it needs to flush rewrite rules.
	 *
	 * @param mixed  $new The new value.
	 * @param string $field The name of the setting.  Used to determine if the setting is actually changed.
	 *
	 * @return string
	 */
	protected function validation_slug(mixed $new, string $field): string
	{
		if ($new != $this->$field) { // only validate the field if it's changing.
			$new = $this->validation_lowercase($new);
			$new = preg_replace("[^a-z/]", '', $new);

			// since any slug change is probably going to need this...
			$this->parent->queueFlushRewriteRules();
		}

		return $new;
	}


	/**
	 * Validate that selected post types are actually post types that exist.
	 *
	 * @param ?array $new The new value.
	 *
	 * @return string[]
	 */
	protected function validation_postTypes(?array $new): array
	{
		$types = array_keys(Utilities::getRegisteredPostTypesAsKVArray());
		$r = [];
		$new ??= [];
		sort($new);
		foreach ($new as $t) {
			if (in_array($t, $types)) {
				$r[] = $t;
			}
		}
		return $r;
	}

	/**
	 * Force a value to lowercase; used as a validator
	 *
	 * @param string $data Mixed case string
	 *
	 * @return string lower-case string
	 */
	public function validation_lowercase(string $data): string
	{
		return strtolower($data);
	}

	/**
	 * If a setting is changed that impacts the scripts, update the scripts.
	 *
	 * @param mixed  $new the new value, which could be anything
	 * @param string $field The name of the field that's getting updated
	 *
	 * @return mixed lower-case string
	 */
	protected function validation_updateScriptsIfChanged(mixed $new, string $field): mixed
	{
		if ($new !== $this->$field) {
			TouchPointWP::queueUpdateDeployedScripts();
		}

		return $new;
	}

	/**
	 * If a setting is changed that impacts the PATs, invalidate the existing PAT.
	 *
	 * @param mixed  $new the new value, which could be anything
	 * @param string $field The name of the field that's getting updated
	 *
	 * @return mixed lower-case string
	 */
	protected function validation_invalidatePATIfChanged(mixed $new, string $field): mixed
	{
		if ($new !== $this->$field) {
			$api = TouchPointWP::instance()->api;
			$api->invalidatePAT();

			// The new values aren't saved yet, and the form saves them one at a time, so get the new token at the end of
			// the request.  WordPress runs it once however many of these settings changed.
			add_action('shutdown', [$api, 'renewPAT']);
		}

		return $new;
	}

	/**
	 * Cloning is forbidden.
	 *
	 * @since 0.0.37 Added
	 */
	public function __clone()
	{
		_doing_it_wrong(
			__FUNCTION__,
			esc_html(__('Cloning TouchPointWP Settings is forbidden.')),
			esc_attr($this->parent::VERSION)
		);
	}

	/**
	 * Unserializing instances of this class is forbidden.
	 *
	 * @since 0.0.37 Added
	 */
	public function __wakeup()
	{
		_doing_it_wrong(
			__FUNCTION__,
			esc_html(__('Unserializing instances of TouchPointWP Settings is forbidden.')),
			esc_attr($this->parent::VERSION)
		);
	}

}