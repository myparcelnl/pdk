<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Cache\Exception;

class InvalidArgumentException extends \InvalidArgumentException implements \Psr\SimpleCache\InvalidArgumentException
{
}
