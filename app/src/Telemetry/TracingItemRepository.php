<?php

declare(strict_types=1);

namespace App\Telemetry;

use App\Item\Cursor;
use App\Item\Item;
use App\Item\ItemChanges;
use App\Item\ItemRepository;
use App\Item\NewItem;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\StatusCode;
use OpenTelemetry\API\Trace\TracerInterface;
use Throwable;

/**
 * Decorator: one CLIENT span per database operation, named and attributed per
 * the OpenTelemetry database semantic conventions ("SELECT items").
 * Query parameters are never recorded.
 */
final class TracingItemRepository implements ItemRepository
{
    public function __construct(
        private readonly ItemRepository $inner,
        private readonly TracerInterface $tracer,
        private readonly string $databaseName,
    ) {
    }

    public function list(int $limit, ?Cursor $after): array
    {
        return $this->traced('SELECT', fn (): array => $this->inner->list($limit, $after));
    }

    public function find(string $id): ?Item
    {
        return $this->traced('SELECT', fn (): ?Item => $this->inner->find($id));
    }

    public function create(NewItem $item): Item
    {
        return $this->traced('INSERT', fn (): Item => $this->inner->create($item));
    }

    public function update(string $id, ItemChanges $changes): ?Item
    {
        return $this->traced('UPDATE', fn (): ?Item => $this->inner->update($id, $changes));
    }

    public function delete(string $id): bool
    {
        return $this->traced('DELETE', fn (): bool => $this->inner->delete($id));
    }

    /**
     * @template T
     *
     * @param callable(): T $call
     *
     * @return T
     */
    private function traced(string $operation, callable $call): mixed
    {
        $span = $this->tracer->spanBuilder($operation . ' items')
            ->setSpanKind(SpanKind::KIND_CLIENT)
            ->setAttribute('db.system.name', 'postgresql')
            ->setAttribute('db.operation.name', $operation)
            ->setAttribute('db.collection.name', 'items')
            ->setAttribute('db.namespace', $this->databaseName)
            ->startSpan();
        $scope = $span->activate();

        try {
            return $call();
        } catch (Throwable $e) {
            $span->recordException($e);
            $span->setStatus(StatusCode::STATUS_ERROR);
            $span->setAttribute('error.type', $e::class);
            throw $e;
        } finally {
            $scope->detach();
            $span->end();
        }
    }
}
