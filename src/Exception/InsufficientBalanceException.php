<?php

declare(strict_types=1);

namespace Notify\Exception;

/**
 * 402: the balance cannot cover the send (`insufficient_balance`). `details()` has
 * `required` and `available`, both amounts (`{"amount": "3.00", "unit": "credit"}`).
 */
class InsufficientBalanceException extends ApiException {}
