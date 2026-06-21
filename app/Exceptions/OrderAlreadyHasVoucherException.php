<?php

namespace App\Exceptions;

use Exception;

class OrderAlreadyHasVoucherException extends Exception
{
    protected $message = 'Order already has a voucher applied';
}
