<?php

declare(strict_types=1);

namespace VeliraPay;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\RequestOptions;
use Http\Discovery\Exception\NotFoundException as DiscoveryNotFoundException;
use Http\Discovery\Psr17FactoryDiscovery;
use Http\Discovery\Psr18ClientDiscovery;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use SensitiveParameter;
use VeliraPay\Enums\Mode;
use VeliraPay\Exceptions\ApiException;
use VeliraPay\Exceptions\ConnectionException;
use VeliraPay\Exceptions\InvalidArgumentException;
use VeliraPay\Http\ApiResponse;
use VeliraPay\Http\HttpTransport;
use VeliraPay\Services\AccountService;
use VeliraPay\Services\ActivityService;
use VeliraPay\Services\ApiKeyService;
use VeliraPay\Services\AssetService;
use VeliraPay\Services\BillingService;
use VeliraPay\Services\ChargeService;
use VeliraPay\Services\CouponService;
use VeliraPay\Services\EventService;
use VeliraPay\Services\InvitationService;
use VeliraPay\Services\InvoiceService;
use VeliraPay\Services\MemberService;
use VeliraPay\Services\OverviewService;
use VeliraPay\Services\PaymentLinkService;
use VeliraPay\Services\PayoutAddressService;
use VeliraPay\Services\PayoutService;
use VeliraPay\Services\WebhookEndpointService;

/**
 * A client for the VeliraPay API, authenticated with one API key.
 */
final class VeliraPayClient
{
    /**
     * The version of this library.
     */
    public const VERSION = '0.6.24';

    /**
     * The address of the VeliraPay API.
     */
    public const DEFAULT_BASE_URL = 'https://api.velirapay.com';

    /**
     * The account the API key belongs to.
     */
    public readonly AccountService $account;

    /**
     * Assets: the coins on offer, and the lowest price each can be charged at.
     */
    public readonly AssetService $assets;

    /**
     * Charges: how to ask a customer for a payment, in one coin.
     */
    public readonly ChargeService $charges;

    /**
     * Payment links: reusable checkout pages many customers pay through.
     */
    public readonly PaymentLinkService $paymentLinks;

    /**
     * Invoices: itemised bills customers pay in the coin of their choice.
     */
    public readonly InvoiceService $invoices;

    /**
     * Coupons: discount codes for the hosted checkout and new charges.
     */
    public readonly CouponService $coupons;

    /**
     * Payouts: what became of each paid charge.
     */
    public readonly PayoutService $payouts;

    /**
     * Events: the history of every charge and invoice.
     */
    public readonly EventService $events;

    /**
     * Webhook endpoints: where webhooks are delivered, and whether they can be.
     */
    public readonly WebhookEndpointService $webhookEndpoints;

    /**
     * The account's 30-day overview.
     */
    public readonly OverviewService $overview;

    /**
     * Payout addresses: where the account's payouts go on each network.
     */
    public readonly PayoutAddressService $payoutAddresses;

    /**
     * The activity log: everything done in the account, and who did it.
     */
    public readonly ActivityService $activity;

    /**
     * API keys: the account's keys, never reaching further than the one asking.
     */
    public readonly ApiKeyService $apiKeys;

    /**
     * Members: the people in the account and their roles.
     */
    public readonly MemberService $members;

    /**
     * Invitations: who has been asked to join and has not yet.
     */
    public readonly InvitationService $invitations;

    /**
     * Billing: paying for Pro in crypto.
     */
    public readonly BillingService $billing;

    /**
     * Sends the requests.
     */
    private readonly HttpTransport $transport;

    /**
     * The API key, without the whitespace around it, such as the line break of a file it was read from, which no header may carry.
     */
    private readonly string $apiKey;

    /**
     * Create a new client.
     *
     * @param  string  $apiKey  A secret key from the dashboard, starting with "vp_live_" or "vp_test_".
     * @param  ClientInterface|null  $httpClient  Any PSR-18 client; Guzzle or a discovered client when null.
     * @param  int  $maxRetries  How many times a request is tried again after a network error, an answer cut off after it began, a rate limit, an outage, or while one with the same idempotency key is still being processed.
     * @param  float  $timeout  How many seconds a request may take, when this library creates the HTTP client.
     * @param  string|null  $appInfo  Your application's name and version, added to the User-Agent.
     * @param  int  $maxRetryAfter  The longest Retry-After, in seconds, that is waited out before trying again; a longer one is thrown straight away.
     */
    public function __construct(
        #[SensitiveParameter] string $apiKey,
        ?ClientInterface $httpClient = null,
        ?RequestFactoryInterface $requestFactory = null,
        ?StreamFactoryInterface $streamFactory = null,
        string $baseUrl = self::DEFAULT_BASE_URL,
        int $maxRetries = 2,
        float $timeout = 30.0,
        ?string $appInfo = null,
        int $maxRetryAfter = 10,
    ) {
        $this->apiKey = trim($apiKey);

        if ($this->apiKey === '') {
            throw new InvalidArgumentException('A VeliraPay API key is required. Create one in the dashboard under Developers > API keys.');
        }

        if ($this->mode() === null) {
            throw new InvalidArgumentException('A VeliraPay API key starts with "vp_live_" or "vp_test_". Copy yours from the dashboard under Developers > API keys.');
        }

        if ($maxRetries < 0) {
            throw new InvalidArgumentException('The number of retries cannot be negative.');
        }

        if ($maxRetryAfter < 0) {
            throw new InvalidArgumentException('The longest Retry-After to wait out cannot be negative.');
        }

        $userAgent = 'VeliraPay-PHP/'.self::VERSION.' PHP/'.PHP_VERSION;

        if ($appInfo !== null && trim($appInfo) !== '') {
            $userAgent .= ' '.trim($appInfo);
        }

        try {
            $httpClient ??= self::defaultHttpClient($timeout);
            $requestFactory ??= Psr17FactoryDiscovery::findRequestFactory();
            $streamFactory ??= Psr17FactoryDiscovery::findStreamFactory();
        } catch (DiscoveryNotFoundException $exception) {
            throw new InvalidArgumentException('No PSR-18 HTTP client was found. Install one with "composer require guzzlehttp/guzzle", or pass your own to the VeliraPayClient.', 0, $exception);
        }

        $this->transport = new HttpTransport(
            apiKey: $this->apiKey,
            client: $httpClient,
            requestFactory: $requestFactory,
            streamFactory: $streamFactory,
            baseUrl: $baseUrl,
            maxRetries: $maxRetries,
            userAgent: $userAgent,
            maxRetryAfter: $maxRetryAfter,
        );

        $this->account = new AccountService($this->transport);
        $this->assets = new AssetService($this->transport);
        $this->charges = new ChargeService($this->transport);
        $this->paymentLinks = new PaymentLinkService($this->transport);
        $this->invoices = new InvoiceService($this->transport);
        $this->coupons = new CouponService($this->transport);
        $this->payouts = new PayoutService($this->transport);
        $this->events = new EventService($this->transport);
        $this->webhookEndpoints = new WebhookEndpointService($this->transport);
        $this->overview = new OverviewService($this->transport);
        $this->payoutAddresses = new PayoutAddressService($this->transport);
        $this->activity = new ActivityService($this->transport);
        $this->apiKeys = new ApiKeyService($this->transport);
        $this->members = new MemberService($this->transport);
        $this->invitations = new InvitationService($this->transport);
        $this->billing = new BillingService($this->transport);
    }

    /**
     * Leave the API key out of var_dump(), print_r() and dd().
     *
     * @return array<mixed>
     */
    public function __debugInfo(): array
    {
        $shown = get_object_vars($this);
        $shown['apiKey'] = '[redacted]';

        return $shown;
    }

    /**
     * Get the account endpoints.
     */
    public function account(): AccountService
    {
        return $this->account;
    }

    /**
     * Get the asset endpoint.
     */
    public function assets(): AssetService
    {
        return $this->assets;
    }

    /**
     * Get the charge endpoints.
     */
    public function charges(): ChargeService
    {
        return $this->charges;
    }

    /**
     * Get the payment link endpoints.
     */
    public function paymentLinks(): PaymentLinkService
    {
        return $this->paymentLinks;
    }

    /**
     * Get the invoice endpoints.
     */
    public function invoices(): InvoiceService
    {
        return $this->invoices;
    }

    /**
     * Get the coupon endpoints.
     */
    public function coupons(): CouponService
    {
        return $this->coupons;
    }

    /**
     * Get the payout endpoints.
     */
    public function payouts(): PayoutService
    {
        return $this->payouts;
    }

    /**
     * Get the event endpoints.
     */
    public function events(): EventService
    {
        return $this->events;
    }

    /**
     * Get the webhook endpoint endpoints.
     */
    public function webhookEndpoints(): WebhookEndpointService
    {
        return $this->webhookEndpoints;
    }

    /**
     * Get the overview endpoint.
     */
    public function overview(): OverviewService
    {
        return $this->overview;
    }

    /**
     * Get the payout address endpoints.
     */
    public function payoutAddresses(): PayoutAddressService
    {
        return $this->payoutAddresses;
    }

    /**
     * Get the activity log endpoint.
     */
    public function activity(): ActivityService
    {
        return $this->activity;
    }

    /**
     * Get the API key endpoints.
     */
    public function apiKeys(): ApiKeyService
    {
        return $this->apiKeys;
    }

    /**
     * Get the member endpoints.
     */
    public function members(): MemberService
    {
        return $this->members;
    }

    /**
     * Get the invitation endpoints.
     */
    public function invitations(): InvitationService
    {
        return $this->invitations;
    }

    /**
     * Get the billing endpoints.
     */
    public function billing(): BillingService
    {
        return $this->billing;
    }

    /**
     * Get the mode the API key works in, or null when its prefix is not recognised.
     */
    public function mode(): ?Mode
    {
        foreach (Mode::cases() as $mode) {
            if (str_starts_with($this->apiKey, "vp_{$mode->value}_")) {
                return $mode;
            }
        }

        return null;
    }

    /**
     * Determine whether the API key moves real funds.
     */
    public function isLiveMode(): bool
    {
        return $this->mode() === Mode::Live;
    }

    /**
     * Determine whether the API key works on test networks.
     */
    public function isTestMode(): bool
    {
        return $this->mode() === Mode::Test;
    }

    /**
     * Get the response to the most recent request, such as to read its headers.
     */
    public function lastResponse(): ?ApiResponse
    {
        return $this->transport->lastResponse();
    }

    /**
     * Send a request to an endpoint this library has no method for yet.
     *
     * @param  array<string, mixed>  $params  The query string for GET requests, the JSON body otherwise.
     *
     * @throws ApiException
     * @throws ConnectionException
     */
    public function request(string $method, string $path, array $params = [], ?string $idempotencyKey = null): ApiResponse
    {
        return strtoupper($method) === 'GET'
            ? $this->transport->request('GET', $path, $params)
            : $this->transport->request($method, $path, [], $params === [] ? null : $params, $idempotencyKey);
    }

    /**
     * Create the HTTP client used when none is given.
     */
    private static function defaultHttpClient(float $timeout): ClientInterface
    {
        if (class_exists(GuzzleClient::class)) {
            return new GuzzleClient([
                RequestOptions::TIMEOUT => $timeout,
                RequestOptions::CONNECT_TIMEOUT => min(10.0, $timeout),
            ]);
        }

        return Psr18ClientDiscovery::find();
    }
}
