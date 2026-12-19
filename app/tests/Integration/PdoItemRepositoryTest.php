<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Item\Cursor;
use App\Item\ItemChanges;
use App\Item\NewItem;
use App\Item\PdoItemRepository;
use PDOException;

final class PdoItemRepositoryTest extends DatabaseTestCase
{
    private PdoItemRepository $repository;

    protected function setUp(): void
    {
        self::pdo()->exec('TRUNCATE items');
        $this->repository = new PdoItemRepository(self::database());
    }

    public function testCreateFindUpdateDelete(): void
    {
        $created = $this->repository->create(new NewItem('Widget', 'Blue'));
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{6}Z$/', $created->createdAt);
        self::assertEquals($created, $this->repository->find($created->id));

        $updated = $this->repository->update($created->id, new ItemChanges('Gadget', false, null));
        self::assertNotNull($updated);
        self::assertSame('Gadget', $updated->name);
        self::assertSame('Blue', $updated->description);
        self::assertGreaterThanOrEqual($created->updatedAt, $updated->updatedAt);

        $cleared = $this->repository->update($created->id, new ItemChanges(null, true, null));
        self::assertNotNull($cleared);
        self::assertNull($cleared->description);

        self::assertTrue($this->repository->delete($created->id));
        self::assertNull($this->repository->find($created->id));
        self::assertFalse($this->repository->delete($created->id));
    }

    public function testMissingAndMalformedIds(): void
    {
        $missing = '3f2b8c4e-1d2a-4b5c-9e8f-0a1b2c3d4e5f';

        self::assertNull($this->repository->find($missing));
        self::assertNull($this->repository->update($missing, new ItemChanges('x', false, null)));
        self::assertNull($this->repository->find("' OR 1=1 --"));
        self::assertFalse($this->repository->delete('not-a-uuid'));
    }

    public function testKeysetPaginationIsStableWhenTimestampsTie(): void
    {
        // Rows inserted in one statement share created_at, so ordering must fall back to id.
        self::pdo()->exec(
            "INSERT INTO items (name, created_at) SELECT 'item ' || n, '2026-01-01T00:00:00Z' FROM generate_series(1, 7) n"
        );

        $seen = [];
        $cursor = null;
        do {
            $page = $this->repository->list(3, $cursor);
            foreach ($page as $item) {
                $seen[] = $item->id;
            }
            $last = end($page);
            $cursor = $last === false ? null : Cursor::after($last);
        } while (count($page) === 3);

        self::assertCount(7, $seen);
        self::assertSame($seen, array_values(array_unique($seen)), 'no duplicates across pages');

        $expected = $seen;
        rsort($expected, SORT_STRING);
        self::assertSame($expected, $seen, 'ties broken by id descending');
    }

    public function testDatabaseConstraintsBackUpValidation(): void
    {
        $this->expectException(PDOException::class);
        self::pdo()->exec("INSERT INTO items (name) VALUES ('   ')");
    }
}
