<?php

declare(strict_types=1);

$ignoreErrors = [];
$ignoreErrors[] = [
    'message' => '#^Call to function is_string\\(\\) with string will always evaluate to true\\.$#',
    'count' => 1,
    'path' => __DIR__ . '/src/Account/Service/AccountSettingsService.php',
];
$ignoreErrors[] = [
    'message' => '#^Instanceof between MyParcelNL\\\\Pdk\\\\Settings\\\\Model\\\\CarrierSettings and MyParcelNL\\\\Pdk\\\\Settings\\\\Model\\\\CarrierSettings will always evaluate to true\\.$#',
    'count' => 1,
    'path' => __DIR__ . '/src/App/Action/Backend/Settings/UpdatePluginSettingsAction.php',
];
$ignoreErrors[] = [
    'message' => '#^Strict comparison using \\!\\=\\= between null and MyParcelNL\\\\Pdk\\\\App\\\\Order\\\\Model\\\\ShippingAddress will always evaluate to true\\.$#',
    'count' => 2,
    'path' => __DIR__ . '/src/App/Order/Collection/PdkOrderCollection.php',
];
$ignoreErrors[] = [
    'message' => '#^Instanceof between Symfony\\\\Component\\\\HttpFoundation\\\\Request and Symfony\\\\Component\\\\HttpFoundation\\\\Request will always evaluate to true\\.$#',
    'count' => 1,
    'path' => __DIR__ . '/src/App/Webhook/PdkWebhookManager.php',
];
$ignoreErrors[] = [
    'message' => '#^Offset \'date\' on array\\{date\\: string, timezone\\: string, timezone_type\\: int\\} in isset\\(\\) always exists and is not nullable\\.$#',
    'count' => 1,
    'path' => __DIR__ . '/src/Base/Model/Model.php',
];
$ignoreErrors[] = [
    'message' => '#^PHPDoc tag @return with type void is incompatible with native type string\\.$#',
    'count' => 1,
    'path' => __DIR__ . '/src/Base/Model/Model.php',
];
$ignoreErrors[] = [
    'message' => '#^Static property MyParcelNL\\\\Pdk\\\\Base\\\\PdkBootstrapper\\:\\:\\$pdk \\(MyParcelNL\\\\Pdk\\\\Base\\\\Pdk\\) does not accept MyParcelNL\\\\Pdk\\\\Base\\\\Concern\\\\PdkInterface\\.$#',
    'count' => 1,
    'path' => __DIR__ . '/src/Base/PdkBootstrapper.php',
];
$ignoreErrors[] = [
    'message' => '#^Negated boolean expression is always false\\.$#',
    'count' => 1,
    'path' => __DIR__ . '/src/Base/Support/Arr.php',
];
$ignoreErrors[] = [
    'message' => '#^Call to function is_scalar\\(\\) with bool\\|float\\|int\\|string will always evaluate to true\\.$#',
    'count' => 1,
    'path' => __DIR__ . '/src/Frontend/Form/Builder/Operation/FormSetValueOperation.php',
];
$ignoreErrors[] = [
    'message' => '#^Strict comparison using \\!\\=\\= between MyParcelNL\\\\Sdk\\\\Client\\\\Generated\\\\CoreApi\\\\Model\\\\RefCapabilitiesContractDefinitionsResponseOptionsOptionsV2\\|MyParcelNL\\\\Sdk\\\\Client\\\\Generated\\\\CoreApi\\\\Model\\\\RefCapabilitiesResponseOptionsOptionsV2 and null will always evaluate to true\\.$#',
    'count' => 1,
    'path' => __DIR__ . '/src/SdkApi/Service/CoreApi/Shipment/CapabilitiesService.php',
];
$ignoreErrors[] = [
    'message' => '#^Strict comparison using \\!\\=\\= between null and MyParcelNL\\\\Sdk\\\\Client\\\\Generated\\\\CoreApi\\\\Model\\\\RefCapabilitiesContractDefinitionsResponseOptionsOptionsV2\\|MyParcelNL\\\\Sdk\\\\Client\\\\Generated\\\\CoreApi\\\\Model\\\\RefCapabilitiesResponseOptionsOptionsV2 will always evaluate to true\\.$#',
    'count' => 1,
    'path' => __DIR__ . '/src/SdkApi/Service/CoreApi/Shipment/CapabilitiesService.php',
];
$ignoreErrors[] = [
    'message' => '#^PHPDoc tag @return with type void is incompatible with native type MyParcelNL\\\\Pdk\\\\Settings\\\\Model\\\\Settings\\.$#',
    'count' => 1,
    'path' => __DIR__ . '/src/Settings/Repository/AbstractPdkSettingsRepository.php',
];
$ignoreErrors[] = [
    'message' => '#^Variable \\$existing in PHPDoc tag @var does not match assigned variable \\$id\\.$#',
    'count' => 1,
    'path' => __DIR__ . '/src/Settings/Repository/AbstractPdkSettingsRepository.php',
];
$ignoreErrors[] = [
    'message' => '#^PHPDoc tag @return with type void is incompatible with native type array\\.$#',
    'count' => 1,
    'path' => __DIR__ . '/src/Shipment/Collection/ShipmentCollection.php',
];
$ignoreErrors[] = [
    'message' => '#^Call to an undefined method MyParcelNL\\\\Pdk\\\\Api\\\\Contract\\\\ApiServiceInterface\\:\\:getBaseUrl\\(\\)\\.$#',
    'count' => 1,
    'path' => __DIR__ . '/src/Shipment/Repository/ShipmentRepository.php',
];
$ignoreErrors[] = [
    'message' => '#^PHPDoc tag @return with type MyParcelNL\\\\Pdk\\\\Shipment\\\\Collection\\\\ShipmentCollection is incompatible with native type string\\.$#',
    'count' => 1,
    'path' => __DIR__ . '/src/Shipment/Repository/ShipmentRepository.php',
];
$ignoreErrors[] = [
    'message' => '#^Property MyParcelNL\\\\Pdk\\\\Shipment\\\\Request\\\\FetchShipmentsRequest\\:\\:\\$ids \\(MyParcelNL\\\\Pdk\\\\Base\\\\Support\\\\Collection\\) does not accept MyParcelNL\\\\Sdk\\\\Support\\\\Collection\\.$#',
    'count' => 1,
    'path' => __DIR__ . '/src/Shipment/Request/FetchShipmentsRequest.php',
];
$ignoreErrors[] = [
    'message' => '#^Property MyParcelNL\\\\Pdk\\\\Shipment\\\\Request\\\\FetchShipmentsRequest\\:\\:\\$referenceIdentifiers \\(MyParcelNL\\\\Pdk\\\\Base\\\\Support\\\\Collection\\) does not accept MyParcelNL\\\\Sdk\\\\Support\\\\Collection\\.$#',
    'count' => 1,
    'path' => __DIR__ . '/src/Shipment/Request/FetchShipmentsRequest.php',
];
$ignoreErrors[] = [
    'message' => '#^Offset \'positions\' on array\\{string, string\\} on left side of \\?\\? does not exist\\.$#',
    'count' => 1,
    'path' => __DIR__ . '/src/Shipment/Request/GetLabelsRequest.php',
];
$ignoreErrors[] = [
    'message' => '#^Call to function is_scalar\\(\\) with int\\|string will always evaluate to true\\.$#',
    'count' => 1,
    'path' => __DIR__ . '/src/Shipment/Request/GetShipmentsRequest.php',
];
$ignoreErrors[] = [
    'message' => '#^Call to an undefined method DateTimeInterface\\:\\:modify\\(\\)\\.$#',
    'count' => 1,
    'path' => __DIR__ . '/src/Shipment/Service/DropOffService.php',
];

return ['parameters' => ['ignoreErrors' => $ignoreErrors]];
