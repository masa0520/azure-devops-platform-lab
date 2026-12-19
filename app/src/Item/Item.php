<?php

declare(strict_types=1);

namespace App\Item;

final readonly class Item
{
    public function __construct(
        public string $id,
        public string $name,
        public ?string $description,
        public string $createdAt,
        public string $updatedAt,
    ) {
    }

    /**
     * @return array{id: string, name: string, description: ?string, created_at: string, updated_at: string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
        ];
    }
}
