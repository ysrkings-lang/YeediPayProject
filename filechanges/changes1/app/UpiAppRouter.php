<?php
declare(strict_types=1);

/**
 * Wrap a canonical working UPI QR payload for Android app targeting.
 * The UPI query itself is never decoded/re-encoded or reconstructed here.
 */
final class UpiAppRouter {
    private const APPS = [
        ['key' => 'phonepe', 'label' => 'PhonePe', 'package' => 'com.phonepe.app'],
        ['key' => 'gpay', 'label' => 'Google Pay', 'package' => 'com.google.android.apps.nbu.paisa.user'],
        ['key' => 'paytm', 'label' => 'Paytm', 'package' => 'net.one97.paytm'],
        ['key' => 'bhim', 'label' => 'BHIM', 'package' => 'in.org.npci.upiapp'],
    ];

    /** @return array{upi_uri:string,generic_android:string,apps:list<array{key:string,label:string,package:string,android_intent:string}>} */
    public static function routes(string $upiUri): array {
        $upiUri = trim($upiUri);
        BankService::parseUpiUri($upiUri);
        $q = strpos($upiUri, '?');
        if ($q === false || $q === strlen($upiUri) - 1) {
            throw new InvalidArgumentException('UPI URI query is required');
        }
        $query = substr($upiUri, $q + 1);
        $generic = self::androidIntentFromQuery($query, null);
        $apps = [];
        foreach (self::APPS as $app) {
            $apps[] = $app + ['android_intent' => self::androidIntentFromQuery($query, $app['package'])];
        }
        return ['upi_uri' => $upiUri, 'generic_android' => $generic, 'apps' => $apps];
    }

    private static function androidIntentFromQuery(string $query, ?string $package): string {
        $tail = '#Intent;scheme=upi;';
        if ($package !== null && $package !== '') {
            $tail .= 'package='.$package.';';
        }
        return 'intent://pay?'.$query.$tail.'end';
    }
}
