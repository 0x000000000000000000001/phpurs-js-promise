<?php
declare(strict_types=1);

namespace Promise\Internal;

class PhpursPromise
{
    public string $state = 'pending';
    public mixed $value = null;
    public mixed $reason = null;
    public array $handlers = [];

    // Keep short chains synchronous; yield through Revolt after this many tasks.
    public static int $fuel = 200;

    public static function queueTask(callable $task): void
    {
        if (self::$fuel <= 0) {
            self::$fuel = 200;
            if (\class_exists('\\Revolt\\EventLoop')) {
                \Revolt\EventLoop::queue($task);
            } else {
                $task();
            }
        } else {
            self::$fuel--;
            $task();
        }
    }

    public function resolve(mixed $value): void
    {
        if ($this->state !== 'pending') {
            return;
        }
        $this->state = 'fulfilled';
        $this->value = $value;
        foreach ($this->handlers as $handler) {
            self::queueTask(function () use ($handler): void {
                ($handler->onFulfilled)($this->value);
            });
        }
        $this->handlers = [];
    }

    public function reject(mixed $error): void
    {
        if ($this->state !== 'pending') {
            return;
        }
        $this->state = 'rejected';
        $this->reason = $error;
        foreach ($this->handlers as $handler) {
            self::queueTask(function () use ($handler): void {
                ($handler->onRejected)($this->reason);
            });
        }
        $this->handlers = [];
    }

    public function then(?callable $onFulfilled, ?callable $onRejected): self
    {
        $nextPromise = new self();
        $handler = (object) [
            'onFulfilled' => self::chainHandler($onFulfilled, $nextPromise, false),
            'onRejected' => self::chainHandler($onRejected, $nextPromise, true),
        ];

        if ($this->state === 'fulfilled') {
            self::queueTask(function () use ($handler): void {
                ($handler->onFulfilled)($this->value);
            });
        } elseif ($this->state === 'rejected') {
            self::queueTask(function () use ($handler): void {
                ($handler->onRejected)($this->reason);
            });
        } else {
            $this->handlers[] = $handler;
        }
        return $nextPromise;
    }

    private static function chainHandler(?callable $callback, self $nextPromise, bool $isRejection): \Closure
    {
        return static function (mixed $value) use ($callback, $nextPromise, $isRejection): void {
            try {
                if ($callback === null) {
                    if ($isRejection) {
                        $nextPromise->reject($value);
                    } else {
                        $nextPromise->resolve($value);
                    }
                    return;
                }
                $result = $callback($value);
                if ($result instanceof self) {
                    $result->then([$nextPromise, 'resolve'], [$nextPromise, 'reject']);
                } else {
                    $nextPromise->resolve($result);
                }
            } catch (\Throwable $error) {
                $nextPromise->reject($error);
            }
        };
    }

    public function catch(?callable $onRejected): self
    {
        return $this->then(null, $onRejected);
    }

    public function finally(callable $onFinally): self
    {
        return $this->then(
            static function (mixed $value) use ($onFinally): mixed {
                $result = $onFinally();
                if ($result instanceof self) {
                    return $result->then(static function () use ($value): mixed {
                        return $value;
                    }, null);
                }
                return $value;
            },
            static function (mixed $error) use ($onFinally): mixed {
                $result = $onFinally();
                if ($result instanceof self) {
                    return $result->then(static function () use ($error): mixed {
                        if ($error instanceof \Throwable) {
                            throw $error;
                        }
                        return reject($error);
                    }, null);
                }
                if ($error instanceof \Throwable) {
                    throw $error;
                }
                return reject($error);
            },
        );
    }
}

if (
    PhpursPromise::class !== 'PhpursPromise' &&
    !\class_exists('\\PhpursPromise', false)
) {
    \class_alias(PhpursPromise::class, 'PhpursPromise');
}
if (
    PhpursPromise::class !== 'Promise\\Internal\\PhpursPromise' &&
    !\class_exists('\\Promise\\Internal\\PhpursPromise', false)
) {
    \class_alias(PhpursPromise::class, 'Promise\\Internal\\PhpursPromise');
}

#[\PhpursExport('new')]
function newPromise(callable $k): PhpursPromise
{
    $promise = new PhpursPromise();
    $resolve = static function (mixed $value) use ($promise): void {
        $promise->resolve($value);
    };
    $reject = static function (mixed $error) use ($promise): void {
        $promise->reject($error);
    };
    try {
        $k($resolve, $reject);
    } catch (\Throwable $error) {
        $promise->reject($error);
    }
    return $promise;
}

function then_(callable $k, object $promise): mixed
{
    return $promise->then($k, null);
}

function thenOrCatch(callable $k, callable $c, object $promise): mixed
{
    return $promise->then($k, $c);
}

#[\PhpursExport('catch')]
function catchPromise(callable $c, PhpursPromise $promise): PhpursPromise
{
    return $promise->catch($c);
}

#[\PhpursExport('finally')]
function finallyPromise(callable $k, PhpursPromise $promise): PhpursPromise
{
    return $promise->finally($k);
}

function resolve(mixed $a): PhpursPromise
{
    $promise = new PhpursPromise();
    $promise->resolve($a);
    return $promise;
}

function reject(mixed $error): PhpursPromise
{
    $promise = new PhpursPromise();
    $promise->reject($error);
    return $promise;
}

function all(array $promises): PhpursPromise
{
    $promise = new PhpursPromise();
    if (\count($promises) === 0) {
        $promise->resolve([]);
        return $promise;
    }
    $results = [];
    $remaining = \count($promises);
    foreach ($promises as $index => $inputPromise) {
        $inputPromise->then(
            static function (mixed $value) use (&$results, &$remaining, $index, $promise): void {
                $results[$index] = $value;
                $remaining--;
                if ($remaining === 0) {
                    \ksort($results);
                    $promise->resolve(\array_values($results));
                }
            },
            static function (mixed $error) use ($promise): void {
                $promise->reject($error);
            },
        );
    }
    return $promise;
}

function race(array $promises): PhpursPromise
{
    $promise = new PhpursPromise();
    foreach ($promises as $inputPromise) {
        $inputPromise->then(
            static function (mixed $value) use ($promise): void {
                $promise->resolve($value);
            },
            static function (mixed $error) use ($promise): void {
                $promise->reject($error);
            },
        );
    }
    return $promise;
}
