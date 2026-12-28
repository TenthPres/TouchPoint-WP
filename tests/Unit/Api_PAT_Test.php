<?php

namespace tp\TouchPointWP\Tests\Unit;

use ReflectionClass;
use tp\TouchPointWP\Api;
use tp\TouchPointWP\Settings;
use tp\TouchPointWP\Tests\TestCase;
use tp\TouchPointWP\TouchPointWP;

/**
 * Tests for how the API's Personal Access Token is obtained and replaced.
 */
class Api_PAT_Test extends TestCase
{
    /** @var array<array{string, array}> The requests sent, as URL and arguments. */
    public array $sent = [];

    /** @var int[] The status codes to answer with, in order, for anything other than token management. */
    public array $apiCodes = [];

    /** @var int[] The status codes to answer token creation with, in order. */
    public array $createCodes = [];

    /** @var array<string, string> Options which change while a token is being created. */
    private array $changeOnCreate = [];

    private Api $api;
    private ?object $wpdbBefore;

    protected function set_up(): void
    {
        parent::set_up();

        $this->sent        = [];
        $this->apiCodes    = [];
        $this->createCodes    = [];
        $this->changeOnCreate = [];
        $this->wpdbBefore  = $GLOBALS['wpdb'] ?? null;
        unset($GLOBALS['wpdb']);
        self::setStatic(Api::class, 'apiCallLog', []);

        foreach (['host' => 'tp.example.org', 'api_user' => 'u', 'api_pass' => 'p', 'api_script_name' => 's'] as $k => $v) {
            $this->setOption("tp_$k", $v);
        }

        $parent           = (new ReflectionClass(TouchPointWP::class))->newInstanceWithoutConstructor();
        $parent->settings = (new ReflectionClass(Settings::class))->newInstanceWithoutConstructor();
        $this->api        = new Api($parent);

        $client = new class ($this) extends \WP_Http {
            public function __construct(private Api_PAT_Test $test)
            {
            }

            public function request($url, $args = [])
            {
                return $this->test->answer($url, $args);
            }
        };
        $property = (new ReflectionClass(Api::class))->getProperty('httpClient');
        $property->setAccessible(true);
        $property->setValue($this->api, $client);
    }

    protected function tear_down(): void
    {
        unset($GLOBALS['_wp_unsaveable_options']);
        $GLOBALS['wpdb'] = $this->wpdbBefore;
        parent::tear_down();
    }

    public function answer(string $url, array $args): array
    {
        $this->sent[] = [$url, $args];
        $body         = '{}';

        if (str_ends_with($url, 'CreateUserAccessToken')) {
            $code = array_shift($this->createCodes) ?? 200;
            foreach ($this->changeOnCreate as $option => $value) {
                $this->setOption($option, $value);
            }
            $body = json_encode(['personalAccessToken' => 'new-token', 'expirationDate' => '2999-01-01T00:00:00']);
        } elseif (str_ends_with($url, 'DeleteUserAccessToken')) {
            $code = 204;
        } else {
            $code = array_shift($this->apiCodes) ?? 200;
        }

        return ['response' => ['code' => $code], 'body' => $body];
    }

    private function endpoints(): array
    {
        return array_map(fn($r) => basename($r[0]), $this->sent);
    }

    private function haveToken(string $expires = '2999-01-01T00:00:00', int $issued = 0): void
    {
        $this->setOption('tp_api_pat_record', ['token' => 'old-token', 'expires' => $expires, 'issued' => $issued]);
    }

    public function testNewTokenIsNamedForTheSite(): void
    {
        $this->api->get('Lookup/x');

        $body = json_decode($this->sent[0][1]['body']);
        $this->assertSame('TouchPoint-WP www-example-org-blog', $body->name);
        $this->assertNotEmpty($body->expiration);
        $this->assertSame(['CreateUserAccessToken', 'x'], $this->endpoints());
    }

    public function testExpiringTokenIsReplacedOnceAndOldOneDeletedAfterwards(): void
    {
        $this->haveToken('2000-01-01T00:00:00');

        $this->api->get('Lookup/x');
        $this->api->get('Lookup/x');

        $this->assertSame(['CreateUserAccessToken', 'DeleteUserAccessToken', 'x', 'x'], $this->endpoints());
        $this->assertSame('old-token', $this->sent[1][1]['body']);
    }

    public function testRepeatedUnauthorizedDoesNotKeepReplacingTheToken(): void
    {
        $this->haveToken();
        $this->apiCodes = [401, 401, 401];

        $this->api->get('Lookup/x');
        $this->api->get('Lookup/x');

        $this->assertSame(
            ['x', 'CreateUserAccessToken', 'DeleteUserAccessToken', 'x', 'x'],
            $this->endpoints()
        );
    }

    public function testTokenReplacedByAnotherRequestIsReused(): void
    {
        $this->haveToken();
        $this->apiCodes = [401];
        $GLOBALS['wpdb'] = new class {
            public function prepare($query)
            {
                return $query;
            }

            public function get_var($query)
            {
                // Another request replaces the token while this one waits for the lock.
                if (str_contains($query, 'GET_LOCK')) {
                    $GLOBALS['_wp_options']['tp_api_pat_record'] = ['token' => 'their-token'];
                }

                return 1;
            }
        };

        $this->api->get('Lookup/x');

        $this->assertSame(['x', 'x'], $this->endpoints());
        $this->assertSame('PAT their-token', $this->sent[1][1]['headers']['Authorization']);
    }

    public function testOldTokenIsKeptWhenANewOneCannotBeCreated(): void
    {
        $this->haveToken('2000-01-01T00:00:00');
        $this->createCodes = [500];

        try {
            $this->api->get('Lookup/x');
            $this->fail('Expected an exception.');
        } catch (\tp\TouchPointWP\TouchPointWP_Exception) {
        }

        $this->assertSame(['CreateUserAccessToken'], $this->endpoints());
        $this->assertSame('old-token', get_option('tp_api_pat_record')['token']);
    }

    public function testTokenIssuedUnderOtherSettingsIsReplaced(): void
    {
        $this->haveToken(issued: time());
        $this->setOption('tp_api_pat_record', ['settings' => 'for-another-host'] + get_option('tp_api_pat_record'));

        $this->api->get('Lookup/x');

        // The old token isn't sent to a host or account it wasn't issued under.
        $this->assertSame(['CreateUserAccessToken', 'x'], $this->endpoints());
    }

    public function testSettingsChangedDuringCreationSendNoTokenToTheNewHost(): void
    {
        $this->haveToken('2000-01-01T00:00:00');
        $this->changeOnCreate = ['tp_host' => 'new.example.org'];

        try {
            $this->api->get('Lookup/x');
            $this->fail('Expected an exception.');
        } catch (\tp\TouchPointWP\TouchPointWP_Exception) {
        }

        // The old token is deleted where it came from, and nothing is sent to the new host.
        $this->assertSame(['CreateUserAccessToken', 'DeleteUserAccessToken'], $this->endpoints());
        $this->assertStringStartsWith('https://tp.example.org/', $this->sent[1][0]);
        $this->assertSame(
            hash('sha256', implode("\n", ['tp.example.org', 'u', 'p'])),
            get_option('tp_api_pat_record')['settings']
        );
    }

    public function testHostChangedWhileWaitingGetsTheTokenAndTheRequest(): void
    {
        $this->haveToken('2000-01-01T00:00:00');
        $GLOBALS['wpdb'] = new class {
            public function prepare($query)
            {
                return $query;
            }

            public function get_var($query)
            {
                // Another request changes the host and stores a token for it while this one waits for the lock.
                if (str_contains($query, 'GET_LOCK')) {
                    $GLOBALS['_wp_options']['tp_host']           = 'new.example.org';
                    $GLOBALS['_wp_options']['tp_api_pat_record'] = ['token' => 'their-token'];
                }

                return 1;
            }
        };

        $this->api->get('Lookup/x');

        $this->assertSame('https://new.example.org/api/Lookup/x', $this->sent[0][0]);
        $this->assertSame('PAT their-token', $this->sent[0][1]['headers']['Authorization']);
    }

    /**
     * @dataProvider unavailableLocks
     */
    public function testNoTokenIsCreatedWithoutTheLock(?int $result): void
    {
        $this->haveToken('2000-01-01T00:00:00');
        $GLOBALS['wpdb'] = $this->lockAnswering($result);

        try {
            $this->api->get('Lookup/x');
            $this->fail('Expected an exception.');
        } catch (\tp\TouchPointWP\TouchPointWP_Exception) {
        }

        $this->assertSame([], $this->endpoints());
    }

    public static function unavailableLocks(): array
    {
        return ['held elsewhere' => [0], 'query failed' => [null]];
    }

    public function testTokenInItsLastDayIsUsedWhileAnotherRequestReplacesIt(): void
    {
        $this->haveToken(gmdate('Y-m-d\TH:i:s', time() + 3600));
        $GLOBALS['wpdb'] = $this->lockAnswering(0);

        $this->api->get('Lookup/x');

        $this->assertSame(['x'], $this->endpoints());
    }

    private function lockAnswering(?int $result): object
    {
        return new class ($result) {
            public function __construct(private ?int $result)
            {
            }

            public function prepare($query)
            {
                return $query;
            }

            public function get_var($query)
            {
                return $this->result;
            }
        };
    }

    public function testTokenStoredByAnEarlierVersionIsUsedThenMovedToTheRecord(): void
    {
        $this->setOption('tp_api_pat', 'legacy-token');
        $this->setOption('tp_api_pat_expires', '2999-01-01T00:00:00');
        $this->apiCodes = [200, 401];

        $this->api->get('Lookup/x');
        $this->api->get('Lookup/x');

        $this->assertSame('PAT legacy-token', $this->sent[0][1]['headers']['Authorization']);
        $this->assertSame('new-token', get_option('tp_api_pat_record')['token']);
        $this->assertNull(get_option('tp_api_pat', null));
    }

    public function testTokenWhichCannotBeSavedIsRemovedAndTheOldOneKept(): void
    {
        $this->haveToken('2000-01-01T00:00:00');
        $GLOBALS['_wp_unsaveable_options'] = ['tp_api_pat_record'];

        try {
            $this->api->get('Lookup/x');
            $this->fail('Expected an exception.');
        } catch (\tp\TouchPointWP\TouchPointWP_Exception) {
        }

        $this->assertSame(['CreateUserAccessToken', 'DeleteUserAccessToken'], $this->endpoints());
        $this->assertSame('new-token', $this->sent[1][1]['body']);
        $this->assertSame('old-token', get_option('tp_api_pat_record')['token']);
    }

    public function testSavedSettingsChangeReplacesTheTokenRightAway(): void
    {
        $this->haveToken();

        $this->api->invalidatePAT();
        $this->setOption('tp_api_pass', 'changed');
        $this->api->renewPAT();
        $this->api->renewPAT();

        $this->assertSame(['DeleteUserAccessToken', 'CreateUserAccessToken'], $this->endpoints());
        $this->assertSame('Basic ' . base64_encode('u:p'), $this->sent[0][1]['headers']['Authorization']);
        $this->assertSame('Basic ' . base64_encode('u:changed'), $this->sent[1][1]['headers']['Authorization']);
    }

    public function testRenewingAfterASaveDoesNotThrow(): void
    {
        $this->createCodes = [401];

        $this->api->renewPAT();

        $this->assertSame(['CreateUserAccessToken'], $this->endpoints());
    }

    public function testServerWithoutTokenNamesGetsTheDateAlone(): void
    {
        $this->createCodes = [400];

        $this->api->get('Lookup/x');

        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT[\d:]{8}$/', $this->sent[1][1]['body']);
    }
}
