<?php

declare(strict_types=1);

namespace VeliraPay\Services;

use Generator;
use VeliraPay\Enums\MemberRole;
use VeliraPay\Exceptions\ApiException;
use VeliraPay\Exceptions\ConnectionException;
use VeliraPay\Page;
use VeliraPay\Resources\Member;

/**
 * The /v1/members endpoints. Reading needs members:read; changing a role or removing someone needs members:write on a key that acts for a current owner.
 */
final class MemberService extends Service
{
    /**
     * List the account's members, oldest first.
     *
     * @param  array{page?: int, per_page?: int}  $params
     * @return Page<Member>
     *
     * @throws ApiException
     * @throws ConnectionException
     */
    public function list(array $params = []): Page
    {
        return $this->page('/v1/members', $params, Member::fromArray(...));
    }

    /**
     * Iterate over every member, oldest first, fetching pages as they are reached.
     *
     * @param  array{per_page?: int}  $params
     * @return Generator<int, Member>
     *
     * @throws ApiException
     * @throws ConnectionException
     */
    public function iterator(array $params = []): Generator
    {
        yield from $this->list($params)->autoPagingIterator();
    }

    /**
     * Give a member the role admin, finance, support or viewer, on a key that acts for a current owner. An owner is never changed this way.
     * Taking the admin role away also gives every webhook endpoint of the account, in live and test mode, a new signing secret. The old one keeps signing for a day, and the owners and admins are emailed which endpoints got one, so give each receiver its new secret within that day.
     * The API keeps no answer for it, since who may make the change is decided on every request: repeated with the same idempotency key, as the library's retry after a lost answer is, it throws a ConflictException whose wasReplayed() is true. The role was changed then, so read the member again with list() rather than repeating the change.
     *
     * @param  array{role: MemberRole|string}  $params
     *
     * @throws ApiException
     * @throws ConnectionException
     */
    public function update(string $id, array $params, ?string $idempotencyKey = null): Member
    {
        return Member::fromArray($this->request('PATCH', self::path('/v1/members/%s', $id), $params, $idempotencyKey));
    }

    /**
     * Remove a member, which also revokes the API keys that act for them, switches off the webhook endpoints and chat notifications they set up, and withdraws the invitations they sent. An owner is never removed this way.
     * Removing an admin also gives every other webhook endpoint of the account, in live and test mode, a new signing secret. The old one keeps signing for a day, and the owners and admins are emailed which endpoints got one, so give each receiver its new secret within that day.
     * The API keeps no answer for it: repeated with the same idempotency key, as the library's retry after a lost answer is, it is answered with a replayed conflict saying the first request succeeded, and this returns as if it had answered.
     *
     * @throws ApiException
     * @throws ConnectionException
     */
    public function remove(string $id, ?string $idempotencyKey = null): void
    {
        $this->deleteNeverReplayed(self::path('/v1/members/%s', $id), $idempotencyKey);
    }
}
