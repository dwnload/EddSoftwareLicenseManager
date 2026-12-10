<?php

declare(strict_types=1);

namespace Dwnload\Tests\EddSoftwareLicenseManager\Fixtures;

use Dwnload\EddSoftwareLicenseManager\Edd\LicenseManager;
use Dwnload\WpSettingsApi\Settings\FieldManager;
use Dwnload\WpSettingsApi\Settings\SectionManager;
use Dwnload\WpSettingsApi\WpSettingsApi;
use WP_Error;

/**
 * LicenseManager with public wrappers around its protected methods, for testing.
 * @package Dwnload\Tests\EddSoftwareLicenseManager\Fixtures
 */
final class TestLicenseManager extends LicenseManager
{

    /**
     * @param string $license
     * @return false|array
     */
    public function activate(string $license): false|array
    {
        return $this->activateLicense($license, $this->parent->getSlug(), $this->pluginData->getItemId());
    }

    /**
     * @param string $license
     * @return false|array
     */
    public function deactivate(string $license): false|array
    {
        return $this->deactivateLicense($license, $this->parent->getSlug(), $this->pluginData->getItemId());
    }

    /**
     * @param string $license
     * @param bool $update_option
     * @return string
     */
    public function check(string $license, bool $update_option = false): string
    {
        return $this->checkLicense($license, $this->parent->getSlug(), $update_option);
    }

    /**
     * @return WP_Error|null
     */
    public function lastError(): ?WP_Error
    {
        return $this->getLicenseError();
    }

    /**
     * Run the `wp` hook callback that schedules the weekly check.
     */
    public function runScheduleEvents(): void
    {
        $this->scheduleEvents();
    }

    /**
     * Run the weekly cron callback.
     * @param string $plugin_id
     */
    public function runCron(string $plugin_id): void
    {
        $this->cron($plugin_id);
    }

    /**
     * Run the WpSettingsApi init callback that registers the license section and field.
     * @param SectionManager $section_manager
     * @param FieldManager $field_manager
     * @param WpSettingsApi $wp_settings_api
     */
    public function runInit(
        SectionManager $section_manager,
        FieldManager $field_manager,
        WpSettingsApi $wp_settings_api
    ): void {
        $this->init($section_manager, $field_manager, $wp_settings_api);
    }

    /**
     * @return string
     */
    public function getSlug(): string
    {
        return $this->parent->getSlug();
    }
}
