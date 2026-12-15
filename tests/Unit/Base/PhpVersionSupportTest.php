<?php
/** @noinspection StaticClosureCanBeUsedInspection,PhpUnhandledExceptionInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Base;

use MyParcelNL\Pdk\Tests\Bootstrap\MockPdkFactory;
use function DI\value;

it('supports the php version that runs the tests', function () {
    $pdk = MockPdkFactory::create();

    expect($pdk->get('isPhpVersionSupported'))->toBeTrue();
});

it('has the same minimum php version as composer.json', function () {
    $pdk      = MockPdkFactory::create();
    $composer = json_decode(file_get_contents(__DIR__ . '/../../../composer.json'), true);

    expect($composer['require']['php'])->toBe(sprintf('>=%s.0', $pdk->get('minimumPhpVersion')));
});

it('does not support a php version below the minimum php version', function () {
    $pdk = MockPdkFactory::create([
        'minimumPhpVersion' => value('99.0'),
    ]);

    expect($pdk->get('isPhpVersionSupported'))->toBeFalse();
});
