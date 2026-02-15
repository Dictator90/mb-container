<?php

namespace MB\Container\Exceptions;

use Psr\Container\NotFoundExceptionInterface;
use Exception;
use Throwable;

class NotFoundException extends Exception implements NotFoundExceptionInterface
{
    public function __construct(string $message = '', int $code = 0, ?Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
