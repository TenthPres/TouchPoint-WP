<?php
/**
 * @package TouchPointWP
 */

namespace tp\TouchPointWP;

use Exception;
use TypeError;

if ( ! defined('ABSPATH')) {
	exit(1);
}

/**
 * Contains the settings for a single Involvement Post Type.  This is instantiated as an array of these objects.
 *
 * @property-read string   $nameSingular
 * @property-read string   $namePlural
 * @property-read string   $slug
 * @property-read string[] $importDivs
 * @property-read string[] $importCampuses
 * @property-read bool     $useImages
 * @property-read bool     $useGeo
 * @property-read bool     $hierarchical
 * @property-read bool     $importMeetings  Whether all of the type's meetings are imported.  This is always false while the
 *                                        Meeting Calendar is off, whatever was saved.
 * @property-read string   $meetingGroupingMethod
 * @property-read string   $groupBy
 * @property-read string[] $excludeIf
 * @property-read string[] $leaderTypes
 * @property-read string[] $hostTypes
 * @property-read string[] $filters
 * @property-read string   $taskOwner
 * @property-read int[]    $contactKeywords
 * @property-read int[]    $joinKeywords
 * @property-read string   $postType
 * @api
 */
class Involvement_PostTypeSettings
{
	protected static ?array $settings = null;

	// IMPORTANT: when adding new settings, they MUST have a default defined here, since they won't exist in the JSON yet.

	protected string $nameSingular;
	protected string $namePlural;
	protected string $slug;
	protected array $importDivs = [];
	protected array $importCampuses = [];
	protected bool $useImages = false;
	protected bool $useGeo = false;
	protected bool $hierarchical = false;
	protected bool $importMeetings = false;
	/**
	 * LEGACY-GROUPING: How the previous grouping behavior collects meetings: one of the Meeting::GROUP_ constants.
	 *
	 * @deprecated 0.2.1 Only used by the previous grouping behavior.  Remove it when that behavior is retired.
	 */
	protected string $meetingGroupingMethod = Meeting::GROUP_NONE;
	protected string $groupBy = "";
	protected array $excludeIf = [];
	protected array $leaderTypes = [];
	protected array $hostTypes = [];
	protected array $filters = [];
	protected string $taskOwner = ""; // PeopleID as a string
	protected array $contactKeywords = [];
	protected array $joinKeywords = [];
	protected ?string $postType = null;

	const POST_TYPE_PREFIX = "inv_";

	/**
	 * @return Involvement_PostTypeSettings[]
	 */
	final public static function &instance(): array
	{
		if (self::$settings === null) {
			// inv_json may be false (and decode to null) when the Involvements feature is not enabled.
			$json        = json_decode(TouchPointWP::instance()->settings->inv_json);
			$settingsArr = [];

			$calendarEnabled = TouchPointWP::instance()->settings->enable_meeting_cal === 'on';

			foreach ($json ?? [] as $o) {
				// Importing all of a type's meetings is part of the Meeting Calendar, and the setting for it is only
				// shown while the calendar is on.  A choice that was saved while the calendar was on is kept, so it
				// applies again if the calendar is turned back on, but it doesn't apply while the calendar is off.
				if ( ! $calendarEnabled) {
					$o->importMeetings = false;
				}

				$settingsArr[] = new Involvement_PostTypeSettings($o);
			}

			if ($calendarEnabled) {
				$settingsArr[] = Meeting::getTypeSettings();
			}

			/**
			 * Adjust Involvement Post Type Settings.  These settings define virtually all attributes of how a set of 
			 * Involvements is synced to WordPress.
			 *
			 * If you're using this filter, you will need to add your function VERY early (init with a low sequence
			 * number or earlier) because post types are registered early.
			 *
			 * @see Involvement_PostTypeSettings
			 *
			 * @since 0.0.90 Added
			 *
			 * @param Involvement_PostTypeSettings[] $settingsArr An array of the Post Type Settings objects.
			 */
			self::$settings = apply_filters("tp_get_involvement_type_settings", $settingsArr);
		}

		return self::$settings;
	}

	/**
	 * @param object $o
	 */
	public function __construct(object $o)
	{
		foreach ($o as $k => $v) {
			if (property_exists(self::class, $k)) {
				try {
					$this->$k = $v;
				} catch (TypeError $e) {  // See issue #90
					new TouchPointWP_Exception("Type Error", 170005, $e);
				}
			}
		}
	}

	/**
	 * Get a list of all division IDs that are being imported by all types.
	 *
	 * @return int[]
	 */
	public static function getAllDivs(): array
	{
		$r = [];
		foreach (self::instance() as $s) {
			$r = [...$r, ...$s->importDivs];
		}
		return array_unique($r);
	}

	/**
	 * Get the Post Type for use with WordPress functions
	 *
	 * @return string
	 */
	public function postTypeWithPrefix(): string
	{
		self::instance();

		return TouchPointWP::HOOK_PREFIX . $this->postType;
	}

	/**
	 * Get the Post Type without the hook prefix.
	 *
	 * @return string
	 */
	public function postTypeWithoutPrefix(): string
	{
		self::instance();

		return $this->postType;
	}

	/**
	 * Get a setting.  The settings listed in this class's @property-read tags are available this way.
	 *
	 * @param string $what The name of the setting.
	 *
	 * @return mixed The value of the setting, or Settings::UNDEFINED_PLACEHOLDER if there is no such setting.
	 *
	 * @api
	 */
	public function __get($what)
	{
		self::instance(); // ensures object has been instantiated.

		if (property_exists(self::class, $what)) {
			if ($what === "postType") {
				return $this->postTypeWithPrefix();
			}

			return $this->$what;
		}

		return Settings::UNDEFINED_PLACEHOLDER;
	}

	/**
	 * Gets an array of the postType strings.
	 *
	 * @return string[]
	 * @api
	 */
	final public static function getPostTypes(): array
	{
		$ret = [];
		foreach (self::instance() as $type) {
			if (isset($type->postType)) {
				$ret[] = $type->postTypeWithPrefix();
			}
		}

		return $ret;
	}

	/**
	 * Gets an array of the postType strings for post type that use Geo.
	 *
	 * @return string[]
	 */
	final public static function getPostTypesWithGeoEnabled(): array
	{
		$ret = [];
		foreach (self::instance() as $type) {
			if ($type->useGeo && isset($type->postType)) {
				$ret[] = $type->postTypeWithPrefix();
			}
		}

		return $ret;
	}

	/**
	 * Gets the Involvement Post Type Settings object for a given inv type.
	 *
	 * @param string $postType
	 *
	 * @return Involvement_PostTypeSettings|null
	 */
	public static function getForInvType(string $postType): ?Involvement_PostTypeSettings
	{
		$prefixLength = strlen(self::POST_TYPE_PREFIX);
		foreach (self::instance() as $type) {
			if ($type->postType === $postType ||
				$type->__get('postType') === $postType ||
				(
					substr($type->postType, 0, $prefixLength) === self::POST_TYPE_PREFIX &&
					substr($type->postType, $prefixLength) === $postType
				)
			) {
				return $type;
			}
		}

		return null;
	}

	/**
	 * @param string $new
	 *
	 * @return string
	 */
	public static function validateNewSettings(string $new): string
	{
		$postTypesSlugs  = [];
		$postTypeStrings = [];
		$new             = json_decode($new);

		$settings = TouchPointWP::instance()->settings;

		$old                = json_decode($settings->inv_json);
		$oldPostTypeStrings = [];
		foreach ($old as $type) {
			$oldPostTypeStrings[] = $type->postType;
		}

		// Validate (or forcibly replace) slugs
		foreach ($new as $type) {
			$first = true;
			$lower = preg_replace('/[^\w\/]+/', '-', strtolower($type->slug));
			if ($lower !== $type->slug) { // force slug to be lowercase
				$type->slug = $lower;
				TouchPointWP::queueFlushRewriteRules();
			}
			$count = 1;
			while ( // all the conditions in which the post type will need to be regenerated.
			in_array($type->slug, $postTypesSlugs)
			) {
				$name = preg_replace('/[^\w\/]+/', '-', strtolower($type->namePlural));
				try {
					$type->slug = $name . ($first ? "" : "-" . bin2hex(random_bytes(1)));
				} catch (Exception) {
					$type->slug = $name . ($first ? "" : "-" . bin2hex($count++));
				}
				$first = false;
				TouchPointWP::queueFlushRewriteRules();
			}
			$postTypesSlugs[] = $type->slug;
		}

		// Generate new Post Type strings
		foreach ($new as $type) {
			$first = true;
			if ( ! isset($type->postType) || $type->postType === "") {
				$type->postType = null;
			}
			if ($type->postType !== null) {
				$lower = preg_replace('/[^\w\/]/', '', strtolower($type->postType));
				if ($lower !== $type->postType) { // force postType to be lowercase
					$type->postType = $lower;
					TouchPointWP::queueFlushRewriteRules();
				}
			}
			$count = 1;
			while ( // all the conditions in which the post type will need to be regenerated.
				$type->postType === null ||
				in_array($type->postType, $postTypeStrings) || // duplicate
				strlen($type->postType) > 17 ||
				(
					$type->postType !== "smallgroup" &&
					$type->postType !== "course" &&
					substr($type->postType, 0, 4) !== self::POST_TYPE_PREFIX
				)
			) {
				$slug = preg_replace('/\W+/', '', strtolower($type->slug));
				try {
					$type->postType = self::POST_TYPE_PREFIX . $slug . ($first ? "" : "_" . bin2hex(random_bytes(1)));
				} catch (Exception) {
					$type->postType = self::POST_TYPE_PREFIX . $slug . ($first ? "" : "_" . bin2hex($count++));
				}
				$first          = false;
				$type->postType = preg_replace('/\W+/', '_', $type->postType);
				$type->postType = substr($type->postType, 0, 17); // enforce limit of 20 chars (17 after tp_ prefix)
				TouchPointWP::queueFlushRewriteRules();
			}
			$postTypeStrings[] = $type->postType;
		}

		// Delete Posts from defunct types
		foreach ($oldPostTypeStrings as $typeString) {
			if (in_array($typeString, $postTypeStrings)) {
				continue;
			}
			/** @noinspection SpellCheckingInspection */
			$postsToRm = get_posts(['post_type' => TouchPointWP::HOOK_PREFIX . $typeString, 'numberposts' => -1]);
			foreach ($postsToRm as $p) {
				wp_delete_post($p->ID, true);
			}
		}

		// If there are new types, do some housekeeping.
		foreach ($postTypeStrings as $typeString) {
			if ( ! in_array($typeString, $oldPostTypeStrings)) {
				// There's something new here.
				$settings->set('inv_cron_last_run', 0);
				break;
			}
		}

		return json_encode($new);
	}

	/**
	 * Get the leader member types, as an array of ints
	 *
	 * @return int[]
	 */
	public function leaderTypeInts(): array
	{
		return Utilities::idArrayToIntArray($this->leaderTypes);
	}

	/**
	 * Get the host member types, as an array of ints.  Will be null if useGeo is false.
	 *
	 * @return ?int[]
	 */
	public function hostTypeInts(): ?array
	{
		if ( ! $this->useGeo) {
			return null;
		}

		return Utilities::idArrayToIntArray($this->hostTypes);
	}
}