<?php

namespace MB\Container\Exceptions;

use Exception;
use Throwable;

class CircularDependencyException extends Exception
{
    public function __construct(string $message = '', int $code = 0, ?Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
