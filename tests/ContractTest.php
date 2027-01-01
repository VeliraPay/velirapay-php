<?php

declare(strict_types=1);

namespace VeliraPay\Tests;

use BackedEnum;
use DateTimeInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use UnitEnum;
use VeliraPay\Resources\Account;
use VeliraPay\Resources\Activity;
use VeliraPay\Resources\ApiKey;
use VeliraPay\Resources\Charge;
use VeliraPay\Resources\Coupon;
use VeliraPay\Resources\Event;
use VeliraPay\Resources\Invitation;
use VeliraPay\Resources\Invoice;
use VeliraPay\Resources\Member;
use VeliraPay\Resources\Overview;
use VeliraPay\Resources\PaymentLink;
use VeliraPay\Resources\Payout;
use VeliraPay\Resources\PayoutAddress;
use VeliraPay\Resources\PayoutSummary;
use VeliraPay\Resources\RefundRequest;
use VeliraPay\Resources\SupportedAsset;
use VeliraPay\Resources\WebhookDelivery;
use VeliraPay\Resources\WebhookEndpoint;
use VeliraPay\Webhooks\WebhookEvent;

/**
 * Holds the models to what the API and its webhooks send today: Fixtures/contract is a copy of the server's tests/Contract/corpus.
 */
final class ContractTest extends TestCase
{
    /**
     * The fields no typed property stands for: the name of the object, which its class gives, and the challenge, which challenge() reads.
     */
    private const UNTYPED = ['object', 'data.challenge'];

    /**
     * @return iterable<string, array{string}>
     */
    public static function corpus(): iterable
    {
        foreach (glob(__DIR__.'/Fixtures/contract/*.json') ?: [] as $path) {
            yield basename($path, '.json') => [basename($path, '.json')];
        }
    }

    public function test_a_created_charge_reports_that_its_payment_request_was_queued(): void
    {
        $charge = Charge::fromArray(self::fixture('contract/charge_created'));

        $this->assertTrue($charge->paymentRequestQueued);
    }

    #[DataProvider('corpus')]
    public function test_every_field_the_server_sends_reaches_a_typed_property(string $name): void
    {
        $document = self::fixture('contract/'.$name);
        $typed = self::typed(self::read($name, $document));
        $unread = [];

        foreach (self::leaves($document) as $path) {
            $field = implode('.', $path);
            $read = array_filter(self::others(self::at($document, $path)), static fn (mixed $other): bool => self::typed(self::read($name, self::changed($document, $path, $other))) !== $typed);

            if (! in_array(end($path), self::UNTYPED, true) && ! in_array($field, self::UNTYPED, true) && $read === []) {
                $unread[] = $field;
            }
        }

        $this->assertSame([], $unread, "{$name}.json has fields no typed property reads.");
    }

    #[DataProvider('corpus')]
    public function test_every_model_reads_back_the_same_once_serialized(string $name): void
    {
        $model = self::read($name, self::fixture('contract/'.$name));

        $this->assertEquals($model, unserialize(serialize($model)));
    }

    /**
     * Read a corpus file through the model a client of the library gets it as.
     *
     * @param  array<string, mixed>  $document
     */
    private static function read(string $name, array $document): object
    {
        return match ($name) {
            'account' => Account::fromArray(self::part($document, 'data'), self::part($document, 'meta')),
            'overview' => Overview::fromArray(self::part($document, 'data'), self::part($document, 'meta')),
            'activity' => Activity::fromArray($document),
            'api_key' => ApiKey::fromArray($document),
            'asset' => SupportedAsset::fromArray($document),
            'charge', 'charge_created' => Charge::fromArray($document),
            'coupon' => Coupon::fromArray($document),
            'event' => Event::fromArray($document),
            'invitation' => Invitation::fromArray($document),
            'invoice' => Invoice::fromArray($document),
            'member' => Member::fromArray($document),
            'payment_link' => PaymentLink::fromArray($document),
            'payout' => Payout::fromArray($document),
            'payout_address' => PayoutAddress::fromArray($document),
            'payout_summary' => PayoutSummary::fromArray($document),
            'refund_request' => RefundRequest::fromArray($document),
            'webhook_delivery' => WebhookDelivery::fromArray($document),
            'webhook_endpoint' => WebhookEndpoint::fromArray(self::part($document, 'data'), self::part($document, 'meta')),
            default => WebhookEvent::fromPayload(json_encode($document, JSON_THROW_ON_ERROR)),
        };
    }

    /**
     * Get the data or the meta of an answer.
     *
     * @param  array<string, mixed>  $document
     * @return array<string, mixed>
     */
    private static function part(array $document, string $key): array
    {
        $part = $document[$key] ?? [];

        /** @var array<string, mixed> */
        return is_array($part) ? $part : [];
    }

    /**
     * Get what a model's public properties hold, at any depth, in a form two readings can be compared in.
     */
    private static function typed(mixed $value): mixed
    {
        return match (true) {
            $value instanceof DateTimeInterface => $value->format('Y-m-d\TH:i:s.uP'),
            $value instanceof BackedEnum => $value->value,
            $value instanceof UnitEnum => $value->name,
            is_object($value) => array_map(self::typed(...), get_object_vars($value)),
            is_array($value) => array_map(self::typed(...), $value),
            default => $value,
        };
    }

    /**
     * List the path of every field that holds a value, null, or an empty list or object.
     *
     * @param  array<mixed>  $value
     * @param  list<int|string>  $path
     * @return list<non-empty-list<int|string>>
     */
    private static function leaves(array $value, array $path = []): array
    {
        $leaves = [];

        foreach ($value as $key => $item) {
            $leaves = is_array($item) && $item !== [] ? [...$leaves, ...self::leaves($item, [...$path, $key])] : [...$leaves, [...$path, $key]];
        }

        return $leaves;
    }

    /**
     * Get the value of one field.
     *
     * @param  array<mixed>  $value
     * @param  list<int|string>  $path
     */
    private static function at(array $value, array $path): mixed
    {
        foreach ($path as $key) {
            $value = is_array($value) ? $value[$key] : null;
        }

        return $value;
    }

    /**
     * Get the values of the same kind as a field's, which a model reading it cannot mistake for the field's own: for null or an empty list or object, one of every kind.
     *
     * @return list<mixed>
     */
    private static function others(mixed $value): array
    {
        return match (true) {
            $value === null => ['text', '2027-01-01T00:00:00Z', '1.5', 7, true, ['key' => 'text'], ['text']],
            $value === [] => [[[]], ['text'], ['1.5'], ['key' => 'text']],
            is_bool($value) => [! $value],
            is_int($value), is_float($value) => [$value + 1],
            is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value) === 1 => [((int) substr($value, 0, 4) + 1).substr($value, 4)],
            is_string($value) && preg_match('/^-?\d+(\.\d+)?$/', $value) === 1 => [preg_replace('/^(-?)/', '${1}1', $value)],
            is_string($value) => [$value.'x'],
            default => [],
        };
    }

    /**
     * Give one field another value.
     *
     * @template TKey of array-key
     *
     * @param  array<TKey, mixed>  $value
     * @param  non-empty-list<int|string>  $path
     * @return array<TKey, mixed>
     */
    private static function changed(array $value, array $path, mixed $other): array
    {
        $rest = array_slice($path, 1);

        foreach ($value as $key => $item) {
            if ($key === $path[0]) {
                $value[$key] = $rest === [] ? $other : self::changed(is_array($item) ? $item : [], $rest, $other);
            }
        }

        return $value;
    }
}
