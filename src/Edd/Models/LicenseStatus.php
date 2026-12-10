<?php

declare(strict_types=1);

namespace Dwnload\EddSoftwareLicenseManager\Edd\Models;

use TheFrosty\WpUtilities\Models\BaseModel;
use function is_string;
use function trim;

/**
 * Class LicenseStatus
 *
 * @package Dwnload\EddSoftwareLicenseManager\Edd\Models
 */
abstract class LicenseStatus extends BaseModel
{

    public const string LICENSE_ACTIVE = 'active';
    public const string LICENSE_ACTIVATE = 'activate';
    public const string LICENSE_DISABLED = 'disabled';
    public const string LICENSE_DEACTIVATE = 'deactivate';
    public const string LICENSE_DEACTIVATED = 'deactivated';
    public const string LICENSE_EXPIRED = 'expired';
    public const string LICENSE_FAILED = 'inactive';
    public const string LICENSE_INACTIVE = 'inactive';
    public const string LICENSE_INVALID = 'invalid';
    public const string LICENSE_LIFETIME = 'lifetime';
    public const string LICENSE_VALID = 'valid';
    public const string LICENSE_CHECK_LICENSE = 'check_license';
    public const string LICENSE_CLEAR = 'clear';
    public const string LICENSE_SITE_INACTIVE = 'site_inactive';

    // Error codes EDD Software Licensing returns in a failed response's `error` field.
    public const string ERROR_DISABLED = 'disabled';
    public const string ERROR_EXPIRED = 'expired';
    public const string ERROR_INVALID = 'invalid';
    public const string ERROR_INVALID_ITEM_ID = 'invalid_item_id';
    public const string ERROR_ITEM_NAME_MISMATCH = 'item_name_mismatch';
    public const string ERROR_KEY_MISMATCH = 'key_mismatch';
    public const string ERROR_LICENSE_NOT_ACTIVABLE = 'license_not_activable';
    public const string ERROR_MISSING = 'missing';
    public const string ERROR_NO_ACTIVATIONS_LEFT = 'no_activations_left';
    public const string ERROR_SITE_INACTIVE = 'site_inactive';

    /** @var  string $license */
    private bool $success = false;

    private string $error = '';

    private string $license = '';

    /** @var  string $item_name */
    private string $item_name = '';

    /** @var  string $expires */
    private string $expires = '';

    /** @var  int $payment_id */
    private int $payment_id = 0;

    /** @var  string $customer_name */
    private string $customer_name = '';

    /** @var  string $customer_email */
    private string $customer_email = '';

    /**
     * @param bool $success
     */
    public function setSuccess(bool $success): void
    {
        $this->success = $success;
    }

    /**
     * Whether EDD reported the request as successful (`success: true`).
     * @return bool
     */
    public function getSuccess(): bool
    {
        return $this->success;
    }

    /**
     * @param string $error
     */
    protected function setError(string $error): void
    {
        $this->error = trim($error);
    }

    /**
     * The EDD error code of a failed request, e.g. `expired` or `item_name_mismatch`.
     * @return string
     */
    public function getError(): string
    {
        return $this->error;
    }

    /**
     * Is this a valid call?
     * $this->license will be either "active" or "inactive".
     * $this->license will be either "deactivated" or "failed".
     *
     * @return bool
     */
    public function isValidResponse(): bool
    {
        return !empty($this->license);
    }

    /**
     * @param string $licence
     */
    protected function setLicense(string $licence): void
    {
        $this->license = trim($licence);
    }

    /**
     * @return string
     */
    public function getLicense(): string
    {
        return $this->license;
    }

    /**
     * @param string $item_name
     */
    protected function setItemName(string $item_name): void
    {
        $this->item_name = $item_name;
    }

    /**
     * @return string
     */
    public function getItemName(): string
    {
        return $this->item_name;
    }

    /**
     * EDD sends `false` instead of a date for some failed responses.
     * @param string|bool $expires
     */
    protected function setExpires(string|bool $expires): void
    {
        $this->expires = is_string($expires) ? $expires : '';
    }

    /**
     * @return string
     */
    public function getExpires(): string
    {
        return $this->expires;
    }

    /**
     * @param int|string $payment_id
     */
    protected function setPaymentId(int|string $payment_id): void
    {
        $this->payment_id = (int)$payment_id;
    }

    /**
     * @return int
     */
    public function getPaymentId(): int
    {
        return $this->payment_id;
    }

    /**
     * @param string $customer_name
     */
    protected function setCustomerName(string $customer_name): void
    {
        $this->customer_name = $customer_name;
    }

    /**
     * @return string
     */
    public function getCustomerName(): string
    {
        return $this->customer_name;
    }

    /**
     * @param string $customer_email
     */
    public function setCustomerEmail(string $customer_email): void
    {
        $this->customer_email = $customer_email;
    }

    /**
     * @return string
     */
    protected function getCustomerEmail(): string
    {
        return $this->customer_email;
    }
}
