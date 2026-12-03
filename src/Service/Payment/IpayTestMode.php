<?php

namespace App\Service\Payment;

use App\Core\Http\Request;

final class IpayTestMode
{
    public static function enabledFor(Request $request): bool
    {
        return ($_ENV['IPAY_TEST_MODE'] ?? '') === 'true' && $request->isLoopback();
    }
}
