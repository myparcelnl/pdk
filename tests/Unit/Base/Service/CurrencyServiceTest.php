<?php
/** @noinspection StaticClosureCanBeUsedInspection,PhpUnhandledExceptionInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Base\Service;

use MyParcelNL\Pdk\Base\Contract\CurrencyServiceInterface;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Language\Contract\LanguageServiceInterface;
use MyParcelNL\Pdk\Tests\Bootstrap\MockAbstractLanguageService;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use function DI\get;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(
    new UsesMockPdkInstance([
        LanguageServiceInterface::class => get(MockAbstractLanguageService::class),
    ])
);

it('calculates vat totals', function (array $input, array $expected) {
    /** @var \MyParcelNL\Pdk\Base\Contract\CurrencyServiceInterface $currencyService */
    $currencyService = Pdk::get(CurrencyServiceInterface::class);
    expect($currencyService->calculateVatTotals($input))->toEqual($expected);
})->with([
    'all'                     => [
        'input'    => [
            'price'         => 250,
            'vat'           => 10,
            'priceAfterVat' => 260,
        ],
        'expected' => [
            'price'         => 250,
            'vat'           => 10,
            'priceAfterVat' => 260,
        ],
    ],
    'price and vat'           => [
        'input'    => [
            'price' => 100,
            'vat'   => 48,
        ],
        'expected' => [
            'price'         => 100,
            'vat'           => 48,
            'priceAfterVat' => 148,
        ],
    ],
    'price and priceAfterVat' => [
        'input'    => [
            'price'         => 100,
            'priceAfterVat' => 148,
        ],
        'expected' => [
            'price'         => 100,
            'vat'           => 48,
            'priceAfterVat' => 148,
        ],
    ],
    'priceAfterVat and vat'   => [
        'input'    => [
            'priceAfterVat' => 148,
            'vat'           => 48,
        ],
        'expected' => [
            'price'         => 100,
            'vat'           => 48,
            'priceAfterVat' => 148,
        ],
    ],
    'price and 0 vat'         => [
        'input'    => [
            'price' => 100,
            'vat'   => 0,
        ],
        'expected' => [
            'price'         => 100,
            'vat'           => 0,
            'priceAfterVat' => 100,
        ],
    ],
    'only price'              => [
        'input'    => [
            'price' => 100,
        ],
        'expected' => [
            'price'         => 100,
            'vat'           => 0,
            'priceAfterVat' => 100,
        ],
    ],
    'only vat'                => [
        'input'    => [
            'vat' => 48,
        ],
        'expected' => [
            'price'         => 0,
            'vat'           => 48,
            'priceAfterVat' => 48,
        ],
    ],
    'only priceAfterVat'      => [
        'input'    => [
            'priceAfterVat' => 148,
        ],
        'expected' => [
            'price'         => 148,
            'vat'           => 0,
            'priceAfterVat' => 148,
        ],
    ],
]);

it('converts to cents', function ($input, int $expected) {
    /** @var \MyParcelNL\Pdk\Base\Contract\CurrencyServiceInterface $currencyService */
    $currencyService = Pdk::get(CurrencyServiceInterface::class);
    expect($currencyService->convertToCents($input))->toEqual($expected);
})->with([
    'float 1.00'   => [
        'input'    => 1.00,
        'expected' => 100,
    ],
    'float 46.22'  => [
        'input'    => 46.22,
        'expected' => 4622,
    ],
    'int 1028'     => [
        'input'    => 1028,
        'expected' => 102800,
    ],
    'string 14.00' => [
        'input'    => '14.00',
        'expected' => 1400,
    ],
]);

it('converts to euros', function ($input, $expected) {
    /** @var \MyParcelNL\Pdk\Base\Contract\CurrencyServiceInterface $currencyService */
    $currencyService = Pdk::get(CurrencyServiceInterface::class);
    expect($currencyService->convertToEuros($input))->toEqual($expected);
})->with([
    'int 250'        => [
        'input'    => 250,
        'expected' => 2.50,
    ],
    'float 10000.00' => [
        'input'    => 10000.00,
        'expected' => 100.00,
    ],
    'string 3500.00' => [
        'input'    => '3500.00',
        'expected' => 35.00,
    ],
]);

it('formats currencies', function (string $language, int $input, string $expected) {
    /** @var \MyParcelNL\Pdk\Tests\Bootstrap\MockAbstractLanguageService $languageService */
    $languageService = Pdk::get(LanguageServiceInterface::class);
    $languageService->setLanguage($language);

    /** @var \MyParcelNL\Pdk\Base\Contract\CurrencyServiceInterface $currencyService */
    $currencyService = Pdk::get(CurrencyServiceInterface::class);
    expect($currencyService->format($input))->toEqual($expected);
})->with([
    'nl: 0'      => [
        'language' => 'nl',
        'input'    => 0,
        'expected' => '€ 0,00',
    ],
    'nl: 1'      => [
        'language' => 'nl',
        'input'    => 1,
        'expected' => '€ 0,01',
    ],
    'nl: 10'     => [
        'language' => 'nl',
        'input'    => 10,
        'expected' => '€ 0,10',
    ],
    'nl: 100'    => [
        'language' => 'nl',
        'input'    => 100,
        'expected' => '€ 1,00',
    ],
    'nl: 1000'   => [
        'language' => 'nl',
        'input'    => 1000,
        'expected' => '€ 10,00',
    ],
    'nl: 10000'  => [
        'language' => 'nl',
        'input'    => 10000,
        'expected' => '€ 100,00',
    ],
    'nl: 100000' => [
        'language' => 'nl',
        'input'    => 100000,
        'expected' => '€ 1.000,00',
    ],
    'en: 0'      => [
        'language' => 'en',
        'input'    => 0,
        'expected' => '€0.00',
    ],
    'en: 1'      => [
        'language' => 'en',
        'input'    => 1,
        'expected' => '€0.01',
    ],
    'en: 10'     => [
        'language' => 'en',
        'input'    => 10,
        'expected' => '€0.10',
    ],
    'en: 100'    => [
        'language' => 'en',
        'input'    => 100,
        'expected' => '€1.00',
    ],
    'en: 1000'   => [
        'language' => 'en',
        'input'    => 1000,
        'expected' => '€10.00',
    ],
    'en: 10000'  => [
        'language' => 'en',
        'input'    => 10000,
        'expected' => '€100.00',
    ],
    'en: 100000' => [
        'language' => 'en',
        'input'    => 100000,
        'expected' => '€1,000.00',
    ],
]);
