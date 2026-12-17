<?php

namespace Statamic\FormsPro\Payments;

use Exception;

class PaymentAmountMismatchException extends Exception
{
    public function __construct()
    {
        parent::__construct('The payment does not match the amount owed by the submission.');
    }
}
