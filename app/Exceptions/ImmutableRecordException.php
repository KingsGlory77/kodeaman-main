<?php

namespace App\Exceptions;

use Exception;

class ImmutableRecordException extends Exception
{
    protected $message = 'Record is immutable';
}
