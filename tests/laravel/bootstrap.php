<?php

declare(strict_types=1);

require __DIR__.'/vendor/autoload.php';
foreach (['Decision', 'Strict', 'OrderRecord', 'EloquentCancellations', 'LaravelAction'] as $example) {
    require __DIR__.'/../../skills/laravel-ddd-solid/examples/cancellation/'.$example.'.php';
}
