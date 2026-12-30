<?php

namespace App\Services\EInvoice;

use App\Enums\EInvoiceEnvironment;
use App\Models\PropertyEInvoiceSetting;

class MyInvoisClientFactory
{
    /**
     * Whether the hotel can send to MyInvois: e-invoicing is on, and the connection has a login.
     */
    public static function isReady(PropertyEInvoiceSetting $setting): bool
    {
        return $setting->enabled && self::hasLogin($setting);
    }

    /**
     * Whether the connection can log in, also while e-invoicing is off: it is the offline test, or it has a Client ID
     * and secret.
     */
    public static function hasLogin(PropertyEInvoiceSetting $setting): bool
    {
        return $setting->api_environment === EInvoiceEnvironment::Mock || (! empty($setting->client_id) && ! empty($setting->client_secret));
    }

    public static function forSetting(PropertyEInvoiceSetting $setting): MyInvoisClient|MockMyInvoisClient
    {
        if ($setting->api_environment === EInvoiceEnvironment::Mock) {
            return new MockMyInvoisClient;
        }

        return new MyInvoisClient($setting);
    }
}
