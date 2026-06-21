<?php

namespace App\Exceptions;

use Exception;

class DailyLimitExceededException extends Exception
{
    protected $message = 'Daily limit exceeded';
}
