<?php

declare(strict_types=1);

namespace Dwnload\Tests\EddSoftwareLicenseManager;

use Dwnload\EddSoftwareLicenseManager\Edd\AbstractLicenceManager;
use Dwnload\EddSoftwareLicenseManager\Edd\Models\LicenseStatus;
use Dwnload\Tests\EddSoftwareLicenseManager\Fixtures\EddResponse;
use Dwnload\Tests\EddSoftwareLicenseManager\Fixtures\LicenseManagerTestTrait;
use Dwnload\Tests\EddSoftwareLicenseManager\Fixtures\TestLicenseManager;
use PHPUnit\Framework\Attributes\DataProvider;
use WP_Error;
use WP_Http;
use WP_UnitTestCase;

/**
 * Activating and deactivating a license against a mocked EDD store.
 * @package Dwnload\Tests\EddSoftwareLicenseManager
 */
class LicenseActivationTest extends WP_UnitTestCase
{

    use LicenseManagerTestTrait;

    private TestLicenseManager $manager;

    public function set_up(): void
    {
        parent::set_up();
        $this->resetLicenseState();
        $this->manager = $this->createManager();
    }

    public function testActivateSendsTheExpectedRequest(): void
    {
        $this->mockEddApi(EddResponse::activateSuccess());

        $this->manager->activate(self::LICENSE_KEY);

        $this->assertCount(1, $this->api_requests);
        $this->assertSame(AbstractLicenceManager::ACTIVATE_LICENCE, $this->api_requests[0]['edd_action']);
        $this->assertSame(self::LICENSE_KEY, $this->api_requests[0]['license']);
        $this->assertSame(EddResponse::ITEM_ID, $this->api_requests[0]['item_id']);
    }

    public function testSuccessfulActivationIsStored(): void
    {
        $this->mockEddApi(EddResponse::activateSuccess());

        $result = $this->manager->activate(self::LICENSE_KEY);

        $this->assertIsArray($result);
        $this->assertNull($this->manager->lastError());
        $this->assertSame(
            [
                'license' => self::LICENSE_KEY,
                'expires' => EddResponse::EXPIRES_FUTURE,
                'status' => LicenseStatus::LICENSE_VALID,
            ],
            $this->getStoredLicense()
        );
    }

    public function testLifetimeActivationIsStored(): void
    {
        $this->mockEddApi(EddResponse::activateSuccess(LicenseStatus::LICENSE_LIFETIME));

        $this->manager->activate(self::LICENSE_KEY);

        $this->assertSame(LicenseStatus::LICENSE_LIFETIME, $this->getStoredLicense()['expires']);
    }

    /**
     * EDD error code => getStrings() key of the expected message.
     * @return array<string, array{string, string}>
     */
    public static function activationErrorProvider(): array
    {
        return [
            'expired' => [LicenseStatus::ERROR_EXPIRED, 'license-key-expired'],
            'disabled' => [LicenseStatus::ERROR_DISABLED, 'license-key-is-disabled'],
            'missing' => [LicenseStatus::ERROR_MISSING, 'license-key-not-found'],
            'invalid' => [LicenseStatus::ERROR_INVALID, 'license-key-not-found'],
            'item name mismatch' => [LicenseStatus::ERROR_ITEM_NAME_MISMATCH, 'license-key-wrong-product-%s'],
            'key mismatch' => [LicenseStatus::ERROR_KEY_MISMATCH, 'license-key-wrong-product-%s'],
            'invalid item id' => [LicenseStatus::ERROR_INVALID_ITEM_ID, 'license-key-wrong-product-%s'],
            'no activations left' => [LicenseStatus::ERROR_NO_ACTIVATIONS_LEFT, 'no-activations-left'],
            'bundle parent' => [LicenseStatus::ERROR_LICENSE_NOT_ACTIVABLE, 'license-not-activable'],
            'site inactive' => [LicenseStatus::ERROR_SITE_INACTIVE, 'site-is-inactive'],
            'unknown code' => ['something_new', 'request-failed'],
        ];
    }

    /**
     * The original bug: a valid key for another (expired) product was stored along with its expiry date.
     */
    #[DataProvider('activationErrorProvider')]
    public function testFailedActivationIsNotStored(string $error, string $string_key): void
    {
        $this->storeLicense();
        $stored = $this->getStoredLicense();
        $this->mockEddApi(EddResponse::activateFailure($error));

        $result = $this->manager->activate(self::OTHER_LICENSE_KEY);

        $this->assertFalse($result);
        $this->assertSame($stored, $this->getStoredLicense());
        $this->assertLicenseError($this->manager->lastError(), $error, sprintf(
            $this->manager->getStrings()[$string_key],
            EddResponse::ITEM_NAME
        ));
    }

    public function testFailedActivationWithoutErrorCodeHasAMessage(): void
    {
        $this->mockEddApi(['success' => false, 'license' => LicenseStatus::LICENSE_INVALID]);

        $this->assertFalse($this->manager->activate(self::LICENSE_KEY));
        $this->assertLicenseError(
            $this->manager->lastError(),
            AbstractLicenceManager::ERROR_REQUEST_FAILED,
            $this->manager->getStrings()['request-failed']
        );
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function badResponseProvider(): array
    {
        return [
            'server error' => ['{"success":true,"license":"valid"}', WP_Http::INTERNAL_SERVER_ERROR],
            'not JSON' => ['<html>Maintenance</html>', WP_Http::OK],
            'empty body' => ['', WP_Http::OK],
            'JSON that is not an object' => ['"maintenance"', WP_Http::OK],
        ];
    }

    #[DataProvider('badResponseProvider')]
    public function testUnusableResponseIsNotStored(string $body, int $code): void
    {
        $this->mockEddApi($body, $code);

        $this->assertFalse($this->manager->activate(self::LICENSE_KEY));
        $this->assertSame([], $this->getStoredLicense());
        $this->assertSame(AbstractLicenceManager::ERROR_REQUEST_FAILED, $this->manager->lastError()?->get_error_code());
    }

    public function testFailedResponseWithoutAnExpiryDate(): void
    {
        $this->mockEddApi(EddResponse::activateFailure(LicenseStatus::ERROR_MISSING, false));

        $this->assertFalse($this->manager->activate(self::LICENSE_KEY));
        $this->assertSame(LicenseStatus::ERROR_MISSING, $this->manager->lastError()?->get_error_code());
    }

    public function testEmptyKeyIsNotSent(): void
    {
        $this->mockEddApi(EddResponse::activateSuccess());

        $this->assertFalse($this->manager->activate(''));
        $this->assertSame([], $this->api_requests);
    }

    public function testSuccessfulDeactivationIsStored(): void
    {
        $this->storeLicense();
        $this->mockEddApi(EddResponse::deactivateSuccess());

        $this->assertIsArray($this->manager->deactivate(self::LICENSE_KEY));
        $this->assertSame(AbstractLicenceManager::DEACTIVATE_LICENCE, $this->api_requests[0]['edd_action']);
        $this->assertSame(LicenseStatus::LICENSE_DEACTIVATED, $this->getStoredLicense()['status']);
        $this->assertSame(self::LICENSE_KEY, $this->getStoredLicense()['license']);
    }

    public function testFailedDeactivationIsNotStored(): void
    {
        $this->storeLicense();
        $stored = $this->getStoredLicense();
        $this->mockEddApi(EddResponse::deactivateFailure());

        $this->assertFalse($this->manager->deactivate(self::LICENSE_KEY));
        $this->assertSame($stored, $this->getStoredLicense());
        $this->assertLicenseError(
            $this->manager->lastError(),
            AbstractLicenceManager::ERROR_REQUEST_FAILED,
            $this->manager->getStrings()['deactivation-failed']
        );
    }

    public function testErrorIsClearedByTheNextSuccess(): void
    {
        $this->mockEddApi(EddResponse::activateFailure(LicenseStatus::ERROR_EXPIRED));
        $this->manager->activate(self::LICENSE_KEY);
        remove_all_filters('pre_http_request');
        $this->mockEddApi(EddResponse::activateSuccess());

        $this->manager->activate(self::LICENSE_KEY);

        $this->assertNull($this->manager->lastError());
    }

    private function assertLicenseError(?WP_Error $error, string $code, string $message): void
    {
        $this->assertInstanceOf(WP_Error::class, $error);
        $this->assertSame($code, $error->get_error_code());
        $this->assertSame($message, $error->get_error_message());
        $this->assertNotSame('', $error->get_error_message());
    }
}
