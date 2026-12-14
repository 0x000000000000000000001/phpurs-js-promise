<?php
declare(strict_types=1);

if (file_exists(dirname(__DIR__) . '/vendor/autoload.php')) {
    require_once dirname(__DIR__) . '/vendor/autoload.php';
}
require_once dirname(__DIR__) . '/src/Promise/Internal.php';

use Promise\Internal\PhpursPromise as NamespacedPromise;
use function Promise\Internal\all;
use function Promise\Internal\race;
use function Promise\Internal\reject;
use function Promise\Internal\resolve;

$checks = 0;

function same(mixed $expected, mixed $actual): void
{
    global $checks;
    if ($expected !== $actual) {
        throw new Exception('Unexpected promise result');
    }
    $checks++;
}

$events = [];
$pending = new PhpursPromise();
same(true, $pending instanceof NamespacedPromise);
$pending->then(static function (mixed $value) use (&$events): void {
    $events[] = $value;
}, null);
same([], $events);
$pending->resolve(41);
same([41], $events);
$pending->resolve(99);
$pending->reject(new Exception('late'));
same([41], $events);
same(42, $pending->then(static fn($value) => $value + 1, null)->value);
same(41, $pending->then(null, null)->value);
$error = new Exception('failure');
$rejected = reject($error);
same($error, $rejected->then(null, null)->reason);
same(42, $rejected->catch(static fn($reason) => 42)->value);
same(
    $error,
    $pending->then(static function () use ($error): never {
        throw $error;
    }, null)->reason,
);
same(43, $pending->then(static fn() => resolve(43), null)->value);
same($error, $pending->then(static fn() => reject($error), null)->reason);
same(44, $rejected->catch(static fn() => resolve(44))->value);
same($error, $rejected->catch(static fn() => reject($error))->reason);
$finallyCount = 0;
same(
    41,
    $pending->finally(static function () use (&$finallyCount): void {
        $finallyCount++;
    })->value,
);
same(
    $error,
    $rejected->finally(static function () use (&$finallyCount): void {
        $finallyCount++;
    })->reason,
);
same(2, $finallyCount);
same(41, $pending->finally(static fn() => resolve(1))->value);
same($error, $rejected->finally(static fn() => resolve(1))->reason);
$first = new PhpursPromise();
$second = new PhpursPromise();
$all = all([$first, $second]);
$second->resolve(2);
same('pending', $all->state);
$first->resolve(1);
same([1, 2], $all->value);
same([], all([])->value);
same(2, race([$second, $first])->value);
PhpursPromise::$fuel = 0;
$events = [];
PhpursPromise::queueTask(static function () use (&$events): void {
    $events[] = 'queued';
});
if (class_exists('Revolt\\EventLoop')) {
    same([], $events);
    Revolt\EventLoop::run();
}
same(['queued'], $events);
echo "$checks Promise checks passed\n";
