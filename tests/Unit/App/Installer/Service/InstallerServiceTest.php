<?php

/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\App\Installer\Service;

use MyParcelNL\Pdk\App\Account\Contract\PdkAccountRepositoryInterface;
use MyParcelNL\Pdk\App\Installer\Migration\AbstractTimestampedMigration;
use MyParcelNL\Pdk\Base\Model\AppInfo;
use MyParcelNL\Pdk\Base\Pdk as PdkBase;
use MyParcelNL\Pdk\Base\Support\Arr;
use MyParcelNL\Pdk\Cache\Contract\CacheInterface;
use MyParcelNL\Pdk\Facade\Installer;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\KeyValueStore\Contract\KeyValueStoreInterface;
use MyParcelNL\Pdk\Logger\Contract\PdkLoggerInterface;
use MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface;
use MyParcelNL\Pdk\Settings\Model\CheckoutSettings;
use MyParcelNL\Pdk\Settings\Model\LabelSettings;
use MyParcelNL\Pdk\Tests\Bootstrap\MockFailingTimestampedMigration;
use MyParcelNL\Pdk\Tests\Bootstrap\MockMigrationService;
use MyParcelNL\Pdk\Tests\Uses\UsesAccountMock;
use MyParcelNL\Pdk\Tests\Uses\UsesMockEachLogger;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Pdk\Tests\Uses\UsesSettingsMock;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use RuntimeException;

use function DI\factory;
use function DI\value;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(
    new UsesMockPdkInstance([
        'appInfo'  => factory(function (): AppInfo {
            return new AppInfo([
                'name'    => 'test',
                'version' => '1.3.0',
            ]);
        }),

        'defaultSettings' => value([
            CheckoutSettings::ID => [
                // Default value of 'pickupLocationsDefaultView' comes from the Platform .
                CheckoutSettings::DELIVERY_OPTIONS_HEADER => 'default',
            ],
        ]),
    ]),
    new UsesMockEachLogger(),
    new UsesAccountMock(),
    new UsesSettingsMock()
);

afterEach(function () {
    \MyParcelNL\Pdk\Tests\Bootstrap\MockMigrationService::resetExtraUpgrades();
});

function expectSettingsToContain(array $values): void
{
    /** @var \MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface $settingsRepository */
    $settingsRepository = Pdk::get(PdkSettingsRepositoryInterface::class);
    $settings           = $settingsRepository->all();

    expect(Arr::dot($settings->toArray()))->toHaveKeysAndValues($values);
}

/**
 * Reads a key from the cache when it runs and then caches a value under it.
 */
final class CacheReadingMigration extends AbstractTimestampedMigration
{
    public static mixed $cachedValue = null;

    public static bool $throws = false;

    public function __construct()
    {
        $this->setIdentity('2026_12_16_000000_cache_reading');
    }

    public function up(): void
    {
        $cache = Pdk::get(CacheInterface::class);

        self::$cachedValue = $cache->get('key');
        $cache->set('key', 'cached during the migration');

        if (self::$throws) {
            throw new RuntimeException('The migration failed');
        }
    }

    public function down(): void
    {
        Pdk::get(CacheInterface::class)->set('key', 'cached during the uninstall');

        if (self::$throws) {
            throw new RuntimeException('The migration failed');
        }
    }
}

/**
 * Throws when it runs. Its id sorts after CacheReadingMigration.
 */
final class ThrowingMigration extends AbstractTimestampedMigration
{
    public function __construct()
    {
        $this->setIdentity('2026_12_16_000001_throwing');
    }

    public function up(): void
    {
        throw new RuntimeException('The migration failed');
    }
}

/**
 * Writes the label settings and the account to the key-value store, not through the repositories.
 */
final class DirectWriteMigration extends AbstractTimestampedMigration
{
    public function __construct()
    {
        $this->setIdentity('2026_12_16_000000_direct_write');
    }

    public function up(): void
    {
        $store = Pdk::get(KeyValueStoreInterface::class);

        // These reads put the old values in the cache.
        Pdk::get(PdkSettingsRepositoryInterface::class)->all();
        Pdk::get(PdkAccountRepositoryInterface::class)->getAccount();

        $store->set(
            Pdk::get('createSettingsKey')(LabelSettings::ID),
            [LabelSettings::DESCRIPTION => 'from migration A']
        );
        $store->set(Pdk::get('settingKeyAccount'), ['id' => 987654, 'platformId' => 1]);
    }
}

/**
 * Reads the label settings and the account from the database, changes another field of each and stores them. Its id sorts after
 * DirectWriteMigration.
 */
final class ReadAndStoreMigration extends AbstractTimestampedMigration
{
    public function __construct()
    {
        $this->setIdentity('2026_12_16_000001_read_and_store');
    }

    public function up(): void
    {
        $repository    = Pdk::get(PdkSettingsRepositoryInterface::class);
        $labelSettings = $repository->all(fresh: true)->label;

        $labelSettings->format = LabelSettings::FORMAT_A6;

        $repository->storeSettings($labelSettings);

        $accountRepository = Pdk::get(PdkAccountRepositoryInterface::class);
        $account           = $accountRepository->getAccount(fresh: true);

        $account->status = 2;

        $accountRepository->store($account);
    }
}

/**
 * Return the reason of each cache clear in the debug log.
 */
function getCacheClearReasons(): array
{
    $logs = array_filter(
        Pdk::get(PdkLoggerInterface::class)->getLogs(LogLevel::DEBUG),
        static fn(array $log): bool => str_contains($log['message'], 'Clearing the cache')
    );

    return array_column(array_column($logs, 'context'), 'reason');
}

it('performs a fresh install of the app, filling default values from config', function () {
    /** @var PdkSettingsRepositoryInterface $settingsRepository */
    $settingsRepository  = Pdk::get(PdkSettingsRepositoryInterface::class);
    $installedVersionKey = Pdk::get('settingKeyInstalledVersion');

    // Remove the installed version from the settings:
    $settingsRepository->store($installedVersionKey, null);

    expect($settingsRepository->get($installedVersionKey))->toBe(null);

    Installer::install();

    expect($settingsRepository->get($installedVersionKey))
        ->toEqual('1.3.0');

    expectSettingsToContain([
        /** From default settings */
        'checkout.deliveryOptionsHeader'      => 'default',

        /**
         * Expect installation migration to have run
         *
         * @see \MyParcelNL\Pdk\Tests\Bootstrap\MockInstallationMigration100
         */
        'order.emptyParcelWeight'             => 300,
        'order.emptyMailboxWeight'            => 200,

        /**
         * Expect 1.2.0 migration to not have run (as it's only in the upgrade migrations)
         *
         * @see \MyParcelNL\Pdk\Tests\Bootstrap\MockUpgradeMigration120
         */
        'order.barcodeInNoteTitle'            => null,
    ]);
});

it('upgrades app to new version', function () {
    /** @var PdkSettingsRepositoryInterface $settingsRepository */
    $settingsRepository  = Pdk::get(PdkSettingsRepositoryInterface::class);
    $installedVersionKey = Pdk::get('settingKeyInstalledVersion');

    // Set the installed version to 1.1.0:
    $settingsRepository->store($installedVersionKey, '1.1.0');
    expect($settingsRepository->get($installedVersionKey))->toEqual('1.1.0');

    Installer::install();

    expect($settingsRepository->get($installedVersionKey))->toEqual('1.3.0');

    expectSettingsToContain([
        /**
         * Expect installation migration not to have run
         *
         * @see \MyParcelNL\Pdk\Tests\Bootstrap\MockInstallationMigration100
         */
        'order.emptyParcelWeight'  => null,

        /**
         * Expect 1.1.0 migration to not have run
         *
         * @see \MyParcelNL\Pdk\Tests\Bootstrap\MockUpgradeMigration110
         * */
        'label.description'        => null,

        /**
         * Expect 1.2.0 migration to have run
         *
         * @see \MyParcelNL\Pdk\Tests\Bootstrap\MockUpgradeMigration120
         */
        'order.barcodeInNoteTitle' => 'new-barcode-in-note',

        /**
         * Expect 1.3.0 migration to have been run
         *
         * @see \MyParcelNL\Pdk\Tests\Bootstrap\MockUpgradeMigration130
         */
        'order.emptyMailboxWeight' => 400,
    ]);
});

it('runs down migrations on uninstall', function () {
    /** @var PdkSettingsRepositoryInterface $settingsRepository */
    $settingsRepository  = Pdk::get(PdkSettingsRepositoryInterface::class);
    $installedVersionKey = Pdk::get('settingKeyInstalledVersion');
    $createSettingsKey   = Pdk::get('createSettingsKey');

    $settingsRepository->store($installedVersionKey, '1.3.0');
    $settingsRepository->store($createSettingsKey('account.apiKey'), '12345');

    expect($settingsRepository->get($installedVersionKey))
        ->toEqual('1.3.0');

    Installer::uninstall();

    expect($settingsRepository->get($installedVersionKey))
        ->toEqual(null);

    expectSettingsToContain([
        /**
         * Expect installation migration to have been reversed
         *
         * @see \MyParcelNL\Pdk\Tests\Bootstrap\MockInstallationMigration100
         * @see \MyParcelNL\Pdk\Tests\Bootstrap\MockUpgradeMigration130
         */
        'order.emptyParcelWeight'  => 200,
        'order.emptyMailboxWeight' => 100,

        /**
         * Expect 1.1.0 migration to have been reversed
         *
         * @see \MyParcelNL\Pdk\Tests\Bootstrap\MockUpgradeMigration110
         */
        'label.description'        => 'old-description',

        /**
         * Expect 1.2.0 migration to have been reversed
         *
         * @see \MyParcelNL\Pdk\Tests\Bootstrap\MockUpgradeMigration120
         */
        'order.barcodeInNoteTitle' => 'old-barcode-in-note',
    ]);
});

it('passes through arbitrary arguments', function ($method, array $result) {
    // Pest passes an untyped closure argument through without calling it.
    $method();

    /** @var \MyParcelNL\Pdk\Tests\Bootstrap\MockLogger $logger */
    $logger = Pdk::get(LoggerInterface::class);

    expect($logger->getLogs())->toContain($result);
})->with([
    'install' => [
        'method' => function () {
            Installer::install('appelboom', 12345);
        },
        'result' => [
            'level'   => 'debug',
            'message' => '[PDK]: install arguments',
            'context' => ['appelboom', 12345],
        ],
    ],

    'uninstall' => [
        'method' => function () {
            /** @var \MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface $settingsRepository */
            $settingsRepository  = Pdk::get(PdkSettingsRepositoryInterface::class);
            $installedVersionKey = Pdk::get('settingKeyInstalledVersion');

            $settingsRepository->store($installedVersionKey, '1.3.0');

            Installer::uninstall(12, 'peer');
        },
        'result' => [
            'level'   => 'debug',
            'message' => '[PDK]: uninstall arguments',
            'context' => [12, 'peer'],
        ],
    ],
]);

it('does not install if version is equal', function () {
    /** @var PdkSettingsRepositoryInterface $settingsRepository */
    $settingsRepository  = Pdk::get(PdkSettingsRepositoryInterface::class);
    $installedVersionKey = Pdk::get('settingKeyInstalledVersion');
    $createSettingsKey   = Pdk::get('createSettingsKey');

    $settingsRepository->store($installedVersionKey, '1.3.0');
    $settingsRepository->store($createSettingsKey('label.description'), 'description');

    Installer::install();

    expect($settingsRepository->get($installedVersionKey))
        ->toEqual('1.3.0')
        ->and($settingsRepository->get($createSettingsKey('label.description')))
        ->toBe('description');
});

it('does not uninstall if is not installed', function () {
    /** @var PdkSettingsRepositoryInterface $settingsRepository */
    $settingsRepository  = Pdk::get(PdkSettingsRepositoryInterface::class);
    $installedVersionKey = Pdk::get('settingKeyInstalledVersion');
    $createSettingsKey   = Pdk::get('createSettingsKey');

    // Set the installed version to null:
    $settingsRepository->store($installedVersionKey, null);
    $settingsRepository->store($createSettingsKey('label.description'), 'description');

    Installer::uninstall();

    expect($settingsRepository->get($installedVersionKey))
        ->toEqual(null)
        ->and($settingsRepository->get($createSettingsKey('label.description')))
        ->toBe('description');
});

it('seeds applied_migrations from installed_version on first access', function () {
    /** @var PdkSettingsRepositoryInterface $settingsRepository */
    $settingsRepository   = Pdk::get(PdkSettingsRepositoryInterface::class);
    $installedVersionKey  = Pdk::get('settingKeyInstalledVersion');
    $appliedMigrationsKey = Pdk::get('settingKeyAppliedMigrations');

    // Simulate an existing install upgraded past 1.2.0 but before this PDK change.
    $settingsRepository->store($installedVersionKey, '1.2.0');
    $settingsRepository->store($appliedMigrationsKey, null);

    Installer::install();

    $applied = $settingsRepository->get($appliedMigrationsKey);

    // Mock migrations in the test bootstrap: MockUpgradeMigration110 (1.1.0),
    // MockUpgradeMigration120 (1.2.0), MockUpgradeMigration130 (1.3.0).
    // Versions <= 1.2.0 are seeded from installed_version; 1.3.0 was not seeded but
    // runs as an upgrade migration and is recorded by markMigrationApplied() after its up() call.
    expect($applied)
        ->toContain(\MyParcelNL\Pdk\Tests\Bootstrap\MockUpgradeMigration110::class)
        ->toContain(\MyParcelNL\Pdk\Tests\Bootstrap\MockUpgradeMigration120::class)
        ->toContain(\MyParcelNL\Pdk\Tests\Bootstrap\MockUpgradeMigration130::class);

    // Prove the seed boundary at 1.2.0 via side effects, not just list membership:
    // 110 and 120 were SEEDED, so their up() must NOT have run (their settings stay null),
    // while 130 was not seeded and therefore ran (it writes order.emptyMailboxWeight = 400).
    expectSettingsToContain([
        'label.description'        => null, // MockUpgradeMigration110 seeded, not run
        'order.barcodeInNoteTitle' => null, // MockUpgradeMigration120 seeded, not run
        'order.emptyMailboxWeight' => 400,  // MockUpgradeMigration130 not seeded, ran
    ]);
});

it('seeds applied_migrations with every upgrade migration after a fresh install', function () {
    /** @var PdkSettingsRepositoryInterface $settingsRepository */
    $settingsRepository   = Pdk::get(PdkSettingsRepositoryInterface::class);
    $installedVersionKey  = Pdk::get('settingKeyInstalledVersion');
    $appliedMigrationsKey = Pdk::get('settingKeyAppliedMigrations');

    // Simulate a fresh install: no installed_version, no applied_migrations.
    $settingsRepository->store($installedVersionKey, null);
    $settingsRepository->store($appliedMigrationsKey, null);

    // Register one timestamped migration to prove it too gets pre-marked.
    \MyParcelNL\Pdk\Tests\Bootstrap\MockMigrationService::addUpgradeMigration(
        \MyParcelNL\Pdk\Tests\Bootstrap\MockTimestampedMigration20260101::class
    );

    Installer::install();

    $applied = $settingsRepository->get($appliedMigrationsKey);

    // Every upgrade migration that was registered at install time must be pre-marked.
    expect($applied)
        ->toContain(\MyParcelNL\Pdk\Tests\Bootstrap\MockUpgradeMigration110::class)
        ->toContain(\MyParcelNL\Pdk\Tests\Bootstrap\MockUpgradeMigration120::class)
        ->toContain(\MyParcelNL\Pdk\Tests\Bootstrap\MockUpgradeMigration130::class)
        ->toContain('2026_01_01_000000_mock_timestamped');

    // The timestamped migration's up() must NOT have run (only pre-marked, not executed).
    // MockTimestampedMigration20260101::up() stores order.mockTimestampedMarker = 'applied'
    // through the settings repository, so had it run the marker would be 'applied' not null.
    // Read via the same prefixed key the migration writes, otherwise the check never fires.
    expect($settingsRepository->get($appliedMigrationsKey))
        ->not->toBeEmpty()
        ->and($settingsRepository->get(Pdk::get('createSettingsKey')('order.mockTimestampedMarker')))
        ->toBeNull();
});

it('records a migration identity in applied_migrations after it runs', function () {
    /** @var PdkSettingsRepositoryInterface $settingsRepository */
    $settingsRepository   = Pdk::get(PdkSettingsRepositoryInterface::class);
    $installedVersionKey  = Pdk::get('settingKeyInstalledVersion');
    $appliedMigrationsKey = Pdk::get('settingKeyAppliedMigrations');

    // Pre-seed as if on 1.1.0 — only MockUpgradeMigration110 considered applied.
    $settingsRepository->store($installedVersionKey, '1.1.0');
    $settingsRepository->store($appliedMigrationsKey, null);

    Installer::install();

    $applied = $settingsRepository->get($appliedMigrationsKey);

    expect($applied)
        ->toContain(\MyParcelNL\Pdk\Tests\Bootstrap\MockUpgradeMigration120::class)
        ->toContain(\MyParcelNL\Pdk\Tests\Bootstrap\MockUpgradeMigration130::class);
});

it('loads a file-based migration and runs it exactly once', function () {
    $tmpDir = sys_get_temp_dir() . '/pdk_migration_test_' . uniqid();
    mkdir($tmpDir, 0777, true);
    $file = $tmpDir . '/2026_04_17_100000_test_file_migration.php';

    file_put_contents($file, <<<'PHP'
<?php
use MyParcelNL\Pdk\App\Installer\Migration\AbstractTimestampedMigration;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface;

return new class extends AbstractTimestampedMigration {
    public function up(): void
    {
        /** @var PdkSettingsRepositoryInterface $repo */
        $repo = Pdk::get(PdkSettingsRepositoryInterface::class);
        $key  = Pdk::get('createSettingsKey')('order.barcodeInNoteTitle');
        $repo->store($key, 'file-migration-applied');
    }
};
PHP
    );

    /** @var PdkSettingsRepositoryInterface $settingsRepository */
    $settingsRepository   = Pdk::get(PdkSettingsRepositoryInterface::class);
    $installedVersionKey  = Pdk::get('settingKeyInstalledVersion');
    $appliedMigrationsKey = Pdk::get('settingKeyAppliedMigrations');

    // Simulate an install that is behind the current version so the upgrade path runs.
    $settingsRepository->store($installedVersionKey, '1.2.0');
    $settingsRepository->store($appliedMigrationsKey, null);

    try {
        \MyParcelNL\Pdk\Tests\Bootstrap\MockMigrationService::addUpgradeMigration($file);

        Installer::install();

        $applied = $settingsRepository->get($appliedMigrationsKey);

        expect($applied)->toContain('2026_04_17_100000_test_file_migration');
        expectSettingsToContain(['order.barcodeInNoteTitle' => 'file-migration-applied']);
    } finally {
        @unlink($file);
        @rmdir($tmpDir);
    }
});

it('auto-discovers timestamped migration files from migrationDirectory', function () {
    $tmpDir = sys_get_temp_dir() . '/pdk_autodiscover_' . uniqid();
    mkdir($tmpDir, 0777, true);

    $file = $tmpDir . '/2026_06_01_000000_autodiscover_test.php';
    file_put_contents($file, <<<'PHP'
<?php
use MyParcelNL\Pdk\App\Installer\Migration\AbstractTimestampedMigration;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface;

return new class extends AbstractTimestampedMigration {
    public function up(): void
    {
        /** @var PdkSettingsRepositoryInterface $repo */
        $repo = Pdk::get(PdkSettingsRepositoryInterface::class);
        $repo->store('order.autoDiscoverMarker', 'applied');
    }
};
PHP
    );

    $originalMigrationDir = Pdk::get('migrationDirectory');
    Pdk::set('migrationDirectory', $tmpDir);

    /** @var PdkSettingsRepositoryInterface $settingsRepository */
    $settingsRepository   = Pdk::get(PdkSettingsRepositoryInterface::class);
    $installedVersionKey  = Pdk::get('settingKeyInstalledVersion');
    $appliedMigrationsKey = Pdk::get('settingKeyAppliedMigrations');

    // Installed version must differ from current (1.3.0) to trigger the upgrade path.
    $settingsRepository->store($installedVersionKey, '1.2.0');
    $settingsRepository->store($appliedMigrationsKey, null);

    try {
        Installer::install();

        $applied = $settingsRepository->get($appliedMigrationsKey);

        expect($applied)->toContain('2026_06_01_000000_autodiscover_test');
        expect($settingsRepository->get('order.autoDiscoverMarker'))->toBe('applied');
    } finally {
        Pdk::set('migrationDirectory', $originalMigrationDir);
        @unlink($file);
        @rmdir($tmpDir);
    }
});

it('does not duplicate-run when the same file is both in migrationDirectory and registered via MigrationService', function () {
    $tmpDir = sys_get_temp_dir() . '/pdk_dedupe_' . uniqid();
    mkdir($tmpDir, 0777, true);

    $file = $tmpDir . '/2026_06_02_000000_dedupe_test.php';
    file_put_contents($file, <<<'PHP'
<?php
use MyParcelNL\Pdk\App\Installer\Migration\AbstractTimestampedMigration;

return new class extends AbstractTimestampedMigration {
    public function up(): void
    {
        $GLOBALS['__dedupe_runs'] = ($GLOBALS['__dedupe_runs'] ?? 0) + 1;
    }
};
PHP
    );

    $originalMigrationDir = Pdk::get('migrationDirectory');
    Pdk::set('migrationDirectory', $tmpDir);

    /** @var PdkSettingsRepositoryInterface $settingsRepository */
    $settingsRepository   = Pdk::get(PdkSettingsRepositoryInterface::class);
    $installedVersionKey  = Pdk::get('settingKeyInstalledVersion');
    $appliedMigrationsKey = Pdk::get('settingKeyAppliedMigrations');

    // Installed version must differ from current (1.3.0) to trigger the upgrade path.
    $settingsRepository->store($installedVersionKey, '1.2.0');
    $settingsRepository->store($appliedMigrationsKey, null);

    // Register the SAME file via the MigrationService too.
    \MyParcelNL\Pdk\Tests\Bootstrap\MockMigrationService::addUpgradeMigration($file);

    $GLOBALS['__dedupe_runs'] = 0;

    try {
        Installer::install();

        expect($GLOBALS['__dedupe_runs'])->toBe(1);
    } finally {
        Pdk::set('migrationDirectory', $originalMigrationDir);
        unset($GLOBALS['__dedupe_runs']);
        @unlink($file);
        @rmdir($tmpDir);
    }
});

it('runs timestamp-based migrations after version-based ones within the same execution', function () {
    /** @var PdkSettingsRepositoryInterface $settingsRepository */
    $settingsRepository   = Pdk::get(PdkSettingsRepositoryInterface::class);
    $installedVersionKey  = Pdk::get('settingKeyInstalledVersion');
    $appliedMigrationsKey = Pdk::get('settingKeyAppliedMigrations');

    $settingsRepository->store($installedVersionKey, '1.1.0');
    $settingsRepository->store($appliedMigrationsKey, null);

    \MyParcelNL\Pdk\Tests\Bootstrap\MockMigrationService::addUpgradeMigration(
        \MyParcelNL\Pdk\Tests\Bootstrap\MockTimestampedMigration20260101::class
    );

    $GLOBALS['__migration_order'] = [];

    Installer::install();

    $order = $GLOBALS['__migration_order'];

    expect($order)
        ->toContain('1.2.0')
        ->toContain('1.3.0')
        ->toContain('2026_01_01_000000_mock_timestamped')
        // 1.1.0 equals the installed version, so it is seeded as applied and must not run.
        ->not->toContain('1.1.0');

    $last = end($order);
    expect($last)->toStartWith('2026_');

    unset($GLOBALS['__migration_order']);
});

it('leaves a migration that reports failure unrecorded, so it runs again', function () {
    /** @var PdkSettingsRepositoryInterface $settingsRepository */
    $settingsRepository   = Pdk::get(PdkSettingsRepositoryInterface::class);
    $installedVersionKey  = Pdk::get('settingKeyInstalledVersion');
    $appliedMigrationsKey = Pdk::get('settingKeyAppliedMigrations');

    $settingsRepository->store($installedVersionKey, '1.1.0');
    $settingsRepository->store($appliedMigrationsKey, null);

    \MyParcelNL\Pdk\Tests\Bootstrap\MockMigrationService::addUpgradeMigration(
        \MyParcelNL\Pdk\Tests\Bootstrap\MockFailingTimestampedMigration::class
    );

    Installer::install();

    // Recording it would strand the shop: nothing would ever attempt the work again.
    expect($settingsRepository->get($appliedMigrationsKey))
        ->not->toContain('2025_01_01_000000_mock_failing');
});

it('keeps running later migrations after one reports failure', function () {
    /** @var PdkSettingsRepositoryInterface $settingsRepository */
    $settingsRepository   = Pdk::get(PdkSettingsRepositoryInterface::class);
    $installedVersionKey  = Pdk::get('settingKeyInstalledVersion');
    $appliedMigrationsKey = Pdk::get('settingKeyAppliedMigrations');

    $settingsRepository->store($installedVersionKey, '1.1.0');
    $settingsRepository->store($appliedMigrationsKey, null);

    // The failing one sorts first by id, so the other only runs if failure does not halt the pass.
    \MyParcelNL\Pdk\Tests\Bootstrap\MockMigrationService::addUpgradeMigration(
        \MyParcelNL\Pdk\Tests\Bootstrap\MockFailingTimestampedMigration::class
    );
    \MyParcelNL\Pdk\Tests\Bootstrap\MockMigrationService::addUpgradeMigration(
        \MyParcelNL\Pdk\Tests\Bootstrap\MockTimestampedMigration20260101::class
    );

    $GLOBALS['__migration_order'] = [];

    Installer::install();

    $order = $GLOBALS['__migration_order'];

    expect($order)
        ->toContain('2025_01_01_000000_mock_failing')
        ->toContain('2026_01_01_000000_mock_timestamped');

    // The one that succeeded is still recorded, so only the failure is retried.
    expect($settingsRepository->get($appliedMigrationsKey))
        ->toContain('2026_01_01_000000_mock_timestamped')
        ->not->toContain('2025_01_01_000000_mock_failing');

    unset($GLOBALS['__migration_order']);
});

it('runs a new timestamp migration even when current version is an RC below installed version', function () {
    // Simulate the WC test environment: installed is 1.3.0, but this build reports 1.3.0-rc.999
    Pdk::set('appInfo', new AppInfo([
        'name'    => 'test',
        'version' => '1.3.0-rc.999',
    ]));

    try {
        /** @var PdkSettingsRepositoryInterface $settingsRepository */
        $settingsRepository   = Pdk::get(PdkSettingsRepositoryInterface::class);
        $installedVersionKey  = Pdk::get('settingKeyInstalledVersion');
        $appliedMigrationsKey = Pdk::get('settingKeyAppliedMigrations');

        $settingsRepository->store($installedVersionKey, '1.3.0');
        $settingsRepository->store($appliedMigrationsKey, null);

        \MyParcelNL\Pdk\Tests\Bootstrap\MockMigrationService::addUpgradeMigration(
            \MyParcelNL\Pdk\Tests\Bootstrap\MockTimestampedMigration20260101::class
        );

        Installer::install();

        $applied = $settingsRepository->get($appliedMigrationsKey);

        expect($applied)->toContain('2026_01_01_000000_mock_timestamped');
    } finally {
        // Restore the original appInfo so subsequent tests are not affected.
        Pdk::set('appInfo', new AppInfo([
            'name'    => 'test',
            'version' => '1.3.0',
        ]));
    }
});

it('runs down() on a timestamped migration that was applied', function () {
    $tmpDir = sys_get_temp_dir() . '/pdk_migration_down_applied_' . uniqid();
    mkdir($tmpDir, 0777, true);
    $file = $tmpDir . '/2026_05_01_000000_down_applied_migration.php';

    // up() is a no-op; down() marks a sentinel key that no other mock migration touches.
    file_put_contents($file, <<<'PHP'
<?php
use MyParcelNL\Pdk\App\Installer\Migration\AbstractTimestampedMigration;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface;

return new class extends AbstractTimestampedMigration {
    public function up(): void
    {
        // No-op; running it merely records the migration as applied.
    }

    public function down(): void
    {
        /** @var PdkSettingsRepositoryInterface $repo */
        $repo = Pdk::get(PdkSettingsRepositoryInterface::class);
        $repo->store(Pdk::get('createSettingsKey')('order.downTestMarker'), 'down-ran');
    }
};
PHP
    );

    /** @var PdkSettingsRepositoryInterface $settingsRepository */
    $settingsRepository   = Pdk::get(PdkSettingsRepositoryInterface::class);
    $installedVersionKey  = Pdk::get('settingKeyInstalledVersion');
    $appliedMigrationsKey = Pdk::get('settingKeyAppliedMigrations');

    try {
        \MyParcelNL\Pdk\Tests\Bootstrap\MockMigrationService::addUpgradeMigration($file);

        // Upgrade into the migration so its up() runs and it is recorded as applied.
        $settingsRepository->store($installedVersionKey, '1.2.0');
        $settingsRepository->store($appliedMigrationsKey, null);
        Installer::install();

        // Now uninstall: the migration was applied, so its down() must run.
        Installer::uninstall();

        // The sentinel key is not a declared OrderSettings model property, so we read
        // directly via the repository instead of expectSettingsToContain().
        $sentinel = $settingsRepository->get(Pdk::get('createSettingsKey')('order.downTestMarker'));

        expect($sentinel)->toBe('down-ran');
    } finally {
        @unlink($file);
        @rmdir($tmpDir);
    }
});

it('does not run down() on a timestamped migration that was never applied', function () {
    $tmpDir = sys_get_temp_dir() . '/pdk_migration_down_unapplied_' . uniqid();
    mkdir($tmpDir, 0777, true);
    $file = $tmpDir . '/2026_05_02_000000_down_unapplied_migration.php';

    file_put_contents($file, <<<'PHP'
<?php
use MyParcelNL\Pdk\App\Installer\Migration\AbstractTimestampedMigration;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface;

return new class extends AbstractTimestampedMigration {
    public function up(): void
    {
    }

    public function down(): void
    {
        /** @var PdkSettingsRepositoryInterface $repo */
        $repo = Pdk::get(PdkSettingsRepositoryInterface::class);
        $repo->store(Pdk::get('createSettingsKey')('order.downTestMarker'), 'down-ran');
    }
};
PHP
    );

    /** @var PdkSettingsRepositoryInterface $settingsRepository */
    $settingsRepository   = Pdk::get(PdkSettingsRepositoryInterface::class);
    $installedVersionKey  = Pdk::get('settingKeyInstalledVersion');
    $appliedMigrationsKey = Pdk::get('settingKeyAppliedMigrations');

    try {
        \MyParcelNL\Pdk\Tests\Bootstrap\MockMigrationService::addUpgradeMigration($file);

        // Installed, but the migration was never applied (it isn't in applied_migrations).
        $settingsRepository->store($installedVersionKey, '1.3.0');
        $settingsRepository->store($appliedMigrationsKey, ['some_other_applied_migration']);

        Installer::uninstall();

        // Its up() never ran, so its down() must NOT run either.
        $sentinel = $settingsRepository->get(Pdk::get('createSettingsKey')('order.downTestMarker'));

        expect($sentinel)->toBeNull();
    } finally {
        @unlink($file);
        @rmdir($tmpDir);
    }
});

it('reverses an applied versioned migration on uninstall even when installed_version is an RC', function () {
    /** @var PdkSettingsRepositoryInterface $settingsRepository */
    $settingsRepository   = Pdk::get(PdkSettingsRepositoryInterface::class);
    $installedVersionKey  = Pdk::get('settingKeyInstalledVersion');
    $appliedMigrationsKey = Pdk::get('settingKeyAppliedMigrations');

    // The plugin was last installed on a release-candidate build, so installed_version is a
    // pre-release. version_compare treats 1.2.0 as NEWER than 1.2.0-rc.1, so a version-gated
    // down filter would wrongly skip the already-applied 1.2.0 migration. Identity tracking
    // must reverse it because it is recorded in applied_migrations.
    $settingsRepository->store($installedVersionKey, '1.2.0-rc.1');
    $settingsRepository->store(
        $appliedMigrationsKey,
        [\MyParcelNL\Pdk\Tests\Bootstrap\MockUpgradeMigration120::class]
    );

    Installer::uninstall();

    // MockUpgradeMigration120::down() restores order.barcodeInNoteTitle.
    expectSettingsToContain(['order.barcodeInNoteTitle' => 'old-barcode-in-note']);
});

it('runs down migrations in reverse of the up order', function () {
    /** @var PdkSettingsRepositoryInterface $settingsRepository */
    $settingsRepository  = Pdk::get(PdkSettingsRepositoryInterface::class);
    $installedVersionKey = Pdk::get('settingKeyInstalledVersion');

    $settingsRepository->store($installedVersionKey, '1.3.0');

    $GLOBALS['__down_order'] = [];

    Installer::uninstall();

    $order = $GLOBALS['__down_order'];
    unset($GLOBALS['__down_order']);

    // Up runs versioned migrations ascending (1.1.0, 1.2.0, 1.3.0); down must mirror that.
    expect($order)->toBe(['1.3.0', '1.2.0', '1.1.0']);
});

it('throws when a migration file does not return a MigrationInterface', function () {
    $tmpDir = sys_get_temp_dir() . '/pdk_not_a_migration_' . uniqid('', true);
    mkdir($tmpDir, 0777, true);
    $file = $tmpDir . '/2026_07_01_000000_not_a_migration.php';
    file_put_contents($file, '<?php return new \stdClass();');

    /** @var PdkSettingsRepositoryInterface $settingsRepository */
    $settingsRepository = Pdk::get(PdkSettingsRepositoryInterface::class);
    // Behind the current version so the upgrade path builds the migration collection.
    $settingsRepository->store(Pdk::get('settingKeyInstalledVersion'), '1.2.0');

    \MyParcelNL\Pdk\Tests\Bootstrap\MockMigrationService::addUpgradeMigration($file);

    try {
        expect(static fn () => Installer::install())
            ->toThrow(\RuntimeException::class, 'must return an instance of MigrationInterface');
    } finally {
        @unlink($file);
        @rmdir($tmpDir);
    }
});

it('throws when a migration file name does not match the timestamp convention', function () {
    $tmpDir = sys_get_temp_dir() . '/pdk_badname_migration_' . uniqid('', true);
    mkdir($tmpDir, 0777, true);
    $file = $tmpDir . '/not_a_timestamped_name.php';
    file_put_contents($file, <<<'PHP'
<?php
use MyParcelNL\Pdk\App\Installer\Migration\AbstractTimestampedMigration;

return new class extends AbstractTimestampedMigration {
    public function up(): void
    {
    }
};
PHP
    );

    /** @var PdkSettingsRepositoryInterface $settingsRepository */
    $settingsRepository = Pdk::get(PdkSettingsRepositoryInterface::class);
    $settingsRepository->store(Pdk::get('settingKeyInstalledVersion'), '1.2.0');

    \MyParcelNL\Pdk\Tests\Bootstrap\MockMigrationService::addUpgradeMigration($file);

    try {
        expect(static fn () => Installer::install())
            ->toThrow(\RuntimeException::class, 'does not match');
    } finally {
        @unlink($file);
        @rmdir($tmpDir);
    }
});

it('orders timestamp-based migrations chronologically among themselves', function () {
    $tmpDir = sys_get_temp_dir() . '/pdk_ts_order_' . uniqid('', true);
    mkdir($tmpDir, 0777, true);
    $early = $tmpDir . '/2026_01_01_000000_early.php';
    $late  = $tmpDir . '/2026_02_01_000000_late.php';
    $body  = <<<'PHP'
<?php
use MyParcelNL\Pdk\App\Installer\Migration\AbstractTimestampedMigration;

return new class extends AbstractTimestampedMigration {
    public function up(): void
    {
        $GLOBALS['__ts_order'][] = $this->getId();
    }
};
PHP;
    file_put_contents($early, $body);
    file_put_contents($late, $body);

    /** @var PdkSettingsRepositoryInterface $settingsRepository */
    $settingsRepository = Pdk::get(PdkSettingsRepositoryInterface::class);
    $settingsRepository->store(Pdk::get('settingKeyInstalledVersion'), '1.2.0');
    $settingsRepository->store(Pdk::get('settingKeyAppliedMigrations'), null);

    // Register the later one first to prove ordering is by id, not registration order.
    \MyParcelNL\Pdk\Tests\Bootstrap\MockMigrationService::addUpgradeMigration($late);
    \MyParcelNL\Pdk\Tests\Bootstrap\MockMigrationService::addUpgradeMigration($early);

    $GLOBALS['__ts_order'] = [];

    try {
        Installer::install();

        expect($GLOBALS['__ts_order'])->toBe([
            '2026_01_01_000000_early',
            '2026_02_01_000000_late',
        ]);
    } finally {
        unset($GLOBALS['__ts_order']);
        @unlink($early);
        @unlink($late);
        @rmdir($tmpDir);
    }
});

it('runs a migration only once even if the same file is registered under divergent paths', function () {
    $tmpDir = sys_get_temp_dir() . '/pdk_dup_run_' . uniqid('', true);
    mkdir($tmpDir, 0777, true);
    $file = $tmpDir . '/2026_08_01_000000_dup.php';
    file_put_contents($file, <<<'PHP'
<?php
use MyParcelNL\Pdk\App\Installer\Migration\AbstractTimestampedMigration;

return new class extends AbstractTimestampedMigration {
    public function up(): void
    {
        $GLOBALS['__dup_runs'] = ($GLOBALS['__dup_runs'] ?? 0) + 1;
    }
};
PHP
    );

    /** @var PdkSettingsRepositoryInterface $settingsRepository */
    $settingsRepository = Pdk::get(PdkSettingsRepositoryInterface::class);
    $settingsRepository->store(Pdk::get('settingKeyInstalledVersion'), '1.2.0');
    $settingsRepository->store(Pdk::get('settingKeyAppliedMigrations'), null);

    // Two different path strings pointing at the same file — source dedupe (array_unique)
    // keeps both, but they resolve to the same migration identity.
    \MyParcelNL\Pdk\Tests\Bootstrap\MockMigrationService::addUpgradeMigration($file);
    \MyParcelNL\Pdk\Tests\Bootstrap\MockMigrationService::addUpgradeMigration($tmpDir . '/./2026_08_01_000000_dup.php');

    $GLOBALS['__dup_runs'] = 0;

    try {
        Installer::install();

        expect($GLOBALS['__dup_runs'])->toBe(1);
    } finally {
        unset($GLOBALS['__dup_runs']);
        @unlink($file);
        @rmdir($tmpDir);
    }
});

it('runs a pending migration when the installed version equals the current version', function () {
    $tmpDir = sys_get_temp_dir() . '/pdk_pending_' . uniqid();
    mkdir($tmpDir, 0777, true);

    $file = $tmpDir . '/2026_08_01_000000_pending_test.php';
    file_put_contents($file, <<<'PHP'
<?php
use MyParcelNL\Pdk\App\Installer\Migration\AbstractTimestampedMigration;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface;

return new class extends AbstractTimestampedMigration {
    public function up(): void
    {
        /** @var PdkSettingsRepositoryInterface $repo */
        $repo = Pdk::get(PdkSettingsRepositoryInterface::class);
        $repo->store('order.pendingMarker', 'applied');
    }
};
PHP
    );

    $originalMigrationDir = Pdk::get('migrationDirectory');
    Pdk::set('migrationDirectory', $tmpDir);

    /** @var PdkSettingsRepositoryInterface $settingsRepository */
    $settingsRepository   = Pdk::get(PdkSettingsRepositoryInterface::class);
    $installedVersionKey  = Pdk::get('settingKeyInstalledVersion');
    $appliedMigrationsKey = Pdk::get('settingKeyAppliedMigrations');

    // Version matches the app version, so only the pending migration can trigger the run.
    $settingsRepository->store($installedVersionKey, '1.3.0');
    $settingsRepository->store($appliedMigrationsKey, ['AlreadyAppliedMigration']);

    try {
        Installer::install();

        expect($settingsRepository->get('order.pendingMarker'))
            ->toBe('applied')
            ->and($settingsRepository->get($appliedMigrationsKey))
            ->toContain('2026_08_01_000000_pending_test');
    } finally {
        Pdk::set('migrationDirectory', $originalMigrationDir);
        @unlink($file);
        @rmdir($tmpDir);
    }
});
it('skips the migration run while another run has the claim', function () {
    $tmpDir = sys_get_temp_dir() . '/pdk_claimed_' . uniqid();
    mkdir($tmpDir, 0777, true);

    $file = $tmpDir . '/2026_08_02_000000_claimed_test.php';
    file_put_contents($file, <<<'PHP'
<?php
use MyParcelNL\Pdk\App\Installer\Migration\AbstractTimestampedMigration;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface;

return new class extends AbstractTimestampedMigration {
    public function up(): void
    {
        /** @var PdkSettingsRepositoryInterface $repo */
        $repo = Pdk::get(PdkSettingsRepositoryInterface::class);
        $repo->store('order.claimedMarker', 'applied');
    }
};
PHP
    );

    $originalMigrationDir = Pdk::get('migrationDirectory');
    Pdk::set('migrationDirectory', $tmpDir);

    /** @var PdkSettingsRepositoryInterface $settingsRepository */
    $settingsRepository   = Pdk::get(PdkSettingsRepositoryInterface::class);
    $appliedMigrationsKey = Pdk::get('settingKeyAppliedMigrations');

    $settingsRepository->store(Pdk::get('settingKeyInstalledVersion'), '1.2.0');
    $settingsRepository->store($appliedMigrationsKey, ['AlreadyAppliedMigration']);

    // Stand in for a concurrent run that claimed the migration and is still working.
    $settingsRepository->store(Pdk::get('settingKeyMigrationLock'), time());

    try {
        Installer::install();

        expect($settingsRepository->get('order.claimedMarker'))
            ->toBeNull()
            ->and($settingsRepository->get($appliedMigrationsKey))
            ->not->toContain('2026_08_02_000000_claimed_test');
    } finally {
        Pdk::set('migrationDirectory', $originalMigrationDir);
        @unlink($file);
        @rmdir($tmpDir);
    }
});

it('migrates when the claim is older than the timeout', function () {
    $tmpDir = sys_get_temp_dir() . '/pdk_stale_' . uniqid();
    mkdir($tmpDir, 0777, true);

    $file = $tmpDir . '/2026_08_03_000000_stale_test.php';
    file_put_contents($file, <<<'PHP'
<?php
use MyParcelNL\Pdk\App\Installer\Migration\AbstractTimestampedMigration;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface;

return new class extends AbstractTimestampedMigration {
    public function up(): void
    {
        /** @var PdkSettingsRepositoryInterface $repo */
        $repo = Pdk::get(PdkSettingsRepositoryInterface::class);
        $repo->store('order.staleMarker', 'applied');
    }
};
PHP
    );

    $originalMigrationDir = Pdk::get('migrationDirectory');
    Pdk::set('migrationDirectory', $tmpDir);

    /** @var PdkSettingsRepositoryInterface $settingsRepository */
    $settingsRepository   = Pdk::get(PdkSettingsRepositoryInterface::class);
    $appliedMigrationsKey = Pdk::get('settingKeyAppliedMigrations');

    $settingsRepository->store(Pdk::get('settingKeyInstalledVersion'), '1.2.0');
    $settingsRepository->store($appliedMigrationsKey, ['AlreadyAppliedMigration']);

    // A claim from a run that was killed mid-migration. Without the timeout it would block
    // every later migration for good.
    $settingsRepository->store(
        Pdk::get('settingKeyMigrationLock'),
        time() - Pdk::get('migrationLockTimeout') - 1
    );

    try {
        Installer::install();

        expect($settingsRepository->get('order.staleMarker'))
            ->toBe('applied')
            ->and($settingsRepository->get($appliedMigrationsKey))
            ->toContain('2026_08_03_000000_stale_test');
    } finally {
        Pdk::set('migrationDirectory', $originalMigrationDir);
        @unlink($file);
        @rmdir($tmpDir);
    }
});

it('clears the claim after the run', function () {
    /** @var PdkSettingsRepositoryInterface $settingsRepository */
    $settingsRepository = Pdk::get(PdkSettingsRepositoryInterface::class);

    $settingsRepository->store(Pdk::get('settingKeyInstalledVersion'), '1.2.0');

    Installer::install();

    expect($settingsRepository->get(Pdk::get('settingKeyMigrationLock')))->toBe(0);
});

it('clears the claim when a migration throws', function () {
    $tmpDir = sys_get_temp_dir() . '/pdk_throwing_' . uniqid();
    mkdir($tmpDir, 0777, true);

    $file = $tmpDir . '/2026_08_06_000000_throwing_test.php';
    file_put_contents($file, <<<'PHP'
<?php
use MyParcelNL\Pdk\App\Installer\Migration\AbstractTimestampedMigration;

return new class extends AbstractTimestampedMigration {
    public function up(): void
    {
        throw new RuntimeException('migration blew up');
    }
};
PHP
    );

    $originalMigrationDir = Pdk::get('migrationDirectory');
    Pdk::set('migrationDirectory', $tmpDir);

    /** @var PdkSettingsRepositoryInterface $settingsRepository */
    $settingsRepository = Pdk::get(PdkSettingsRepositoryInterface::class);

    $settingsRepository->store(Pdk::get('settingKeyInstalledVersion'), '1.2.0');
    $settingsRepository->store(Pdk::get('settingKeyAppliedMigrations'), ['AlreadyAppliedMigration']);

    try {
        expect(function () {
            Installer::install();
        })->toThrow(\RuntimeException::class);

        // A claim left behind by a failed run would block every later migration until the
        // timeout expires.
        expect($settingsRepository->get(Pdk::get('settingKeyMigrationLock')))->toBe(0);
    } finally {
        Pdk::set('migrationDirectory', $originalMigrationDir);
        @unlink($file);
        @rmdir($tmpDir);
    }
});

it('reports pending migrations without writing the applied list', function () {
    /** @var PdkSettingsRepositoryInterface $settingsRepository */
    $settingsRepository   = Pdk::get(PdkSettingsRepositoryInterface::class);
    $appliedMigrationsKey = Pdk::get('settingKeyAppliedMigrations');

    // An install that predates per-migration tracking: a version, but no applied list. Seeding
    // that list writes, and this call runs on every request before anything is claimed.
    $settingsRepository->store(Pdk::get('settingKeyInstalledVersion'), '1.2.0');

    expect(Installer::hasPendingMigrations())
        ->toBeTrue()
        ->and($settingsRepository->get($appliedMigrationsKey))
        ->toBeEmpty();
});

it('clears the cache before and after the migrations of a fresh install', function () {
    $cache = Pdk::get(CacheInterface::class);

    Pdk::get(PdkSettingsRepositoryInterface::class)
        ->store(Pdk::get('settingKeyInstalledVersion'), null);
    $cache->set('key', 'value');

    Installer::install();

    expect($cache->has('key'))
        ->toBeFalse()
        ->and(getCacheClearReasons())
        ->toBe(['install', 'install']);
});

it('keeps the cache when a migration that reported failure runs again', function () {
    $cache = Pdk::get(CacheInterface::class);

    MockMigrationService::addUpgradeMigration(MockFailingTimestampedMigration::class);

    Pdk::get(PdkSettingsRepositoryInterface::class)
        ->store(Pdk::get('settingKeyInstalledVersion'), '1.2.0');

    Installer::install();

    $cache->set('key', 'value');

    Installer::install();

    expect($cache->get('key'))
        ->toBe('value')
        ->and(getCacheClearReasons())
        ->toBe(['upgrade', 'upgrade']);
});

it('clears the compiled container on a version change, but not when a failed migration runs again', function () {
    $containerDir = PdkBase::getCacheDir() . '/installer-test';

    MockMigrationService::addUpgradeMigration(MockFailingTimestampedMigration::class);

    Pdk::get(PdkSettingsRepositoryInterface::class)
        ->store(Pdk::get('settingKeyInstalledVersion'), '1.2.0');

    mkdir($containerDir, 0755, true);

    Installer::install();

    expect(is_dir($containerDir))->toBeFalse();

    mkdir($containerDir, 0755, true);

    try {
        Installer::install();

        expect(is_dir($containerDir))->toBeTrue();
    } finally {
        Pdk::clearCache();
    }
});

it('clears the cache when a migration is applied without a version change', function (string $otherMigration) {
    $cache              = Pdk::get(CacheInterface::class);
    $settingsRepository = Pdk::get(PdkSettingsRepositoryInterface::class);

    $settingsRepository->store(Pdk::get('settingKeyInstalledVersion'), '1.2.0');
    Installer::install();

    // The other migration does not finish, so a migration stays pending.
    MockMigrationService::addUpgradeMigration(CacheReadingMigration::class);
    MockMigrationService::addUpgradeMigration($otherMigration);

    try {
        Installer::install();
    } catch (RuntimeException $exception) {
        // Expected for the migration that throws.
    }

    expect($settingsRepository->get(Pdk::get('settingKeyAppliedMigrations')))
        ->toContain('2026_12_16_000000_cache_reading')
        ->and(Installer::hasPendingMigrations())
        ->toBeTrue()
        ->and($cache->has('key'))
        ->toBeFalse();
})->with([
    'another reports failure' => [MockFailingTimestampedMigration::class],
    'another throws'          => [ThrowingMigration::class],
]);

it('runs the migrations of an upgrade without cached data, also after an attempt that threw', function () {
    $cache = Pdk::get(CacheInterface::class);

    MockMigrationService::addUpgradeMigration(CacheReadingMigration::class);

    Pdk::get(PdkSettingsRepositoryInterface::class)
        ->store(Pdk::get('settingKeyInstalledVersion'), '1.2.0');

    $cache->set('key', 'cached before the upgrade');
    CacheReadingMigration::$throws = true;

    expect(fn() => Installer::install())
        ->toThrow(RuntimeException::class)
        ->and(CacheReadingMigration::$cachedValue)
        ->toBeNull();

    // Another request caches the value before the next attempt.
    $cache->set('key', 'cached between the attempts');
    CacheReadingMigration::$throws = false;

    Installer::install();

    expect(CacheReadingMigration::$cachedValue)
        ->toBeNull()
        ->and($cache->has('key'))
        ->toBeFalse();
});

it('keeps the cache while another run has the claim', function () {
    $cache              = Pdk::get(CacheInterface::class);
    $settingsRepository = Pdk::get(PdkSettingsRepositoryInterface::class);

    $settingsRepository->store(Pdk::get('settingKeyInstalledVersion'), '1.2.0');
    $settingsRepository->store(Pdk::get('settingKeyMigrationLock'), time());
    $cache->set('key', 'value');

    Installer::install();

    expect($cache->get('key'))->toBe('value');
});

it('clears the cache on uninstall', function () {
    $cache = Pdk::get(CacheInterface::class);
    $cache->set('key', 'value');

    Installer::uninstall();

    expect($cache->has('key'))
        ->toBeFalse()
        ->and(getCacheClearReasons())
        ->toBe(['uninstall']);
});

it('leaves nothing in the cache after an uninstall', function (bool $throws) {
    MockMigrationService::addUpgradeMigration(CacheReadingMigration::class);

    Pdk::get(PdkSettingsRepositoryInterface::class)
        ->store(Pdk::get('settingKeyInstalledVersion'), '1.2.0');

    Installer::install();

    CacheReadingMigration::$throws = $throws;

    try {
        Installer::uninstall();
    } catch (RuntimeException $exception) {
        // Expected for the migration that throws.
    } finally {
        CacheReadingMigration::$throws = false;
    }

    expect(Pdk::get(CacheInterface::class)->has('key'))->toBeFalse();
})->with([
    'down migrations succeed' => [false],
    'a down migration throws' => [true],
]);

it('keeps what a migration wrote directly when the next migration stores the settings and the account', function () {
    MockMigrationService::addUpgradeMigration(DirectWriteMigration::class);
    MockMigrationService::addUpgradeMigration(ReadAndStoreMigration::class);

    Pdk::get(PdkSettingsRepositoryInterface::class)
        ->store(Pdk::get('settingKeyInstalledVersion'), '1.2.0');

    Installer::install();

    $store         = Pdk::get(KeyValueStoreInterface::class);
    $stored        = $store->get(Pdk::get('createSettingsKey')(LabelSettings::ID));
    $storedAccount = $store->get(Pdk::get('settingKeyAccount'));

    expect($stored[LabelSettings::DESCRIPTION])
        ->toBe('from migration A')
        ->and($stored[LabelSettings::FORMAT])
        ->toBe(LabelSettings::FORMAT_A6)
        ->and($storedAccount['id'])
        ->toBe(987654)
        ->and($storedAccount['status'])
        ->toBe(2)
        // One clear before and one after the run, none between the migrations.
        ->and(getCacheClearReasons())
        ->toBe(['upgrade', 'upgrade']);
});

it('does not read the version, the applied migrations and the migration lock from the cache', function () {
    $repository = Pdk::get(PdkSettingsRepositoryInterface::class);
    $store      = Pdk::get(KeyValueStoreInterface::class);
    $cache      = Pdk::get(CacheInterface::class);

    $versionKey = Pdk::get('settingKeyInstalledVersion');
    $appliedKey = Pdk::get('settingKeyAppliedMigrations');
    $lockKey    = Pdk::get('settingKeyMigrationLock');

    $repository->store($versionKey, '1.2.0');
    Installer::install();

    // Another request caches values from before the upgrade again.
    $cache->set("settings.$versionKey", '1.2.0');
    $cache->set("settings.$appliedKey", []);

    // The repository reads these values when it does not skip the cache.
    expect($repository->get($versionKey))
        ->toBe('1.2.0')
        ->and($repository->get($appliedKey))
        ->toBe([]);

    $runs = count(getCacheClearReasons());
    Installer::install();

    expect(count(getCacheClearReasons()))->toBe($runs);

    // Another request has the claim, but the cache has the value from before it.
    $store->set($versionKey, '1.2.0');
    $store->set($lockKey, time());
    $cache->set("settings.$lockKey", 0);

    expect($repository->get($lockKey))->toBe(0);

    Installer::install();

    expect($store->get($versionKey))->toBe('1.2.0');
});

it('keeps the applied migrations when the cache has an old empty list', function () {
    $repository = Pdk::get(PdkSettingsRepositoryInterface::class);
    $appliedKey = Pdk::get('settingKeyAppliedMigrations');

    $repository->store(Pdk::get('settingKeyInstalledVersion'), '1.2.0');
    $repository->store($appliedKey, ['applied_before']);

    // clear() at the start of install() would remove this, so use a run without a version change.
    Installer::install();
    MockMigrationService::addUpgradeMigration(MockFailingTimestampedMigration::class);
    Pdk::get(CacheInterface::class)->set("settings.$appliedKey", []);

    // The repository reads this list when it does not skip the cache.
    expect($repository->get($appliedKey))->toBe([]);

    Installer::install();

    expect(Pdk::get(KeyValueStoreInterface::class)->get($appliedKey))->toContain('applied_before');
});
