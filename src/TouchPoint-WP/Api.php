<?php

namespace tp\TouchPointWP;

use stdClass;
use tp\TouchPointWP\Utilities\Http;
use WP_Error;
use WP_Http;

/**
 * This class handles communication with the TouchPoint API.
 */
class Api
{
	/**
	 * The singleton of Api.
	 */
	private static ?Api $_instance = null;

	/**
	 * The main plugin object.
	 */
	public ?TouchPointWP $parent = null;

	protected static bool $allowApiCalls = true;
	protected static array $apiCallLog = [];
	const MAX_API_CALLS = 20;

	/** The longest token name TouchPoint accepts. */
	private const PAT_NAME_MAX_LENGTH = 100;

	/** Seconds to wait for another request that is replacing the PAT. */
	private const PAT_LOCK_WAIT = 10;

	/** Seconds during which a newly issued PAT isn't replaced, even if TouchPoint answers Unauthorized. */
	private const PAT_REJECTION_COOLDOWN = 600;

	private ?WP_Http $httpClient = null;


	/**
	 * Constructor function.
	 *
	 * @param TouchPointWP $parent Parent object.
	 */
	public function __construct(TouchPointWP $parent)
	{
		$this->parent = $parent;
	}

	/**
	 * Shortcut to the settings object.
	 *
	 * @return Settings
	 */
	protected function settings(): Settings
	{
		return $this->parent->settings;
	}


	/**
	 * Main Api Instance
	 *
	 * Ensures only one instance of Api is loaded or can be loaded.
	 *
	 * @param ?TouchPointWP $parent Object instance.
	 *
	 * @return Api instance
	 * @since 0.0.95 Added
	 * @static
	 * @see TouchPointWP()
	 */
	public static function instance(?TouchPointWP $parent = null): Api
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
	 * Gets data from the API with Basic User Auth.
	 *
	 * This method is provided until TouchPoint has been updated to allow PAT authentication on more endpoints.  The
	 * signature is identical to the PAT version so replacement later should be easy, however, onbehalf
	 *
	 * @param string $command The API endpoint to call
	 * @param array $headers Headers to send with the request.
	 * @param ?int $onBehalfPid The PID of the user to act on behalf of.
	 * @param int $timeout Amount of time in sec to wait before timing out.
	 * @param float $timeTaken The time taken to complete the request.
	 *
	 * @return array|WP_Error An array with headers, body, and other keys
	 *
	 * @throws TouchPointWP_Exception Thrown if the API credentials are incomplete.
	 * @throws TouchPointWP_WPError
	 *
	 * @deprecated Use `get()` instead once possible, which uses PAT authentication.
	 *
	 * @since 0.0.96 Added and deprecated.
	 *
	 */
	public function uGet(string $command, array $parameters = [], array $headers = [], ?int $onBehalfPid = null, int $timeout = 5, float &$timeTaken = 0): array|WP_Error
	{
		$tik = microtime(true);

		if ( ! $this->settings()->hasValidApiSettings()) {
			TouchPointWP::instance()->logoutServiceMaybe();
			throw new TouchPointWP_Exception(__("Invalid or incomplete API Settings.", "TouchPoint-WP"), 170001);
		}

		$this->checkApiValidity();
		$host = $this->parent->host();
		$url = $host . "/api/" . $command;

		self::$apiCallLog[] = $url;

		$headers['Authorization'] = $this->getBasicAuth();

		if (!isset($headers['Content-Type'])) {
			$headers['Content-Type'] = 'text/plain';
		}

		if ($onBehalfPid) {
			TouchPointWP::instance()->logoutServiceMaybe();
			throw new TouchPointWP_Exception("On-Behalf-Of is not supported for Basic Auth.");
		}

		// build query string
		if (!empty($parameters)) {
			$url .= (!str_contains($url, '?') ? '?' : '&') . http_build_query($parameters);
		}

		$r   = $this->getHttpClient()->request(
			$url,
			[
				'method'  => 'GET',
				'headers' => $headers,
				'timeout' => $timeout
			]
		);

		$timeTaken = microtime(true) - $tik;

		return $r;
	}


	/**
	 * Get the Basic Auth header for the API.  Only used until PAT is fully implemented.
	 *
	 * @deprecated
	 *
	 * @since 0.0.96 Added and deprecated.
	 *
	 * @return string
	 */
	protected function getBasicAuth(): string
	{
		return 'Basic ' . base64_encode($this->settings()->api_user . ':' . $this->settings()->api_pass);
	}


	/**
	 * Gets data from the API via the python script.
	 *
	 * @param string $command The thing to get
	 * @param ?array $parameters URL parameters to be added.
	 * @param int    $timeout Amount of time in sec to wait before timing out.
	 *
	 * @return stdClass|array An array with headers, body, and other keys
	 * Data is generally in json_decode($response['body'])->data
	 *
	 * @throws TouchPointWP_Exception Thrown if the API credentials are incomplete.
	 */
	public function pyGet(string $command, ?array $parameters = null, int $timeout = 5, $verbose = false): array|stdClass
	{
		if ( ! is_array($parameters)) {
			$parameters = (array)$parameters;
		}

		if ( ! $this->settings()->hasValidApiSettings()) {
			TouchPointWP::instance()->logoutServiceMaybe();
			throw new TouchPointWP_Exception(__("Invalid or incomplete API Settings.", "TouchPoint-WP"), 170001);
		}

		if (!self::$allowApiCalls) {
			TouchPointWP::instance()->logoutServiceMaybe();
			throw new TouchPointWP_Exception("TouchPoint has received too many requests.", 170009);
		}

		$this->checkApiValidity();

		$parameters['a'] = $command;

		$host = $this->parent->host();

		if (!$host) {
			TouchPointWP::instance()->logoutServiceMaybe();
			throw new TouchPointWP_Exception(__('Host appears to be missing from TouchPoint-WP configuration.', 'TouchPoint-WP'), 170002);
		}

		$url = $host . "/PythonApi/" .
		       $this->settings()->api_script_name . "?" . http_build_query($parameters);

		self::$apiCallLog[] = $url;

		if ($verbose) {
			echo "<p>Request to $url</p>";
		}

		$r = $this->getHttpClient()->request(
			$url,
			[
				'method'  => 'GET',
				'headers' => [
					'Authorization' => $this->getBasicAuth()
				],
				'timeout' => $timeout
			]
		);

		return self::parsePyApiResponse($r);
	}


	/**
	 * Do a POST to the Python-Defined API.
	 *
	 * @param string $command The thing to post
	 * @param ?mixed $data Data to post
	 * @param int    $timeout Amount of time in sec to wait before timing out.
	 * @param float  $timeTaken The time taken to complete the request.
	 *
	 * @return stdClass|array An object that corresponds to the Data python object in TouchPoint.
	 * @throws TouchPointWP_Exception  If anything went wrong.
	 */
	public function pyPost(string $command, mixed $data = null, int $timeout = 5, float &$timeTaken = 0): array|stdClass
	{
		$this->checkApiValidity();

		$host = $this->parent->host();

		if ( ! $host) {
			TouchPointWP::instance()->logoutServiceMaybe();
			throw new TouchPointWP_Exception(
				__("Host appears to be missing from TouchPoint-WP configuration.", "TouchPoint-WP"), 170002
			);
		}

		$data = json_encode(['inputData' => $data]);

		$url = $host . "/PythonApi/" . $this->settings()->api_script_name . "?" . http_build_query(['a' => $command]);

		self::$apiCallLog[] = $url;
		$tik = microtime(true);

		$r = $this->getHttpClient()->request(
			$url,
			[
				'method'  => 'POST',
				'headers' => [
					'Authorization' => 'Basic ' . base64_encode($this->settings()->api_user . ':' . $this->settings()->api_pass)
				],
				'body'    => ['data' => $data],
				'timeout' => $timeout
			]
		);

		$timeTaken = microtime(true) - $tik;

		return self::parsePyApiResponse($r);
	}


	/**
	 * Prepares the request to be sent to the API.  Handles common elements between all PAT requests.
	 *
	 * @param string $command The API endpoint to call
	 * @param mixed  $headers Headers to send with the request.
	 * @param ?int   $onBehalfPid The PID of the user to act on behalf of.
	 *
	 * @return string The URL to call.
	 * @throws TouchPointWP_Exception
	 */
	protected function prepareRequest(string $command, mixed &$headers, ?int $onBehalfPid): string
	{
		if (!is_array($headers)) {
			$headers = (array)$headers;
		}

		$this->checkApiValidity();

		// Get the token before reading the host: replacing it re-reads the settings, so the host may have changed.
		$headers['Authorization'] = 'PAT ' . $this->getPAT();

		$host = $this->parent->host();
		$url = $host . $command;

		self::$apiCallLog[] = $url;

		if (!isset($headers['Content-Type'])) {
			$headers['Content-Type'] = 'text/plain';
		}

		if ($onBehalfPid) {
			$headers['X-On-Behalf-Of'] = $onBehalfPid;
		}

		return $url;
	}


	/**
	 * Do a GET to the standard API using a PAT.
	 *
	 * @param string $command The API endpoint to call (after /api/)
	 * @param array  $parameters URL parameters to be added.
	 * @param array  $headers Headers to send with the request.
	 * @param ?int   $onBehalfPid The PID of the user to act on behalf of.
	 * @param int    $timeout Amount of time in sec to wait before timing out.
	 * @param float  $timeTaken The time taken to complete the request.
	 *
	 * @return array The response from the Http request call.
	 * @throws TouchPointWP_Exception  If anything went wrong.
	 */
	public function get(string $command, array $parameters = [], array $headers = [], ?int $onBehalfPid = null, int $timeout = 5, float &$timeTaken = 0): array
	{
		$tik = microtime(true);
		for ($attempt = 0; $attempt < 2; $attempt++) {
			$url = $this->prepareRequest("/api/" . $command, $headers, $onBehalfPid);

			// build query string
			if (!empty($parameters)) {
				$url .= (!str_contains($url, '?') ? '?' : '&') . http_build_query($parameters);
			}

			$r   = $this->getHttpClient()->request(
				$url,
				[
					'method'  => 'GET',
					'headers' => $headers,
					'timeout' => $timeout
				]
			);

			if ($r instanceof WP_Error) {
				throw new TouchPointWP_WPError($r);
			}

			if ($r['response']['code'] === Http::UNAUTHORIZED) {
				if ($attempt > 0 || ! $this->replaceRejectedPAT($headers)) {
					break;
				}
			} elseif ($r['response']['code'] === Http::TOO_MANY_REQUESTS) {
				self::$allowApiCalls = false;
				throw new TouchPointWP_Exception("TouchPoint has received too many requests.", 170009);
			} elseif ($r['response']['code'] === Http::OK) {
				break;
			}
		}

		$timeTaken = microtime(true) - $tik;

		return $r;
	}


	/**
	 * Do a POST to the standard API using a PAT.
	 *
	 * @param string $command The API endpoint to call (after /api/)
	 * @param ?mixed $data Data to post
	 * @param array  $headers Headers to send with the request.
	 * @param ?int   $onBehalfPid The PID of the user to act on behalf of.
	 * @param int    $timeout Amount of time in sec to wait before timing out.
	 * @param float  $timeTaken The time taken to complete the request.
	 *
	 * @return array|WP_Error The response from the Http request call.
	 * @throws TouchPointWP_Exception  If anything went wrong.
	 */
	public function post(string $command, mixed $data = null, array $headers = [], ?int $onBehalfPid = null, int $timeout = 5, float &$timeTaken = 0): array|WP_Error
	{
		$tik = microtime(true);

		for ($attempt = 0; $attempt < 2; $attempt++) {
			$url = $this->prepareRequest("/api/" . $command, $headers, $onBehalfPid);
			$r   = $this->getHttpClient()->request(
				$url,
				[
					'method'  => 'POST',
					'headers' => $headers,
					'body'    => $data,
					'timeout' => $timeout
				]
			);

			if ($r instanceof WP_Error) {
				return $r;
			}

			if ($r['response']['code'] === Http::UNAUTHORIZED) {
				if ($attempt > 0 || ! $this->replaceRejectedPAT($headers)) {
					break;
				}
			} elseif ($r['response']['code'] === Http::TOO_MANY_REQUESTS) {
				self::$allowApiCalls = false;
				throw new TouchPointWP_Exception("TouchPoint has received too many requests.", 170009);
			} elseif ($r['response']['code'] === Http::OK) {
				break;
			}
		}

		$timeTaken = microtime(true) - $tik;

		return $r;
	}


	/**
	 * Determine if PAT has not yet expired.
	 *
	 * @param ?string $expires The expiration of the PAT in question.
	 *
	 * @return bool
	 */
	protected function checkPATValidity(?string $expires): bool
	{
		if ($expires) {
			$expires = strtotime($expires) - (60 * 60 * 24); // 1 day buffer
			$now = time();

			if ($now > $expires) {
				return false;
			}
		}

		return true;
	}


	/**
	 * Gets the PAT token to use.  Generates one if it doesn't exist.
	 *
	 * @throws TouchPointWP_Exception
	 */
	protected final function getPAT(): string
	{
		if (!$this->settings()->hasValidApiSettings()) {
			throw new TouchPointWP_Exception(__("Invalid or incomplete API Settings.", "TouchPoint-WP"), 170001);
		}

		$pat = $this->storedPAT();

		if ($pat['token'] !== '' && $this->isPATForTheseSettings($pat) && $this->checkPATValidity($pat['expires'])) {
			return $pat['token'];
		}

		return $this->replacePAT();
	}


	/**
	 * After TouchPoint answers Unauthorized, get a different PAT if one is warranted.
	 *
	 * @param array $headers The headers of the rejected request.
	 *
	 * @return bool True if there is a different PAT, so the request is worth sending again.
	 * @throws TouchPointWP_Exception
	 * @throws TouchPointWP_WPError
	 */
	private function replaceRejectedPAT(array $headers): bool
	{
		$rejected = substr($headers['Authorization'] ?? '', strlen('PAT '));

		return $this->replacePAT($rejected) !== $rejected;
	}


	/**
	 * Replace the PAT, allowing only one request at a time to do so.  A request which had to wait uses the token the
	 * other request got, rather than getting another one.
	 *
	 * @param ?string $rejected The token TouchPoint just refused, if that's why it's being replaced.
	 *
	 * @return string The token to use now.
	 * @throws TouchPointWP_Exception
	 * @throws TouchPointWP_WPError
	 */
	private function replacePAT(?string $rejected = null): string
	{
		$locked = $this->lockPAT();

		try {
			// Another request may have changed these since this one first read them.
			$this->forgetCachedPAT();
			$stored  = $this->storedPAT();
			$current = $stored['token'];
			$ours    = $current !== '' && $this->isPATForTheseSettings($stored);

			if ($ours && $current !== $rejected && $this->checkPATValidity($stored['expires'])) {
				return $current;
			}

			// A token this new being refused most likely isn't the token's fault, so another one wouldn't help.
			if ($ours && $current === $rejected && time() - $stored['issued'] < self::PAT_REJECTION_COOLDOWN) {
				return $current;
			}

			if (!$locked) {
				// The current token may be inside its last day, so still usable.
				if ($ours && $current !== $rejected && !$this->isPATExpired($stored['expires'])) {
					return $current;
				}

				throw new TouchPointWP_Exception("Another request is still replacing the TouchPoint PAT.", 179007);
			}

			// The old token may only go to where it came from, so note that before anything can change it.
			$host = $this->parent->host();
			$auth = $this->getBasicAuth();

			// Get the new token before deleting the old one, so a failure leaves the old one in place.
			$new = $this->getNewPAT();

			// One issued under other settings isn't sent anywhere.
			if ($ours) {
				$this->deletePATFromServer($current, $host, $auth);
			}

			// The caller is about to send the new token to the configured host, which must still be the one it's for.
			if (!$this->isPATForTheseSettings($this->storedPAT())) {
				throw new TouchPointWP_Exception("TouchPoint settings changed while getting a new PAT.", 179008);
			}

			return $new;
		} finally {
			if ($locked) {
				$this->unlockPAT();
			}
		}
	}


	/**
	 * The name of the database lock which guards PAT replacement.
	 */
	private function patLockName(): string
	{
		global $wpdb;

		return 'tp_pat_' . md5(($wpdb->dbname ?? '') . ($wpdb->options ?? ''));
	}


	/**
	 * Take the PAT lock, waiting for it if another request has it.
	 *
	 * @return bool True if the lock is ours.
	 */
	private function lockPAT(): bool
	{
		global $wpdb;

		if (!isset($wpdb)) {
			return true;
		}

		$r = $wpdb->get_var($wpdb->prepare("SELECT GET_LOCK(%s, %d)", $this->patLockName(), self::PAT_LOCK_WAIT));

		// Anything else, including null for a failed query, means the lock isn't ours.
		return (int)$r === 1;
	}


	/**
	 * Release the PAT lock.
	 */
	private function unlockPAT(): void
	{
		global $wpdb;

		if (isset($wpdb)) {
			$wpdb->get_var($wpdb->prepare("SELECT RELEASE_LOCK(%s)", $this->patLockName()));
		}
	}


	/**
	 * Identifies the host and account a PAT belongs to.
	 */
	private function patSettingsHash(): string
	{
		$s = $this->settings();

		return hash('sha256', implode("\n", [$s->host, $s->api_user, $s->api_pass]));
	}


	/**
	 * The stored PAT and what's known about it.  These are kept in one option, so they're never read half-written.
	 *
	 * @return array{token: string, expires: ?string, issued: int, settings: string}
	 */
	private function storedPAT(): array
	{
		$record = $this->settings()->api_pat_record;

		if (!is_array($record)) {
			// Stored by an earlier version, as separate options.
			$record = [
				'token'   => $this->settings()->api_pat,
				'expires' => $this->settings()->api_pat_expires
			];
		}

		return [
			'token'    => (string)($record['token'] ?? ''),
			'expires'  => ($record['expires'] ?? null) ?: null,
			'issued'   => (int)($record['issued'] ?? 0),
			'settings' => (string)($record['settings'] ?? '')
		];
	}


	/**
	 * Store a PAT, or forget it.  The separate options of earlier versions are cleared.
	 *
	 * @param ?array $record As returned by storedPAT(), or null.
	 *
	 * @return bool False if a token couldn't be saved, in which case nothing else is changed.
	 */
	private function storePAT(?array $record): bool
	{
		// Saving nothing over nothing also reports false, so only a token's failure to save counts.
		if (!$this->settings()->set('api_pat_record', $record, true) && $record !== null) {
			return false;
		}

		$this->settings()->set('api_pat', null, true);
		$this->settings()->set('api_pat_expires', null, true);

		return true;
	}


	/**
	 * Whether the stored PAT was issued under the current host and credentials.  A request which was running while those
	 * changed can store a token for the old ones.
	 */
	private function isPATForTheseSettings(array $stored): bool
	{
		$issuedFor = $stored['settings'];

		// Tokens stored before this was recorded are assumed to match.
		return $issuedFor === '' || $issuedFor === $this->patSettingsHash();
	}


	/**
	 * Whether the stored PAT's expiration has passed.  Unlike checkPATValidity(), there's no renewal buffer.
	 */
	private function isPATExpired(?string $expires): bool
	{
		return $expires && time() >= strtotime($expires);
	}


	/**
	 * Make the next read of the PAT options, and the settings they depend on, come from the database.
	 */
	private function forgetCachedPAT(): void
	{
		foreach (['api_pat_record', 'api_pat', 'api_pat_expires', 'host', 'api_user', 'api_pass'] as $setting) {
			wp_cache_delete(TouchPointWP::SETTINGS_PREFIX . $setting, 'options');
		}
		wp_cache_delete('alloptions', 'options');
		wp_cache_delete('notoptions', 'options');
	}


	/**
	 * Get a PAT for the current settings, if there isn't a usable one.  Used after the host or credentials are saved, so a
	 * problem is logged rather than thrown, and the next API call tries again.
	 *
	 * @return void
	 */
	public final function renewPAT(): void
	{
		try {
			$this->forgetCachedPAT();

			if ($this->settings()->hasValidApiSettings()) {
				$this->getPAT();
			}
		} catch (TouchPointWP_Exception $e) {
			error_log("TouchPoint-WP WARNING: A PAT could not be issued after the settings changed: " . $e->getMessage());
		}
	}


	/**
	 * Invalidate the existing PAT, both here and on the server.
	 *
	 * @return void
	 */
	public final function invalidatePAT(): void
	{
		// Without the lock, a token another request is storing could be erased here without being deleted.  A settings
		// change has to invalidate the token regardless, so carry on if the lock can't be had.
		$locked = $this->lockPAT();

		try {
			$this->forgetCachedPAT();
			$stored = $this->storedPAT();

			if ($stored['token'] !== '' && $this->isPATForTheseSettings($stored)) {
				$this->deletePATFromServer($stored['token'], $this->parent->host(), $this->getBasicAuth());
			}

			// remove it and what's known about it from the local settings
			$this->storePAT(null);
		} finally {
			if ($locked) {
				$this->unlockPAT();
			}
		}
	}


	/**
	 * Delete a PAT on the server.  Waits for the answer, so a token left behind gets logged.
	 *
	 * @param string  $pat The token to delete.
	 * @param ?string $host The host the token belongs to, with scheme.
	 * @param string  $auth The Authorization header for that host.
	 */
	private function deletePATFromServer(string $pat, ?string $host, string $auth): void
	{
		if (!$host) {
			return;
		}

		$r = $this->getHttpClient()->request(
			$host . "/api/v1/Account/DeleteUserAccessToken",
			[
				'method'  => 'POST',
				'headers' => [
					'Authorization' => $auth,
					'Content-Type'  => 'text/plain'
				],
				'body'    => $pat,
				'timeout' => 5
			]
		);

		if ($r instanceof WP_Error || !in_array($r['response']['code'], [Http::OK, Http::NO_CONTENT])) {
			$why = $r instanceof WP_Error ? $r->get_error_message() : $r['response']['code'];
			error_log("TouchPoint-WP WARNING: An old PAT could not be deleted from TouchPoint: $why");
		}
	}


	/**
	 * The name TouchPoint shows for this site's token.  TouchPoint allows only letters, numbers, spaces, and hyphens.
	 *
	 * @return string e.g. "TouchPoint-WP www-example-org"
	 */
	protected function getPATName(): string
	{
		$site = preg_replace('#^[a-z]+://#i', '', (string)home_url());
		$site = trim(preg_replace('/[^A-Za-z0-9]+/', '-', $site), '-');

		return rtrim(substr("TouchPoint-WP $site", 0, self::PAT_NAME_MAX_LENGTH), ' -');
	}


	/**
	 * Get a new PAT
	 *
	 * @return string The new token.
	 * @throws TouchPointWP_Exception
	 * @throws TouchPointWP_WPError
	 */
	private function getNewPAT(): string
	{
		$host = $this->parent->host();

		if ( ! $host) {
			throw new TouchPointWP_Exception(__("Host appears to be missing from TouchPoint-WP configuration.", "TouchPoint-WP"), 170002);
		}

		$expires = Utilities::dateTimeNowPlus90D()->format("Y-m-d\TH:i:s");

		// Taken before the request: saving the options below can reload settings which have changed in the meantime.
		$issuedFor = $this->patSettingsHash();
		$auth      = $this->getBasicAuth(); // Kept so a retry can't send newly saved credentials to the old host.

		$r = $this->requestNewPAT(
			$host,
			$auth,
			'application/json',
			json_encode(['name' => $this->getPATName(), 'expiration' => $expires])
		);

		// TouchPoint versions from before tokens had names only accept the expiration date.
		if ($r['response']['code'] === Http::BAD_REQUEST) {
			$r = $this->requestNewPAT($host, $auth, 'text/plain', $expires);
		}

		if ($r['response']['code'] !== Http::OK) {
			throw new TouchPointWP_Exception("Error Creating PAT: " . $r['response']['code'], 179006);
		}

		$response = json_decode($r['body']);

		if (empty($response->personalAccessToken)) {
			throw new TouchPointWP_Exception("Error Creating PAT: TouchPoint returned no token.", 179006);
		}

		$saved = $this->storePAT([
			'token'    => $response->personalAccessToken,
			'expires'  => $response->expirationDate ?? null,
			'issued'   => time(),
			'settings' => $issuedFor
		]);

		if (!$saved) {
			// Nothing would remember this token, so don't leave it on the server.  The old one stays.
			$this->deletePATFromServer($response->personalAccessToken, $host, $auth);
			throw new TouchPointWP_Exception("The new TouchPoint PAT could not be saved.", 179009);
		}

		error_log("TouchPoint-WP INFO: PAT updated.");

		return $response->personalAccessToken;
	}


	/**
	 * Ask TouchPoint for a new PAT.
	 *
	 * @param string $host The TouchPoint host, with scheme.
	 * @param string $auth The Authorization header for that host.
	 * @param string $contentType The type of the body.
	 * @param string $body The request body.
	 *
	 * @return array The response from the Http request call.
	 * @throws TouchPointWP_WPError
	 */
	private function requestNewPAT(string $host, string $auth, string $contentType, string $body): array
	{
		$url = $host . "/api/v1/Account/CreateUserAccessToken";

		self::$apiCallLog[] = $url;

		$r = $this->getHttpClient()->request(
			$url,
			[
				'method'  => 'POST',
				'headers' => [
					'Authorization' => $auth,
					'Content-Type'  => $contentType
				],
				'body'    => $body,
				'timeout' => 5
			]
		);

		if ($r instanceof WP_Error) {
			throw new TouchPointWP_WPError($r);
		}

		return $r;
	}


	/**
	 * @return WP_Http|null
	 */
	protected final function getHttpClient(): ?WP_Http
	{
		if ($this->httpClient === null) {
			$this->httpClient = new WP_Http();
		}

		return $this->httpClient;
	}


	/**
	 * Check that we aren't hitting rate limits or have missing credentials.
	 *
	 * @throws TouchPointWP_Exception
	 */
	protected function checkApiValidity(): void
	{
		if ( ! $this->settings()->hasValidApiSettings()) {
			TouchPointWP::instance()->logoutServiceMaybe();
			throw new TouchPointWP_Exception(__("Invalid or incomplete API Settings.", "TouchPoint-WP"), 170001);
		}

		if (!self::$allowApiCalls) {
			TouchPointWP::instance()->logoutServiceMaybe();
			throw new TouchPointWP_Exception("TouchPoint has received too many requests.", 170009);
		}

		$mostCommon = "";
		if (count(self::$apiCallLog) > self::MAX_API_CALLS) {
			if ($this->parent->debug) {
				$counts = array_count_values(self::$apiCallLog);
				arsort($counts);
				$mostCommon = "  Most Common: " . key($counts);
			}

			TouchPointWP::instance()->logoutServiceMaybe();
			throw new TouchPointWP_Exception("Too many API calls have been attempted in this session.$mostCommon", 170009);
		}
	}


	/**
	 * @param WP_Error|array $response
	 *
	 * @return stdClass|array
	 * @throws TouchPointWP_Exception
	 * @throws TouchPointWP_WPError
	 */
	private static function parsePyApiResponse(WP_Error|array $response): array|stdClass
	{
		if ($response instanceof WP_Error) {
			TouchPointWP::instance()->logoutServiceMaybe();
			throw new TouchPointWP_WPError($response);
		}

		if ($response['response']['code'] === 429) {
			self::$allowApiCalls = false;
			TouchPointWP::instance()->logoutServiceMaybe();
			throw new TouchPointWP_Exception("TouchPoint has received too many requests.", 170009);
		}

		$respDecoded = json_decode($response['body']);

		if ($respDecoded === null) {
			TouchPointWP::instance()->logoutServiceMaybe();
			throw new TouchPointWP_Exception("Connection Error", 179000);
		}

		// Most likely the issue where a module import failed for no apparent reason.
		if (property_exists($respDecoded, 'output') &&
		    str_starts_with($respDecoded->output, "Traceback (most recent call last):")) {
			TouchPointWP::instance()->logoutServiceMaybe();
			throw new TouchPointWP_Exception("Script error: " . $respDecoded->output, 179001);
		}

		// Some other script error
		if (property_exists($respDecoded, 'output') && $respDecoded->output !== '') {
			TouchPointWP::instance()->logoutServiceMaybe();
			throw new TouchPointWP_Exception("Script error: " . $respDecoded->output, 179002);
		}

		// Error caught by error handling within Python script
		if (property_exists($respDecoded, 'message') && $respDecoded->message !== '') {
			TouchPointWP::instance()->logoutServiceMaybe();
			throw new TouchPointWP_Exception($respDecoded->message, 179003);
		}

		if ( ! property_exists($respDecoded->data, "VERSION") || $respDecoded->data->VERSION !== TouchPointWP::VERSION) {
			if (in_array("updateScripts", $respDecoded->data->a ?? [])) {
				if (class_exists("TouchPointWP_AdminAPI")) {
					TouchPointWP_AdminAPI::showError(
						__("The scripts on TouchPoint that interact with this plugin are out-of-date, and an automatic update failed.", "TouchPoint-WP")
					);
				}
			} else {
				self::instance()->settings()->updateDeployedScripts();
			}
		}

		return $respDecoded->data;
	}
}