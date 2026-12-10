<?php

declare(strict_types=1);

namespace Dwnload\Tests\EddSoftwareLicenseManager;

use Dwnload\EddSoftwareLicenseManager\Edd\LicenseManager;
use Dwnload\EddSoftwareLicenseManager\Edd\Models\LicenseStatus;
use Dwnload\Tests\EddSoftwareLicenseManager\Fixtures\EddResponse;
use Dwnload\Tests\EddSoftwareLicenseManager\Fixtures\LicenseManagerTestTrait;
use Dwnload\Tests\EddSoftwareLicenseManager\Fixtures\TestLicenseManager;
use Dwnload\WpSettingsApi\Api\PluginSettings;
use Dwnload\WpSettingsApi\Api\SettingField;
use Dwnload\WpSettingsApi\Settings\FieldManager;
use Dwnload\WpSettingsApi\Settings\SectionManager;
use Dwnload\WpSettingsApi\WpSettingsApi;
use WP_UnitTestCase;
use function end;
use function sprintf;

/**
 * The license key settings field.
 * @package Dwnload\Tests\EddSoftwareLicenseManager
 */
class LicenseFieldTest extends WP_UnitTestCase
{

    use LicenseManagerTestTrait;

    private TestLicenseManager $manager;

    public function set_up(): void
    {
        parent::set_up();
        $this->resetLicenseState();
        $this->manager = $this->createManager();
    }

    public function testLicenseKeyFieldKeepsThePattern(): void
    {
        $this->assertSame(LicenseManager::LICENSE_KEY_PATTERN, $this->getLicenseField()->getAttributes()['pattern']);
    }

    /**
     * Browsers and password managers (1Password, Bitwarden, Dashlane, LastPass, Proton Pass) must not autofill it.
     */
    public function testLicenseKeyFieldOptsOutOfAutofill(): void
    {
        $attributes = $this->getLicenseField()->getAttributes();

        foreach (LicenseManager::AUTOFILL_IGNORE_ATTRIBUTES as $name => $value) {
            $this->assertArrayHasKey($name, $attributes);
            $this->assertSame($value, $attributes[$name]);
        }
        $this->assertSame('off', $attributes['autocomplete']);
        $this->assertSame('true', $attributes['data-lpignore']);
    }

    public function testClearButtonOnlyShowsWithStoredData(): void
    {
        $clear_button = sprintf('data-action="%s"', LicenseStatus::LICENSE_CLEAR);
        $this->assertStringNotContainsString($clear_button, $this->getLicenseField()->getDescription());

        $this->storeLicense(LicenseStatus::LICENSE_EXPIRED, expires: EddResponse::EXPIRES_PAST);
        $this->assertStringContainsString($clear_button, $this->getLicenseField()->getDescription());
    }

    /**
     * Register the license field through init() and return it.
     * @return SettingField
     */
    private function getLicenseField(): SettingField
    {
        $wp_settings_api = new WpSettingsApi(new PluginSettings(['menu_slug' => self::PLUGIN_SLUG]));
        $this->manager->runInit(new SectionManager($wp_settings_api), new FieldManager(), $wp_settings_api);

        $fields = FieldManager::getFields()[LicenseManager::SETTINGS_SECTION_ID] ?? [];
        $field = end($fields);
        $this->assertInstanceOf(SettingField::class, $field);
        $this->assertSame(self::PLUGIN_SLUG, $field->getName());

        return $field;
    }
}
