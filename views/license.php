<?php

declare(strict_types=1);

use Dwnload\EddSoftwareLicenseManager\Edd\License;
use Dwnload\EddSoftwareLicenseManager\Edd\LicenseManager;
use Dwnload\EddSoftwareLicenseManager\Edd\Models\LicenseStatus;

if (!($this instanceof LicenseManager)) {
    wp_die();
}

if (!isset($plugin_id)) {
    return;
}

$license_expires = License::getLicenseExpires($plugin_id);
$license_status = License::getLicenseStatus($plugin_id);
$active_or_valid = License::isActiveValid($plugin_id);
$is_expired = License::isExpired($plugin_id);
ob_start();

echo "<div class='EddSoftwareLicenseManager'>";
if ($is_expired) {
    echo '<span class="dashicons dashicons-warning"></span>&nbsp;';
}
printf(
    'License Status: <span class="license-status %1$s">%2$s</span>',
    esc_attr($license_status),
    esc_html($license_status)
);
if (!empty($license_expires)) {
    printf(
        ' <span class="EddSoftwareLicenseManagerExpires">' .
        '&mdash; License Expires: <span class="license-expires">%1$s</span></span>',
        $license_expires === LicenseStatus::LICENSE_LIFETIME ?
            $this->getStrings()['never-lifetime'] :
            date_i18n(get_option('date_format'), strtotime($license_expires))
    );
}

echo '<br><hr>';

$this->buildSubmitButton(
    $plugin_id,
    'button-primary',
    LicenseStatus::LICENSE_ACTIVATE,
    $license_status
);

echo '&nbsp;&nbsp;';

$this->buildSubmitButton(
    $plugin_id,
    $active_or_valid ? 'button-primary' : 'button-secondary',
    $license_status === LicenseStatus::LICENSE_DEACTIVATED ? LicenseStatus::LICENSE_ACTIVATE : LicenseStatus::LICENSE_DEACTIVATE,
    $license_status,
    disabled: !$active_or_valid
);

if (!$active_or_valid || $is_expired) {
    echo '&nbsp;&nbsp;';
    $this->buildSubmitButton(
        $plugin_id,
        'button-secondary',
        LicenseStatus::LICENSE_CHECK_LICENSE,
        $license_status
    );
}
// Only offer to clear when there's stored license data (status, expiry) for this plugin.
if (!empty(License::getLicenseData()[$plugin_id])) {
    echo '&nbsp;&nbsp;';
    $this->buildSubmitButton(
        $plugin_id,
        'button-link-delete',
        LicenseStatus::LICENSE_CLEAR,
        $license_status
    );
}
echo '<span class="EddSoftwareLicenseManagerMessage" role="status"></span>';
echo '</div>';

return ob_get_clean();
