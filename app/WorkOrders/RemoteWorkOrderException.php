<?php

namespace App\WorkOrders;

use RuntimeException;

final class RemoteWorkOrderException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly bool $retryable = false)
    {
        parent::__construct($reason);
    }
}
