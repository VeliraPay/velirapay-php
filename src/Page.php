<?php

declare(strict_types=1);

namespace VeliraPay;

use ArrayIterator;
use Closure;
use Countable;
use Generator;
use IteratorAggregate;
use VeliraPay\Resources\ApiResource;

/**
 * One page of a list, able to fetch the pages after it.
 *
 * @template TResource of ApiResource
 *
 * @implements IteratorAggregate<int, TResource>
 */
final class Page implements Countable, IteratorAggregate
{
    /**
     * The mode the list was read in, "live" or "test", for the lists whose answer says: the coins on offer and the activity log.
     */
    public readonly ?string $mode;

    /**
     * The Currency values prices can be asked in, for the coins on offer; empty for every other list.
     *
     * @var list<string>
     */
    public readonly array $currencies;

    /**
     * Create a new page.
     *
     * @param  list<TResource>  $data
     * @param  Closure(int): Page<TResource>  $fetch  Fetches another page of the same list by number.
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        /** The objects on this page. */
        public readonly array $data,
        /** The number of this page, from 1. */
        public readonly int $currentPage,
        /** The number of the last page. */
        public readonly int $lastPage,
        /** How many objects a page holds. */
        public readonly int $perPage,
        /** How many objects the whole list holds. */
        public readonly int $total,
        private readonly Closure $fetch,
        /** The answer's meta as the API sent it, the pagination included. */
        public readonly array $meta = [],
    ) {
        $this->mode = is_string($meta['mode'] ?? null) ? $meta['mode'] : null;
        $this->currencies = array_values(array_filter(is_array($meta['currencies'] ?? null) ? $meta['currencies'] : [], is_string(...)));
    }

    /**
     * Determine whether the API reports more pages.
     */
    public function hasMore(): bool
    {
        return $this->currentPage < $this->lastPage;
    }

    /**
     * Fetch the next page. A null result while hasMore() is true means the API did not advance.
     *
     * @return Page<TResource>|null
     */
    public function nextPage(): ?self
    {
        if (! $this->hasMore()) {
            return null;
        }

        $next = ($this->fetch)($this->currentPage + 1);

        return $next->currentPage > $this->currentPage ? $next : null;
    }

    /**
     * Iterate over the objects on this page and every page after it, fetching each as it is reached.
     *
     * Objects that leave the list meanwhile, such as links archived while walking the active ones, move those after them
     * onto a page already read, which are then passed over: collect the list with iterator_to_array() before changing what it filters by.
     *
     * @return Generator<int, TResource>
     */
    public function autoPagingIterator(): Generator
    {
        $seen = [];
        $page = $this;

        while (true) {
            foreach ($page->data as $object) {
                $id = $object->get('id');

                // A record created while paging pushes older ones onto the next page, so they can come round twice.
                if (is_string($id)) {
                    if (isset($seen[$id])) {
                        continue;
                    }

                    $seen[$id] = true;
                }

                yield $object;
            }

            $next = $page->nextPage();

            if ($next === null) {
                return;
            }

            $page = $next;
        }
    }

    /**
     * Iterate over the objects on this page.
     *
     * @return ArrayIterator<int, TResource>
     */
    public function getIterator(): ArrayIterator
    {
        return new ArrayIterator($this->data);
    }

    /**
     * Count the objects on this page.
     */
    public function count(): int
    {
        return count($this->data);
    }

    /**
     * Determine whether this page holds no objects.
     */
    public function isEmpty(): bool
    {
        return $this->data === [];
    }
}
