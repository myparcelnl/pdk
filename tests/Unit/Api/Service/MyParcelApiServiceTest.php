<?php
/** @noinspection StaticClosureCanBeUsedInspection,PhpUnhandledExceptionInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Api\Service;

use MyParcelNL\Pdk\Api\Contract\ApiServiceInterface;
use MyParcelNL\Pdk\Base\FileSystemInterface;
use MyParcelNL\Pdk\Language\Contract\LanguageServiceInterface;
use MyParcelNL\Pdk\Language\Repository\LanguageRepository;
use MyParcelNL\Pdk\Tests\Bootstrap\MockAbstractLanguageService;
use MyParcelNL\Pdk\Tests\Bootstrap\MockPdkFactory;
use function DI\factory;
use function DI\get;
use function DI\value;

it('gets correct headers', function () {
    $pdk = MockPdkFactory::create([
        'userAgent'                => value(['MyParcelNL-Platform' => '2.0.0', 'Platform' => '1.2.3']),
        // No feature flags, so these are the only headers the service adds.
        'apiFeatureFlags'          => value([]),
        ApiServiceInterface::class => get(MyParcelApiService::class),
    ]);

    /** @var \MyParcelNL\Pdk\Api\Service\MyParcelApiService $api */
    $api = $pdk->get(ApiServiceInterface::class);

    $headers = $api->getHeaders();
    expect(array_keys($headers))
        ->toEqual(['Authorization', 'User-Agent', 'Accept-Language'])
        ->and($headers['Authorization'])
        ->toBeNull()
        ->and($headers['User-Agent'])
        ->toMatch(
            '/MyParcelNL-Platform\/2\.0\.0 Platform\/1\.2\.3 MyParcelNL-PDK\/[\d.]+ php\/[\d.]+/'
        );
});

it('adds the configured feature flags to the headers', function () {
    $pdk = MockPdkFactory::create([
        'apiFeatureFlags'          => value(['x-dmp-no-tracking']),
        ApiServiceInterface::class => get(MyParcelApiService::class),
    ]);

    /** @var \MyParcelNL\Pdk\Api\Service\MyParcelApiService $api */
    $api = $pdk->get(ApiServiceInterface::class);

    $headers = $api->getHeaders();

    expect(array_keys($headers))
        ->toEqual(['Authorization', 'User-Agent', 'Accept-Language', 'x-dmp-no-tracking'])
        ->and($headers['x-dmp-no-tracking'])
        ->toBe('true');
});

it('sends the language of the shop as accept language', function () {
    $pdk = MockPdkFactory::create([
        ApiServiceInterface::class      => get(MyParcelApiService::class),
        LanguageServiceInterface::class => get(MockAbstractLanguageService::class),
    ]);

    /** @var \MyParcelNL\Pdk\Tests\Bootstrap\MockAbstractLanguageService $languageService */
    $languageService = $pdk->get(LanguageServiceInterface::class);
    $languageService->setLanguage('it-IT');

    /** @var \MyParcelNL\Pdk\Api\Service\MyParcelApiService $api */
    $api = $pdk->get(ApiServiceInterface::class);

    expect($api->getHeaders()['Accept-Language'])->toBe('it');
});

it('sends the default language as accept language when the shop language is not supported', function () {
    $pdk = MockPdkFactory::create([
        ApiServiceInterface::class      => get(MyParcelApiService::class),
        LanguageServiceInterface::class => factory(
            function (LanguageRepository $repository, FileSystemInterface $fileSystem) {
                // Like the language service of the WooCommerce plugin, getIso2() returns any language, also one the
                // PDK does not support.
                return new class($repository, $fileSystem) extends MockAbstractLanguageService {
                    public function getIso2(?string $language = null): string
                    {
                        return substr($language ?? $this->getLanguage(), 0, 2);
                    }
                };
            }
        ),
    ]);

    /** @var \MyParcelNL\Pdk\Tests\Bootstrap\MockAbstractLanguageService $languageService */
    $languageService = $pdk->get(LanguageServiceInterface::class);
    $languageService->setLanguage('es-ES');

    /** @var \MyParcelNL\Pdk\Api\Service\MyParcelApiService $api */
    $api = $pdk->get(ApiServiceInterface::class);

    expect($api->getHeaders()['Accept-Language'])->toBe('en');
});

it('gets base url', function () {
    $pdk = MockPdkFactory::create([
        'apiUrl'                   => 'https://api.baseurl.com',
        ApiServiceInterface::class => get(MyParcelApiService::class),
    ]);

    $api = $pdk->get(ApiServiceInterface::class);
    expect($api->getBaseUrl())
        ->toBe('https://api.baseurl.com');
});
