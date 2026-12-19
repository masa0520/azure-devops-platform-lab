<?php

declare(strict_types=1);

namespace App\Item;

use App\Database\Database;
use App\Support\Uuid;
use PDO;
use PDOStatement;
use UnexpectedValueException;

final class PdoItemRepository implements ItemRepository
{
    /** Timestamps are formatted in SQL so cursors round-trip exactly (microseconds, UTC). */
    private const COLUMNS = "id::text AS id, name, description, "
        . "to_char(created_at AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"') AS created_at, "
        . "to_char(updated_at AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"') AS updated_at";

    public function __construct(private readonly Database $database)
    {
    }

    public function list(int $limit, ?Cursor $after): array
    {
        $sql = 'SELECT ' . self::COLUMNS . ' FROM items';
        if ($after !== null) {
            $sql .= ' WHERE (created_at, id) < (CAST(:created_at AS timestamptz), CAST(:id AS uuid))';
        }
        $sql .= ' ORDER BY created_at DESC, id DESC LIMIT :limit';

        $statement = $this->pdo()->prepare($sql);
        if ($after !== null) {
            $statement->bindValue('created_at', $after->createdAt);
            $statement->bindValue('id', $after->id);
        }
        $statement->bindValue('limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        $items = [];
        while (($row = $statement->fetch()) !== false) {
            $items[] = self::hydrate($row);
        }

        return $items;
    }

    public function find(string $id): ?Item
    {
        if (!Uuid::isValid($id)) {
            return null;
        }

        $statement = $this->pdo()->prepare('SELECT ' . self::COLUMNS . ' FROM items WHERE id = CAST(:id AS uuid)');
        $statement->execute(['id' => $id]);

        return self::single($statement);
    }

    public function create(NewItem $item): Item
    {
        $statement = $this->pdo()->prepare(
            'INSERT INTO items (name, description) VALUES (:name, :description) RETURNING ' . self::COLUMNS
        );
        $statement->execute(['name' => $item->name, 'description' => $item->description]);

        return self::single($statement)
            ?? throw new UnexpectedValueException('INSERT ... RETURNING returned no row');
    }

    public function update(string $id, ItemChanges $changes): ?Item
    {
        if (!Uuid::isValid($id)) {
            return null;
        }

        $set = ['updated_at = now()'];
        $params = ['id' => $id];
        if ($changes->name !== null) {
            $set[] = 'name = :name';
            $params['name'] = $changes->name;
        }
        if ($changes->descriptionSet) {
            $set[] = 'description = :description';
            $params['description'] = $changes->description;
        }

        $statement = $this->pdo()->prepare(
            'UPDATE items SET ' . implode(', ', $set) . ' WHERE id = CAST(:id AS uuid) RETURNING ' . self::COLUMNS
        );
        $statement->execute($params);

        return self::single($statement);
    }

    public function delete(string $id): bool
    {
        if (!Uuid::isValid($id)) {
            return false;
        }

        $statement = $this->pdo()->prepare('DELETE FROM items WHERE id = CAST(:id AS uuid)');
        $statement->execute(['id' => $id]);

        return $statement->rowCount() > 0;
    }

    private function pdo(): PDO
    {
        return $this->database->connection();
    }

    private static function single(PDOStatement $statement): ?Item
    {
        $row = $statement->fetch();

        return $row === false ? null : self::hydrate($row);
    }

    private static function hydrate(mixed $row): Item
    {
        if (
            !is_array($row)
            || !is_string($row['id'] ?? null)
            || !is_string($row['name'] ?? null)
            || !is_string($row['created_at'] ?? null)
            || !is_string($row['updated_at'] ?? null)
        ) {
            throw new UnexpectedValueException('Unexpected row shape from items table');
        }

        $description = $row['description'] ?? null;
        if ($description !== null && !is_string($description)) {
            throw new UnexpectedValueException('Unexpected description type from items table');
        }

        return new Item($row['id'], $row['name'], $description, $row['created_at'], $row['updated_at']);
    }
}
