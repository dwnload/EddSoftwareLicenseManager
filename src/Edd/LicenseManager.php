<?php

declare(strict_types=1);

namespace Dwnload\EddSoftwareLicenseManager\Edd;

use Dwnload\EddSoftwareLicenseManager\Edd\Models\LicenseStatus;
use Dwnload\WpSettingsApi\Api\SettingField;
use Dwnload\WpSettingsApi\Api\SettingSection;
use Dwnload\WpSettingsApi\Settings\FieldManager;
use Dwnload\WpSettingsApi\Settings\FieldTypes;
use Dwnload\WpSettingsApi\Settings\SectionManager;
use Dwnload\WpSettingsApi\WpSettingsApi;
use TheFrosty\WpUtilities\Plugin\HooksTrait;
use TheFrosty\WpUtilities\Plugin\HttpFoundationRequestInterface;
use TheFrosty\WpUtilities\Plugin\HttpFoundationRequestTrait;
use TheFrosty\WpUtilities\Plugin\WpHooksInterface;
use WP_Error;
use WP_Http;
use function __;
use function admin_url;
use function apply_filters;
use function array_key_exists;
use function check_ajax_referer;
use function current_user_can;
use function defined;
use function dirname;
use function esc_html__;
use function is_array;
use function plugin_basename;
use function plugins_url;
use function preg_match;
use function sanitize_key;
use function sanitize_text_field;
use function sprintf;
use function str_replace;
use function time;
use function trim;
use function wp_create_nonce;
use function wp_enqueue_script;
use function wp_enqueue_style;
use function wp_localize_script;
use function wp_next_scheduled;
use function wp_schedule_event;
use function wp_send_json_error;
use function wp_send_json_success;
use function wp_unslash;
use const SCRIPT_DEBUG;
use const WEEK_IN_SECONDS;

/**
 * Class LicenseManager
 * @package Dwnload\EddSoftwareLicenseManager\Edd
 */
class LicenseManager extends AbstractLicenceManager implements HttpFoundationRequestInterface, WpHooksInterface
{

    use HooksTrait, HttpFoundationRequestTrait;

    public const string AJAX_ACTION = self::class;
    public const string CAPABILITY = 'manage_options';
    public const string HANDLE = 'license-manager';
    public const string HOOK_WEEKLY = 'edd_license_manager_weekly_scheduled_events';
    public const string LICENSE_KEY_PATTERN = '^[a-fA-F0-9]{32}$';

    // WpSettingsApi saves the section's fields in an option with this name: [plugin slug => license key].
    public const string SETTINGS_SECTION_ID = 'edd_license_manager';

    /**
     * Attributes that keep browsers and password managers from autofilling the license key field.
     * Each password manager has its own opt-out: 1Password `data-1p-ignore`, Bitwarden `data-bwignore`,
     * Dashlane `data-form-type="other"`, LastPass `data-lpignore="true"` (must be "true") and Proton Pass
     * `data-protonpass-ignore`.
     */
    public const array AUTOFILL_IGNORE_ATTRIBUTES = [
        'autocomplete' => 'off',
        'data-1p-ignore' => 'true',
        'data-bwignore' => 'true',
        'data-form-type' => 'other',
        'data-lpignore' => 'true',
        'data-protonpass-ignore' => 'true',
        'spellcheck' => 'false',
    ];
    public const string VERSION = '3.0.4';

    public function addHooks(): void
    {
        $this->addAction(WpSettingsApi::HOOK_INIT, [$this, 'init'], 299, 3);
        $this->addAction('wp_ajax_' . sanitize_key(self::AJAX_ACTION), [$this, 'licenseAjax']);
        $this->addAction('wp', [$this, 'scheduleEvents']);
        $this->addFilter('cron_schedules', [$this, 'maybeAddSchedule']);
        $this->addAction(self::HOOK_WEEKLY, [$this, 'cron']);
        $this->addAction('add_option_' . self::SETTINGS_SECTION_ID, [$this, 'addedSettings'], 10, 2);
        $this->addAction('update_option_' . self::SETTINGS_SECTION_ID, [$this, 'updatedSettings'], 10, 2);
    }

    /**
     * Initiate our setting to the Section & Field Manager classes.
     * @param SectionManager $section_manager
     * @param FieldManager $field_manager
     * @param WpSettingsApi $wp_settings_api
     */
    protected function init(
        SectionManager $section_manager,
        FieldManager $field_manager,
        WpSettingsApi $wp_settings_api
    ): void {
        if (!$wp_settings_api->isCurrentMenuSlug($this->parent->getSlug())) {
            return;
        }
        $this->addAction('admin_enqueue_scripts', [$this, 'enqueueScripts']);

        $section_id = $section_manager->addSection(
            new SettingSection([
                SettingSection::SECTION_ID => self::SETTINGS_SECTION_ID,
                SettingSection::SECTION_TITLE => 'License',
            ])
        );

        // phpcs:ignore SlevomatCodingStandard.Variables.UnusedVariable.UnusedVariable -- Read by the included views/license.php.
        $plugin_id = $this->parent->getSlug();
        $field_manager->addField(
            new SettingField(
                [
                    SettingField::NAME => $this->parent->getSlug(),
                    SettingField::LABEL => sprintf(
                        __('%s License', 'edd-software-license-manager'),
                        $this->pluginData->getItemName()
                    ),
                    SettingField::TYPE => FieldTypes::FIELD_TYPE_TEXT,
                    SettingField::DESC => include dirname(__DIR__, 2) . '/views/license.php',
                    SettingField::ATTRIBUTES => [
                        'pattern' => self::LICENSE_KEY_PATTERN,
                        ...self::AUTOFILL_IGNORE_ATTRIBUTES,
                    ],
                    SettingField::SECTION_ID => $section_id,
                ]
            )
        );
    }

    /**
     * Enqueue License only script
     */
    protected function enqueueScripts(): void
    {
        $use_local = apply_filters('dwnload_edd_slm_use_local_scripts', false);
        $get_src = static function (string $path) use ($use_local): string {
            if ($use_local) {
                return plugins_url($path, dirname(__DIR__));
            }

            $debug = defined('SCRIPT_DEBUG') && SCRIPT_DEBUG;

            return sprintf(
                'https://cdn.jsdelivr.net/gh/dwnload/EddSoftwareLicenseManager@%s/%s',
                apply_filters('dwnload_edd_slm_scripts_version', self::VERSION),
                $debug === true ? $path : str_replace(['.css', '.js'], ['.min.css', '.min.js'], $path)
            );
        };

        wp_enqueue_style(
            self::HANDLE,
            $get_src('assets/css/licensemanager.css'),
            [],
            self::VERSION
        );
        wp_enqueue_script(
            self::HANDLE,
            $get_src('assets/js/licensemanager.js'),
            [],
            self::VERSION,
            true
        );
        wp_localize_script(self::HANDLE, 'EddLicenseManager', [
            'action' => sanitize_key(self::AJAX_ACTION),
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'error' => $this->getStrings()['request-failed'],
            'saveChanges' => $this->getStrings()['save-changes'],
            'saveChangesClear' => $this->getStrings()['save-changes-clear'],
            'confirmClear' => $this->getStrings()['confirm-clear'],
            'nonce' => wp_create_nonce(plugin_basename(__FILE__) . self::AJAX_ACTION . '-nonce'),
        ]);
    }

    /**
     * Licence check AJAX listener.
     */
    protected function licenseAjax(): void
    {
        // Set from globals when this instance wasn't registered through PluginInterface::add().
        $this->setRequest();
        $request = $this->getRequest()->request;
        $plugin_id = sanitize_text_field(wp_unslash($request->getString('plugin_id')));

        // Every instance shares this AJAX action; only the instance that owns the plugin should respond.
        if ($plugin_id !== $this->parent->getSlug()) {
            return;
        }

        check_ajax_referer(plugin_basename(__FILE__) . self::AJAX_ACTION . '-nonce', 'nonce');

        if (!current_user_can(self::CAPABILITY)) {
            wp_send_json_error(null, WP_Http::FORBIDDEN);
        }

        $license_key = sanitize_text_field(wp_unslash($request->getString('license_key')));
        $plugin_action = sanitize_text_field(wp_unslash($request->getString('plugin_action')));

        // Clearing only removes the stored data, so it doesn't need a (valid) key.
        if ($plugin_action === LicenseStatus::LICENSE_CLEAR) {
            $this->clearLicense($plugin_id);
            wp_send_json_success([
                'message' => $this->getStrings()['license-cleared'],
                'status' => License::getLicenseStatus($plugin_id),
            ]);
        }

        if (
            $license_key === '' ||
            $plugin_action === '' ||
            preg_match('#' . self::LICENSE_KEY_PATTERN . '#', $license_key) !== 1
        ) {
            wp_send_json_error(null, WP_Http::BAD_REQUEST);
        }

        switch ($plugin_action) {
            case LicenseStatus::LICENSE_ACTIVATE:
                $response = $this->activateLicense(
                    $license_key,
                    $plugin_id,
                    $this->pluginData->getItemId()
                );
                if ($response !== false) {
                    wp_send_json_success([
                        'message' => $this->getStrings()['license-key-is-active'],
                        'status' => License::getLicenseStatus($plugin_id),
                    ]);
                }
                break;
            case LicenseStatus::LICENSE_DEACTIVATE:
                $response = $this->deactivateLicense(
                    $license_key,
                    $plugin_id,
                    $this->pluginData->getItemId()
                );
                if ($response !== false) {
                    wp_send_json_success([
                        'message' => $this->getStrings()['license-deactivated'],
                        'status' => License::getLicenseStatus($plugin_id),
                    ]);
                }
                break;
            case LicenseStatus::LICENSE_CHECK_LICENSE:
                // Only a check of the stored key may update its stored status and expiry.
                $response = $this->checkLicense(
                    $license_key,
                    $plugin_id,
                    update_option: $license_key === License::getLicenseKey($plugin_id)
                );
                wp_send_json_success(['message' => $response]);
                break;
        }

        $error = $this->getLicenseError();
        wp_send_json_error(
            $error instanceof WP_Error ? ['message' => $error->get_error_message()] : null
        );
    }

    /**
     * Schedules cron events.
     */
    protected function scheduleEvents(): void
    {
        $args = [$this->parent->getSlug()];
        if (!wp_next_scheduled(self::HOOK_WEEKLY, $args)) {
            wp_schedule_event(time(), 'weekly', self::HOOK_WEEKLY, $args);
        }
    }

    /**
     * Registers a new cron schedule "weekly" if it doesn't exist.
     * @param array<string, mixed> $schedules
     * @return array<string, mixed>
     */
    protected function maybeAddSchedule(array $schedules = []): array
    {
        if (!array_key_exists('weekly', $schedules)) {
            $schedules['weekly'] = [
                'interval' => WEEK_IN_SECONDS,
                'display' => esc_html__('Once Weekly', 'edd-software-license-manager'),
            ];
        }

        return $schedules;
    }

    /**
     * The license settings were saved for the first time.
     * @param string $option
     * @param mixed $value
     */
    protected function addedSettings(string $option, mixed $value): void
    {
        $this->syncLicenseData($value);
    }

    /**
     * The license settings were saved.
     * @param mixed $old_value
     * @param mixed $value
     */
    protected function updatedSettings(mixed $old_value, mixed $value): void
    {
        $this->syncLicenseData($value);
    }

    /**
     * Cron callback.
     * @param string $plugin_id
     */
    protected function cron(string $plugin_id): void
    {
        // Every instance listens on the same hook; only check the license this instance owns.
        if ($plugin_id !== $this->parent->getSlug()) {
            return;
        }

        $data = License::getLicenseData();
        if (empty($data[$plugin_id]) || empty($data[$plugin_id]['license'])) {
            return;
        }
        $license_key = $data[$plugin_id]['license'];
        $this->checkLicense($license_key, $plugin_id, update_option: true);
    }

    /**
     * Drop the stored license data (status, expiry) when the saved key no longer matches it, e.g. the key was
     * removed or replaced. The data only describes the key it was activated or checked with.
     * @param mixed $settings The saved settings: [plugin slug => license key].
     */
    private function syncLicenseData(mixed $settings): void
    {
        $plugin_id = $this->parent->getSlug();

        // Every plugin using this package shares the option; only act when this plugin's field was saved.
        if (!is_array($settings) || !array_key_exists($plugin_id, $settings)) {
            return;
        }

        if (trim((string)$settings[$plugin_id]) === License::getLicenseKey($plugin_id)) {
            return;
        }

        $this->clearLicense($plugin_id);
    }
}
