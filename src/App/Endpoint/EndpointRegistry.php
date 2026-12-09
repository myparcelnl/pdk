<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\App\Endpoint;

use MyParcelNL\Pdk\App\Endpoint\Handler\GetDeliveryOptionsEndpoint;

/**
 * Type-safe registry for PDK endpoint identifiers and handler mappings.
 *
 * Each case holds the class of its handler. Get the handler with Pdk::get(EndpointRegistry::DELIVERY_OPTIONS->value).
 *
 * @since 3.1.0
 */
enum EndpointRegistry: string
{
    case DELIVERY_OPTIONS = GetDeliveryOptionsEndpoint::class;

    /**
     * Get all endpoint handler classes.
     *
     * @return class-string[]
     */
    public static function all(): array
    {
        return array_map(static fn (self $endpoint): string => $endpoint->value, self::cases());
    }
}
