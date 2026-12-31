<?php

declare(strict_types=1);

use LaravelDddSolid\Cancellation\BuyerOrder;
use LaravelDddSolid\Cancellation\CancellationStore;
use LaravelDddSolid\Cancellation\CancelOrder;
use LaravelDddSolid\Cancellation\OrderState;
use LaravelDddSolid\Cancellation\Outcome;
use LaravelDddSolid\Example\StockBalance;

require __DIR__.'/../skills/laravel-ddd-solid/examples/StockBalance.php';
require __DIR__.'/../skills/laravel-ddd-solid/examples/cancellation/Decision.php';
require __DIR__.'/../skills/laravel-ddd-solid/examples/cancellation/Strict.php';

function check(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

function rejects(string $exceptionClass, Closure $operation): void
{
    try {
        $operation();
    } catch (Throwable $failure) {
        if ($failure instanceof $exceptionClass) {
            return;
        }

        throw $failure;
    }

    throw new RuntimeException("Expected $exceptionClass.");
}

function runCli(string $directory, array $arguments, ?string $expected): void
{
    $process = proc_open(
        [PHP_BINARY, __DIR__.'/../skills/laravel-ddd-solid/scripts/level.php', ...$arguments],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        $directory,
    );
    check(is_resource($process), 'Cannot launch the level helper.');
    $output = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($process);

    if ($expected === null) {
        check($code === 1 && $output === '' && $error !== '', 'Expected a clear failure.');
        check(! str_contains($error, 'TEST_MARKER'), 'The error exposed rejected input.');

        return;
    }

    check($code === 0 && $error === '' && $output === $expected."\n", "Expected $expected.");
}

function testProjectLevels(): void
{
    $directory = sys_get_temp_dir().'/laravel-ddd-solid-'.bin2hex(random_bytes(8));
    check(mkdir($directory, 0700), 'Could not create an isolated fixture.');
    $manifest = $directory.'/composer.json';
    $setting = $directory.'/.laravel-ddd-solid';

    try {
        runCli($directory, ['init', 'strict'], null);
        file_put_contents($manifest, '{}');
        runCli($directory, [], 'balanced (default)');
        runCli($directory, ['init', 'TEST_MARKER'], null);
        runCli($directory, ['init'], null);
        runCli($directory, ['show', 'strict'], null);
        runCli($directory, ['set', 'light'], null);
        check(! file_exists($setting), 'Unexpected settings file.');

        foreach (['light', 'balanced', 'strict'] as $level) {
            runCli($directory, ['init', $level], "$level (project)");
            runCli($directory, ['show'], "$level (project)");
            runCli($directory, ['init', 'strict'], null);
            check(file_get_contents($setting) === $level."\n", 'Setting overwritten or malformed.');
            unlink($setting);
        }

        foreach (['strict', "strict\r\n"] as $valid) {
            file_put_contents($setting, $valid);
            runCli($directory, [], 'strict (project)');
        }

        foreach (['', 'TEST_MARKER', 'STRICT', ' light', "light\nstrict", "strict\n\n", "light\0", str_repeat('x', 5000)] as $invalid) {
            file_put_contents($setting, $invalid);
            runCli($directory, ['show'], null);
            check(file_get_contents($setting) === $invalid, 'Invalid data was modified.');
        }

        unlink($setting);
        file_put_contents($manifest, 'strict');
        symlink($manifest, $setting);
        runCli($directory, ['show'], null);
        runCli($directory, ['init', 'light'], null);
        check(file_get_contents($manifest) === 'strict', 'Symlink target modified.');
    } finally {
        if (is_link($setting) || is_file($setting)) {
            unlink($setting);
        }
        if (is_file($manifest)) {
            unlink($manifest);
        }
        rmdir($directory);
    }
}

function testStockBalance(): void
{
    $balance = new StockBalance(5, 3);
    check($balance->available() === 2, 'Held units were offered for sale.');
    $filled = $balance->reserve(2);
    check($filled->available() === 0, 'Exact fill failed.');
    check($balance->reserve(2) == $filled, 'Repeating a calculation changed the result.');
    rejects(DomainException::class, fn () => $balance->reserve(3));
    rejects(InvalidArgumentException::class, fn () => $balance->reserve(0));
    rejects(InvalidArgumentException::class, fn () => $balance->reserve(-1));
    rejects(InvalidArgumentException::class, fn () => new StockBalance(1, 2));
    rejects(InvalidArgumentException::class, fn () => new StockBalance(1, -1));
    check($balance->held === 3, 'Original stock changed.');
}

function testWarehouseBuffer(): void
{
    $balance = new StockBalance(8, 3);
    check($balance->reserve(5, buffer: 0)->available() === 0, 'Zero buffer reduced capacity.');
    check($balance->reserve(3, buffer: 2)->held === 6, 'Exact fill consumed the buffer.');
    rejects(DomainException::class, fn () => $balance->reserve(4, buffer: 2));
    rejects(DomainException::class, fn () => $balance->reserve(1, buffer: 6));
    rejects(InvalidArgumentException::class, fn () => $balance->reserve(1, buffer: -1));
    check($balance->available() === 5, 'The buffer changed the original balance.');
}

// Observe the use case's calls. The database fixtures cover locks and rollback.
final class CancellationStoreSpy implements CancellationStore
{
    public ?BuyerOrder $lookup = null;
    public int $writes = 0;
    private bool $insideTransaction = false;

    public function __construct(private readonly BuyerOrder $ownedOrder, private OrderState $state) {}

    public function atomic(Closure $work): Outcome
    {
        $this->lookup = null;
        $this->insideTransaction = true;
        try {
            return $work();
        } finally {
            $this->insideTransaction = false;
        }
    }

    public function lockOwnedOrder(BuyerOrder $order): ?OrderState
    {
        check($this->insideTransaction, 'Unprotected read.');
        $this->lookup = $order;

        return $order == $this->ownedOrder ? $this->state : null;
    }

    public function cancelAndRelease(BuyerOrder $order, OrderState $observed): void
    {
        check($this->insideTransaction && $this->lookup == $order, 'Write without a matching read.');
        check($order == $this->ownedOrder && $observed === $this->state, 'Wrong order or stale state.');
        $this->state = OrderState::Cancelled;
        $this->writes++;
    }
}

function testCancellationWithoutLaravel(): void
{
    $owned = new BuyerOrder(1, 7, 11);
    foreach ([
        'Other account' => new BuyerOrder(2, 7, 11),
        'Other buyer' => new BuyerOrder(1, 8, 11),
        'Missing order' => new BuyerOrder(1, 7, 12),
    ] as $case => $request) {
        $store = new CancellationStoreSpy($owned, OrderState::Packed);
        check((new CancelOrder($store))->execute($request) === Outcome::Missing, $case.' was disclosed.');
        check($store->lookup == $request, $case.' lookup changed scope.');
        check($store->writes === 0, $case.' triggered a write.');
    }

    $dispatched = new CancellationStoreSpy($owned, OrderState::Dispatched);
    check((new CancelOrder($dispatched))->execute($owned) === Outcome::Refused, 'Dispatched order.');
    check($dispatched->writes === 0, 'Unexpected write on denial.');

    $store = new CancellationStoreSpy($owned, OrderState::Packed);
    $action = new CancelOrder($store);
    check($action->execute($owned) === Outcome::Cancelled, 'Packed order.');
    check($store->writes === 1, 'Expected one cancellation and release.');
    check($action->execute(new BuyerOrder(1, 7, 11)) === Outcome::AlreadyCancelled, 'Repeat cancellation.');
    check($store->writes === 1, 'Retry repeated the release.');
}

testProjectLevels();
testStockBalance();
testWarehouseBuffer();
testCancellationWithoutLaravel();
echo "Passed project levels, stock balance and framework-free cancellation.\n";
