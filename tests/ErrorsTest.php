<?php

declare(strict_types=1);

namespace VeliraPay\Tests;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use VeliraPay\Exceptions\ApiException;
use VeliraPay\Exceptions\AuthenticationException;
use VeliraPay\Exceptions\ConflictException;
use VeliraPay\Exceptions\ConnectionException;
use VeliraPay\Exceptions\InvalidRequestException;
use VeliraPay\Exceptions\NotFoundException;
use VeliraPay\Exceptions\PermissionException;
use VeliraPay\Exceptions\RateLimitException;
use VeliraPay\Exceptions\ServerException;
use VeliraPay\Exceptions\UnexpectedResponseException;
use VeliraPay\Exceptions\ValidationException;
use VeliraPay\Exceptions\VeliraPayException;
use VeliraPay\Http\ApiResponse;

final class ErrorsTest extends TestCase
{
    /**
     * @return iterable<string, array{int, class-string<ApiException>}>
     */
    public static function statuses(): iterable
    {
        yield 'bad request' => [400, InvalidRequestException::class];
        yield 'unauthenticated' => [401, AuthenticationException::class];
        yield 'forbidden' => [403, PermissionException::class];
        yield 'not found' => [404, NotFoundException::class];
        yield 'conflict' => [409, ConflictException::class];
        yield 'invalid' => [422, ValidationException::class];
        yield 'rate limited' => [429, RateLimitException::class];
        yield 'server error' => [500, ServerException::class];
        yield 'unavailable' => [503, ServerException::class];
    }

    /**
     * @param  class-string<ApiException>  $exception
     */
    #[DataProvider('statuses')]
    public function test_each_error_status_has_its_own_exception(int $status, string $exception): void
    {
        $this->http->json(['message' => 'Something went wrong.'], $status);

        try {
            $this->client()->charges->retrieve('k3v9x2m7q8wz');
            $this->fail('No exception was thrown.');
        } catch (ApiException $caught) {
            $this->assertInstanceOf($exception, $caught);
            $this->assertInstanceOf(VeliraPayException::class, $caught);
            $this->assertSame($status, $caught->status);
            $this->assertSame($status, $caught->getCode());
            $this->assertSame('Something went wrong.', $caught->getMessage());
            $this->assertSame(['message' => 'Something went wrong.'], $caught->body);
        }
    }

    public function test_an_error_without_a_json_message_still_explains_itself(): void
    {
        $this->http->queue(new Response(502, ['Content-Type' => 'text/html'], '<html>Bad Gateway</html>'));

        $this->expectException(ServerException::class);
        $this->expectExceptionMessage('The VeliraPay API answered with HTTP 502.');

        $this->client()->charges->retrieve('k3v9x2m7q8wz');
    }

    public function test_validation_errors_are_keyed_by_field(): void
    {
        $this->http->json([
            'message' => 'The asset field is required. (and 1 more error)',
            'errors' => [
                'asset' => ['The asset field is required.'],
                'items.0.quantity' => ['The items.0.quantity field must be at least 0.001.'],
            ],
        ], 422);

        try {
            $this->client()->charges->create(['asset' => '']);
            $this->fail('No exception was thrown.');
        } catch (ValidationException $exception) {
            $this->assertSame([
                'asset' => ['The asset field is required.'],
                'items.0.quantity' => ['The items.0.quantity field must be at least 0.001.'],
            ], $exception->errors());
            $this->assertSame('The asset field is required.', $exception->firstError('asset'));
            $this->assertNull($exception->firstError('amount'));
        }
    }

    public function test_a_rate_limit_says_when_to_try_again(): void
    {
        $this->http->json(['message' => 'Too Many Attempts.'], 429, ['Retry-After' => '42']);

        try {
            $this->client()->charges->list();
            $this->fail('No exception was thrown.');
        } catch (RateLimitException $exception) {
            $this->assertSame(42, $exception->retryAfter());
            $this->assertSame('42', $exception->header('Retry-After'));
        }
    }

    public function test_a_conflict_says_whether_it_replayed_an_earlier_request(): void
    {
        $this->http
            ->json(['message' => 'A request with this Idempotency-Key already succeeded. Its answer carried a secret, which is shown once and not kept, so it cannot be replayed.'], 409, ['Idempotent-Replayed' => 'true'])
            ->json(['message' => 'Only pending charges can be canceled.'], 409);

        try {
            $this->client()->webhookEndpoints->rotateSecret('12', 'rotate-12');
            $this->fail('No exception was thrown.');
        } catch (ConflictException $exception) {
            $this->assertTrue($exception->wasReplayed());
        }

        try {
            $this->client()->charges->cancel('k3v9x2m7q8wz');
            $this->fail('No exception was thrown.');
        } catch (ConflictException $exception) {
            $this->assertFalse($exception->wasReplayed());
        }
    }

    public function test_the_raw_response_distinguishes_an_empty_json_object_from_an_empty_list(): void
    {
        $this->assertSame([], (new ApiResponse(200, [], " \n{}"))->json());

        $response = new ApiResponse(200, [], '[]');
        $this->assertNull($response->decode());
        $this->expectException(UnexpectedResponseException::class);
        $response->json();
    }

    public function test_a_truncated_201_keeps_the_generated_write_key(): void
    {
        $this->http->queue(new Response(201, [], '{"data":'));

        try {
            $this->client(maxRetries: 2)->charges->create(['amount' => '25.00', 'currency' => 'USD', 'asset' => 'BTC']);
            $this->fail('No exception was thrown.');
        } catch (UnexpectedResponseException $exception) {
            $this->assertCount(1, $this->http->requests);
            $this->assertNotEmpty($exception->idempotencyKey);
            $this->assertSame($this->http->lastRequest()->getHeaderLine('Idempotency-Key'), $exception->idempotencyKey);
        }
    }

    public function test_a_200_without_the_charge_keeps_the_given_write_key(): void
    {
        $this->http->json(['data' => null]);

        try {
            $this->client()->charges->cancel('k3v9x2m7q8wz', 'cancel-1');
            $this->fail('No exception was thrown.');
        } catch (UnexpectedResponseException $exception) {
            $this->assertSame('cancel-1', $exception->idempotencyKey);
        }
    }

    public function test_a_successful_response_that_is_not_json_is_reported(): void
    {
        $this->http->queue(new Response(200, ['Content-Type' => 'text/html'], '<html>Maintenance</html>'));

        $this->expectException(UnexpectedResponseException::class);

        $this->client()->charges->retrieve('k3v9x2m7q8wz');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function bodiesWithoutTheObject(): array
    {
        return [
            'an empty list where the object belongs' => ['{"data":[]}'],
            'an empty object' => ['{"data":{}}'],
            'a list of objects' => ['{"data":[{"id":"k3v9x2m7q8wz"}]}'],
            'no data at all' => ['{"meta":{"mode":"test"}}'],
        ];
    }

    #[DataProvider('bodiesWithoutTheObject')]
    public function test_an_answer_without_the_object_asked_for_is_reported_rather_than_read_as_an_empty_one(string $body): void
    {
        $this->http->queue(new Response(200, ['Content-Type' => 'application/json'], $body));

        $this->expectException(UnexpectedResponseException::class);

        $this->client()->charges->retrieve('k3v9x2m7q8wz');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function bodiesWithoutTheList(): array
    {
        return [
            'one object where the list belongs, whose own objects would be read as items' => ['{"data":{"id":"k3v9x2m7q8wz","customer":{"email":null},"payment_link":{"code":"abc"}}}'],
            'a missing item after a valid one' => ['{"data":[{"id":"k3v9x2m7q8wz"},null]}'],
            'a nested list' => ['{"data":[[{"id":"k3v9x2m7q8wz"}]]}'],
            'an empty item' => ['{"data":[{}]}'],
            'an empty object' => ['{"data":{}}'],
            'no data at all' => ['{"meta":{"mode":"test"}}'],
        ];
    }

    #[DataProvider('bodiesWithoutTheList')]
    public function test_an_answer_without_the_list_asked_for_is_reported_rather_than_read_as_items(string $body): void
    {
        $this->http->queue(new Response(200, ['Content-Type' => 'application/json'], $body));
        $this->http->queue(new Response(200, ['Content-Type' => 'application/json'], $body));

        try {
            $this->client()->charges->list();
            $this->fail('A page was read from it.');
        } catch (UnexpectedResponseException) {
            $this->expectException(UnexpectedResponseException::class);

            $this->client()->payoutAddresses->list();
        }
    }

    public function test_an_empty_list_and_an_object_with_empty_metadata_are_read_as_they_are(): void
    {
        $this->http->queue(new Response(200, ['Content-Type' => 'application/json'], '{"data":[],"meta":{"current_page":1,"last_page":1,"per_page":25,"total":0}}'));
        $this->http->queue(new Response(200, ['Content-Type' => 'application/json'], (string) json_encode(['data' => [...self::fixture('legacy_charge'), 'metadata' => (object) []]])));

        $this->assertSame([], $this->client()->charges->list()->data);
        $this->assertSame([], $this->client()->charges->retrieve('k3v9x2m7q8wz')->metadata);
    }

    public function test_an_unreachable_api_is_reported(): void
    {
        $this->http->queue(new ConnectException('Could not resolve host', new Request('GET', 'https://api.velirapay.com/v1/charges')));

        $this->expectException(ConnectionException::class);
        $this->expectExceptionMessage('Could not reach the VeliraPay API: Could not resolve host');

        $this->client()->charges->list();
    }
}
