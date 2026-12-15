<?php

declare(strict_types=1);

namespace Dwnload\EddSoftwareLicenseManager\Edd;

use Dwnload\EddSoftwareLicenseManager\Edd\Models\ActivateLicense;
use Dwnload\EddSoftwareLicenseManager\Edd\Models\CheckLicense;
use Dwnload\EddSoftwareLicenseManager\Edd\Models\DeactivateLicense;
use Dwnload\EddSoftwareLicenseManager\Edd\Models\LicenseStatus;
use Dwnload\EddSoftwareLicenseManager\Edd\Models\PluginData;
use Dwnload\WpSettingsApi\Settings\FieldManager;
use Dwnload\WpSettingsApi\Settings\SectionManager;
use Dwnload\WpSettingsApi\WpSettingsApi;
use TheFrosty\WpUtilities\Api\TransientsTrait;
use TheFrosty\WpUtilities\Plugin\Plugin;
use Throwable;
use WP_Error;
use WP_Http;
use function __;
use function add_query_arg;
use function date_i18n;
use function delete_transient;
use function esc_attr;
use function esc_html;
use function esc_url;
use function esc_url_raw;
use function get_option;
use function is_wp_error;
use function json_decode;
use function printf;
use function rawurlencode;
use function sprintf;
use function strcasecmp;
use function strtotime;
use function time;
use function trim;
use function untrailingslashit;
use function wp_get_environment_type;
use function wp_remote_post;
use function wp_remote_retrieve_body;

/**
 * Class AbstractLicenceManager
 * @package Dwnload\EddSoftwareLicenseManager\Edd
 */
abstract class AbstractLicenceManager
{

    use TransientsTrait;

    public const string ACTIVATE_LICENCE = 'activate_license';
    public const string CHECK_LICENCE = 'check_license';
    public const string DEACTIVATE_LICENCE = 'deactivate_license';
    public const string TRANSIENT_PREFIX = 'dwnload_edd_slm_';
    public const string LICENSE_SETTING = 'dwnload_license_data';
    public const string ERROR_REQUEST_FAILED = 'license_request_failed';

    protected PluginData $pluginData;

    /**
     * The error from the last failed activation or deactivation, if any.
     * @var WP_Error|null $license_error
     */
    private ?WP_Error $license_error = null;

    /**
     * AbstractLicenceManager constructor.
     * @param Plugin $parent
     * @param array $data PluginData array
     */
    public function __construct(protected Plugin $parent, array $data)
    {
        $this->pluginData = new PluginData($data);
    }

    /**
     * Build the HTML submit button.
     * @param string $plugin_id
     * @param string $class
     * @param string $action
     * @param string $status
     * @param bool $disabled
     */
    public function buildSubmitButton(
        string $plugin_id,
        string $class,
        string $action,
        string $status,
        bool $disabled = false
    ): void {
        $text = match ($action) {
            LicenseStatus::LICENSE_DEACTIVATE => $this->getStrings()['deactivate-license'],
            LicenseStatus::LICENSE_CHECK_LICENSE => $this->getStrings()['check-license'],
            LicenseStatus::LICENSE_ACTIVATE => $this->getStrings()['activate-license'],
            LicenseStatus::LICENSE_CLEAR => $this->getStrings()['clear-license'],
            default => 'Unknown',
        };

        printf(
            '<button type="button" class="button %2$s EddSoftwareLicenseManagerButton" data-action="%3$s" data-plugin_id="%5$s" data-status="%4$s"%6$s>%1$s</button>',
            esc_html($text),
            esc_attr($class),
            esc_attr($action),
            esc_attr($status),
            esc_attr($plugin_id),
            $disabled ? ' disabled' : ''
        );
    }

    /**
     * Get an array of translation strings.
     * @return array<string, mixed>
     */
    public function getStrings(): array
    {
        return [
            'plugin-license' => __('Plugin License', 'edd-software-license-manager'),
            'enter-key' => __('Enter your plugin license key.', 'edd-software-license-manager'),
            'license-key' => __('License Key', 'edd-software-license-manager'),
            'license-action' => __('License Action', 'edd-software-license-manager'),
            'deactivate-license' => __('Deactivate License', 'edd-software-license-manager'),
            'activate-license' => __('Activate License', 'edd-software-license-manager'),
            'check-license' => __('Check License Status', 'edd-software-license-manager'),
            'clear-license' => __('Clear License', 'edd-software-license-manager'),
            'license-cleared' => __('License data cleared.', 'edd-software-license-manager'),
            'confirm-clear' => __(
                'Clear the saved license data for this plugin? Deactivate the license first to free up its activation.',
                'edd-software-license-manager'
            ),
            'request-failed' => __('Something went wrong. Please try again.', 'edd-software-license-manager'),
            'status-unknown' => __('License status is unknown.', 'edd-software-license-manager'),
            'renew' => __('Renew?', 'edd-software-license-manager'),
            'unlimited' => __('unlimited', 'edd-software-license-manager'),
            'license-key-is-active' => __('License key is active.', 'edd-software-license-manager'),
            'expires%s' => __('Expires %s.', 'edd-software-license-manager'),
            'never-lifetime' => __('Never (lifetime)', 'edd-software-license-manager'),
            '%1$s/%2$-sites' => __('You have %1$s / %2$s sites activated.', 'edd-software-license-manager'),
            'license-key-expired-%s' => __('License key expired %s.', 'edd-software-license-manager'),
            'license-key-expired' => __('License key has expired.', 'edd-software-license-manager'),
            'license-keys-do-not-match' => __('License keys do not match.', 'edd-software-license-manager'),
            'license-is-inactive' => __('License is inactive.', 'edd-software-license-manager'),
            'license-key-is-disabled' => __('License key is disabled.', 'edd-software-license-manager'),
            'site-is-inactive' => __('Site is inactive.', 'edd-software-license-manager'),
            'license-status-unknown' => __('License status is unknown.', 'edd-software-license-manager'),
            'license-key-not-found' => __('License key not found.', 'edd-software-license-manager'),
            'license-key-wrong-product-%s' => __(
                'This license key is not valid for %s.',
                'edd-software-license-manager'
            ),
            'no-activations-left' => __(
                'This license key has no activations left.',
                'edd-software-license-manager'
            ),
            'license-not-activable' => __(
                'This license key cannot be activated. Use the license key for this product instead.',
                'edd-software-license-manager'
            ),
            'license-deactivated' => __('License deactivated.', 'edd-software-license-manager'),
            'deactivation-failed' => __(
                'The license could not be deactivated. Please try again.',
                'edd-software-license-manager'
            ),
            'save-changes' => __('Save changes to keep this license key.', 'edd-software-license-manager'),
            'save-changes-clear' => __('Save changes to remove the license key.', 'edd-software-license-manager'),
            'update-notice' => __(
                "Updating this plugin will lose any customizations you have made. 'Cancel' to stop, 'OK' to update.",
                'edd-software-license-manager'
            ),
            'update-available' => __(
                '<strong>%1$s %2$s</strong> is available. <a href="%3$s" class="thickbox" title="%4$s">Check out what\'s new</a> or <a href="%5$s"%6$s>update now</a>.',
                'edd-software-license-manager'
            ),
        ];
    }

    /**
     * Initiate the addon setting to the Section & Field Manager classes.
     * @param SectionManager $section_manager
     * @param FieldManager $field_manager
     * @param WpSettingsApi $wp_settings_api
     */
    abstract protected function init(
        SectionManager $section_manager,
        FieldManager $field_manager,
        WpSettingsApi $wp_settings_api
    ): void;

    /**
     * Activates the license key.
     * @param string $license The incoming POST license key
     * @param string $plugin_id
     * @param int $item_id
     * @return false|array
     */
    protected function activateLicense(string $license, string $plugin_id, int $item_id): false|array
    {
        if (empty($license)) {
            return false;
        }

        $api_params = [
            'edd_action' => self::ACTIVATE_LICENCE,
            'license' => $license,
            'item_id' => $item_id,
            'item_name' => rawurlencode($this->pluginData->getItemName()),
            'url' => home_url(),
            'environment' => wp_get_environment_type(),
        ];

        $response = $this->getActivateLicense($api_params);
        $this->license_error = null;

        // EDD answers a failed activation with `success: false` (and the key's own `license`/`expires`), so only a
        // successful response may be saved. Otherwise a key for another product, or an expired one, would be stored.
        if (!$response->isValidResponse() || !$response->getSuccess()) {
            $this->license_error = $this->getResponseError($response, $this->getStrings()['request-failed']);
            return false;
        }

        $key = $this->getTransientKey($plugin_id . '_license_message', self::TRANSIENT_PREFIX);
        $option = License::getLicenseData();
        $option[$plugin_id]['license'] = trim($license);
        $option[$plugin_id]['expires'] = trim($response->getExpires());
        $option[$plugin_id]['status'] = trim($response->getLicense());

        License::updateData($option);
        delete_transient($key);

        return $option;
    }

    /**
     * Deactivates the license key.
     * @param string $license The incoming POST license key
     * @param string $plugin_id
     * @param int $item_id
     * @return false|array
     */
    protected function deactivateLicense(string $license, string $plugin_id, int $item_id): false|array
    {
        $api_params = [
            'edd_action' => self::DEACTIVATE_LICENCE,
            'license' => $license,
            'item_id' => $item_id,
            'item_name' => rawurlencode($this->pluginData->getItemName()),
            'url' => home_url(),
            'environment' => wp_get_environment_type(),
        ];

        $response = $this->getDeactivateLicense($api_params);
        $this->license_error = null;

        if (!$response->isValidResponse() || !$response->getSuccess()) {
            $this->license_error = $this->getResponseError($response, $this->getStrings()['deactivation-failed']);
            return false;
        }

        $key = $this->getTransientKey($plugin_id . '_license_message', self::TRANSIENT_PREFIX);
        $option = License::getLicenseData();
        $option[$plugin_id]['license'] = trim($license);
        $option[$plugin_id]['expires'] = trim($response->getExpires());
        $option[$plugin_id]['status'] = trim($response->getLicense());

        License::updateData($option);
        delete_transient($key);

        return $option;
    }

    /**
     * Checks if license is valid and gets expire date.
     * @param string $license The incoming POST license key
     * @param string $plugin_id
     * @param bool $update_option
     * @return string $message License status message.
     */
    protected function checkLicense(string $license, string $plugin_id, bool $update_option = false): string
    {
        if (empty($license)) {
            return $this->getStrings()['enter-key'];
        }

        $api_params = [
            'edd_action' => self::CHECK_LICENCE,
            'license' => $license,
            'item_id' => $this->pluginData->getItemId(),
            'item_name' => rawurlencode($this->pluginData->getItemName()),
            'url' => home_url(),
            'environment' => wp_get_environment_type(),
        ];

        $response = $this->getCheckLicense($api_params);

        // If response doesn't include license data, return.
        if (!$response->isValidResponse()) {
            return $this->getStrings()['license-status-unknown'];
        }

        $is_lifetime = $response->getExpires() === LicenseStatus::LICENSE_LIFETIME;
        $expires = $is_lifetime ?
            $this->getStrings()['never-lifetime'] :
            date_i18n(get_option('date_format'), (int)strtotime($response->getExpires()));
        $renew_link = sprintf(
            '<a href="%1$s" target="_blank">%2$s</a>',
            esc_url($this->getRenewalUrl($license, $this->pluginData->getItemId())),
            $this->getStrings()['renew']
        );

        // A license limit of 0 means unlimited activations.
        $license_limit = $response->getLicenseLimit() === 0 ?
            $this->getStrings()['unlimited'] :
            $response->getLicenseLimit();

        // EDD's check_license reports an active license as `valid`.
        if (
            strcasecmp($response->getLicense(), LicenseStatus::LICENSE_VALID) === 0 ||
            strcasecmp($response->getLicense(), LicenseStatus::LICENSE_ACTIVE) === 0
        ) {
            $message = $this->getStrings()['license-key-is-active'] . ' ';
            $message .= sprintf($this->getStrings()['expires%s'], $expires) . ' ';
            $message .= sprintf(
                $this->getStrings()['%1$s/%2$-sites'],
                $response->getSiteCount(),
                $license_limit
            );
        } elseif (strcasecmp($response->getLicense(), LicenseStatus::LICENSE_EXPIRED) === 0) {
            if (strtotime($response->getExpires()) > time()) {
                $message = sprintf($this->getStrings()['license-key-expired-%s'], $expires);
            } else {
                $message = $this->getStrings()['license-key-expired'];
                $message .= ' ' . $renew_link;
            }
        } elseif (strcasecmp($response->getLicense(), LicenseStatus::LICENSE_INVALID) === 0) {
            $message = $this->getStrings()['license-keys-do-not-match'];
        } elseif (strcasecmp($response->getLicense(), LicenseStatus::LICENSE_INACTIVE) === 0) {
            $message = $this->getStrings()['license-is-inactive'];
        } elseif (strcasecmp($response->getLicense(), LicenseStatus::LICENSE_DISABLED) === 0) {
            $message = $this->getStrings()['license-key-is-disabled'];
        } elseif (strcasecmp($response->getLicense(), LicenseStatus::LICENSE_SITE_INACTIVE) === 0) {
            $message = $this->getStrings()['site-is-inactive'];
        } else {
            $message = $this->getStrings()['license-status-unknown'];
        }

        $option = License::getLicenseData();
        $status = $option[$plugin_id]['status'] ?? '';
        $option[$plugin_id]['expires'] = trim($response->getExpires());
        $option[$plugin_id]['status'] = $response->getLicense();
        $key = $this->getTransientKey($plugin_id . '_license_message', self::TRANSIENT_PREFIX);

        if ($update_option && $status !== $option[$plugin_id]['status']) {
            License::updateData($option);
            delete_transient($key);
        }

        return $message;
    }

    /**
     * Delete the stored license data (key, status, expiry) and the cached license message for a plugin.
     * This doesn't deactivate the license on the store.
     * @param string $plugin_id
     * @return bool Whether there was data to delete.
     */
    protected function clearLicense(string $plugin_id): bool
    {
        delete_transient($this->getTransientKey($plugin_id . '_license_message', self::TRANSIENT_PREFIX));

        return License::deleteLicense($plugin_id);
    }

    /**
     * Get the error from the last failed activateLicense() or deactivateLicense() call.
     * @return WP_Error|null
     */
    protected function getLicenseError(): ?WP_Error
    {
        return $this->license_error;
    }

    /**
     * Build the WP_Error for a failed EDD license response.
     * EDD doesn't always send an `error` code (e.g. a failed deactivation, or no usable response at all), and WP_Error
     * drops errors with an empty code, so those get ERROR_REQUEST_FAILED.
     * @param LicenseStatus $response
     * @param string|null $fallback Message to use when EDD's error code is missing or unknown.
     * @return WP_Error
     */
    private function getResponseError(LicenseStatus $response, ?string $fallback = null): WP_Error
    {
        return new WP_Error(
            $response->getError() !== '' ? $response->getError() : self::ERROR_REQUEST_FAILED,
            $this->getErrorMessage($response, $fallback)
        );
    }

    /**
     * Get a translated message for a failed EDD license response.
     * @param LicenseStatus $response
     * @param string|null $fallback Message to use when EDD's error code is missing or unknown.
     * @return string
     */
    private function getErrorMessage(LicenseStatus $response, ?string $fallback = null): string
    {
        return match ($response->getError()) {
            LicenseStatus::ERROR_EXPIRED => $this->getStrings()['license-key-expired'],
            LicenseStatus::ERROR_DISABLED => $this->getStrings()['license-key-is-disabled'],
            LicenseStatus::ERROR_MISSING,
            LicenseStatus::ERROR_INVALID => $this->getStrings()['license-key-not-found'],
            LicenseStatus::ERROR_INVALID_ITEM_ID,
            LicenseStatus::ERROR_ITEM_NAME_MISMATCH,
            LicenseStatus::ERROR_KEY_MISMATCH => sprintf(
                $this->getStrings()['license-key-wrong-product-%s'],
                $this->pluginData->getItemName()
            ),
            LicenseStatus::ERROR_NO_ACTIVATIONS_LEFT => $this->getStrings()['no-activations-left'],
            LicenseStatus::ERROR_LICENSE_NOT_ACTIVABLE => $this->getStrings()['license-not-activable'],
            LicenseStatus::ERROR_SITE_INACTIVE => $this->getStrings()['site-is-inactive'],
            default => $fallback ?? $this->getStrings()['license-status-unknown'],
        };
    }

    /**
     * Get ActivateLicense object,
     * @param array<string, mixed> $api_params
     * @return ActivateLicense
     */
    private function getActivateLicense(array $api_params): ActivateLicense
    {
        return new ActivateLicense($this->getApiResponse($api_params));
    }

    /**
     * Get DeactivateLicense object,
     * @param array<string, mixed> $api_params
     * @return DeactivateLicense
     */
    private function getDeactivateLicense(array $api_params): DeactivateLicense
    {
        return new DeactivateLicense($this->getApiResponse($api_params));
    }

    /**
     * Get CheckLicense object,
     * @param array<string, mixed> $api_params
     * @return CheckLicense
     */
    private function getCheckLicense(array $api_params): CheckLicense
    {
        return new CheckLicense($this->getApiResponse($api_params));
    }

    /**
     * Makes a call to the API.
     * @param array<string, mixed> $api_params to be used for wp_remote_get.
     * @return array $response decoded JSON response.
     */
    private function getApiResponse(array $api_params): array
    {
        $defaults = [
            'timeout' => 10,
            'sslverify' => true,
            'body' => $api_params,
            'user-agent' => sprintf(
                'EddLicenseManager/%s; %s',
                LicenseManager::VERSION,
                esc_url_raw(get_bloginfo('url'))
            ),
        ];
        $args = (array)apply_filters('dwnload_api_remote_post_args', []);
        $args = wp_parse_args($args, $defaults);

        $response = wp_remote_post(esc_url_raw($this->pluginData->getApiUrl()), $args);

        // Make sure the response came back okay.
        $code = wp_remote_retrieve_response_code($response);
        if (is_wp_error($response) || is_wp_error($code) || $code !== WP_Http::OK) {
            return [];
        }

        try {
            return json_decode(wp_remote_retrieve_body($response), associative: true, flags: JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Constructs a renewal link.
     * @param string $license_key
     * @param int|null $item_id
     * @return string
     */
    private function getRenewalUrl(string $license_key = '', ?int $item_id = null): string
    {
        if (!empty($license_key) || $item_id !== null) {
            return add_query_arg(
                [
                    'edd_license' => $license_key,
                    'download_id' => $item_id,
                    'utm_source' => 'wordpress',
                    'utm_medium' => 'edd-software-licence',
                    'utm_campaign' => 'licence',
                ],
                sprintf('%s/checkout/', untrailingslashit($this->pluginData->getApiUrl()))
            );
        }

        return $this->pluginData->getApiUrl();
    }
}
