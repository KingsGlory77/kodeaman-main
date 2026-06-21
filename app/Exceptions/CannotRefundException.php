<?php

namespace App\Exceptions;

use Exception;

class CannotRefundException extends Exception
{
    protected $message = 'Can only refund delivered orders';
}
