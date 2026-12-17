<?php
/**
 * @package TouchPointWP
 */

namespace tp\TouchPointWP;

if ( ! defined('ABSPATH')) {
	exit(1);
}

if ( ! TOUCHPOINT_COMPOSER_ENABLED) {
	require_once "Interfaces/api.php";
	require_once "extraValues.php";
	require_once "jsInstantiation.php";
	require_once "Interfaces/actionButtons.php";
	require_once "Interfaces/updatesViaCron.php";
	require_once "InvolvementMembership.php";
	require_once "Utilities.php";
	require_once "Utilities/Database.php";
	require_once "Utilities/PersonQuery.php";
}

use Exception;
use JsonSerializable;
use stdClass;
use tp\TouchPointWP\Interfaces\actionButtons;
use tp\TouchPointWP\Interfaces\api;
use tp\TouchPointWP\Interfaces\module;
use tp\TouchPointWP\Interfaces\updatesViaCron;
use tp\TouchPointWP\Utilities\Database;
use tp\TouchPointWP\Utilities\Http;
use tp\TouchPointWP\Utilities\PersonArray;
use tp\TouchPointWP\Utilities\PersonQuery;
use tp\TouchPointWP\Utilities\StringableArray;
use WP_Term;
use WP_User;

/**
 * The Person class connects a WordPress User with a TouchPoint Person.
 *
 * @property ?object       $picture       An object with the picture URLs and other metadata
 * @property-read int      familyId      The Family ID
 * @property-read int      peopleId      The People ID
 * @property-read ?WP_Term campus   The Campus taxonomy, if present
 * @property ?int          campus_term_id    The Campus term ID
 * @property-read ?WP_Term resCode  The ResCode taxonomy, if present
 * @property ?int          rescode_term_id   The ResCode term ID
 * @property ?int          genderId   The Gender ID (from TouchPoint)
 * @api
 */
class Person extends WP_User implements api, JsonSerializable, module, updatesViaCron, actionButtons
{
	use jsInstantiation;
	use extraValues;

	public const SHORTCODE_PEOPLE_LIST = TouchPointWP::SHORTCODE_PREFIX . "People";
	public const CRON_HOOK = TouchPointWP::HOOK_PREFIX . "person_cron_hook";
	public const BACKUP_USER_PREFIX = "touchpoint-";

	public const META_PEOPLEID = TouchPointWP::SETTINGS_PREFIX . 'peopleId';
	public const META_FAMILYID = TouchPointWP::SETTINGS_PREFIX . 'familyId';
	public const META_GENDERID = TouchPointWP::SETTINGS_PREFIX . 'genderId';
	public const META_CUSTOM_PREFIX = 'c_'; // setters and getters also insert standard setting prefix
	public const META_INV_MEMBER_PREFIX = TouchPointWP::SETTINGS_PREFIX . "inv_mem_";
	public const META_INV_ATTEND_PREFIX = TouchPointWP::SETTINGS_PREFIX . "inv_att_";
	public const META_INV_DESC_PREFIX = TouchPointWP::SETTINGS_PREFIX . "inv_desc_";

	public const META_PEOPLE_EV_PREFIX = TouchPointWP::SETTINGS_PREFIX . "pev_";

	private static bool $_isLoaded = false;
	private static bool $_indexingMode = false;
	private static array $_indexingQueries;
	private static array $_instances = [];

	private static array $_peopleWhoNeedWpIdUpdatedInTouchPoint = [];

	/**
	 * @var int The person's PeopleId in TouchPoint.
	 * @api
	 */
	public int $peopleId;
	public int $familyId;

	protected ?WP_Term $_campus;
	private bool $_campusLoaded = false;
	protected ?WP_Term $_resCode;
	private bool $_resCodeLoaded = false;

	private array $_userFieldsToUpdate = [];
	private array $_userMetaToUpdate = [];
	private array $_meta = [];
	private array $_invs;
	private bool $_invsAllFetched = false;

	private static bool $_enqueueUsersForJsInstantiation = false;

	private const FIELDS_FOR_USER_UPDATE = [
		'user_pass',
		'user_login',
		'user_nicename',
		'user_url',
		'user_email',
		'display_name',
		'nickname',
		'first_name',
		'last_name',
		'description',
		'rich_editing',
		'syntax_highlighting',
		'comment_shortcuts',
		'admin_color',
		'use_ssl',
		'user_registered',
		'user_activation_key',
		'spam',
		'show_admin_bar_front',
//		'role', // Excluding prevents this from being set through __set
		'locale'
	];

	private const FIELDS_FOR_META = [
		'picture',
		'familyId',
		'campus_term_id',
		'rescode_term_id',
		'genderId'
	];


	/**
	 * @param int    $id  WordPress UserId
	 * @param string $name
	 * @param string $site_id
	 */
	protected function __construct($id = 0, $name = '', $site_id = '')
	{
		parent::__construct($id, $name, $site_id);

		$this->peopleId = intval($this->get(self::META_PEOPLEID));
		$this->familyId = intval($this->get(self::META_FAMILYID));

		// A user that doesn't exist has an ID of 0, and isn't remembered as the person for ID 0.
		if ($this->ID > 0) {
			self::$_instances[$this->ID] = $this;
		}
	}

	/**
	 * @param $queryResult
	 *
	 * @return Person|TouchPointWP_Exception If a WP User ID is not provided, this exception is returned.
	 */
	public static function fromQueryResult($queryResult): Person|TouchPointWP_Exception
	{
		if (is_numeric($queryResult)) {
			return new Person($queryResult);
		}

		if ( ! property_exists($queryResult, "ID")) {
			return new TouchPointWP_Exception(__("No WordPress User ID provided for initializing a person object.", "TouchPoint-WP"));
		}

		return new Person($queryResult->ID);
	}

	/**
	 * Get a person from a WordPress User ID
	 *
	 * @param $id int|array|object The WordPress user ID, or an object/array with an ID property representing that ID.
	 *
	 * @return Person|null The person, or null if no ID is provided, or if there's no user with that ID.
	 *
	 * @since 0.2.2 Changed to return null if the user doesn't exist, rather than a Person with no user.
	 */
	public static function fromId($id): ?Person
	{
		if (is_object($id)) {
			$id = $id->ID;
		}
		if (is_array($id)) {
			$id = $id['ID'];
		}

		if (empty($id)) {
			return null;
		}

		if (isset(self::$_instances[$id])) {
			return self::$_instances[$id];
		}

		$person = new Person($id);

		return $person->exists() ? $person : null;
	}

	/**
	 * Get a person from a TouchPoint PeopleID
	 *
	 * @param int $pid
	 *
	 * @return Person|null
	 */
	public static function fromPeopleId(int $pid): ?Person
	{
		$q = new PersonQuery(
			[
				'meta_key'     => self::META_PEOPLEID,
				'meta_value'   => $pid,
				'meta_compare' => '='
			]
		);
		if ($q->get_total() === 1) {
			return $q->get_first_result();
		}

		return null;
	}

	/**
	 * @param $field
	 * @param $value
	 *
	 * @return Person|null
	 */
	public static function from($field, $value): ?Person
	{
		$userdata = WP_User::get_data_by($field, $value);

		if ( ! $userdata) {
			return null;
		}

		return new Person($userdata);
	}

	/**
	 * Generic getter for fields and meta attributes.
	 *
	 * @param string $key
	 *
	 * @return int|mixed
	 */
	public function __get($key)
	{
		switch (strtolower($key)) {
			/** @noinspection SpellCheckingInspection */
			case "peopleid":
				return $this->peopleId;

			/** @noinspection SpellCheckingInspection */
			case "familyid":
				return $this->familyId;

			case "id":
				return $this->ID;

			/** @noinspection SpellCheckingInspection */
			case "goesby":
				return $this->first_name;

			case "lastname":
				return $this->last_name;

			case "campus":
				return $this->campus();

			/** @noinspection SpellCheckingInspection */
			case "rescode":
				return $this->resCode();
		}

		// Direct user fields
		if (in_array($key, self::FIELDS_FOR_USER_UPDATE)) {
			return parent::__get($key);
		}

		// standardized meta fields
		if (in_array($key, self::FIELDS_FOR_META)) {
			$v                 = parent::__get(TouchPointWP::SETTINGS_PREFIX . $key);
			$this->_meta[$key] = $v;

			return $v;
		}

		// Try a direct field, potentially from a different plugin.
		$v = parent::__get($key);
		if ($v !== '') {
			return $v;
		}

		// Custom meta through TouchPoint-WP
		$v = parent::__get(TouchPointWP::SETTINGS_PREFIX . self::META_CUSTOM_PREFIX . $key);
		if ($v === '') {
			$v = null;
		}
		$this->_meta[self::META_CUSTOM_PREFIX . $key] = $v;

		return $v;
	}

	/**
	 * Generic setter.  Does not get submitted to the database until
	 *
	 * @param string $key
	 * @param mixed  $value
	 */
	public function __set($key, $value)
	{
		switch (strtolower($key)) {
			/** @noinspection SpellCheckingInspection */
			case "peopleid":
				/** @noinspection SpellCheckingInspection */
			case "familyid":
			case "id":
				_doing_it_wrong(__FUNCTION__, "IDs can only be updated within the Person class.", TouchPointWP::VERSION);
				return;

			case "campus_term_id":
				$this->_campusLoaded = false;
				break;

			/** @noinspection SpellCheckingInspection */
			case "rescode_term_id":
				$this->_resCodeLoaded = false;
				break;
		}

		// If value isn't changed, don't update.
		if ($this->$key == $value) {
			return;
		}

		if (in_array($key, self::FIELDS_FOR_USER_UPDATE)) {
			parent::__set($key, $value);
			$this->_userFieldsToUpdate[] = $key;

			return;
		}

		// Standardized Meta fields
		if (in_array($key, self::FIELDS_FOR_META)) {
			$this->_meta[$key] = $value;
			parent::__set(TouchPointWP::SETTINGS_PREFIX . $key, $value);
			$this->_userMetaToUpdate[] = $key;

			return;
		}

		// Custom Meta fields
		$this->_meta[self::META_CUSTOM_PREFIX . $key] = $value;
		parent::__set(TouchPointWP::SETTINGS_PREFIX . self::META_CUSTOM_PREFIX . $key, $value);
		$this->_userMetaToUpdate[] = self::META_CUSTOM_PREFIX . $key;
	}

	/**
	 * @param int $peopleId Update the PeopleId Meta field if it's somehow missing.
	 *
	 * @return bool False if the update is not completed properly.  True if the value is unchanged or updated.
	 */
	protected function updatePeopleId(int $peopleId): bool
	{
		if ($peopleId === $this->peopleId) {
			return true;
		}

		$result = ! ! update_user_option($this->ID, self::META_PEOPLEID, $peopleId, true);

		$this->peopleId = $this->get(self::META_PEOPLEID);

		return $result;
	}

	/**
	 * @param int $familyId Update the familyId Meta field if it's somehow missing.
	 *
	 * @return bool False if the update is not completed properly.  True if the value is unchanged or updated.
	 */
	protected function updateFamilyId(int $familyId): bool
	{
		if ($familyId === $this->familyId) {
			return true;
		}

		$result = ! ! update_user_option($this->ID, self::META_FAMILYID, $familyId, true);

		$this->familyId = $this->get(self::META_FAMILYID);

		return $result;
	}

	/**
	 * Display a collection of People, such as a list of leaders
	 *
	 * @param array|string $params
	 * @param string       $content
	 *
	 * @return string
	 * @noinspection PhpUnusedParameterInspection
	 */
	public static function peopleListShortcode($params = [], string $content = ""): string
	{
		// standardize parameters
		if (is_string($params)) {
			$params = explode(",", $params);
		}
		$params = array_change_key_case($params);

		// set some defaults
		/** @noinspection SpellCheckingInspection */
		$params = shortcode_atts(
			[
				'class'         => 'people-list',
				'invid'         => null,
				'withsubgroups' => false,
				'btnclass'      => 'btn button',
				'context'       => '',
				'memtypes'      => '',
				'gender'        => ''
			],
			$params,
			self::SHORTCODE_PEOPLE_LIST
		);

		/** @noinspection SpellCheckingInspection */
		$params['withsubgroups'] = !!$params['withsubgroups'];

		/** @noinspection SpellCheckingInspection */
		$iid = intval($params['invid']);

		/** @noinspection SpellCheckingInspection */
		$memTypes = $params['memtypes'] ?? [];
		if (!is_array($memTypes)) {
			$memTypes = explode(',', trim($memTypes));
		}
		foreach ($memTypes as $i => $type) {
			$memTypes[$i] = intval(trim($type));
		}
		if (in_array("", $memTypes)) { // remove "" if exists
			$memTypes = array_diff($memTypes, [0]);
		}
		/** @var int[] $memTypes */

		// If there's no invId, try to get one from the Post
		if ($iid === 0) {
			$post = get_post();

			if (is_object($post)) {
				try {
					$inv = Involvement::fromPost($post);
					$iid = $inv->invId;
				} catch (TouchPointWP_Exception $e) {
					$iid = null;
				}
			}
		}

		// Sync involvement lists with server, if that's what's being attempted right now.  Don't need to return any content.
		if (self::$_indexingMode) {
			if ($iid === null) {
				return "";
			}
			if ( ! isset(self::$_indexingQueries['inv'][$iid])) {
				/** @noinspection SpellCheckingInspection */
				self::$_indexingQueries['inv'][$iid] = [
					'invId'          => $iid,
					'memTypes'       => [],
//					'subGroups' => null,
					'with_subGroups' => false // populated below
				];
			}

			// Handle memTypes, merging from any previously established.
			if (count($memTypes) > 0) {
				foreach ($memTypes as $type) {
					self::$_indexingQueries['inv'][$iid]['memTypes'][] = intval($type);
				}
			} else { // not provided, which means we need the default behavior, which is a 0.
				self::$_indexingQueries['inv'][$iid]['memTypes'][] = 0;
			}
			self::$_indexingQueries['inv'][$iid]['memTypes'] = array_unique(self::$_indexingQueries['inv'][$iid]['memTypes']);

			// handle subgroups, merging from previously established.
			/** @noinspection SpellCheckingInspection */
			self::$_indexingQueries['inv'][$iid]['with_subGroups'] =
				self::$_indexingQueries['inv'][$iid]['with_subGroups'] || $params['withsubgroups'];

			return "";
		}

		$WP_User_queryParams = [
			'meta_query' => ['relation' => 'AND'],

			// Sort by last name
			'meta_key'   => 'last_name',
			'orderby'    => 'meta_value',
			'order'      => 'ASC'
		];

		// If there is no invId at this point, this is an error.
		if ($iid === null) {
			return "<!-- Error: Can't create Involvement Actions because there is no clear involvement.  Define the InvId and make sure it's imported. -->";
		}

		// Member Type filtering

		if (count($memTypes) === 0 || in_array(0, $memTypes)) {
			// Leaders, Volunteers, Members: at10, at20, or at30.
			$WP_User_queryParams['meta_query'][] = [
				'key' => self::META_INV_ATTEND_PREFIX . $iid,
				'value' => ['at10', 'at20', 'at30'],
			];
		} else if (in_array("-1", $memTypes)) {
			// Leaders: at10
			$WP_User_queryParams['meta_query'][] = [
				'key' => self::META_INV_ATTEND_PREFIX . $iid,
				'value' => 'at10'
			];
		} else {
			// format types to append mt to front of each value
			$types = [];
			foreach ($memTypes as $type) {
				$types[] = "mt$type";
			}
			$WP_User_queryParams['meta_query'][] = [
				'key' => self::META_INV_MEMBER_PREFIX . $iid,
				'value' => $types
			];
		}

		// Gender Filtering

		$gender = $params['gender'] ?? null;
		if ($gender === '' || $gender === 0) {
			$gender = null;
		}
		if ($gender !== null) {
			$WP_User_queryParams['meta_query'][] = [
				'key' => self::META_GENDERID,
				'value' => intval($gender)
			];
		}

		// TODO DIR make sure involvement members have synced recently

		$q   = new PersonQuery($WP_User_queryParams);
		$out = "";

		$people   = $q->get_results();
		$btnClass = $params['btnclass'];
		$listClass = $params['class'];

		if (!str_contains(" $listClass ", ' person-list ')) {
			$listClass .= ' person-list';
		}

		if ($content === "") {
			$content = "<!-- " . __("No people to show.  This may be because the list hasn't synced yet, or because it is not configured correctly.") . " -->";
		}

		$loadedPart = get_template_part('person-list', 'person-list');
		if ($loadedPart === false) {
			TouchPointWP::enqueuePartialsStyle("person-list attribute");
			ob_start();
			require TouchPointWP::$dir . "/src/templates/parts/person-list.php";
			$out .= ob_get_clean();
		}
		// TODO DIR make sure this actually works with external partials.
		
		if (trim($out) === "") {
			return $content;
		}

		return $out;
	}

	/**
	 * Gets Involvement Memberships.  If an involvement ID is provided, the matching membership is provided or null if
	 * no membership exists.
	 *
	 * @return InvolvementMembership[]|InvolvementMembership
	 * @api
	 */
	public function getInvolvementMemberships(?int $iid = null)
	{
		$fetchAll = ($iid === null);
		$iid      = intval($iid);

		if (
			( ! $fetchAll && (
					! isset($this->_invs) || ! isset($this->_invs[$iid])
				)
			) || (
				$fetchAll && ! $this->_invsAllFetched
			)
		) {
			global $wpdb;
			$metaMemPrefix       = self::META_INV_MEMBER_PREFIX;
			$metaAttPrefix       = self::META_INV_ATTEND_PREFIX;
			$metaDescPrefix      = self::META_INV_DESC_PREFIX;
			$metaMemPrefixLength = strlen($metaMemPrefix) + 1;
			/** @noinspection SqlResolve */
			$sql = "SELECT SUBSTR(mt.meta_key, $metaMemPrefixLength) AS iid, mt.meta_value AS mt, at.meta_value as at, d.meta_value AS descr
                    FROM $wpdb->usermeta AS mt
                    LEFT JOIN $wpdb->usermeta AS at ON CONCAT('$metaAttPrefix', SUBSTR(mt.meta_key, $metaMemPrefixLength)) = at.meta_key AND at.user_id = $this->ID
                    LEFT JOIN $wpdb->usermeta AS d ON CONCAT('$metaDescPrefix', SUBSTR(mt.meta_key, $metaMemPrefixLength)) = d.meta_key AND d.user_id = $this->ID
                    WHERE mt.user_id = $this->ID";

			if ($fetchAll) {
				$sql .= " AND mt.meta_key LIKE '$metaMemPrefix%'";
			} else {
				$sql .= " AND mt.meta_key = '$metaMemPrefix$iid'";
			}

			$invMeta = $wpdb->get_results($sql);

			$this->_invs = [];

			foreach ($invMeta as $im) {
				$inv                   = new InvolvementMembership($this->peopleId, $im->iid);
				$inv->mt               = $im->mt;
				$inv->at               = $im->at;
				$inv->description      = $im->descr;
				$inv->person           = $this;
				$this->_invs[$im->iid] = $inv;
			}
		}
		if ($fetchAll) {
			return $this->_invs;
		} elseif (isset($this->_invs[$iid])) {
			return $this->_invs[$iid];
		} else {
			return null;
		}
	}

	/**
	 * @param array $args
	 *
	 * @return string|null
	 *
	 * @noinspection PhpUnused
	 */
	public function getPictureUrl(array $args = []): ?string
	{
		return self::getPictureForPerson($this, $args);
	}

	/**
	 * Get the address of a person's TouchPoint picture, at the size that fits the arguments.
	 *
	 * @param mixed  $idEmailUserOrPerson A WordPress user ID, a Person, an email address, or an object that WordPress
	 *                                    gives to avatar filters: a user, a comment (which is its user's), or a post
	 *                                    (which is its author's).
	 * @param ?array $args                'size', or 'width' and 'height', as used by get_avatar_url().
	 *
	 * @return string|null The address, or null if there isn't a person with a picture.
	 */
	public static function getPictureForPerson($idEmailUserOrPerson, ?array $args = []): ?string
	{
		$p = null;
		if (is_numeric($idEmailUserOrPerson)) {
			$p = Person::fromId($idEmailUserOrPerson);
		} elseif (is_object($idEmailUserOrPerson) && get_class($idEmailUserOrPerson) === self::class) {
			$p = $idEmailUserOrPerson;
		} elseif ($idEmailUserOrPerson instanceof \WP_Post) {
			// A post's ID is the post's, not a user's.  The person is its author.
			$p = Person::fromId($idEmailUserOrPerson->post_author);
		} elseif (is_object($idEmailUserOrPerson) && ! empty($idEmailUserOrPerson->user_id)) {
			$p = Person::fromId($idEmailUserOrPerson->user_id);
		} elseif (is_object($idEmailUserOrPerson) && ! empty($idEmailUserOrPerson->ID)) {
			$p = Person::fromId($idEmailUserOrPerson->ID);
		} elseif (is_string($idEmailUserOrPerson)) {
			$p = Person::from('email', $idEmailUserOrPerson);
		}

		if ($p === null) {
			return null;
		}

		$pictureData = $p->picture;

		if ( ! is_object($pictureData)) {
			return null;
		}

		if ( ! is_array($args) || ( ! isset($args['height']) || ! isset($args['width'])) && ! isset($args['size'])) {
			return $pictureData->large;
		}
		$h = max($args['size'] ?? 0, $args['height'] ?? 0);
		$w = max($args['size'] ?? 0, $args['width'] ?? 0);

		if ($w <= 50 && $h <= 50) {
			return $pictureData->thumb;
		}

		if ($w <= 120 && $h <= 120) {
			return $pictureData->small;
		}

		if ($w <= 320 && $h <= 400) {
			return $pictureData->medium;
		}

		return $pictureData->large;
	}

	/**
	 * Make the address of an avatar follow the site's "Show Avatars" setting.  WordPress only checks that setting in
	 * get_avatar(), not in get_avatar_url(), so without this, turning avatars off would still leave Gravatar addresses
	 * for code that uses get_avatar_url(), such as People Lists.
	 *
	 * This is on the `get_avatar_url` filter at the lowest priority, so it runs before every other filter, and the only
	 * thing it discards is the Gravatar address that WordPress made.  Any filter, including pictureFilter() (which
	 * provides TouchPoint pictures), can still provide an address after it.
	 *
	 * @param string|mixed $url The address of the avatar that WordPress chose, such as a Gravatar.
	 *
	 * @return string|mixed|false The address, or false (no avatar) if "Show Avatars" is off.
	 *
	 * @since 0.2.2 Added
	 */
	public static function showAvatarsFilter($url)
	{
		return get_option('show_avatars') ? $url : false;
	}

	/**
	 * @param string|mixed $url The URL of the avatar that WordPress chose, such as a Gravatar.  Type is not guaranteed.
	 * @param mixed        $idEmailOrObject The person for whom to retrieve. Accepts a user_id, gravatar md5 hash, user
	 *     email, WP_User object, WP_Post object, or WP_Comment object.
	 * @param array|mixed  $args Arguments passed to get_avatar_data(…), after processing.  Type is not guaranteed.
	 *
	 * @return string|mixed The address of the person's TouchPoint picture.  If there isn't one, the $url it was given,
	 *                      unchanged.
	 *
	 * This is on the `get_avatar_url` filter at the default priority, 10, so other plugins can choose whether to come
	 * before or after it:
	 * - At a higher number (such as 20), a plugin runs after this, and has the last word, even for people who have a
	 *   TouchPoint picture.
	 * - At a lower number (such as 5), a plugin runs before this.  Its address is kept for people who don't have a
	 *   TouchPoint picture, and is replaced by the TouchPoint picture for people who do.
	 *
	 * Plugins that provide avatars with the `pre_get_avatar_data` filter, which WordPress uses before it gets to
	 * `get_avatar_url`, are not affected by this.
	 *
	 * @since 0.2.2 Changed to return the $url it's given if there's no TouchPoint picture.  It returned null, which
	 *              removed the avatar of everyone who didn't have a picture in TouchPoint, including any that a plugin
	 *              that ran before this had provided.
	 */
	public static function pictureFilter($url, $idEmailOrObject, $args = []): mixed
	{
		return self::getPictureForPerson($idEmailOrObject, is_array($args) ? $args : []) ?? $url;
	}

	/**
	 * Controls the list of Contact Methods visible on the wp-admin/user-edit view.  Allows admins to add/edit
	 * TouchPoint People IDs. Array is keyed on the Meta name.
	 *
	 * @param $methods string[] Methods available before this filter.
	 *
	 * @return string[] Methods available after this filter.
	 */
	public static function userContactMethods(array $methods): array
	{
		if (TouchPointWP::currentUserIsAdmin()) {
			$methods[self::META_PEOPLEID] = __("TouchPoint People ID", "TouchPoint-WP");
		}

		return $methods;
	}

	/**
	 * Run the updating cron task.  Fail quietly to not disturb the visitor experience if using WP default cron
	 * handling.
	 *
	 * @return void
	 */
	public static function updateCron(): void
	{
		try {
			self::updateFromTouchPoint();
		} catch (Exception) {
		}
	}

	/**
	 * Updates the data for all People Lists in the site.
	 *
	 * @param bool $verbose Whether to print debugging info.
	 *
	 * @return false|int False on failure, or the number of people that were updated or deleted.
	 * @throws TouchPointWP_Exception
	 */
	protected static function updateFromTouchPoint(bool $verbose = false): bool|int
	{
		global $wpdb;

		self::$_indexingQueries            = TouchPointWP::newQueryObject();
		self::$_indexingQueries['context'] = "users";

		$pidMeta     = self::META_PEOPLEID;
		$queryNeeded = false;

		$verbose &= TouchPointWP::currentUserIsAdmin();

		// Existing Users
		/** @noinspection SqlResolve */
		$sql                           = "SELECT meta_value FROM $wpdb->usermeta WHERE meta_key = '$pidMeta' AND meta_value <> '' AND meta_value IS NOT NULL";
		self::$_indexingQueries['pid'] = $wpdb->get_col($sql);
		if (count(self::$_indexingQueries['pid']) > 0) {
			$queryNeeded = true;
		}

		// Find People Lists in post content and add their involvements to the query.
		if (TouchPointWP::instance()->settings->enable_people_lists) {
			$posts = Database::getPostContentWithShortcode(self::SHORTCODE_PEOPLE_LIST);

			global $post;
			$originalPost = $post;

			self::$_indexingMode = true;
			foreach ($posts as $postI) {
				if (!is_object($postI)) {
					continue;
				}
				if (!property_exists($postI, 'post_content')) {
					continue;
				}

				$post = $postI;
				set_time_limit(10);
				apply_shortcodes($postI->post_content);
			}
			self::$_indexingMode = false;

			$post = $originalPost;
		}

		// Add Involvement Leaders to the query.
		if (TouchPointWP::instance()->settings->enable_involvements) {
			foreach (Involvement_PostTypeSettings::instance() as $type) { // foreach Involvement Post Type...
				set_time_limit(10);

				// Get the InvIds for the Involvement Type's Posts
				$postType = $type->postTypeWithPrefix();
				$key      = TouchPointWP::INVOLVEMENT_META_KEY;
				global $wpdb;
				/** @noinspection SqlResolve */
				$sql = "SELECT pm.meta_value AS iid
                    FROM $wpdb->postmeta AS pm
                    JOIN $wpdb->posts as p ON pm.post_id = p.Id
                    WHERE p.post_type = '$postType' AND pm.meta_key = '$key'";

				foreach ($wpdb->get_col($sql) as $iid) {
					$iid = intval($iid);

					// merge the query with already-existing queries.
					if ( ! isset(self::$_indexingQueries['inv'][$iid])) {
						self::$_indexingQueries['inv'][$iid] = [
							'invId'          => $iid,
							'memTypes'       => $type->leaderTypeInts(),
//						   'subGroups' => null,
							'with_subGroups' => false
						];
					} elseif (is_array(self::$_indexingQueries['inv'][$iid]['memTypes'])) {
						$r = array_merge(
							self::$_indexingQueries['inv'][$iid]['memTypes'],
							$type->leaderTypeInts()
						);
						self::$_indexingQueries['inv'][$iid]['memTypes'] = array_unique($r);
					} elseif (self::$_indexingQueries['inv'][$iid]['memTypes'] !== null) {  // Unknown how to handle this merge.
						$e = new TouchPointWP_Exception("An Involvement ($iid) has been requested multiple times with mixed contexts.");
						if ($verbose) {
							echo $e;
						}
					}
				}
			}
		}

		if (count(self::$_indexingQueries['inv']) > 0) {
			$queryNeeded = true;
		}

		// Prevent sync from running if plugin hasn't been configured and there's nothing to sync yet.
		if ( ! $queryNeeded) {
			if ($verbose) {
				echo "Nothing to update";
			}

			return 0;
		}

		// List needed Extra Value fields.
		// People EVs:
		$pevFieldIds   = TouchPointWP::instance()->settings->people_ev_custom;
		$pevFieldIds[] = TouchPointWP::instance()->settings->people_ev_wpId . " | Int";
		if ( ! in_array(TouchPointWP::instance()->settings->people_ev_bio, $pevFieldIds)) {
			$pevFieldIds[] = TouchPointWP::instance()->settings->people_ev_bio;
		}
		self::$_indexingQueries['meta']['pev'] = TouchPointWP::instance()->getPersonEvFields($pevFieldIds);
		self::$_indexingQueries['context']     = 'peopleLists';

		$timeout = max((count(self::$_indexingQueries['pid']) / 2) + (count(self::$_indexingQueries['inv']) * 10) + 10, 50);
		$timeout = intval(round($timeout));

		// Submit to API
		$people = TouchPointWP::instance()->doPersonQuery(self::$_indexingQueries, $verbose, $timeout);

		TouchPointWP::instance()->setTpWpUserAsCurrent();

		set_time_limit(count($people->people) * 5 + 10); // a very generous time limit.

		// Parse the API results
		$allowCreation = TouchPointWP::instance()->settings->enable_people_lists === "on";
		$count         = self::updatePeopleFromApiData($people->people, $allowCreation, $verbose);

		if ($count !== 0) {
			TouchPointWP::instance()->settings->set('person_cron_last_run', time());
			if ($verbose) {
				echo "Success";
			}
		}

		TouchPointWP::instance()->unsetTpWpUserAsCurrent();

		return $count;
	}

	/**
	 * @param stdClass[] $people An array of objects from TouchPoint that each corresponds with a Person.
	 * @param bool       $allowCreation
	 * @param bool       $verbose
	 *
	 * @return int  False on failure.  Otherwise, the number of updates.
	 */
	protected static function updatePeopleFromApiData(array $people, bool $allowCreation, bool $verbose = false): int
	{
		$peopleUpdated = 0;

		foreach ($people as $pData) {
			$peopleUpdated += (self::updatePersonFromApiData($pData, $allowCreation, $verbose, true) !== null);

			set_time_limit(30);
		}
		set_time_limit(30);

		if (count(self::$_peopleWhoNeedWpIdUpdatedInTouchPoint) > 0) {
			self::updatePeopleWordPressIDs();
			TouchPointWP::instance()->updatePersonEvFields(); // force update to account for new WordPress IDs
		}

		return $peopleUpdated;
	}

	/**
	 * Deletes a user and optionally reassigns their posts to a different user. Does NOT re-map meta fields.
	 *
	 * Will NOT delete users who are WP admins, nor users who don't have a People ID (and therefore probably weren't
	 * imported through TouchPoint-WP)
	 *
	 * @param $userId   int WordPress ID of the user to delete
	 * @param $reassign ?int WordPress ID of the user to whom the deleted author's work should be assigned.
	 *
	 * @return bool
	 */
	protected static function deleteUser(int $userId, ?int $reassign = null): bool
	{
		if (user_can($userId, 'administrator')) {
			return false;
		}

		if (intval(get_user_meta($userId, self::META_PEOPLEID, true)) < 1) {
			return false;
		}

		require_once(ABSPATH . 'wp-admin/includes/user.php');

		return wp_delete_user($userId, $reassign);
	}

	/**
	 * Update a single person's information on WordPress, and WP User ID TouchPoint.
	 *
	 * @param mixed $pData
	 * @param bool  $allowCreation
	 * @param bool  $verbose
	 * @param bool  $deferTPUpdate
	 *
	 * @return ?Person The updated person, or null if no user was found/updated.
	 */
	public static function updatePersonFromApiData($pData, bool $allowCreation, bool $verbose = false, bool $deferTPUpdate = false): ?Person
	{
		$person                 = null;
		$updateWpIdInTouchPoint = true;

		// Find person by PeopleId
		if ($person === null) {
			$q = new PersonQuery(
				[
					'meta_key'     => self::META_PEOPLEID,
					'meta_value'   => $pData->PeopleId,
					'meta_compare' => '=',
					'orderby'      => 'ID'
				]
			);
			if ($q->get_total() > 0) {
				$person = $q->get_first_result();
				if ($q->get_total() > 1) {
					// Handle the error condition where there's more than one.  (#119)
					foreach ($q->get_results() as $p) {
						if ($p === $person) {
							continue;
						}
						$pid = $person->ID ?? null;
						self::deleteUser($p->ID, $pid);
					}
				}
			}
		}

		// Find person by WordPress ID, if provided.
		$wpId = null;
		if (isset($pData->PeopleEV)) {
			foreach ($pData->PeopleEV as $pev) {
				if ($pev->field === TouchPointWP::instance()->settings->people_ev_wpId && $pev->type === "Int") {
					if (intval($pev->value) !== 0) {
						$wpId = intval($pev->value);
					}
					break;
				}
			}
		}
		if ($wpId !== null) {
			$q = new PersonQuery(
				[
					'include' => [$wpId],
					'orderby' => 'ID'
				]
			);
			if ($q->get_total() > 0) { // Will only be 0 or 1, unless something has gone disastrously wrong.
				foreach ($q->get_results() as $p) {
					if ($p->peopleId === $pData->PeopleId) {
						// Person selected is actually the right person.
						$person                 = $p;
						$updateWpIdInTouchPoint = false;
						continue;
					}
					// Handle the error condition where there's more than one.  (#119)
					self::deleteUser($p->ID, $person->ID);
				}
			}
		}

		// Create new person
		if ($person === null && $allowCreation) {
			// Provision a new user, since we were unsuccessful in finding one.
			set_time_limit(60);
			$uid = wp_create_user(self::generateUserName($pData), Utilities::createGuid());
			// Email addresses are imported/updated later, which prevents notification emails.
			if (is_numeric($uid)) { // user was successfully generated.
				update_user_option($uid, 'created_by', 'TouchPoint-WP', true);
				$person = new Person($uid);
			}
		}

		// User doesn't exist. (despite potential creation)
		if ($person === null) {
			return null;
		}

		if ($updateWpIdInTouchPoint) {
			self::$_peopleWhoNeedWpIdUpdatedInTouchPoint[] = [
				'PeopleId' => $pData->PeopleId,
				'WpId'     => $person->ID
			];
		}

		// Make sure the PeopleId is correct, just in case.
		$person->updatePeopleId($pData->PeopleId);
		$person->updateFamilyId($pData->FamilyId);

		$person->first_name   = $pData->GoesBy;
		$person->last_name    = $pData->LastName;
		$person->display_name = $pData->DisplayName;
		$person->genderId     = $pData->GenderId;
		if (count($pData->Emails) > 0) {
			$person->user_email = $pData->Emails[0];
		} else {
			$person->user_email = null;
		}
		$person->picture = $pData->Picture;

		// resCodes and Campuses
		$person->rescode_term_id = Taxonomies::getTaxTermId(Taxonomies::TAX_RESCODE, $pData->ResCode);
		if (TouchPointWP::instance()->settings->enable_campuses !== "on") {
			$person->campus_term_id = null;
		} else {
			$person->campus_term_id = Taxonomies::getTaxTermId(Taxonomies::TAX_CAMPUS, $pData->CampusId);
		}

		// Deliberately do not update usernames or passwords, as those could be set by any number of places for any number of reasons.

		// Apply EV Types
		$pData->PeopleEV = ExtraValueHandler::jsonToDataTyped($pData->PeopleEV ?? (object)[]);

		// Apply Custom EVs
		$fields = TouchPointWP::instance()->getPersonEvFields(TouchPointWP::instance()->settings->people_ev_custom);
		foreach ($fields as $fld) {
			if (isset($pData->PeopleEV->{$fld->hash})) {
				$person->setExtraValueWP($fld->field, $pData->PeopleEV->{$fld->hash}->value);
			} else {
				$person->removeExtraValueWP($fld->field);
			}
		}
		unset($fields, $fld);

		// Apply Bio EV
		$bioField = TouchPointWP::instance()->settings->people_ev_bio;
		if ($bioField !== "") {
			if (isset($pData->PeopleEV->$bioField)) {
				update_user_meta($person->ID, 'description', $pData->PeopleEV->$bioField->value);
			} else {
				update_user_meta($person->ID, 'description', '');
			}
		}
		unset($bioField);

		// Removal of no-longer valid EV Fields happens within Cleanup::cleanupPersonEVs


		// Involvements!
		if (isset($pData->Inv)) {
			$currentInvs = $person->getInvolvementMemberships();
			$inv_del     = array_keys($currentInvs);
			$inv_updates = [];

			// Process diffs, as appropriate.
			foreach ($pData->Inv as $i) {
				if (($key = array_search($i->iid, $inv_del)) !== false) {
					unset($inv_del[$key]);
				}

				if ( ! isset($currentInvs[$i->iid])) {
					$inv_updates[self::META_INV_MEMBER_PREFIX . $i->iid] = $i->memType;
					$inv_updates[self::META_INV_ATTEND_PREFIX . $i->iid] = $i->attType;
					$inv_updates[self::META_INV_DESC_PREFIX . $i->iid]   = $i->descr;
					continue;
				}

				if ($currentInvs[$i->iid]->mt !== $i->memType) {
					$inv_updates[self::META_INV_MEMBER_PREFIX . $i->iid] = $i->memType;
				}
				if ($currentInvs[$i->iid]->at !== $i->attType) {
					$inv_updates[self::META_INV_ATTEND_PREFIX . $i->iid] = $i->attType;
				}

				$i->descr = $i->descr ?? "";
				$i->descr = explode("--Add comments", $i->descr, 2)[0];
				if (trim($i->descr) === '') {
					$i->descr = null;
				}
				if ($currentInvs[$i->iid]->description !== $i->descr) {
					$inv_updates[self::META_INV_DESC_PREFIX . $i->iid] = $i->descr;
				}
			}

			foreach ($inv_updates as $k => $v) {
				if ($v === null || trim($v) === '') { // don't waste space on blanks--especially descriptions.
					delete_user_option($person->ID, $k, true);
				} else {
					update_user_option($person->ID, $k, $v, true);
				}
			}
			foreach ($inv_del as $iid) {
				delete_user_option($person->ID, self::META_INV_MEMBER_PREFIX . $iid, true);
				delete_user_option($person->ID, self::META_INV_ATTEND_PREFIX . $iid, true);
				delete_user_option($person->ID, self::META_INV_DESC_PREFIX . $iid, true);
			}
		}

		// Submit update.
		$person->submitUpdate();

		if ( ! $deferTPUpdate) {
			self::updatePeopleWordPressIDs();
		}

		if ($verbose) {
			var_dump($pData);
			var_dump($person);
			echo "\n\n<hr />\n\n";
		}

		return $person;
	}

	/**
	 * Save any user updates back to the database.
	 */
	protected function submitUpdate(): void
	{
		if (count($this->_userFieldsToUpdate) > 0) {
			add_filter('send_password_change_email', '__return_false');
			add_filter('send_email_change_email', '__return_false');

			// Try an update.
			$fields = $this->fieldsForUpdate();
			$r      = wp_update_user($fields);

			// if email is in use by a different user, just skip updating the email.
			if (is_wp_error($r) && isset($r->errors['existing_user_email'])) {
				unset($fields->user_email);
				$r = wp_update_user($fields);
			}

			// If there are other errors, log them if appropriate.
			if (is_wp_error($r)) {
				new TouchPointWP_WPError($r);
			}

			remove_filter('send_password_change_email', '__return_false');
			remove_filter('send_email_change_email', '__return_false');
			$this->_userFieldsToUpdate = [];
		}

		foreach ($this->_userMetaToUpdate as $f) {
			update_user_option($this->ID, TouchPointWP::SETTINGS_PREFIX . $f, $this->_meta[$f], true);
		}
		$this->_userMetaToUpdate = [];
	}

	/**
	 * Send WordPress User IDs to WordPress for storage in an extra value
	 *
	 * @return void
	 */
	protected static function updatePeopleWordPressIDs()
	{
		if (count(self::$_peopleWhoNeedWpIdUpdatedInTouchPoint) < 1) {
			return;
		}
		try {
			TouchPointWP::instance()->api->pyPost('person_wpIds', [
				'people' => self::$_peopleWhoNeedWpIdUpdatedInTouchPoint,
				'evName' => TouchPointWP::instance()->settings->people_ev_wpId
			]);
			self::$_peopleWhoNeedWpIdUpdatedInTouchPoint = [];
		} catch (Exception) { // If it fails this time, it'll probably get fixed next time
		}
	}

	/**
	 * Get a term from the ID stored for a person.  The ID is empty if the person doesn't have one, and the term can be
	 * gone if it was deleted after the ID was stored.
	 *
	 * @param mixed  $termId   The stored term ID.  Null, an empty string, and 0 mean there isn't one.
	 * @param string $taxonomy
	 *
	 * @return WP_Term|null The term, or null if there isn't one.
	 */
	private static function termForId(mixed $termId, string $taxonomy): ?WP_Term
	{
		$termId = intval($termId);
		if ($termId < 1) {
			return null;
		}

		$term = WP_Term::get_instance($termId, $taxonomy);

		return $term instanceof WP_Term ? $term : null;
	}

	/**
	 * Get the WP_Term for the Campus taxonomy connected to this person.
	 *
	 * @return WP_Term|null  The term, or null of there isn't one.
	 */
	protected function campus(): ?WP_Term
	{
		if (TouchPointWP::instance()->settings->enable_campuses !== "on") {
			return null;
		}
		if ($this->_campusLoaded === false) {
			$this->_campus       = self::termForId($this->campus_term_id, Taxonomies::TAX_CAMPUS);
			$this->_campusLoaded = true;
		}

		return $this->_campus;
	}

	/**
	 * Get the WP_Term for the ResCode taxonomy connected to this person.
	 *
	 * @return WP_Term|null  The term, or null of there isn't one.
	 */
	protected function resCode(): ?WP_Term
	{
		if ($this->_resCodeLoaded === false) {
			$this->_resCode       = self::termForId($this->rescode_term_id, Taxonomies::TAX_RESCODE);
			$this->_resCodeLoaded = true;
		}

		return $this->_resCode;
	}

	/**
	 * Returns the html with buttons for actions the user can perform.  This must be called *within* an element with
	 *  the `data-tp-person` attribute with the peopleId as the value.
	 *
	 * @param ?string $context A reference to where the action buttons are meant to be used.
	 * @param string  $btnClass A string for classes to add to the buttons.  Note that buttons can be a or button
	 *     elements.
	 * @param bool    $withTouchPointLink
	 * @param bool    $absoluteLinks
	 *
	 * @return StringableArray
	 * @api
	 */
	public function getActionButtons(?string $context = null, string $btnClass = "", bool $withTouchPointLink = true, bool $absoluteLinks = false): StringableArray
	{
		if (!$absoluteLinks) {
			TouchPointWP::requireScript('swal2-defer');
			TouchPointWP::requireScript('base-defer');
			$this->enqueueForJsInstantiation();
			Person::enqueueUsersForJsInstantiation();
		}

		$classesOnly = $btnClass;
		if ($btnClass !== "") {
			$btnClass = " class=\"$btnClass\"";
		}
		global $wp;
		$baseLink = add_query_arg($wp->query_vars, home_url($wp->request));

		$ret = new StringableArray();
		if (self::allowContact()) {
			$text = __("Contact", "TouchPoint-WP");
			$pid = $this->peopleId;
			if (!$absoluteLinks) {
				$ret['contact'] = "<button type=\"button\" data-tp-person=\"$pid\" data-tp-action=\"contact\" $btnClass>$text</button>";
				TouchPointWP::enqueueActionsStyle('person-contact');
				self::enqueueUsersForJsInstantiation();
			} else {
				$ret['contact'] = "<a href=\"$baseLink#tp-contact-p$pid\"$btnClass>$text</a>";
			}
		}

		if ($withTouchPointLink && TouchPointWP::currentUserIsAdmin()) {
			TouchPointWP::enqueueActionsStyle('person-tp');
			// Translators: %s is the system name, "TouchPoint" by default.
			$title  = wp_sprintf(__("Profile in %s", "TouchPoint-WP"), TouchPointWP::instance()->settings->system_name);
			$ret['person_tp']  = "<button type=\"button\" data-tp-action=\"person-tp\" onclick=\"window.open('{$this->getProfileUrl()}', '_blank', 'noopener');\" title=\"$title\" class=\"$classesOnly\"><i class=\"tenth-icons touchpoint-icon\"></i></button>";
		}

		/**
		 * Allows for manipulation of the action buttons for a Person.  This is the list of buttons that appear
		 * on the Person to allow the user to interact with them.
		 *
		 * @since 0.0.90 Added
		 * @since 0.0.96 Adjusted parameters and return value to have type StringableArray rather than string.  If the
		 *      return value is not a StringableArray, it will be forced into one.
		 *
		 * @see Person::getActionButtons()
		 *
		 * @param StringableArray $ret The list of action buttons.
		 * @param Person $this The Person object.
		 * @param ?string $context A reference to where the action buttons are meant to be used.
		 * @param string $btnClass A string for classes to add to the buttons.  Note that buttons can be 'a' or 'button'
		 *     elements.
		 */
		$ret = apply_filters("tp_person_actions", $ret, $this, $context, $btnClass);

		if ($ret instanceof StringableArray) {
			return $ret;
		}

		$r = new StringableArray();
		$r->append($ret);
		return $r;
	}

	/**
	 * Ensure a person with a given PeopleId will be available in JS.
	 *
	 * @param int $pid TouchPoint People ID
	 *
	 * @return ?bool null if person is not found.  True if newly enqueued, false if it was already enqueued.
	 */
	public static function enqueueForJS_byPeopleId(int $pid): ?bool
	{
		$p = self::fromPeopleId($pid);

		return $p?->enqueueForJsInstantiation();
	}

	/**
	 * Call this function if user (and immediate family members, probably) should be automatically instantiated in JS
	 * on page load.  (e.g. if the page contains an RSVP button)
	 *
	 * @return void
	 */
	public static function enqueueUsersForJsInstantiation(): void
	{
		self::$_enqueueUsersForJsInstantiation = true;
	}


	/**
	 * TODO there has to be a better way to do this.
	 *
	 * @return Person[]
	 */
	protected static function getPeopleFromTransient(): array
	{
		$loggedInUser = TouchPointWP::currentUserPerson();

		if ($loggedInUser === null) {
			return [];
		}

		$peopleTransient = get_transient("tp_person_ident_" . $loggedInUser->peopleId);
		if (!$peopleTransient || !isset($peopleTransient->people)) {
			return [];
		}

		return $peopleTransient->people;
	}


	/**
	 * Return the instances to be used for instantiation.
	 *
	 * @return object[]
	 */
	protected static function getQueueForJsInstantiation(): array
	{
		if (self::$requireAllObjectsInJs) {
			$list = self::$constructedObjects;
		} else {
			$list = self::$queueForJsInstantiation;
		}

		if (self::$_enqueueUsersForJsInstantiation) {
			$list = array_merge($list, self::getPeopleFromTransient());
		}

		// Remove duplicates.  (array_unique won't handle objects cleanly)
		$ids     = array_map(fn($item) => $item->peopleId, $list);
		$uniqIds = array_unique($ids);

		return array_values(array_intersect_key($list, $uniqIds));
	}

	/**
	 * Controls the information that's actually serialized for jsInstantiation
	 *
	 * @return array
	 */
	public function jsonSerialize(): array
	{
		return [
			'peopleId'    => $this->peopleId,
			'familyId'    => $this->familyId,
			'displayName' => $this->display_name,
			'goesBy'      => $this->first_name,
			'lastName'    => $this->last_name
		];
	}

	/**
	 * Returns the raw JS that creates the Person objects
	 *
	 * @return string
	 */
	public static function getJsInstantiationString(): string
	{
		$queue = static::getQueueForJsInstantiation();

		if (count($queue) < 1) {
			return "\t// No People to instantiate.\n";
		}

		$listStr = json_encode($queue);

		$out = "\ttpvm.addOrTriggerEventListener('Person_class_loaded', function() {\n";
		$out .= "\t\ttpvm.TP_Person.fromObjArray($listStr);\n";

// TODO restore, better.
//		if (self::$_enqueueUsersForJsInstantiation) {
//			$s     = Session::instance();
//			$pFids = json_encode($s->primaryFam ?? []);
//			$sFids = json_encode($s->secondaryFam ?? []);
//			$out   .= "\t\tTP_Person.identByFamily($pFids, $sFids);\n";
//		}

		$out .= "\t});\n";

		return $out;
	}

	/**
	 * Gets the PeopleId number.  Required by jsInstantiation trait.
	 * @return int
	 */
	public function getTouchPointId(): int
	{
		return $this->peopleId;
	}

	/**
	 * @return stdClass Assembles an object with updates to be submitted to the database by wp_update_user
	 */
	private function fieldsForUpdate(): stdClass
	{
		$fields  = $this->_userFieldsToUpdate;
		$updates = [];

		foreach ($fields as $f) {
			$updates[$f] = $this->$f;
		}

		$updates['ID'] = $this->ID;

		return (object)$updates;
	}


	/**
	 * Generates a username for a new WordPress user based on TouchPoint data.
	 *
	 * @param object $pData
	 *
	 * @return string  A viable, available username.
	 */
	protected static function generateUserName(object $pData): string
	{
		// Best.  Matches TouchPoint username.  However, it is possible users won't have usernames.
		foreach ($pData->Usernames as $u) {
			if (stripos($u, 'admin') !== false) {
				continue;
			}

			if ( ! username_exists($u)) {
				return $u;
			}
		}

		// Better.  Concat of full name.  Does not intersect with above, which uses first initials, probably.
		$try = strtolower($pData->DisplayName);
		$try = preg_replace('/\W+/', '', $try);
		if ( ! username_exists($try)) {
			return $try;
		}

		// Good.  Full name, plus the ID.
		$try .= $pData->PeopleId;
		if ( ! username_exists($try)) {
			return $try;
		}

		// Works.  Not readily human-readable.  But, unlikely to happen.
		return self::BACKUP_USER_PREFIX . $pData->PeopleId;
	}

	/**
	 * Returns true if the person has posts and therefore has a user page.
	 *
	 * @return bool
	 */
	public function hasUserPage(): bool
	{
		return count_user_posts($this->ID) > 0;
	}


	/**
	 * Get the link to the person's author post page.
	 *
	 * @return ?string
	 */
	public function getUserUrl(): ?string
	{
		if ($this->hasUserPage()) {
			return get_author_posts_url($this->ID);
		} else {
			return null;
		}
	}

	/**
	 * Returns the person's TouchPoint profile URL.
	 *
	 * @return ?string
	 */
	public function getProfileUrl(): ?string
	{
		$tpHost = TouchPointWP::instance()->host();
		return "$tpHost/Person/$this->peopleId";
	}

	/**
	 * Take an array of Person-ish objects and return a nicely human-readable list of names.
	 *
	 * @param Person[]|PersonArray $people TODO make api compliant with Person object--remove coalesces.  (#120)
	 *
	 * TODO merge with Utilities::stringArrayToListString()
	 *
	 * @return ?string  Returns a human-readable list of names, nicely formatted with commas and such.
	 */
	public static function arrangeNamesForPeople($people, bool $asLink = false, int $familyLimit = 3): ?string
	{
		$people = self::groupByFamily($people);
		if (count($people) === 0) {
			return null;
		}
		$andOthers = false;
		if ($familyLimit < count($people)) {
			$andOthers = true;
			$people = array_slice($people, 0, $familyLimit);
		}
		$familyNames = [];
		$comma       = ', ';
		$and         = ' & ';
		$useOxford   = false;
		foreach ($people as $family) {
			$fn = self::formatNamesForFamily($family, $asLink);
			if (str_contains($fn, ', ')) {
				$comma     = '; ';
			}
			if (str_contains($fn, ' & ')) {
				$and       = ' ' . __('and', 'TouchPoint-WP') . ' ';
				$useOxford = true;
			}
			$familyNames[] = $fn;
		}

		if ($andOthers) {
			$last = _x("others", "list of people, and *others*", "TouchPoint-WP");
		} else {
			$last = array_pop($familyNames);
		}
		$str  = implode($comma, $familyNames);
		if (count($familyNames) > 0) {
			if ($useOxford) {
				$str .= trim($comma);
			}
			$str .= $and;
		}
		$str .= $last;

		return $str;
	}

	/**
	 * Input a "family" of Person-like objects and get a human-friendly string of their names.  Returns null if no
	 * suitable people are provided.
	 *
	 * This is only meant to be called within arrangeNamesForPeople
	 *
	 * @param Person[] $family
	 *
	 * @return ?string Returns a human-readable list of names, nicely formatted with commas and such.
	 */
	protected static function formatNamesForFamily(array $family, bool $asLink = false): ?string  // Standardize API  (#120)
	{
		if (count($family) < 1) {
			return null;
		}

		// TODO use something a little more intelligent (head first)
		usort($family, fn($a, $b) => ($a->GenderId ?? 0) <=> ($b->GenderId ?? 0));

        $standingLastName = $family[0]->LastName ?? $family[0]->last_name;
        $string           = "";

		$isFirst = true;
		$hasLink = false;
		foreach ($family as $p) {
			$last = $p->LastName ?? $p->last_name;
			if ($standingLastName != $last) {
				$string .= " " . $standingLastName;

				$standingLastName = $last;
			}

            if ($hasLink) {
                $string .= "</a>";
            }

			if (!$isFirst && count($family) > 1) {
				$string .= " & ";
			}

			$hasLink = false;
			if ($asLink) {
				$link = $p->getUserUrl();
				if ($link !== null) {
					$string .= "<a href=\"$link\">";
					$hasLink = true;
				}
			}
			$string .= $p->GoesBy ?? $p->first_name;

			$isFirst = false;
		}
		$string .= " " . $standingLastName;

		if ($hasLink) {
			$string .= "</a>";
		}

		$lastAmpPos = strrpos($string, " & ");

		return str_replace(" & ", ", ", substr($string, 0, $lastAmpPos)) . substr($string, $lastAmpPos);
	}

	/**
	 * Functionally convert this Person object to a WP_User object for working with the WP API.
	 *
	 * @return WP_User
	 */
	public function toNewWpUser(): WP_User
	{
		return new WP_User($this);
	}

	/**
	 * Take an array of Person-like objects and group them by family id.
	 * Objects must have a FamilyId or familyId field.  TODO standardize...   (#120)
	 *
	 * @param Person[]|object[]|PersonArray $people
	 *
	 * @return Person[][]|object[][]
	 */
	public static function groupByFamily($people): array
	{
		$families = [];
		foreach ($people as $p) {
			if ($p === null) {
				continue;
			}

			$fid = intval($p->familyId ?? $p->FamilyId ?? 0);

			if ( ! array_key_exists($fid, $families)) {
				$families[$fid] = [];
			}

			$families[$fid][] = $p;
		}

		return $families;
	}

	/**
	 * Handler for Informal Auth calls.  Print the output.
	 *
	 * @return void
	 */
	private static function ajaxIdent(): void
	{
		header('Content-Type: application/json');

		$inputData = TouchPointWP::postHeadersAndFiltering();
		$inputData = json_decode($inputData);
		if (property_exists($inputData, 'pid')) {
			unset($inputData->pid);
		}

		// user validation.
		$comment = "";
		$valid = Utilities::validateRegistrantEmailAddress("", $inputData->email, $comment);
		if (!$valid) {
			http_response_code(Http::BAD_REQUEST);
			echo json_encode([
				                 'error'      => $comment,
				                 'error_i18n' => __("Registration Blocked for Spam.", 'TouchPoint-WP')
			                 ]);
			exit;
		}
		unset($valid, $comment);

		$r = self::ident($inputData);

		echo json_encode($r);
		exit;
	}

	/**
	 * Make the API call to get family members and return them.
	 *
	 * This is used for both formal and informal auth.  Email addresses should be checked for spam likelihood before this point.
	 *
	 * @param $inputData
	 *
	 * @return array
	 */
	public static function ident($inputData): array
	{
		try {
			$inputData->context = "ident";
			$data               = TouchPointWP::instance()->api->pyPost('ident', $inputData, 30);
		} catch (Exception $ex) {
			http_response_code(Http::SERVER_ERROR);
			echo json_encode(['error' => $ex->getMessage()]);
			exit;
		}

		$people = $data->people ?? [];

		$data->primaryFam = $data->primaryFam ?? [];

		try {
			$stats = Stats::instance();
			$stats->softAuths += count($people);
			$stats->updateDb();
		} catch (Exception) {}

		$ret          = [];
		$primaryFam   = $s->primaryFam ?? [];
		$secondaryFam = $s->secondaryFam ?? [];
		foreach ($people as $p) {
			$ret[] = (object)[
				'goesBy'      => $p->GoesBy,
				'lastName'    => strlen($p->LastName) > 0 ? $p->LastName[0] . "." : "",
				'displayName' => trim($p->GoesBy . " " . (strlen($p->LastName) > 0 ? $p->LastName[0] . "." : "")),
				'familyId'    => $p->FamilyId,
				'peopleId'    => $p->PeopleId
			];
			if (in_array($p->FamilyId, $data->primaryFam) && ! in_array($p->FamilyId, $primaryFam)) {
				$primaryFam[] = $p->FamilyId;
			} elseif ( ! in_array($p->FamilyId, $data->primaryFam) && ! in_array($p->FamilyId, $secondaryFam)) {
				$secondaryFam[] = $p->FamilyId;
			}
		}

		// Merge list of people and restrict to uniques
		$sPeople   = array_merge($s->people ?? [], $ret);
		$ids       = array_map(fn($p) => $p->peopleId, $sPeople);
		$uniqIds   = array_unique($ids);

		// TODO determine if this is ever actually used or, more importantly, useful.  There has to be a better way to do this.
		$primaryPerson = $sPeople[0] ?? null;
		if ($primaryPerson) {
			$personTransient = (object)[
				'people'       => array_values(array_intersect_key($sPeople, $uniqIds)),
				'primaryFam'   => $primaryFam,
				'secondaryFam' => $secondaryFam
			];
			set_transient("tp_person_ident_" . $primaryPerson->peopleId, $personTransient, 60 * 60 * 12);
		}

		return [
			'people'     => $ret,
			'primaryFam' => $data->primaryFam ?? []
		];
	}

	/**
	 * Return JSON for a people search, validating that the person has access to those people.
	 * 
	 * @deprecated Needs to be rewritten with proper API.
	 *
	 * @return void
	 */
	private static function ajaxSrc(): void
	{
		header('Content-Type: application/json');

		$onBehalfOf = TouchPointWP::currentUserPerson();
		if ($onBehalfOf === null) {
			http_response_code(Http::UNAUTHORIZED);
			echo json_encode([
								 "error"      => "Not Authorized.",
								 "error_i18n" => __("You may need to sign in.", 'TouchPoint-WP')
							 ]);
			exit;
		}

		$q['q']          = $_GET['q'] ?? '';
		$q['context']    = 'src';
		$q['onBehalfOf'] = $onBehalfOf->peopleId;

		if ($q['q'] !== '') {
			try {
				$data = TouchPointWP::instance()->api->pyGet('src', $q, 30);
				$data = $data->people ?? [];
			} catch (Exception $ex) {
				http_response_code(Http::SERVER_ERROR);
				echo json_encode(['error' => $ex->getMessage()]);
				exit;
			}
		} else {
			$data = [];
		}

		$out = [];
		if (isset($_GET['fmt']) && $_GET['fmt'] == "s2") {
			$out['fmt']        = "select2";
			$out['pagination'] = [
				'more' => false
			];

			$out['results'] = [];

			$hasDupNames = false;
			$names = [];
			foreach ($data as $p) {
				$name = "$p->goesBy $p->lastName";
				if (in_array($name, $names)) {
					$hasDupNames = true;
					break;
				} else {
					$names[] = $name;
				}
			}

			foreach ($data as $p) {
				$showPid = $hasDupNames || str_contains($q['q'], $p->peopleId);

				$out['results'][] = [
					'id'   => $p->peopleId,
					'text' => trim("$p->goesBy $p->lastName" . ($showPid ? " ($p->peopleId)" : ""))
				];
			}
		} else {
			$out = $data;
		}

		echo json_encode($out);
		exit;
	}

	/**
	 * Handle API requests
	 *
	 * @param array $uri The request URI already parsed by parse_url()
	 *
	 * @return bool False if endpoint is not found.  Should print the result.
	 */
	public static function api(array $uri): bool
	{
		if (count($uri['path']) < 3) {
			return false;
		}

		switch (strtolower($uri['path'][2])) {
			case "ident":
				TouchPointWP::doCacheHeaders(TouchPointWP::CACHE_NONE);
				self::ajaxIdent();
				exit;

			case "src":
				TouchPointWP::doCacheHeaders(TouchPointWP::CACHE_PRIVATE);
				self::ajaxSrc();
				exit;

			case "contact":
				self::ajaxContact();
				exit;

			case "list":
				self::ajaxPeopleListShortcode();
				exit;

			case "force-sync":
				TouchPointWP::doCacheHeaders(TouchPointWP::CACHE_NONE);
				try {
					echo self::updateFromTouchPoint(true);
				} catch (Exception $ex) {
					http_response_code(Http::SERVER_ERROR);
					echo "Update Failed: " . $ex->getMessage();
				}
				exit;
		}

		return false;
	}

	/**
	 * Whether this client should be allowed to contact this set of people.
	 *
	 * @return bool
	 */
	protected static function allowContact(): bool
	{
		/**
		 * Determines whether contact of any kind is allowed.  This is meant to prevent abuse in contact forms by
		 * removing the ability to contact people and thereby hiding the forms.
		 *
		 * @since 0.0.35 Added
		 *
		 * @param bool $allowed True if contact is allowed.
		 */
		$allowed = !!apply_filters('tp_allow_contact', true);

		/**
		 * Determines whether contact is allowed for any People.  This is called *after* tp_allow_contact, and
		 * that will set the default.
		 *
		 * @since 0.0.35 Added
		 *
		 * @see tp_allow_contact
		 *
		 * @param bool $allowed Previous response from tp_allow_contact.  True if contact is allowed.
		 */
		return !!apply_filters('tp_person_allow_contact', $allowed);
	}

	/**
	 * Handles the API call to send a message through a contact form.
	 */
	private static function ajaxContact(): void
	{
		header('Content-Type: application/json');

		$inputData = TouchPointWP::postHeadersAndFiltering();
		$inputData = json_decode($inputData);

		if (!self::allowContact()) {
			http_response_code(Http::BAD_REQUEST);
			echo json_encode([
				'error'      => "Contact Prohibited.",
				'error_i18n' => __("Contact Prohibited.", 'TouchPoint-WP')
			]);
			exit;
		}

		// Clean Talk filter
		$result   = "Contact Blocked for Spam.";
		$validate = Utilities::validateMessage(
			$inputData->fromPerson->displayName,
			$inputData->fromEmail,
			$inputData->message,
			$result
		);
		if (!$validate) {
			http_response_code(Http::BAD_REQUEST);
			echo json_encode([
								 'error'      => $result,
								 'error_i18n' => __("Contact Blocked for Spam.", 'TouchPoint-WP')
							 ]);
			exit;
		}

		$kw                  = TouchPointWP::instance()->settings->people_contact_keywords;
		$inputData->keywords = Utilities::idArrayToIntArray($kw);

		// Submit the contact
		try {
			$data = TouchPointWP::instance()->api->pyPost('person_contact', $inputData);
		} catch (Exception $ex) {
			http_response_code(Http::SERVER_ERROR);
			echo json_encode(['error' => $ex->getMessage()]);
			exit;
		}

		echo json_encode(['success' => $data->success]);
		exit;
	}

	/**
	 * Handles the AJAX call to return a list of people.
	 *
	 * @return void
	 */
	protected static function ajaxPeopleListShortcode(): void
	{
		// This is an AJAX call, so we need to set the headers.
		if ( ! headers_sent()) {
			TouchPointWP::doCacheHeaders(TouchPointWP::CACHE_PRIVATE);
		}

		echo self::peopleListShortcode($_GET, __('None right now.', 'TouchPoint-WP'));
	}

	/**
	 * Loads the module and initializes the other actions.
	 *
	 * @return bool
	 */
	public static function load(): bool
	{
		if (self::$_isLoaded) {
			return true;
		}

		self::$_isLoaded = true;

		if ( ! shortcode_exists(self::SHORTCODE_PEOPLE_LIST)
				&& TouchPointWP::instance()->settings->enable_people_lists === "on") {
			add_shortcode(self::SHORTCODE_PEOPLE_LIST, [self::class, "peopleListShortcode"]);
		}

		add_action(TouchPointWP::INIT_ACTION_HOOK, [self::class, 'checkUpdates']);

		// Setup cron for updating People daily.
		add_action(self::CRON_HOOK, [self::class, 'updateCron']);
		if ( ! wp_next_scheduled(self::CRON_HOOK)) {
			// Runs at 6:30am EST (11:30am UTC), hypothetically after TouchPoint runs its Morning Batches.
			wp_schedule_event(
				date('U', strtotime('tomorrow') + 3600 * 11.5),
				'daily',
				self::CRON_HOOK
			);
		}

		// Add filter for TouchPoint pictures to be used as avatars.  Priority is high so this can be easily overridden by
		// another plugin if desired.
		add_filter('get_avatar_url', [self::class, 'pictureFilter'], 10, 3);

		// Make avatar addresses follow the site's "Show Avatars" setting.  This is first, so that all it can discard is
		// the Gravatar WordPress made, and every other filter, including the one above, can still provide a picture.
		add_filter('get_avatar_url', [self::class, 'showAvatarsFilter'], PHP_INT_MIN);

		// Add filter to allow admins to set a TouchPoint PeopleId
		add_filter('user_contactmethods', [self::class, 'userContactMethods'], 10);

		return true;
	}

	/**
	 * Run cron if it hasn't been run before or is overdue.
	 */
	public static function checkUpdates(): void
	{
		if (TouchPointWP::instance()->settings->person_cron_last_run * 1 < time() - 86400 - 3600) {
			try {
				self::updateFromTouchPoint();
			} catch (Exception) {
			}
		}
	}

	/**
	 * Get an Extra Value.
	 *
	 * @param string $name The name of the extra value to get.
	 *
	 * @return mixed  The value of the extra value.  Returns null if it doesn't exist.
	 */
	public function getExtraValue(string $name)
	{
		$name = ExtraValueHandler::standardizeExtraValueName($name);

		return get_user_option(self::META_PEOPLE_EV_PREFIX . $name, $this->ID);
	}

	/**
	 * Set an extra value in WordPress.  Value should already be converted to appropriate datatype (e.g. DateTime)
	 *
	 * DOES NOT SET THE EXTRA VALUE IN TouchPoint, AND IS ONLY MEANT TO BE USED AS PART OF A SYNC PROCEDURE.
	 *
	 * @param string $name The name of the extra value to set.
	 * @param mixed  $value The value to set.
	 *
	 * @return bool|int User meta ID if field did not exist, true on successful update, false on failure.
	 */
	protected function setExtraValueWP(string $name, $value)
	{
		$name = ExtraValueHandler::standardizeExtraValueName($name);

		return update_user_option($this->ID, self::META_PEOPLE_EV_PREFIX . $name, $value, true);
	}

	/**
	 * Remove an extra value in WordPress.
	 *
	 * DOES NOT REMOVE IT IN TouchPoint, AND IS ONLY MEANT TO BE USED AS PART OF A SYNC PROCEDURE.
	 *
	 * @param string $name The name of the extra value to remove.
	 *
	 * @return bool True on Success, False on failure.
	 */
	protected function removeExtraValueWP(string $name): bool
	{
		$name = ExtraValueHandler::standardizeExtraValueName($name);

		return delete_user_option($this->ID, self::META_PEOPLE_EV_PREFIX . $name, true);
	}
}