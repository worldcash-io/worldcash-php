<?php

declare(strict_types=1);

namespace WorldCash\Tests;

use PHPUnit\Framework\TestCase;
use WorldCash\Collection;
use WorldCash\Exception\ApiConnectionException;
use WorldCash\Exception\ApiErrorException;
use WorldCash\Exception\AuthenticationException;
use WorldCash\Exception\IdempotencyException;
use WorldCash\Exception\InvalidRequestException;
use WorldCash\Exception\PermissionException;
use WorldCash\Exception\RateLimitException;
use WorldCash\Exception\WorldCashException;
use WorldCash\HttpClient;
use WorldCash\WorldCashClient;

final class ClientTest extends TestCase
{
    private const BASE_URL = 'https://api.example.test/v1';
    private const KEY_PATTERN = '/^[A-Za-z0-9_\-:.]{8,128}$/';

    private const TRANSFER = [
        'id' => 'tr_test_1',
        'object' => 'transfer',
        'livemode' => false,
        'kind' => 'p2p',
        'direction' => 'outgoing',
        'amount' => 25,
        'fee' => 0,
        'currency' => 'EUR',
        'status' => 'completed',
    ];

    private const REFUND = [
        'id' => 'trf_test_1',
        'object' => 'refund',
        'livemode' => false,
        'amount' => 10,
        'currency' => 'EUR',
        'status' => 'succeeded',
        'transfer' => 'tr_test_1',
        'reason' => 'Damaged item',
        'recipient' => null,
        'reference' => 'rfd_test_1',
        'source' => 'api',
        'created' => '2026-12-19T10:00:00.000Z',
    ];

    private const CARD = [
        'id' => 'card_test_1',
        'object' => 'card',
        'livemode' => false,
        'type' => 'virtual',
        'status' => 'frozen',
        'label' => 'Virtual Card',
        'last4' => '4242',
        'brand' => 'VISA',
        'expiry' => '12/2029',
        'currency' => 'EUR',
        'spending_limit' => 5000,
        'monthly_spent' => 0,
        'settings' => ['online_enabled' => true, 'abroad_enabled' => true, 'contactless' => true, 'atm_enabled' => false],
        'created' => '2026-12-19T10:00:00.000Z',
    ];

    /** @var list<float> */
    private array $sleeps = [];

    protected function setUp(): void
    {
        $this->sleeps = [];
    }

    /**
     * @param list<array<string, mixed>> $responses
     * @param array<string, mixed> $options
     *
     * @return array{0: WorldCashClient, 1: MockTransport}
     */
    private function client(array $responses, array $options = []): array
    {
        $transport = new MockTransport($responses);
        $client = new WorldCashClient('wc_test_abc123', array_merge([
            'base_url' => self::BASE_URL,
            'transport' => $transport,
            'sleep' => function (float $seconds): void {
                $this->sleeps[] = $seconds;
            },
        ], $options));

        return [$client, $transport];
    }

    /**
     * @return array<string, string>
     */
    private static function queryOf(string $url): array
    {
        $out = [];
        $query = (string) parse_url($url, PHP_URL_QUERY);
        foreach ($query === '' ? [] : explode('&', $query) as $pair) {
            [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $out[rawurldecode($key)] = rawurldecode($value);
        }

        return $out;
    }

    public function testRequiresAnApiKey(): void
    {
        $this->expectException(WorldCashException::class);
        $this->expectExceptionMessage('API key is required');
        new WorldCashClient('');
    }

    public function testLivemodeFollowsTheKeyPrefix(): void
    {
        $this->assertFalse((new WorldCashClient('wc_test_x', ['transport' => new MockTransport([])]))->livemode);
        $this->assertTrue((new WorldCashClient('wc_live_x', ['transport' => new MockTransport([])]))->livemode);
    }

    public function testSendsAuthVersionAndJsonHeadersAndReturnsTheObject(): void
    {
        [$wc, $transport] = $this->client([['status' => 201, 'body' => self::TRANSFER]]);
        $out = $wc->transfers->create([
            'amount' => 25,
            'currency' => 'EUR',
            'recipient' => ['username' => 'lena.k'],
            'note' => 'Dinner',
        ]);
        $this->assertSame(self::TRANSFER, $out);
        $call = $transport->calls[0];
        $this->assertSame(self::BASE_URL . '/transfers', $call['url']);
        $this->assertSame('POST', $call['method']);
        $this->assertSame('Bearer wc_test_abc123', $call['headers']['Authorization']);
        $this->assertSame('application/json', $call['headers']['Accept']);
        $this->assertSame('2026-12-19', $call['headers']['WorldCash-Version']);
        $this->assertSame('worldcash-php/1.1.0', $call['headers']['User-Agent']);
        $this->assertSame('application/json', $call['headers']['Content-Type']);
        $this->assertMatchesRegularExpression(self::KEY_PATTERN, $call['headers']['Idempotency-Key']);
        $this->assertSame(
            ['amount' => 25, 'currency' => 'EUR', 'recipient' => ['username' => 'lena.k'], 'note' => 'Dinner'],
            $call['body'],
        );
        $this->assertSame(30.0, $call['timeout']);
        $last = $wc->getLastResponse();
        $this->assertNotNull($last);
        $this->assertSame('req_test123', $last['request_id']);
        $this->assertSame(201, $last['status']);
    }

    public function testUsesACallerSuppliedIdempotencyKey(): void
    {
        [$wc, $transport] = $this->client([['status' => 201, 'body' => self::TRANSFER]]);
        $wc->transfers->create(
            ['amount' => 1, 'currency' => 'EUR', 'recipient' => ['pay_id' => '1234567890']],
            ['idempotency_key' => 'order-1042-payout'],
        );
        $this->assertSame('order-1042-payout', $transport->calls[0]['headers']['Idempotency-Key']);
    }

    public function testGeneratedIdempotencyKeysAreValidAndUnique(): void
    {
        $a = HttpClient::newIdempotencyKey();
        $b = HttpClient::newIdempotencyKey();
        $this->assertMatchesRegularExpression(self::KEY_PATTERN, $a);
        $this->assertStringStartsWith('wc-php-', $a);
        $this->assertNotSame($a, $b);
    }

    public function testGetRequestsCarryNoIdempotencyKeyOrBody(): void
    {
        [$wc, $transport] = $this->client([['body' => self::TRANSFER]]);
        $wc->transfers->retrieve('tr_test_1');
        $this->assertSame('GET', $transport->calls[0]['method']);
        $this->assertArrayNotHasKey('Idempotency-Key', $transport->calls[0]['headers']);
        $this->assertNull($transport->calls[0]['raw_body']);
    }

    public function testEncodesListFiltersIncludingCreatedRangesAndDates(): void
    {
        [$wc, $transport] = $this->client([
            ['body' => ['object' => 'list', 'url' => '/api/v1/transfers', 'data' => [], 'has_more' => false, 'next_cursor' => null]],
        ]);
        $wc->transfers->list([
            'direction' => 'all',
            'limit' => 10,
            'include_total_count' => true,
            'status' => null,
            'created' => ['gte' => new \DateTimeImmutable('2026-01-01T00:00:00Z'), 'lte' => 1767225600],
        ]);
        $url = $transport->calls[0]['url'];
        $this->assertSame('/v1/transfers', parse_url($url, PHP_URL_PATH));
        $query = self::queryOf($url);
        $this->assertSame('all', $query['direction']);
        $this->assertSame('10', $query['limit']);
        $this->assertSame('true', $query['include_total_count']);
        $this->assertSame('2026-01-01T00:00:00.000Z', $query['created[gte]']);
        $this->assertSame('1767225600', $query['created[lte]']);
        $this->assertArrayNotHasKey('status', $query);
        $this->assertSame('?c=x%20y', HttpClient::encodeQuery(['a' => null, 'b' => null, 'c' => 'x y']));
        $this->assertSame('?created%5Bgte%5D=1', HttpClient::encodeQuery(['created' => ['gte' => 1, 'lte' => null]]));
        $this->assertSame('', HttpClient::encodeQuery([]));
    }

    public function testEscapesIdsInPaths(): void
    {
        [$wc, $transport] = $this->client([['body' => self::TRANSFER]]);
        $wc->transfers->retrieve('a/b?c');
        $this->assertSame(self::BASE_URL . '/transfers/a%2Fb%3Fc', $transport->calls[0]['url']);
    }

    public function testRejectsAnEmptyId(): void
    {
        [$wc, $transport] = $this->client([]);
        try {
            $wc->transfers->retrieve('');
            $this->fail('Expected an exception');
        } catch (\InvalidArgumentException $e) {
            $this->assertSame('An object id is required', $e->getMessage());
        }
        $this->assertSame([], $transport->calls);
    }

    public function testAutoPaginationWalksEveryPageWithStartingAfter(): void
    {
        $page = static fn (array $ids, bool $more, ?string $cursor): array => [
            'body' => [
                'object' => 'list',
                'url' => '/api/v1/transactions',
                'data' => array_map(static fn (string $id): array => ['id' => $id, 'object' => 'transaction'], $ids),
                'has_more' => $more,
                'next_cursor' => $cursor,
            ],
        ];
        [$wc, $transport] = $this->client([$page(['t1', 't2'], true, 't2'), $page(['t3'], true, 't3'), $page([], false, null)]);
        $first = $wc->transactions->list(['limit' => 2, 'currency' => 'EUR']);
        $this->assertInstanceOf(Collection::class, $first);
        $seen = [];
        foreach ($first->autoPagingIterator() as $tx) {
            $seen[] = $tx['id'];
        }
        $this->assertSame(['t1', 't2', 't3'], $seen);
        $this->assertCount(3, $transport->calls);
        $second = self::queryOf($transport->calls[1]['url']);
        $this->assertSame('t2', $second['starting_after']);
        $this->assertSame('EUR', $second['currency']);
        $this->assertSame('2', $second['limit']);
        $this->assertSame('t3', self::queryOf($transport->calls[2]['url'])['starting_after']);
    }

    public function testAListCallReturnsOnePageAndIterationCanStopEarly(): void
    {
        $body = ['object' => 'list', 'url' => '/api/v1/events', 'data' => [['id' => 'e1'], ['id' => 'e2']], 'has_more' => true, 'next_cursor' => 'e2', 'total_count' => 7];
        [$wc, $transport] = $this->client([['body' => $body]]);
        $page = $wc->events->list(['limit' => 2]);
        $this->assertCount(2, $page);
        $this->assertCount(2, $page->data);
        $this->assertTrue($page->hasMore);
        $this->assertSame('e2', $page->nextCursor);
        $this->assertSame(7, $page->totalCount);
        $this->assertSame('list', $page['object']);
        $this->assertTrue($page['has_more']);
        $this->assertSame('e1', $page[0]['id']);
        $this->assertTrue(isset($page[1]));
        $this->assertFalse(isset($page[2]));
        $ids = [];
        foreach ($page as $event) {
            $ids[] = $event['id'];
        }
        $this->assertSame(['e1', 'e2'], $ids);
        foreach ($page->autoPagingIterator() as $event) {
            $this->assertSame('e1', $event['id']);
            break;
        }
        $this->assertSame($body, $page->toArray());
        $this->assertCount(1, $transport->calls);
    }

    public function testCollectionsAreReadOnly(): void
    {
        $list = new Collection(['object' => 'list', 'data' => [], 'has_more' => false, 'next_cursor' => null]);
        $this->expectException(\LogicException::class);
        $list['data'] = [];
    }

    public function testMapsApiErrorsToTypedErrors(): void
    {
        $cases = [
            [400, 'invalid_request_error', InvalidRequestException::class],
            [401, 'authentication_error', AuthenticationException::class],
            [403, 'permission_error', PermissionException::class],
            [422, 'idempotency_error', IdempotencyException::class],
        ];
        foreach ($cases as [$status, $type, $class]) {
            $body = ['error' => ['type' => $type, 'code' => 'some_code', 'message' => 'Nope', 'param' => 'amount']];
            [$wc] = $this->client([['status' => $status, 'body' => $body]]);
            try {
                $wc->me->retrieve();
                $this->fail('Expected ' . $class);
            } catch (WorldCashException $e) {
                $this->assertInstanceOf($class, $e, $type);
                $this->assertSame($type, $e->getErrorType());
                $this->assertSame($status, $e->getHttpStatus());
                $this->assertSame('some_code', $e->getErrorCode());
                $this->assertSame('amount', $e->getParam());
                $this->assertSame('Nope', $e->getMessage());
                $this->assertSame('req_test123', $e->getRequestId());
                $this->assertSame('req_test123', $e->getHeaders()['x-request-id']);
                $this->assertSame($body, $e->getJsonBody());
                $this->assertSame($body, json_decode((string) $e->getHttpBody(), true));
            }
        }
    }

    public function testFallsBackOnTheHttpStatusWithoutAnErrorType(): void
    {
        $cases = [
            [401, AuthenticationException::class, 'authentication_error'],
            [403, PermissionException::class, 'permission_error'],
            [404, InvalidRequestException::class, 'invalid_request_error'],
        ];
        foreach ($cases as [$status, $class, $type]) {
            [$wc] = $this->client([['status' => $status, 'raw' => 'nope']]);
            try {
                $wc->me->retrieve();
                $this->fail('Expected ' . $class);
            } catch (WorldCashException $e) {
                $this->assertInstanceOf($class, $e);
                $this->assertSame($type, $e->getErrorType());
                $this->assertSame(sprintf('Request failed with status %d', $status), $e->getMessage());
            }
        }
    }

    public function testInsufficientFundsIsAnInvalidRequestErrorAndIsNotRetried(): void
    {
        [$wc, $transport] = $this->client([
            ['status' => 400, 'body' => ['error' => ['type' => 'invalid_request_error', 'code' => 'insufficient_funds', 'message' => 'Insufficient balance']]],
        ]);
        try {
            $wc->transfers->create(['amount' => 666.66, 'currency' => 'EUR', 'recipient' => ['username' => 'x']]);
            $this->fail('Expected InvalidRequestException');
        } catch (InvalidRequestException $e) {
            $this->assertSame('insufficient_funds', $e->getErrorCode());
        }
        $this->assertCount(1, $transport->calls);
        $this->assertSame(666.66, $transport->calls[0]['body']['amount']);
    }

    public function testRetries5xxWithTheSameIdempotencyKeyThenSucceeds(): void
    {
        [$wc, $transport] = $this->client(
            [
                ['status' => 503, 'body' => ['error' => ['type' => 'api_error', 'code' => 'unavailable', 'message' => 'down']]],
                ['status' => 201, 'body' => self::TRANSFER],
            ],
            ['max_retries' => 2],
        );
        $out = $wc->transfers->create(['amount' => 25, 'currency' => 'EUR', 'recipient' => ['username' => 'lena.k']]);
        $this->assertSame('tr_test_1', $out['id']);
        $this->assertCount(2, $transport->calls);
        $this->assertSame($transport->calls[0]['headers']['Idempotency-Key'], $transport->calls[1]['headers']['Idempotency-Key']);
        $this->assertCount(1, $this->sleeps);
        $this->assertGreaterThanOrEqual(0.375, $this->sleeps[0]);
        $this->assertLessThanOrEqual(0.625, $this->sleeps[0]);
    }

    public function testBackoffDoublesAndIsCapped(): void
    {
        $down = ['status' => 502, 'body' => ['error' => ['type' => 'api_error', 'message' => 'down']]];
        [$wc, $transport] = $this->client(array_fill(0, 6, $down), ['max_retries' => 5]);
        try {
            $wc->me->retrieve();
            $this->fail('Expected ApiErrorException');
        } catch (ApiErrorException $e) {
            $this->assertSame(502, $e->getHttpStatus());
        }
        $this->assertCount(6, $transport->calls);
        $bases = [0.5, 1.0, 2.0, 4.0, 8.0];
        $this->assertCount(5, $this->sleeps);
        foreach ($bases as $i => $base) {
            $this->assertGreaterThanOrEqual($base * 0.75, $this->sleeps[$i]);
            $this->assertLessThanOrEqual($base * 1.25, $this->sleeps[$i]);
        }
    }

    public function testHonoursRetryAfterOn429AndGivesUpAfterMaxRetries(): void
    {
        $limited = [
            'status' => 429,
            'headers' => ['retry-after' => '0'],
            'body' => ['error' => ['type' => 'rate_limit_error', 'code' => 'rate_limited', 'message' => 'Slow down']],
        ];
        [$wc, $transport] = $this->client([$limited, $limited], ['max_retries' => 1]);
        try {
            $wc->accounts->list();
            $this->fail('Expected RateLimitException');
        } catch (RateLimitException $e) {
            $this->assertSame(0.0, $e->getRetryAfter());
        }
        $this->assertCount(2, $transport->calls);
        $this->assertSame([0.0], $this->sleeps);
    }

    public function testRetryAfterIsCappedAt60Seconds(): void
    {
        $limited = [
            'status' => 429,
            'headers' => ['Retry-After' => '120'],
            'body' => ['error' => ['type' => 'rate_limit_error', 'message' => 'Slow down']],
        ];
        [$wc] = $this->client([$limited, ['body' => ['id' => 'x']]], ['max_retries' => 1]);
        $wc->me->retrieve();
        $this->assertSame([60.0], $this->sleeps);
    }

    public function testRetriesARequestThatIsStillInProgress(): void
    {
        $busy = [
            'status' => 409,
            'headers' => ['retry-after' => '0'],
            'body' => ['error' => ['type' => 'idempotency_error', 'code' => 'idempotency_in_progress', 'message' => 'Busy']],
        ];
        [$wc, $transport] = $this->client([$busy, ['status' => 201, 'body' => self::TRANSFER]]);
        $wc->transfers->create(['amount' => 1, 'currency' => 'EUR', 'recipient' => ['username' => 'a']]);
        $this->assertCount(2, $transport->calls);
    }

    public function testOther409ErrorsAreNotRetried(): void
    {
        $conflict = [
            'status' => 409,
            'body' => ['error' => ['type' => 'idempotency_error', 'code' => 'idempotency_key_reused', 'message' => 'Reused']],
        ];
        [$wc, $transport] = $this->client([$conflict]);
        $this->expectException(IdempotencyException::class);
        try {
            $wc->transfers->create(['amount' => 1, 'currency' => 'EUR', 'recipient' => ['username' => 'a']]);
        } finally {
            $this->assertCount(1, $transport->calls);
        }
    }

    public function testNetworkFailuresBecomeApiConnectionExceptionAfterRetries(): void
    {
        [$wc, $transport] = $this->client(
            [['throw' => new \RuntimeException('network unreachable')], ['throw' => new \RuntimeException('network unreachable')]],
            ['max_retries' => 1],
        );
        try {
            $wc->me->retrieve();
            $this->fail('Expected ApiConnectionException');
        } catch (ApiConnectionException $e) {
            $this->assertStringContainsString('network unreachable', $e->getMessage());
            $this->assertSame('connection_error', $e->getErrorType());
            $this->assertInstanceOf(\RuntimeException::class, $e->getPrevious());
        }
        $this->assertCount(2, $transport->calls);
        $this->assertCount(1, $this->sleeps);
    }

    public function testA500WithoutJsonIsAnApiError(): void
    {
        [$wc] = $this->client([['status' => 500, 'raw' => 'Internal Server Error']], ['max_retries' => 0]);
        try {
            $wc->me->retrieve();
            $this->fail('Expected ApiErrorException');
        } catch (ApiErrorException $e) {
            $this->assertSame(500, $e->getHttpStatus());
            $this->assertSame('Internal Server Error', $e->getHttpBody());
        }
    }

    public function testASuccessWithoutJsonIsAnApiError(): void
    {
        [$wc] = $this->client([['status' => 200, 'raw' => '<html>']]);
        $this->expectException(ApiErrorException::class);
        $this->expectExceptionMessage('Invalid JSON');
        $wc->me->retrieve();
    }

    public function testResourcePaths(): void
    {
        $ok = ['body' => ['id' => 'x']];
        [$wc, $transport] = $this->client(array_fill(0, 20, $ok));
        $wc->me->retrieve();
        $wc->balances->list(['currency' => 'EUR']);
        $wc->recipients->lookup('@lena.k');
        $wc->paymentRequests->create([
            'amount' => 40,
            'currency' => 'GBP',
            'payer' => ['username' => 'sam.r'],
            'expires_at' => new \DateTimeImmutable('2027-01-01T00:00:00Z'),
        ]);
        $wc->paymentRequests->cancel('pr_1');
        $wc->paymentLinks->create(['amount' => 15, 'currency' => 'EUR']);
        $wc->exchange->quotes->create(['from_currency' => 'EUR', 'to_currency' => 'USD', 'amount' => 1000]);
        $wc->exchange->conversions->create(['quote' => 'qt_abc.def']);
        $wc->exchange->rates->list(['base' => 'EUR']);
        $wc->webhookEndpoints->create(['url' => 'https://example.com/hook', 'enabled_events' => ['*']]);
        $wc->webhookEndpoints->update('we_1', ['disabled' => true]);
        $wc->webhookEndpoints->delete('we_1');
        $wc->webhookEndpoints->rotateSecret('we_1');
        $wc->webhookEndpoints->test('we_1');
        $wc->webhookEndpoints->listDeliveries('we_1', ['status' => 'failed']);
        $wc->webhookDeliveries->redeliver('whd_1');
        $wc->events->retrieve('evt_1');
        $wc->accounts->create(['currency' => 'CHF']);
        $wc->cards->list();
        $wc->payments->create(['amount' => 10, 'currency' => 'EUR', 'metadata' => ['order' => '1042']]);

        $got = array_map(
            static fn (array $call): string => $call['method'] . ' ' . str_replace(self::BASE_URL, '', $call['url']),
            $transport->calls,
        );
        $this->assertSame([
            'GET /me',
            'GET /balances?currency=EUR',
            'GET /recipients/lookup?q=%40lena.k',
            'POST /payment_requests',
            'POST /payment_requests/pr_1/cancel',
            'POST /payment_links',
            'POST /exchange/quotes',
            'POST /exchange/conversions',
            'GET /exchange-rates?base=EUR',
            'POST /webhook_endpoints',
            'POST /webhook_endpoints/we_1',
            'DELETE /webhook_endpoints/we_1',
            'POST /webhook_endpoints/we_1/rotate_secret',
            'POST /webhook_endpoints/we_1/test',
            'GET /webhook_endpoints/we_1/deliveries?status=failed',
            'POST /webhook_deliveries/whd_1/redeliver',
            'GET /events/evt_1',
            'POST /accounts',
            'GET /cards',
            'POST /payments',
        ], $got);
        $this->assertSame('2027-01-01T00:00:00.000Z', $transport->calls[3]['body']['expires_at']);
        $this->assertSame('{}', $transport->calls[4]['raw_body']);
        $this->assertSame('{"quote":"qt_abc.def"}', $transport->calls[7]['raw_body']);
        $this->assertSame('{"url":"https://example.com/hook","enabled_events":["*"]}', $transport->calls[9]['raw_body']);
        $this->assertSame(['disabled' => true], $transport->calls[10]['body']);
        $this->assertNull($transport->calls[11]['raw_body']);
        foreach ($transport->calls as $call) {
            if ($call['method'] === 'POST') {
                $this->assertMatchesRegularExpression(self::KEY_PATTERN, $call['headers']['Idempotency-Key']);
            } else {
                $this->assertArrayNotHasKey('Idempotency-Key', $call['headers']);
            }
        }
    }

    public function testRefundsCreatePostsThePaymentAmountAndReason(): void
    {
        [$wc, $transport] = $this->client([['status' => 201, 'body' => self::REFUND], ['status' => 201, 'body' => self::REFUND]]);
        $out = $wc->refunds->create(['transfer' => 'tr_test_1', 'amount' => 10, 'reason' => 'Damaged item']);
        $this->assertSame(self::REFUND, $out);
        $call = $transport->calls[0];
        $this->assertSame('POST', $call['method']);
        $this->assertSame(self::BASE_URL . '/refunds', $call['url']);
        $this->assertSame(['transfer' => 'tr_test_1', 'amount' => 10, 'reason' => 'Damaged item'], $call['body']);
        $this->assertStringStartsWith('wc-php-', $call['headers']['Idempotency-Key']);

        $wc->refunds->create(['transfer' => 'tr_test_1'], ['idempotency_key' => 'refund-order-1042']);
        $this->assertSame('{"transfer":"tr_test_1"}', $transport->calls[1]['raw_body']);
        $this->assertSame('refund-order-1042', $transport->calls[1]['headers']['Idempotency-Key']);
    }

    public function testRefundsListFiltersByPaymentAndWalksEveryPage(): void
    {
        $page = static fn (array $ids, bool $more, ?string $cursor): array => [
            'body' => [
                'object' => 'list',
                'url' => '/api/v1/refunds',
                'data' => array_map(static fn (string $id): array => array_merge(self::REFUND, ['id' => $id]), $ids),
                'has_more' => $more,
                'next_cursor' => $cursor,
            ],
        ];
        [$wc, $transport] = $this->client([$page(['trf_1', 'trf_2'], true, 'trf_2'), $page(['trf_3'], false, null)]);
        $first = $wc->refunds->list([
            'transfer' => 'tr_test_1',
            'limit' => 2,
            'created' => ['gt' => '2026-12-01T00:00:00Z', 'lt' => 1798761600],
        ]);
        $this->assertInstanceOf(Collection::class, $first);
        $seen = [];
        foreach ($first->autoPagingIterator() as $refund) {
            $seen[] = $refund['id'];
        }
        $this->assertSame(['trf_1', 'trf_2', 'trf_3'], $seen);
        $this->assertCount(2, $transport->calls);
        $this->assertSame('GET', $transport->calls[0]['method']);
        $this->assertSame('/v1/refunds', parse_url($transport->calls[0]['url'], PHP_URL_PATH));
        $query = self::queryOf($transport->calls[0]['url']);
        $this->assertSame('tr_test_1', $query['transfer']);
        $this->assertSame('2', $query['limit']);
        $this->assertSame('2026-12-01T00:00:00Z', $query['created[gt]']);
        $this->assertSame('1798761600', $query['created[lt]']);
        $second = self::queryOf($transport->calls[1]['url']);
        $this->assertSame('trf_2', $second['starting_after']);
        $this->assertSame('tr_test_1', $second['transfer']);
    }

    public function testRefundsRetrieveAndRefundTransfers(): void
    {
        $empty = ['object' => 'list', 'url' => '/api/v1/transfers', 'data' => [], 'has_more' => false, 'next_cursor' => null];
        [$wc, $transport] = $this->client([['body' => self::REFUND], ['body' => $empty]]);
        $this->assertSame('refund', $wc->refunds->retrieve('trf_test_1')['object']);
        $wc->transfers->list(['kind' => 'refund']);
        $this->assertSame('GET', $transport->calls[0]['method']);
        $this->assertSame(self::BASE_URL . '/refunds/trf_test_1', $transport->calls[0]['url']);
        $this->assertArrayNotHasKey('Idempotency-Key', $transport->calls[0]['headers']);
        $this->assertSame('refund', self::queryOf($transport->calls[1]['url'])['kind']);
    }

    public function testCardsRetrieveFreezeAndUnfreeze(): void
    {
        [$wc, $transport] = $this->client([
            ['body' => self::CARD],
            ['body' => self::CARD],
            ['body' => array_merge(self::CARD, ['status' => 'active'])],
        ]);
        $card = $wc->cards->retrieve('card_test_1');
        $frozen = $wc->cards->freeze('card_test_1', ['idempotency_key' => 'freeze-card-1']);
        $active = $wc->cards->unfreeze('card_test_1');
        $this->assertFalse($card['settings']['atm_enabled']);
        $this->assertSame('frozen', $frozen['status']);
        $this->assertSame('active', $active['status']);
        $got = array_map(
            static fn (array $call): string => $call['method'] . ' ' . str_replace(self::BASE_URL, '', $call['url']),
            $transport->calls,
        );
        $this->assertSame(['GET /cards/card_test_1', 'POST /cards/card_test_1/freeze', 'POST /cards/card_test_1/unfreeze'], $got);
        $this->assertArrayNotHasKey('Idempotency-Key', $transport->calls[0]['headers']);
        $this->assertSame('freeze-card-1', $transport->calls[1]['headers']['Idempotency-Key']);
        $this->assertStringStartsWith('wc-php-', $transport->calls[2]['headers']['Idempotency-Key']);
        $this->assertSame('{}', $transport->calls[1]['raw_body']);
        $this->assertSame('{}', $transport->calls[2]['raw_body']);
        try {
            $wc->cards->freeze('');
            $this->fail('Expected an exception');
        } catch (\InvalidArgumentException $e) {
            $this->assertSame('An object id is required', $e->getMessage());
        }
        $this->assertCount(3, $transport->calls);
    }

    public function testKycRetrieveReturnsTheVerificationStatus(): void
    {
        $check = [
            'id' => 'kyc_usr_1',
            'object' => 'kyc_check',
            'livemode' => false,
            'account_id' => 'usr_1',
            'account_type' => 'personal',
            'status' => 'approved',
            'can_move_money' => true,
            'documents' => [[
                'id' => 'doc_test_identity',
                'type' => 'passport',
                'status' => 'approved',
                'submitted' => '2026-12-19T10:00:00.000Z',
                'reviewed' => '2026-12-19T10:00:00.000Z',
            ]],
            'decided' => '2026-12-19T10:00:00.000Z',
        ];
        [$wc, $transport] = $this->client([['body' => $check]]);
        $out = $wc->kyc->retrieve();
        $this->assertSame($check, $out);
        $this->assertTrue($out['can_move_money']);
        $this->assertSame('GET', $transport->calls[0]['method']);
        $this->assertSame(self::BASE_URL . '/kyc', $transport->calls[0]['url']);
        $this->assertNull($transport->calls[0]['raw_body']);
    }
}
