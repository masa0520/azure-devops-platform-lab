<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Item\Cursor;
use App\Item\Item;
use App\Item\ItemChanges;
use App\Item\ItemRepository;
use App\Item\NewItem;
use RuntimeException;

/** Test double with the same ordering and pagination semantics as PostgreSQL. */
final class InMemoryItemRepository implements ItemRepository
{
    /** @var array<string, Item> */
    private array $items = [];
    private int $clock = 0;
    public bool $failNext = false;

    public function count(): int
    {
        return count($this->items);
    }

    public function list(int $limit, ?Cursor $after): array
    {
        $this->maybeFail();
        $items = array_values($this->items);
        usort($items, static fn (Item $a, Item $b): int => [$b->createdAt, $b->id] <=> [$a->createdAt, $a->id]);

        if ($after !== null) {
            $items = array_values(array_filter(
                $items,
                static fn (Item $i): bool => [$i->createdAt, $i->id] < [$after->createdAt, $after->id],
            ));
        }

        return array_slice($items, 0, $limit);
    }

    public function find(string $id): ?Item
    {
        $this->maybeFail();

        return $this->items[$id] ?? null;
    }

    public function create(NewItem $item): Item
    {
        $this->maybeFail();
        $now = $this->tick();
        $created = new Item($this->uuid(), $item->name, $item->description, $now, $now);

        return $this->items[$created->id] = $created;
    }

    public function update(string $id, ItemChanges $changes): ?Item
    {
        $this->maybeFail();
        $current = $this->items[$id] ?? null;
        if ($current === null) {
            return null;
        }

        return $this->items[$id] = new Item(
            $id,
            $changes->name ?? $current->name,
            $changes->descriptionSet ? $changes->description : $current->description,
            $current->createdAt,
            $this->tick(),
        );
    }

    public function delete(string $id): bool
    {
        $this->maybeFail();
        if (!isset($this->items[$id])) {
            return false;
        }
        unset($this->items[$id]);

        return true;
    }

    private function tick(): string
    {
        $this->clock++;

        return sprintf('2026-01-01T00:00:00.%06dZ', $this->clock);
    }

    private function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    private function maybeFail(): void
    {
        if ($this->failNext) {
            $this->failNext = false;
            throw new RuntimeException('simulated failure: SQLSTATE[08006] secret-host:5432');
        }
    }
}
