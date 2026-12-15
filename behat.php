<?php

declare(strict_types=1);

use Behat\Config\Config;
use Behat\Config\Profile;
use Behat\Config\Suite;
use MyParcelNL\Pdk\Tests\Integration\Context\PdkContext;
use MyParcelNL\Pdk\Tests\Integration\Context\PdkOrderContext;
use MyParcelNL\Pdk\Tests\Integration\Context\RequestContext;
use MyParcelNL\Pdk\Tests\Integration\Context\SettingsContext;

return (new Config())
    ->withProfile(
        (new Profile('default'))
            ->withSuite(
                (new Suite('default'))
                    ->withPaths('tests/Integration/Features')
                    ->withContexts(
                        PdkContext::class,
                        PdkOrderContext::class,
                        RequestContext::class,
                        SettingsContext::class
                    )
            )
    );
