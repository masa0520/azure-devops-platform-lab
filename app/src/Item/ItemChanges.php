<?php

declare(strict_types=1);

namespace App\Item;

/**
 * A partial update. A null name means "unchanged"; description is only
 * touched when $descriptionSet is true (so it can be cleared with null).
 */
final readonly class ItemChanges
{
    public function __construct(
        public ?string $name,
        public bool $descriptionSet,
        public ?string $description,
    ) {
    }
}
