<?php

declare(strict_types=1);

namespace WorldCash;

use WorldCash\Resource\Accounts;
use WorldCash\Resource\Balances;
use WorldCash\Resource\Cards;
use WorldCash\Resource\Events;
use WorldCash\Resource\Exchange;
use WorldCash\Resource\Kyc;
use WorldCash\Resource\Me;
use WorldCash\Resource\PaymentLinks;
use WorldCash\Resource\PaymentRequests;
use WorldCash\Resource\Payments;
use WorldCash\Resource\Recipients;
use WorldCash\Resource\Refunds;
use WorldCash\Resource\Transactions;
use WorldCash\Resource\Transfers;
use WorldCash\Resource\WebhookDeliveries;
use WorldCash\Resource\WebhookEndpoints;

/**
 * World Cash API client.
 *
 *     $wc = new \WorldCash\WorldCashClient('wc_test_...');
 *     $transfer = $wc->transfers->create([
 *         'amount' => 25,
 *         'currency' => 'EUR',
 *         'recipient' => ['username' => 'lena.k'],
 *     ]);
 */
final class WorldCashClient
{
    public const VERSION = HttpClient::VERSION;
    public const API_VERSION = HttpClient::API_VERSION;

    public readonly Me $me;
    public readonly Accounts $accounts;
    public readonly Balances $balances;
    public readonly Transactions $transactions;
    public readonly Transfers $transfers;
    public readonly Refunds $refunds;
    public readonly Recipients $recipients;
    public readonly PaymentRequests $paymentRequests;
    public readonly PaymentLinks $paymentLinks;
    public readonly Exchange $exchange;
    public readonly Payments $payments;
    public readonly Cards $cards;
    public readonly Kyc $kyc;
    public readonly WebhookEndpoints $webhookEndpoints;
    public readonly WebhookDeliveries $webhookDeliveries;
    public readonly Events $events;

    /** True for live keys (wc_live_), false for sandbox keys (wc_test_). */
    public readonly bool $livemode;

    private readonly HttpClient $http;

    /**
     * @param string $apiKey A secret key: wc_live_... or wc_test_... for the sandbox.
     * @param array{
     *     base_url?: ?string,
     *     api_version?: ?string,
     *     max_retries?: ?int,
     *     timeout?: int|float|null,
     *     app_info?: ?string,
     *     transport?: ?callable
     * } $options base_url defaults to https://worldcash.io/api/v1; api_version is sent as the
     *     WorldCash-Version header; max_retries (default 2) applies to network errors, 409 in
     *     progress, 429 and 5xx; timeout is in seconds (default 30); app_info is appended to the
     *     User-Agent; transport replaces the curl transport, e.g. in tests.
     */
    public function __construct(string $apiKey, array $options = [])
    {
        $this->http = new HttpClient($apiKey, $options);
        $this->livemode = !str_starts_with($apiKey, 'wc_test_');
        $this->me = new Me($this->http);
        $this->accounts = new Accounts($this->http);
        $this->balances = new Balances($this->http);
        $this->transactions = new Transactions($this->http);
        $this->transfers = new Transfers($this->http);
        $this->refunds = new Refunds($this->http);
        $this->recipients = new Recipients($this->http);
        $this->paymentRequests = new PaymentRequests($this->http);
        $this->paymentLinks = new PaymentLinks($this->http);
        $this->exchange = new Exchange($this->http);
        $this->payments = new Payments($this->http);
        $this->cards = new Cards($this->http);
        $this->kyc = new Kyc($this->http);
        $this->webhookEndpoints = new WebhookEndpoints($this->http);
        $this->webhookDeliveries = new WebhookDeliveries($this->http);
        $this->events = new Events($this->http);
    }

    /**
     * True for live keys (wc_live_), false for sandbox keys (wc_test_).
     */
    public function isLivemode(): bool
    {
        return $this->livemode;
    }

    /**
     * Status, request id and headers (including rate-limit headers) of the most recent response.
     *
     * @return array{status: int, request_id: ?string, headers: array<string, string>}|null
     */
    public function getLastResponse(): ?array
    {
        return $this->http->getLastResponse();
    }
}
