<?php

namespace MB\Container\Exceptions;

use Psr\Container\ContainerExceptionInterface;
use Exception;
use Throwable;

class ContainerException extends Exception implements ContainerExceptionInterface
{
    public function __construct(string $message = '', int $code = 0, ?Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
