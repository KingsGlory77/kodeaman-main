<?php

namespace App\Exceptions;

use Exception;

class InvalidStateTransition extends Exception
{
    protected $message = 'Invalid state transition';
}
