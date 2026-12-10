<?php

declare(strict_types=1);

namespace Dwnload\Tests\EddSoftwareLicenseManager;

use Dwnload\EddSoftwareLicenseManager\Edd\AbstractLicenceManager;
use Dwnload\EddSoftwareLicenseManager\Edd\License;
use Dwnload\EddSoftwareLicenseManager\Edd\Models\LicenseStatus;
use Dwnload\Tests\EddSoftwareLicenseManager\Fixtures\EddResponse;
use Dwnload\Tests\EddSoftwareLicenseManager\Fixtures\LicenseManagerTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use WP_UnitTestCase;
use function update_option;

/**
 * Tests for the License helpers that read the stored license data.
 * @package Dwnload\Tests\EddSoftwareLicenseManager
 */
class LicenseTest extends WP_UnitTestCase
{

    use LicenseManagerTestTrait;

    public function set_up(): void
    {
        parent::set_up();
        $this->resetLicenseState();
    }

    public function testDefaultsWithoutStoredData(): void
    {
        $this->assertSame('', License::getLicenseKey(self::PLUGIN_SLUG));
        $this->assertSame('', License::getLicenseExpires(self::PLUGIN_SLUG));
        $this->assertSame(LicenseStatus::LICENSE_INACTIVE, License::getLicenseStatus(self::PLUGIN_SLUG));
        $this->assertFalse(License::isActiveValid(self::PLUGIN_SLUG));
        $this->assertFalse(License::isExpired(self::PLUGIN_SLUG));
    }

    public function testReadsStoredData(): void
    {
        $this->storeLicense();

        $this->assertSame(self::LICENSE_KEY, License::getLicenseKey(self::PLUGIN_SLUG));
        $this->assertSame(EddResponse::EXPIRES_FUTURE, License::getLicenseExpires(self::PLUGIN_SLUG));
        $this->assertSame(LicenseStatus::LICENSE_VALID, License::getLicenseStatus(self::PLUGIN_SLUG));
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function expiresProvider(): array
    {
        return [
            'lifetime' => [LicenseStatus::LICENSE_LIFETIME, false],
            'future date' => [EddResponse::EXPIRES_FUTURE, false],
            'past date' => [EddResponse::EXPIRES_PAST, true],
            'unparsable date' => ['not-a-date', false],
        ];
    }

    #[DataProvider('expiresProvider')]
    public function testIsExpired(string $expires, bool $expected): void
    {
        $this->storeLicense(expires: $expires);

        $this->assertSame($expected, License::isExpired(self::PLUGIN_SLUG));
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function statusProvider(): array
    {
        return [
            'valid' => [LicenseStatus::LICENSE_VALID, true],
            'active' => [LicenseStatus::LICENSE_ACTIVE, true],
            'invalid' => [LicenseStatus::LICENSE_INVALID, false],
            'expired' => [LicenseStatus::LICENSE_EXPIRED, false],
            'deactivated' => [LicenseStatus::LICENSE_DEACTIVATED, false],
        ];
    }

    #[DataProvider('statusProvider')]
    public function testIsActiveValid(string $status, bool $expected): void
    {
        $this->storeLicense($status);

        $this->assertSame($expected, License::isActiveValid(self::PLUGIN_SLUG));
    }

    public function testDeleteLicenseRemovesOnlyThatPlugin(): void
    {
        update_option(AbstractLicenceManager::LICENSE_SETTING, [
            self::PLUGIN_SLUG => ['license' => self::LICENSE_KEY, 'expires' => '', 'status' => 'valid'],
            'some-other-plugin' => ['license' => self::OTHER_LICENSE_KEY, 'expires' => '', 'status' => 'valid'],
        ]);
        License::$data = [];

        $this->assertTrue(License::deleteLicense(self::PLUGIN_SLUG));

        $this->assertSame([], $this->getStoredLicense());
        $this->assertSame(self::OTHER_LICENSE_KEY, $this->getStoredLicense('some-other-plugin')['license']);
        $this->assertSame(LicenseStatus::LICENSE_INACTIVE, License::getLicenseStatus(self::PLUGIN_SLUG));
    }

    public function testDeleteLicenseWithoutData(): void
    {
        $this->assertFalse(License::deleteLicense(self::PLUGIN_SLUG));
    }
}
