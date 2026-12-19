<?php

declare(strict_types=1);

namespace App\Item;

interface ItemRepository
{
    /**
     * Items ordered newest first (created_at DESC, id DESC).
     *
     * @return list<Item>
     */
    public function list(int $limit, ?Cursor $after): array;

    public function find(string $id): ?Item;

    public function create(NewItem $item): Item;

    public function update(string $id, ItemChanges $changes): ?Item;

    public function delete(string $id): bool;
}
