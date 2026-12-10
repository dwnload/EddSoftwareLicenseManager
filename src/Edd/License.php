<?php

declare(strict_types=1);

namespace Dwnload\EddSoftwareLicenseManager\Edd;

use Dwnload\EddSoftwareLicenseManager\Edd\Models\LicenseStatus;
use function array_key_exists;
use function in_array;
use function sanitize_text_field;
use function strtotime;
use function time;
use function update_option;
use const MINUTE_IN_SECONDS;

/**
 * Class License
 * @package Dwnload\EddSoftwareLicenseManager\Edd
 */
class License
{

    public static array $data = [];

    /**
     * Get the license settings data array from the options database.
     * @return array
     */
    public static function getLicenseData(): array
    {
        if (!empty(self::$data)) {
            return self::$data;
        }

        self::$data = (array)get_option(AbstractLicenceManager::LICENSE_SETTING, []);
        return self::$data;
    }

    /**
     * Get the current plugin's expiration date.
     * @param string $plugin_id The plugin slug.
     * @return string
     */
    public static function getLicenseExpires(string $plugin_id): string
    {
        $data = self::getLicenseData();
        return sanitize_text_field($data[$plugin_id]['expires'] ?? '');
    }

    /**
     * Get the current plugin's license key.
     * @param string $plugin_id The plugin slug.
     * @return string
     */
    public static function getLicenseKey(string $plugin_id): string
    {
        $data = self::getLicenseData();
        return sanitize_text_field($data[$plugin_id]['license'] ?? '');
    }

    /**
     * Get the current plugin's license status.
     * @param string $plugin_id The plugin slug.
     * @return string
     */
    public static function getLicenseStatus(string $plugin_id): string
    {
        $data = self::getLicenseData();
        return sanitize_text_field($data[$plugin_id]['status'] ?? LicenseStatus::LICENSE_INACTIVE);
    }

    /**
     * Is the current license active or valid?
     * @param string $plugin_id The plugin slug.
     * @return bool
     */
    public static function isActiveValid(string $plugin_id): bool
    {
        $status = self::getLicenseStatus($plugin_id);
        return in_array($status, [LicenseStatus::LICENSE_ACTIVE, LicenseStatus::LICENSE_VALID], strict: true);
    }

    /**
     * Is the current license expired?
     * @param string $plugin_id The plugin slug.
     * @return bool
     */
    public static function isExpired(string $plugin_id): bool
    {
        $expires = self::getLicenseExpires($plugin_id);
        if (empty($expires) || $expires === LicenseStatus::LICENSE_LIFETIME) {
            return false;
        }

        $timestamp = strtotime($expires);
        return $timestamp !== false && (time() - $timestamp) > MINUTE_IN_SECONDS;
    }

    /**
     * Delete the stored license data (key, status and expiry) for a plugin.
     * @param string $plugin_id The plugin slug.
     * @return bool Whether there was data to delete.
     */
    public static function deleteLicense(string $plugin_id): bool
    {
        $data = self::getLicenseData();
        if (!array_key_exists($plugin_id, $data)) {
            return false;
        }

        unset($data[$plugin_id]);
        self::updateData($data);

        return true;
    }

    /**
     * Update our settings data.
     * @param array $data
     * @return bool
     */
    public static function updateData(array $data): bool
    {
        self::$data = [];
        return update_option(AbstractLicenceManager::LICENSE_SETTING, $data);
    }
}
