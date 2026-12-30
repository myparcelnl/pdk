<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\App\Action\Addresses;

use MyParcelNL\Pdk\App\Action\Contract\ActionInterface;
use MyParcelNL\Pdk\Base\Support\Utils;
use MyParcelNL\Pdk\SdkApi\Service\AddressApi\AddressService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class AddressesListAction implements ActionInterface
{
    public function __construct(private readonly AddressService $addressService)
    {
    }

    /**
     * Search addresses, and return them in the format of the address API.
     *
     * @param  \Symfony\Component\HttpFoundation\Request $request
     *
     * @return \Symfony\Component\HttpFoundation\Response
     */
    public function handle(Request $request): Response
    {
        $query = $request->query;

        $addresses = $this->addressService->getAddresses(
            Utils::filterNull([
                'countryCode'       => $query->get('countryCode'),
                'postalCode'        => $query->get('postalCode'),
                'houseNumber'       => $query->get('houseNumber'),
                'houseNumberSuffix' => $query->get('houseNumberSuffix'),
                'query'             => $query->get('query'),
                'limit'             => $query->has('limit') ? $query->getInt('limit') : null,
            ])
        );

        return new JsonResponse(['results' => $addresses]);
    }
}
