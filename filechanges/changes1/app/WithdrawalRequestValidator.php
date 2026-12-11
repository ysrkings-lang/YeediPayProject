<?php
declare(strict_types=1);

namespace App;

final class WithdrawalRequestValidator
{
    public static function validIfsc(string $ifsc): bool
    {
        return (bool) preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', strtoupper(trim($ifsc)));
    }

    public static function validAccountNumber(string $account): bool
    {
        $account = preg_replace('/\s+/', '', trim($account));
        return (bool) preg_match('/^\d{6,20}$/', $account);
    }

    public static function validAmount(float $amount, float $available): bool
    {
        $amount = round($amount, 2);
        $available = round($available, 2);
        return $amount > 0 && $amount <= $available;
    }

    public static function maskAccount(string $account): string
    {
        $account = preg_replace('/\D+/', '', $account);
        $len = strlen($account);
        if ($len <= 4) {
            return $account;
        }
        return str_repeat('*', $len - 4).substr($account, -4);
    }
}
