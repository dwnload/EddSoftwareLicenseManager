<?php

declare(strict_types=1);

namespace Dwnload\Tests\EddSoftwareLicenseManager;

use Dwnload\EddSoftwareLicenseManager\Edd\LicenseManager;
use Dwnload\EddSoftwareLicenseManager\Edd\Models\LicenseStatus;
use Dwnload\Tests\EddSoftwareLicenseManager\Fixtures\EddResponse;
use Dwnload\Tests\EddSoftwareLicenseManager\Fixtures\LicenseManagerTestTrait;
use WP_UnitTestCase;
use function delete_option;
use function update_option;

/**
 * Saving the license settings form keeps the stored license data (status, expiry) in step with the saved key.
 * @package Dwnload\Tests\EddSoftwareLicenseManager
 */
class LicenseSettingsSaveTest extends WP_UnitTestCase
{

    use LicenseManagerTestTrait;

    public function set_up(): void
    {
        parent::set_up();
        $this->resetLicenseState();
        delete_option(LicenseManager::SETTINGS_SECTION_ID);
        $this->storeLicense(LicenseStatus::LICENSE_EXPIRED, expires: EddResponse::EXPIRES_PAST);
        $this->createManager()->addHooks();
    }

    public function testSavingTheSameKeyKeepsTheStoredLicense(): void
    {
        $stored = $this->getStoredLicense();

        // First save (add_option), then a later save that changes another plugin's key (update_option).
        $this->saveSettings([self::PLUGIN_SLUG => self::LICENSE_KEY]);
        $this->saveSettings([self::PLUGIN_SLUG => self::LICENSE_KEY, 'some-other-plugin' => self::OTHER_LICENSE_KEY]);

        $this->assertSame($stored, $this->getStoredLicense());
    }

    /**
     * The reported bug: removing an expired key and saving left its status and expiry behind.
     */
    public function testRemovingTheKeyClearsTheStoredLicense(): void
    {
        $this->saveSettings([self::PLUGIN_SLUG => self::LICENSE_KEY]);

        $this->saveSettings([self::PLUGIN_SLUG => '']);

        $this->assertSame([], $this->getStoredLicense());
    }

    public function testFirstSaveWithoutAKeyClearsTheStoredLicense(): void
    {
        $this->saveSettings([self::PLUGIN_SLUG => '']);

        $this->assertSame([], $this->getStoredLicense());
    }

    public function testReplacingTheKeyClearsTheStoredLicense(): void
    {
        $this->saveSettings([self::PLUGIN_SLUG => self::LICENSE_KEY]);

        $this->saveSettings([self::PLUGIN_SLUG => self::OTHER_LICENSE_KEY]);

        $this->assertSame([], $this->getStoredLicense());
    }

    /**
     * Every plugin using this package shares the option; another plugin's save doesn't include this field.
     */
    public function testAnotherPluginsSaveLeavesTheStoredLicenseAlone(): void
    {
        $stored = $this->getStoredLicense();

        $this->saveSettings(['some-other-plugin' => '']);

        $this->assertSame($stored, $this->getStoredLicense());
    }

    /**
     * @param array<string, string> $settings
     */
    private function saveSettings(array $settings): void
    {
        update_option(LicenseManager::SETTINGS_SECTION_ID, $settings);
    }
}
