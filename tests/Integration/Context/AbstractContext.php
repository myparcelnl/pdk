<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\Integration\Context;

use Behat\Hook\AfterFeature;
use Behat\Hook\AfterScenario;
use Behat\Hook\AfterStep;
use Behat\Hook\AfterSuite;
use Behat\Hook\BeforeFeature;
use Behat\Hook\BeforeScenario;
use Behat\Hook\BeforeStep;
use Behat\Hook\BeforeSuite;
use Behat\Behat\Hook\Scope\AfterFeatureScope;
use Behat\Behat\Hook\Scope\AfterScenarioScope;
use Behat\Behat\Hook\Scope\AfterStepScope;
use Behat\Behat\Hook\Scope\BeforeFeatureScope;
use Behat\Behat\Hook\Scope\BeforeScenarioScope;
use Behat\Behat\Hook\Scope\BeforeStepScope;
use Behat\Gherkin\Node\TableNode;
use Behat\Testwork\Hook\Scope\AfterSuiteScope;
use Behat\Testwork\Hook\Scope\BeforeSuiteScope;
use Behat\Testwork\Hook\Scope\HookScope;
use MyParcelNL\Pdk\Base\Model\Model;
use MyParcelNL\Pdk\Base\Support\Collection;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Proposition\Service\PropositionService;
use MyParcelNL\Pdk\Tests\Bootstrap\TestBootstrapper;
use MyParcelNL\Pdk\Tests\Integration\Context\Concern\ResolvesModels;
use MyParcelNL\Pdk\Tests\Integration\Context\Concern\ValidatesValues;
use MyParcelNL\Pdk\Tests\Integration\Context\Contract\ContextInterface;
use PHPUnit\Framework\Assert;
use Psr\Log\LoggerInterface;

abstract class AbstractContext extends Assert implements ContextInterface
{
    use ValidatesValues;
    use ResolvesModels;

    private const BEFORE_STEP     = 'beforeStep';
    private const BEFORE_SUITE    = 'beforeSuite';
    private const BEFORE_SCENARIO = 'beforeScenario';
    private const AFTER_SUITE     = 'afterSuite';
    private const AFTER_STEP      = 'afterStep';
    private const AFTER_SCENARIO  = 'afterScenario';
    private const AFTER_FEATURE   = 'afterFeature';
    private const BEFORE_FEATURE  = 'beforeFeature';

    /**
     * @var array
     */
    private static $hooks = [];

    /**
     * @param  \Behat\Behat\Hook\Scope\AfterFeatureScope $scope
     *
     * @return void
     */
    #[AfterFeature]
    final public static function afterFeature(AfterFeatureScope $scope): void
    {
        self::executeHooks(self::AFTER_FEATURE, $scope);
    }

    /**
     * @param  \Behat\Testwork\Hook\Scope\AfterSuiteScope $scope
     *
     * @return void
     */
    #[AfterSuite]
    final public static function afterSuite(AfterSuiteScope $scope): void
    {
        self::executeHooks(self::AFTER_SUITE, $scope);
    }

    /**
     * @param  \Behat\Behat\Hook\Scope\BeforeFeatureScope $scope
     *
     * @return void
     */
    #[BeforeFeature]
    final public static function beforeFeature(BeforeFeatureScope $scope): void
    {
        self::executeHooks(self::BEFORE_FEATURE, $scope);
    }

    /**
     * @param  \Behat\Testwork\Hook\Scope\BeforeSuiteScope $scope
     *
     * @return void
     */
    #[BeforeSuite]
    final public static function beforeSuite(BeforeSuiteScope $scope): void
    {
        self::executeHooks(self::BEFORE_SUITE, $scope);
    }

    /**
     * @param  string $message
     *
     * @return string
     */
    protected static function withLogs(string $message): string
    {
        /** @var \MyParcelNL\Pdk\Tests\Bootstrap\MockLogger $logger */
        $logger   = Pdk::get(LoggerInterface::class);
        $logsJson = json_encode($logger->getLogs(), JSON_PRETTY_PRINT);

        return trim(sprintf('%s Logs: %s', $message, $logsJson));
    }

    /**
     * @param  string                               $hook
     * @param  \Behat\Testwork\Hook\Scope\HookScope $scope
     *
     * @return void
     */
    private static function executeHooks(string $hook, HookScope $scope): void
    {
        foreach (self::$hooks[$hook] ?? [] as $callable) {
            $callable($scope);
        }
    }

    /**
     * @param  string $hook
     *
     * @return void
     */
    private static function resetHooks(string $hook): void
    {
        self::$hooks[$hook] = [];
    }

    /**
     * @param  \Behat\Behat\Hook\Scope\AfterScenarioScope $scope
     *
     * @return void
     */
    #[AfterScenario]
    final public function afterScenario(AfterScenarioScope $scope): void
    {
        self::executeHooks(self::AFTER_SCENARIO, $scope);
    }

    /**
     * @param  \Behat\Behat\Hook\Scope\AfterStepScope $scope
     *
     * @return void
     */
    #[AfterStep]
    final public function afterStep(AfterStepScope $scope): void
    {
        self::executeHooks(self::AFTER_STEP, $scope);
    }

    /**
     * @param  \Behat\Behat\Hook\Scope\BeforeScenarioScope $scope
     *
     * @return void
     */
    #[BeforeScenario]
    final public function beforeScenario(BeforeScenarioScope $scope): void
    {
        self::executeHooks(self::BEFORE_SCENARIO, $scope);
    }

    /**
     * @param  \Behat\Behat\Hook\Scope\BeforeStepScope $scope
     *
     * @return void
     */
    #[BeforeStep]
    final public function beforeStep(BeforeStepScope $scope): void
    {
        self::executeHooks(self::BEFORE_STEP, $scope);
    }

    /**
     * @return string
     */
    protected function getValidApiKey(): string
    {
        $propositionName = Pdk::get(PropositionService::class)->getPropositionConfig()->name;
        if (! $propositionName) {
            return TestBootstrapper::API_KEY_VALID;
        }
        return getenv(sprintf('API_KEY_%s', strtoupper($propositionName))) ?: TestBootstrapper::API_KEY_VALID;
    }

    /**
     * @param  string $method
     *
     * @return void
     */
    protected function markDebugMethod(string $method): void
    {
        self::markTestIncomplete(sprintf('Step %s is only for debugging purposes. Remove it when done.', $method));
    }

    /**
     * @param  null|\MyParcelNL\Pdk\Account\Model\Account $model
     * @param  string                                     $key
     *
     * @return null|mixed
     */
    protected function matchModelProperty(?Model $model, string $key)
    {
        return $model->getAttribute(strtolower($key));
    }

    /**
     * @param  callable $callable
     *
     * @return void
     */
    protected function onAfterFeature(callable $callable): void
    {
        $this->addHook(self::AFTER_FEATURE, $callable);
    }

    /**
     * @param  callable $callable
     *
     * @return void
     */
    protected function onAfterScenario(callable $callable): void
    {
        $this->addHook(self::AFTER_SCENARIO, $callable);
    }

    /**
     * @param  callable $callable
     *
     * @return void
     */
    protected function onAfterStep(callable $callable): void
    {
        $this->addHook(self::AFTER_STEP, $callable);
    }

    /**
     * @param  callable $callable
     *
     * @return void
     */
    protected function onAfterSuite(callable $callable): void
    {
        $this->addHook(self::AFTER_SUITE, $callable);
    }

    /**
     * @param  callable $callable
     *
     * @return void
     */
    protected function onBeforeFeature(callable $callable): void
    {
        $this->addHook(self::BEFORE_FEATURE, $callable);
    }

    /**
     * @param  callable $callable
     *
     * @return void
     */
    protected function onBeforeScenario(callable $callable): void
    {
        $this->addHook(self::BEFORE_SCENARIO, $callable);
    }

    /**
     * @param  callable $callable
     *
     * @return void
     */
    protected function onBeforeStep(callable $callable): void
    {
        $this->addHook(self::BEFORE_STEP, $callable);
    }

    /**
     * @param  callable $callable
     *
     * @return void
     */
    protected function onBeforeSuite(callable $callable): void
    {
        $this->addHook(self::BEFORE_SUITE, $callable);
    }

    /**
     * @param  null|\Behat\Gherkin\Node\TableNode $table
     *
     * @return array
     */
    protected function parseTable(?TableNode $table): ?array
    {
        if (! $table) {
            return null;
        }

        $collection = new Collection($table->getRows());

        return $collection
            ->mapWithKeys(static function (array $item): array {
                [$key, $value] = $item;

                return [$key => $value];
            })
            ->filter(static function ($value, string $key): bool {
                return 'key' !== $key;
            })
            ->toArray();
    }

    /**
     * @param  string   $hook
     * @param  callable $callable
     *
     * @return void
     */
    private function addHook(string $hook, callable $callable): void
    {
        if (! isset(self::$hooks[$hook])) {
            self::resetHooks($hook);
        }

        self::$hooks[$hook][] = $callable;
    }
}
