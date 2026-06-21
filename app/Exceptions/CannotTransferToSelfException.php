<?php

namespace App\Exceptions;

use Exception;

class CannotTransferToSelfException extends Exception
{
    protected $message = 'Cannot transfer to self';
}
