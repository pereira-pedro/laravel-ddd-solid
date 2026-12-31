<?php

declare(strict_types=1);

use Illuminate\Database\Connection;
use Illuminate\Database\SQLiteConnection;

interface AvailabilityReader
{
    /**
     * @param list<string> $skus
     * @return array<array-key, int> Visible counts keyed by SKU.
     */
    public function availableFor(array $skus): array;
}

final readonly class WarehouseAvailability implements AvailabilityReader
{
    // Both identifiers come from the already authorized warehouse context.
    public function __construct(private Connection $db, private int $account, private int $warehouse) {}

    public function availableFor(array $skus): array
    {
        return $this->db->table('stock')
            ->where('account_id', $this->account)
            ->where('warehouse_id', $this->warehouse)
            ->whereIn('sku', $skus)
            ->selectRaw('sku, on_hand - held AS available')
            ->pluck('available', 'sku')->all();
    }
}

function renderAvailability(AvailabilityReader $reader, array $skus): string
{
    $counts = $reader->availableFor($skus);
    $page = [];
    foreach ($skus as $sku) {
        // A public catalog item without a local position has no sellable stock.
        $page[$sku] = $counts[$sku] ?? 0;
    }

    // Consecutive numeric SKU keys would otherwise serialize as a JSON list.
    return json_encode((object) $page, JSON_THROW_ON_ERROR);
}

function verifyAvailability(): void
{
    $db = new SQLiteConnection(new PDO('sqlite::memory:'));
    $db->statement('CREATE TABLE stock (account_id INTEGER, warehouse_id INTEGER, sku TEXT,
        on_hand INTEGER, held INTEGER, PRIMARY KEY (account_id, warehouse_id, sku))');
    $expected = [];
    foreach (range(1, 18) as $units) {
        $sku = 'item-'.$units;
        $db->insert('INSERT INTO stock VALUES (1, 7, ?, ?, 3)', [$sku, $units + 3]);
        $expected[$sku] = $units;
    }
    $db->statement("INSERT INTO stock VALUES (1,7,'held',4,4), (1,7,'0',5,1), (1,7,'1',9,2),
        (2,7,'item-1',60,0), (1,8,'item-1',70,0), (2,7,'missing',80,0), (1,8,'missing',90,0)");
    $expected += ['held' => 0, 'missing' => 0];

    $db->statement('PRAGMA query_only = ON');
    $reader = new WarehouseAvailability($db, 1, 7);
    verify($reader->availableFor(['item-1', 'missing']) === ['item-1' => 1], 'Reader exceeded its scope.');

    $queries = 0;
    $db->beforeExecuting(static function () use (&$queries): void {
        ++$queries;
    });

    foreach ([
        [['item-1'], ['item-1' => 1]],
        [array_keys($expected), $expected],
        [['0', '1'], [0 => 4, 1 => 7]],
        [[], []],
    ] as [$skus, $counts]) {
        $queries = 0;
        $json = renderAvailability($reader, $skus);
        $page = json_decode($json, flags: JSON_THROW_ON_ERROR);
        verify($page instanceof stdClass, 'Availability must be a JSON object keyed by SKU.');
        verify((array) $page === $counts, 'Incorrect scoped availability.');
        verify($queries <= 2, 'Rendered availability exceeded the two-query budget.');
    }
}
