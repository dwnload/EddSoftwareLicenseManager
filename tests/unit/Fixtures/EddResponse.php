<?php

declare(strict_types=1);

namespace Dwnload\Tests\EddSoftwareLicenseManager\Fixtures;

/**
 * EDD Software Licensing API response bodies.
 *
 * Shapes follow the examples in https://easydigitaldownloads.com/docs/software-licensing-api/ (activate success and
 * failure, check_license valid and invalid). The docs have no examples for deactivate_license or for the other
 * check_license statuses, so those mirror how Software Licensing responds: deactivate answers `deactivated` or
 * `failed` without an `error` code, and lifetime licenses report `expires: "lifetime"`.
 * @package Dwnload\Tests\EddSoftwareLicenseManager\Fixtures
 */
final class EddResponse
{

    public const string EXPIRES_FUTURE = '2099-12-31 23:59:59';
    public const string EXPIRES_PAST = '2020-04-28 23:59:59';
    public const string ITEM_NAME = 'Test Product';
    public const int ITEM_ID = 123;

    /**
     * Successful activate_license response.
     * @param string $expires
     * @return array<string, mixed>
     */
    public static function activateSuccess(string $expires = self::EXPIRES_FUTURE): array
    {
        return [
            'success' => true,
            'license' => 'valid',
            'item_id' => self::ITEM_ID,
            'item_name' => self::ITEM_NAME,
            'license_limit' => 5,
            'site_count' => 1,
            'expires' => $expires,
            'activations_left' => 4,
            'checksum' => 'b2d6ec7c0c1c5f8f0f9d2a4b5c6d7e8f',
            'payment_id' => 54224,
            'customer_name' => 'John Doe',
            'customer_email' => 'john@sample.com',
            'price_id' => false,
        ];
    }

    /**
     * Failed activate_license response, e.g. for an expired key or a key for another product.
     * @param string $error EDD error code.
     * @param string|bool $expires
     * @return array<string, mixed>
     */
    public static function activateFailure(string $error, string|bool $expires = self::EXPIRES_PAST): array
    {
        return [
            'success' => false,
            'license' => 'invalid',
            'item_id' => false,
            'item_name' => 'Another Product',
            'error' => $error,
            'expires' => $expires,
            'license_limit' => 1,
            'site_count' => 0,
            'activations_left' => 1,
            'checksum' => 'f8d1e1c5a2b3c4d5e6f7a8b9c0d1e2f3',
            'payment_id' => 41,
            'customer_name' => 'John Doe',
            'customer_email' => 'john@sample.com',
            'price_id' => false,
        ];
    }

    /**
     * Successful deactivate_license response.
     * @return array<string, mixed>
     */
    public static function deactivateSuccess(): array
    {
        return [
            'success' => true,
            'license' => 'deactivated',
            'item_id' => self::ITEM_ID,
            'item_name' => self::ITEM_NAME,
            'expires' => self::EXPIRES_FUTURE,
            'payment_id' => 54224,
            'customer_name' => 'John Doe',
            'customer_email' => 'john@sample.com',
            'checksum' => 'b2d6ec7c0c1c5f8f0f9d2a4b5c6d7e8f',
        ];
    }

    /**
     * Failed deactivate_license response (no `error` code).
     * @return array<string, mixed>
     */
    public static function deactivateFailure(): array
    {
        return [
            'success' => false,
            'license' => 'failed',
            'item_id' => self::ITEM_ID,
            'item_name' => self::ITEM_NAME,
            'checksum' => 'b2d6ec7c0c1c5f8f0f9d2a4b5c6d7e8f',
        ];
    }

    /**
     * check_license response.
     * @param string $license License status, e.g. `valid`, `expired`, `invalid`, `site_inactive`.
     * @param string $expires
     * @param int|string $license_limit 0 means unlimited.
     * @param int|string $site_count
     * @return array<string, mixed>
     */
    public static function check(
        string $license,
        string $expires = self::EXPIRES_FUTURE,
        int|string $license_limit = 5,
        int|string $site_count = 1
    ): array {
        return [
            'success' => $license === 'valid',
            'license' => $license,
            'item_id' => self::ITEM_ID,
            'item_name' => self::ITEM_NAME,
            'license_limit' => $license_limit,
            'site_count' => $site_count,
            'expires' => $expires,
            'activations_left' => 4,
            'checksum' => '',
            'payment_id' => 54224,
            'customer_name' => 'John Doe',
            'customer_email' => 'john@sample.com',
            'price_id' => false,
        ];
    }
}
