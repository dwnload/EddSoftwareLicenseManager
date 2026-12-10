<?php

declare(strict_types=1);

namespace Dwnload\Tests\EddSoftwareLicenseManager;

use Dwnload\EddSoftwareLicenseManager\Edd\LicenseManager;
use Dwnload\EddSoftwareLicenseManager\Edd\Models\LicenseStatus;
use Dwnload\Tests\EddSoftwareLicenseManager\Fixtures\EddResponse;
use Dwnload\Tests\EddSoftwareLicenseManager\Fixtures\LicenseManagerTestTrait;
use Dwnload\Tests\EddSoftwareLicenseManager\Fixtures\TestLicenseManager;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use Symfony\Component\HttpFoundation\Request;
use WP_Ajax_UnitTestCase;
use WPAjaxDieContinueException;
use WPAjaxDieStopException;
use function do_action;
use function json_decode;
use function ob_get_clean;
use function ob_start;
use function plugin_basename;
use function sanitize_key;
use function sprintf;
use function wp_create_nonce;
use function wp_set_current_user;

/**
 * The license AJAX handler (LicenseManager::licenseAjax()).
 * @package Dwnload\Tests\EddSoftwareLicenseManager
 */
class LicenseAjaxTest extends WP_Ajax_UnitTestCase
{

    use LicenseManagerTestTrait;

    private TestLicenseManager $manager;

    public function set_up(): void
    {
        parent::set_up();
        $this->resetLicenseState();
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $this->manager = $this->createManager();
        $this->manager->addHooks();
    }

    public function testIgnoresRequestsForOtherPlugins(): void
    {
        $this->mockEddApi(EddResponse::activateSuccess());

        $response = $this->ajax(LicenseStatus::LICENSE_ACTIVATE, plugin_id: 'some-other-plugin');

        $this->assertNull($response);
        $this->assertSame([], $this->api_requests);
    }

    /**
     * Every instance shares one AJAX action; the one that owns the plugin answers, with its own item.
     */
    public function testEachPluginIsHandledByItsOwnInstance(): void
    {
        $second_slug = 'edd-slm-second-plugin';
        $second_item_id = 456;
        $this->createManager($second_slug, $second_item_id)->addHooks();
        $this->mockEddApi(EddResponse::activateSuccess());

        $response = $this->ajax(LicenseStatus::LICENSE_ACTIVATE, plugin_id: $second_slug);

        $this->assertTrue($response['success']);
        $this->assertCount(1, $this->api_requests);
        $this->assertSame($second_item_id, $this->api_requests[0]['item_id']);
        $this->assertSame(self::LICENSE_KEY, $this->getStoredLicense($second_slug)['license']);
        $this->assertSame([], $this->getStoredLicense());
    }

    public function testRejectsAnInvalidNonce(): void
    {
        $this->mockEddApi(EddResponse::activateSuccess());
        $this->expectException(WPAjaxDieStopException::class);

        $this->ajax(LicenseStatus::LICENSE_ACTIVATE, nonce: 'not-a-nonce');
    }

    public function testRejectsUsersWhoCannotManageOptions(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'editor']));
        $this->mockEddApi(EddResponse::activateSuccess());

        $response = $this->ajax(LicenseStatus::LICENSE_ACTIVATE);

        $this->assertFalse($response['success']);
        $this->assertSame([], $this->api_requests);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidKeyProvider(): array
    {
        return [
            'too short' => ['0123456789abcdef'],
            'not hex' => ['zzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzz'],
            'empty' => [''],
        ];
    }

    #[DataProvider('invalidKeyProvider')]
    public function testRejectsKeysThatDontMatchThePattern(string $license_key): void
    {
        $this->mockEddApi(EddResponse::activateSuccess());

        $response = $this->ajax(LicenseStatus::LICENSE_ACTIVATE, $license_key);

        $this->assertFalse($response['success']);
        $this->assertSame([], $this->api_requests);
    }

    public function testActivate(): void
    {
        $this->mockEddApi(EddResponse::activateSuccess());

        $response = $this->ajax(LicenseStatus::LICENSE_ACTIVATE);

        $this->assertTrue($response['success']);
        $this->assertSame($this->manager->getStrings()['license-key-is-active'], $response['data']['message']);
        $this->assertSame(LicenseStatus::LICENSE_VALID, $response['data']['status']);
        $this->assertSame(self::LICENSE_KEY, $this->getStoredLicense()['license']);
    }

    /**
     * The original bug, end to end: a key for another product must not replace the stored license.
     */
    public function testActivatingAKeyForAnotherProduct(): void
    {
        $this->storeLicense();
        $stored = $this->getStoredLicense();
        $this->mockEddApi(EddResponse::activateFailure(LicenseStatus::ERROR_ITEM_NAME_MISMATCH));

        $response = $this->ajax(LicenseStatus::LICENSE_ACTIVATE, self::OTHER_LICENSE_KEY);

        $this->assertFalse($response['success']);
        $this->assertSame(
            sprintf($this->manager->getStrings()['license-key-wrong-product-%s'], EddResponse::ITEM_NAME),
            $response['data']['message']
        );
        $this->assertSame($stored, $this->getStoredLicense());
    }

    public function testDeactivate(): void
    {
        $this->storeLicense();
        $this->mockEddApi(EddResponse::deactivateSuccess());

        $response = $this->ajax(LicenseStatus::LICENSE_DEACTIVATE);

        $this->assertTrue($response['success']);
        $this->assertSame($this->manager->getStrings()['license-deactivated'], $response['data']['message']);
        $this->assertSame(LicenseStatus::LICENSE_DEACTIVATED, $response['data']['status']);
    }

    public function testFailedDeactivationHasAMessage(): void
    {
        $this->storeLicense();
        $this->mockEddApi(EddResponse::deactivateFailure());

        $response = $this->ajax(LicenseStatus::LICENSE_DEACTIVATE);

        $this->assertFalse($response['success']);
        $this->assertSame($this->manager->getStrings()['deactivation-failed'], $response['data']['message']);
        $this->assertSame(LicenseStatus::LICENSE_VALID, $this->getStoredLicense()['status']);
    }

    public function testCheckingTheStoredKeyUpdatesIt(): void
    {
        $this->storeLicense();
        $this->mockEddApi(EddResponse::check(LicenseStatus::LICENSE_EXPIRED, EddResponse::EXPIRES_PAST));

        $response = $this->ajax(LicenseStatus::LICENSE_CHECK_LICENSE);

        $this->assertTrue($response['success']);
        $this->assertStringContainsString($this->manager->getStrings()['license-key-expired'], $response['data']['message']);
        $this->assertSame(LicenseStatus::LICENSE_EXPIRED, $this->getStoredLicense()['status']);
    }

    public function testCheckingAnotherKeyLeavesTheStoredLicenseAlone(): void
    {
        $this->storeLicense();
        $stored = $this->getStoredLicense();
        $this->mockEddApi(EddResponse::check(LicenseStatus::LICENSE_EXPIRED, EddResponse::EXPIRES_PAST));

        $response = $this->ajax(LicenseStatus::LICENSE_CHECK_LICENSE, self::OTHER_LICENSE_KEY);

        $this->assertTrue($response['success']);
        $this->assertSame($stored, $this->getStoredLicense());
    }

    public function testClearRemovesTheStoredLicenseWithoutCallingTheStore(): void
    {
        $this->storeLicense(LicenseStatus::LICENSE_EXPIRED, expires: EddResponse::EXPIRES_PAST);
        $this->mockEddApi(EddResponse::deactivateSuccess());

        // The field may already be empty (or hold anything); clearing doesn't need a valid key.
        $response = $this->ajax(LicenseStatus::LICENSE_CLEAR, license_key: '');

        $this->assertTrue($response['success']);
        $this->assertSame($this->manager->getStrings()['license-cleared'], $response['data']['message']);
        $this->assertSame(LicenseStatus::LICENSE_INACTIVE, $response['data']['status']);
        $this->assertSame([], $this->getStoredLicense());
        $this->assertSame([], $this->api_requests);
    }

    public function testClearRequiresManageOptions(): void
    {
        $this->storeLicense();
        $stored = $this->getStoredLicense();
        wp_set_current_user(self::factory()->user->create(['role' => 'editor']));

        $response = $this->ajax(LicenseStatus::LICENSE_CLEAR);

        $this->assertFalse($response['success']);
        $this->assertSame($stored, $this->getStoredLicense());
    }

    /**
     * Send a license AJAX request and return the decoded JSON response, or null if nothing answered.
     * @param string $plugin_action
     * @param string $license_key
     * @param string $plugin_id
     * @param string|null $nonce
     * @return array<string, mixed>|null
     */
    private function ajax(
        string $plugin_action,
        string $license_key = self::LICENSE_KEY,
        string $plugin_id = self::PLUGIN_SLUG,
        ?string $nonce = null
    ): ?array {
        $_POST = [
            'license_key' => $license_key,
            'nonce' => $nonce ?? $this->createNonce(),
            'plugin_action' => $plugin_action,
            'plugin_id' => $plugin_id,
        ];
        $this->manager->setRequest(new Request(request: $_POST));

        $action = sanitize_key(LicenseManager::AJAX_ACTION);
        $_POST['action'] = $action;
        $_REQUEST = $_POST;

        // Like _handleAjax(), without its do_action('admin_init'): core's admin_init callbacks send headers, and
        // PHPUnit has already sent output, so they'd raise "headers already sent" warnings unrelated to this handler.
        ob_start();
        try {
            do_action('wp_ajax_' . $action);
            $this->_last_response .= ob_get_clean();
        } catch (WPAjaxDieContinueException) {
            // wp_send_json_*() ends the request this way; the die handler has already captured the output.
        }

        return $this->_last_response === '' ? null : json_decode($this->_last_response, true);
    }

    /**
     * The nonce LicenseManager::enqueueScripts() hands to the script.
     * @return string
     */
    private function createNonce(): string
    {
        $file = (new ReflectionClass(LicenseManager::class))->getFileName();

        return wp_create_nonce(plugin_basename($file) . LicenseManager::AJAX_ACTION . '-nonce');
    }
}
