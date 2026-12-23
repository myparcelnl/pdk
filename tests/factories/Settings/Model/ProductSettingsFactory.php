<?php

/** @noinspection PhpUnused */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Settings\Model;

use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Proposition\Service\PropositionService;
use MyParcelNL\Pdk\Tests\Factory\Contract\FactoryInterface;
use MyParcelNL\Pdk\Types\Service\TriStateService;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentResponsesDeliveryOptionsPackageTypeV2;

/**
 * @template T of ProductSettings
 * @method ProductSettings make()
 * @method $this withCountryOfOrigin(string $countryOfOrigin)
 * @method $this withCustomsCode(string $customsCode)
 * @method $this withDisableDeliveryOptions(bool $disableDeliveryOptions)
 * @method $this withDropOffDelay(int $dropOffDelay)
 * @method $this withExportAgeCheck(int $exportAgeCheck)
 * @method $this withExportHideSender(int $exportHideSender)
 * @method $this withExportInsurance(int $exportInsurance)
 * @method $this withExportLargeFormat(int $exportLargeFormat)
 * @method $this withExportOnlyRecipient(int $exportOnlyRecipient)
 * @method $this withExportReturn(int $exportReturn)
 * @method $this withExportSignature(int $exportSignature)
 * @method $this withExternalProductReference(string $externalProductReference)
 * @method $this withFitInMailbox(int $fitInMailbox)
 * @method $this withPackageType(string $packageType)
 */
final class ProductSettingsFactory extends AbstractSettingsModelFactory
{
    public function getModel(): string
    {
        return ProductSettings::class;
    }

    /**
     * @return $this
     */
    public function withAllOptions(): self
    {
        $propositionService = Pdk::get(PropositionService::class);
        return $this
            ->withCountryOfOrigin($propositionService->getPropositionConfig()->countryCode)
            ->withCustomsCode('123456')
            ->withDisableDeliveryOptions(true)
            ->withDropOffDelay(3)
            ->withExportAgeCheck(TriStateService::ENABLED)
            ->withExportHideSender(TriStateService::ENABLED)
            ->withExportInsurance(TriStateService::ENABLED)
            ->withExportLargeFormat(TriStateService::ENABLED)
            ->withExportOnlyRecipient(TriStateService::ENABLED)
            ->withExportReturn(TriStateService::ENABLED)
            ->withExportSignature(TriStateService::ENABLED)
            ->withExternalProductReference('catalog_item_abc123def456g')
            ->withFitInMailbox(0)
            ->withPackageType(ShipmentResponsesDeliveryOptionsPackageTypeV2::Package->value);
    }

    /**
     * @return $this
     */
    public function withMailboxOptions(): self
    {
        return $this
            ->withPackageType(ShipmentResponsesDeliveryOptionsPackageTypeV2::Mailbox->value)
            ->withFitInMailbox(3);
    }

    /**
     * @return $this
     */
    protected function createDefault(): FactoryInterface
    {
        $propositionService = Pdk::get(PropositionService::class);
        return $this->withCountryOfOrigin($propositionService->getPropositionConfig()->countryCode);
    }
}
