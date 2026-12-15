<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\Logging\PackageLogger;
use Illuminate\Log\LogManager;
use Illuminate\Support\Facades\Log;
use Psr\Log\LoggerInterface;

arch('it will not use debugging functions')
    ->expect(['dd', 'dump', 'ray'])
    ->each->not->toBeUsed();

arch()->preset()->php();

arch()->preset()->security();

arch()->preset()->laravel();

arch('it declares strict types everywhere')
    ->expect('AbeTwoThree\LaravelIconifyApi')
    ->toUseStrictTypes();

arch('only the package logger writes logs')
    ->expect('AbeTwoThree\LaravelIconifyApi')
    ->not->toUse([Log::class, LogManager::class, LoggerInterface::class, 'logger', 'info'])
    ->ignoring(PackageLogger::class);
