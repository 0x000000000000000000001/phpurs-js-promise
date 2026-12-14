<?php
declare(strict_types=1);

namespace Test\Main;

function delay(int $ms): \PhpursPromise
{
    $p = new \PhpursPromise();
    if (\class_exists('\\Revolt\\EventLoop')) {
        \Revolt\EventLoop::delay($ms / 1000, static function () use ($p): void {
            $p->resolve(0);
        });
    } else {
        \usleep($ms * 1000);
        $p->resolve(0);
    }
    return $p;
}

function failAfter(int $ms): \PhpursPromise
{
    $p = new \PhpursPromise();
    if (\class_exists('\\Revolt\\EventLoop')) {
        \Revolt\EventLoop::delay($ms / 1000, static function () use ($p): void {
            $p->reject(new \Exception('fail'));
        });
    } else {
        \usleep($ms * 1000);
        $p->reject(new \Exception('fail'));
    }
    return $p;
}
