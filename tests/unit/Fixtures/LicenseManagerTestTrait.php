<?php

declare(strict_types=1);

namespace Dwnload\Tests\EddSoftwareLicenseManager\Fixtures;

use Dwnload\EddSoftwareLicenseManager\Edd\AbstractLicenceManager;
use Dwnload\EddSoftwareLicenseManager\Edd\License;
use Dwnload\EddSoftwareLicenseManager\Edd\LicenseManager;
use ReflectionProperty;
use TheFrosty\WpUtilities\Plugin\PluginFactory;
use WP_Http;
use function add_filter;
use function delete_option;
use function is_array;
use function str_starts_with;
use function update_option;
use function wp_json_encode;

/**
 * Shared setup for LicenseManager tests: a fake EDD store, fresh license data, and a fresh request.
 * @package Dwnload\Tests\EddSoftwareLicenseManager\Fixtures
 */
trait LicenseManagerTestTrait
{

    protected const string API_URL = 'https://store.example.com/';
    protected const string PLUGIN_SLUG = 'edd-slm-test-plugin';
    protected const string LICENSE_KEY = '0123456789abcdef0123456789abcdef';
    protected const string OTHER_LICENSE_KEY = 'fedcba9876543210fedcba9876543210';

    /**
     * Bodies of the requests sent to the fake EDD store.
     * @var array<int, array<string, mixed>>
     */
    protected array $api_requests = [];

    /**
     * Reset the stored license data, License's static cache and the shared Request.
     */
    protected function resetLicenseState(): void
    {
        delete_option(AbstractLicenceManager::LICENSE_SETTING);
        License::$data = [];
        $this->api_requests = [];
        // HttpFoundationRequestTrait keeps the Request in a static that setRequest() won't replace once set.
        (new ReflectionProperty(LicenseManager::class, 'request'))->setValue(null, null);
    }

    /**
     * @param string $slug
     * @param int $item_id
     * @return TestLicenseManager
     */
    protected function createManager(
        string $slug = self::PLUGIN_SLUG,
        int $item_id = EddResponse::ITEM_ID
    ): TestLicenseManager {
        return new TestLicenseManager(PluginFactory::create($slug, __FILE__), [
            'api_url' => self::API_URL,
            'license' => '',
            'item_name' => EddResponse::ITEM_NAME,
            'item_id' => $item_id,
            'version' => '1.0.0',
        ]);
    }

    /**
     * Answer every request to the fake store with $response.
     * @param array<string, mixed>|string $response A body to JSON-encode, or a raw body.
     * @param int $code HTTP status code.
     */
    protected function mockEddApi(array|string $response, int $code = WP_Http::OK): void
    {
        add_filter(
            'pre_http_request',
            function (mixed $preempt, array $args, string $url) use ($response, $code): mixed {
                if (!str_starts_with($url, self::API_URL)) {
                    return $preempt;
                }

                $this->api_requests[] = (array)($args['body'] ?? []);

                return [
                    'headers' => [],
                    'body' => is_array($response) ? wp_json_encode($response) : $response,
                    'response' => ['code' => $code, 'message' => ''],
                    'cookies' => [],
                    'filename' => null,
                ];
            },
            10,
            3
        );
    }

    /**
     * Store license data for a plugin, as a previous successful activation would.
     * @param string $status
     * @param string $license
     * @param string $expires
     * @param string $slug
     */
    protected function storeLicense(
        string $status = 'valid',
        string $license = self::LICENSE_KEY,
        string $expires = EddResponse::EXPIRES_FUTURE,
        string $slug = self::PLUGIN_SLUG
    ): void {
        update_option(AbstractLicenceManager::LICENSE_SETTING, [
            $slug => ['license' => $license, 'expires' => $expires, 'status' => $status],
        ]);
        License::$data = [];
    }

    /**
     * The stored license data for a plugin, read fresh from the database.
     * @param string $slug
     * @return array<string, string>
     */
    protected function getStoredLicense(string $slug = self::PLUGIN_SLUG): array
    {
        License::$data = [];
        return License::getLicenseData()[$slug] ?? [];
    }
}
