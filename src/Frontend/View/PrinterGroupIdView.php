<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Frontend\View;

use MyParcelNL\Pdk\Account\Contract\AccountFeaturesServiceInterface;
use MyParcelNL\Pdk\Api\Exception\ApiException;
use MyParcelNL\Pdk\Facade\Notifications;
use MyParcelNL\Pdk\Frontend\Form\Element\Concern\ElementBuilderWithOptionsInterface;
use MyParcelNL\Pdk\Frontend\Form\Element\SelectInput;
use MyParcelNL\Pdk\Notification\Model\Notification;
use MyParcelNL\Pdk\SdkApi\Service\PrintingApi\PrinterGroupService;
use MyParcelNL\Pdk\Settings\Model\LabelSettings;

final class PrinterGroupIdView extends NewAbstractSettingsView
{
    /**
     * @var \MyParcelNL\Pdk\Account\Contract\AccountFeaturesServiceInterface
     */
    private $featuresService;

    public function __construct(
        AccountFeaturesServiceInterface      $featuresService,
        private readonly PrinterGroupService $printerGroupService
    ) {
        parent::__construct();

        $this->featuresService = $featuresService;
    }

    /**
     * @return void
     */
    protected function addElements(): void
    {
        // Direct printing is gated on the IAM whoami DIRECT_PRINTING feature; without it the
        // printing API rejects the request, so don't render the printer-group selector at all.
        if (! $this->featuresService->canUseDirectPrinting()) {
            return;
        }

        try {
            $printerGroups = $this->printerGroupService->getPrinterGroups();
        } catch (ApiException) {
            Notifications::error('Failed to fetch printer groups', [], Notification::CATEGORY_GENERAL);

            return;
        }

        $options = array_column($printerGroups, 'name', 'id');

        $this->formBuilder->add(
            (new SelectInput(LabelSettings::PRINTER_GROUP_ID))
                ->withOptions($options, ElementBuilderWithOptionsInterface::USE_PLAIN_LABEL)
                ->visibleWhen(LabelSettings::DIRECT_PRINT)
        );
    }

    /**
     * @return string
     */
    protected function getPrefix(): string
    {
        return 'direct_print';
    }
}
