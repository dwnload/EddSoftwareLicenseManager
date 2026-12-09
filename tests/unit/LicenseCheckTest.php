<?php

declare(strict_types=1);

namespace Dwnload\Tests\EddSoftwareLicenseManager;

use Dwnload\EddSoftwareLicenseManager\Edd\AbstractLicenceManager;
use Dwnload\EddSoftwareLicenseManager\Edd\Models\LicenseStatus;
use Dwnload\Tests\EddSoftwareLicenseManager\Fixtures\EddResponse;
use Dwnload\Tests\EddSoftwareLicenseManager\Fixtures\LicenseManagerTestTrait;
use Dwnload\Tests\EddSoftwareLicenseManager\Fixtures\TestLicenseManager;
use PHPUnit\Framework\Attributes\DataProvider;
use WP_Http;
use WP_UnitTestCase;
use function date_i18n;
use function get_option;
use function sprintf;
use function strtotime;

/**
 * Checking a license's status against a mocked EDD store.
 * @package Dwnload\Tests\EddSoftwareLicenseManager
 */
class LicenseCheckTest extends WP_UnitTestCase
{

    use LicenseManagerTestTrait;

    private TestLicenseManager $manager;

    /**
     * @var array<string, string>
     */
    private array $strings;

    public function set_up(): void
    {
        parent::set_up();
        $this->resetLicenseState();
        $this->manager = $this->createManager();
        $this->strings = $this->manager->getStrings();
    }

    public function testCheckSendsTheExpectedRequest(): void
    {
        $this->mockEddApi(EddResponse::check(LicenseStatus::LICENSE_VALID));

        $this->manager->check(self::LICENSE_KEY);

        $this->assertSame(AbstractLicenceManager::CHECK_LICENCE, $this->api_requests[0]['edd_action']);
        $this->assertSame(self::LICENSE_KEY, $this->api_requests[0]['license']);
    }

    /**
     * EDD's check_license reports an active license as `valid`; older stores may say `active`.
     * @return array<string, array{string}>
     */
    public static function activeStatusProvider(): array
    {
        return [
            'valid' => [LicenseStatus::LICENSE_VALID],
            'active' => [LicenseStatus::LICENSE_ACTIVE],
        ];
    }

    #[DataProvider('activeStatusProvider')]
    public function testActiveLicenseMessage(string $status): void
    {
        $this->mockEddApi(EddResponse::check($status));

        $message = $this->manager->check(self::LICENSE_KEY);

        $this->assertStringContainsString($this->strings['license-key-is-active'], $message);
        $this->assertStringContainsString(
            sprintf($this->strings['expires%s'], date_i18n(get_option('date_format'), strtotime(EddResponse::EXPIRES_FUTURE))),
            $message
        );
        $this->assertStringContainsString(sprintf($this->strings['%1$s/%2$-sites'], 1, 5), $message);
    }

    public function testLifetimeLicenseMessage(): void
    {
        $this->mockEddApi(EddResponse::check(LicenseStatus::LICENSE_VALID, LicenseStatus::LICENSE_LIFETIME));

        $message = $this->manager->check(self::LICENSE_KEY);

        $this->assertStringContainsString(sprintf($this->strings['expires%s'], $this->strings['never-lifetime']), $message);
    }

    public function testUnlimitedSitesMessage(): void
    {
        $this->mockEddApi(EddResponse::check(LicenseStatus::LICENSE_VALID, license_limit: 0, site_count: 3));

        $message = $this->manager->check(self::LICENSE_KEY);

        $this->assertStringContainsString(sprintf($this->strings['%1$s/%2$-sites'], 3, $this->strings['unlimited']), $message);
    }

    public function testNumbersSentAsStrings(): void
    {
        $this->mockEddApi(EddResponse::check(LicenseStatus::LICENSE_VALID, license_limit: '10', site_count: '2'));

        $message = $this->manager->check(self::LICENSE_KEY);

        $this->assertStringContainsString(sprintf($this->strings['%1$s/%2$-sites'], 2, 10), $message);
    }

    public function testExpiredLicenseOffersRenewal(): void
    {
        $this->mockEddApi(EddResponse::check(LicenseStatus::LICENSE_EXPIRED, EddResponse::EXPIRES_PAST));

        $message = $this->manager->check(self::LICENSE_KEY);

        $this->assertStringContainsString($this->strings['license-key-expired'], $message);
        $this->assertStringContainsString('edd_license=' . self::LICENSE_KEY, $message);
        $this->assertStringContainsString($this->strings['renew'], $message);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function statusMessageProvider(): array
    {
        return [
            'invalid' => [LicenseStatus::LICENSE_INVALID, 'license-keys-do-not-match'],
            'inactive' => [LicenseStatus::LICENSE_INACTIVE, 'license-is-inactive'],
            'disabled' => [LicenseStatus::LICENSE_DISABLED, 'license-key-is-disabled'],
            'site inactive' => [LicenseStatus::LICENSE_SITE_INACTIVE, 'site-is-inactive'],
            'unknown' => ['item_name_mismatch', 'license-status-unknown'],
        ];
    }

    #[DataProvider('statusMessageProvider')]
    public function testStatusMessages(string $status, string $string_key): void
    {
        $this->mockEddApi(EddResponse::check($status));

        $this->assertSame($this->strings[$string_key], $this->manager->check(self::LICENSE_KEY));
    }

    public function testUnusableResponse(): void
    {
        $this->mockEddApi('', WP_Http::BAD_GATEWAY);

        $this->assertSame($this->strings['license-status-unknown'], $this->manager->check(self::LICENSE_KEY));
    }

    public function testEmptyKeyIsNotSent(): void
    {
        $this->mockEddApi(EddResponse::check(LicenseStatus::LICENSE_VALID));

        $this->assertSame($this->strings['enter-key'], $this->manager->check(''));
        $this->assertSame([], $this->api_requests);
    }

    public function testCheckOnlyStoresWhenAsked(): void
    {
        $this->storeLicense();
        $this->mockEddApi(EddResponse::check(LicenseStatus::LICENSE_EXPIRED, EddResponse::EXPIRES_PAST));

        $this->manager->check(self::LICENSE_KEY);
        $this->assertSame(LicenseStatus::LICENSE_VALID, $this->getStoredLicense()['status']);

        $this->manager->check(self::LICENSE_KEY, update_option: true);
        $this->assertSame(LicenseStatus::LICENSE_EXPIRED, $this->getStoredLicense()['status']);
        $this->assertSame(EddResponse::EXPIRES_PAST, $this->getStoredLicense()['expires']);
    }

    public function testFirstCheckIsStored(): void
    {
        $this->mockEddApi(EddResponse::check(LicenseStatus::LICENSE_VALID));

        $this->manager->check(self::LICENSE_KEY, update_option: true);

        $this->assertSame(LicenseStatus::LICENSE_VALID, $this->getStoredLicense()['status']);
    }
}
