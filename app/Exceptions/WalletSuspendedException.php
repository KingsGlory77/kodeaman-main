<?php

namespace App\Exceptions;

use Exception;

class WalletSuspendedException extends Exception
{
    protected $message = 'Wallet is suspended';
}
