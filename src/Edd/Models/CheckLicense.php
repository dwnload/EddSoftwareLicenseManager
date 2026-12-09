<?php

declare(strict_types=1);

namespace Dwnload\EddSoftwareLicenseManager\Edd\Models;

/**
 * Class CheckLicense
 * @package Dwnload\EddSoftwareLicenseManager\Edd\Models
 */
class CheckLicense extends LicenseStatus
{

    /** @var  string $checksum */
    private string $checksum = '';

    /** @var  int $license_limit */
    private int $license_limit = 0;

    /** @var  int $site_count */
    private int $site_count = 0;

    /** @var  int|string $activations_left */
    private int|string $activations_left = 0;

    /**
     * @param string $checksum
     */
    public function setChecksum(string $checksum): void
    {
        $this->checksum = $checksum;
    }

    /**
     * @return string
     */
    public function getChecksum(): string
    {
        return $this->checksum;
    }

    /**
     * @param int|string $license_limit EDD may send numbers as strings.
     */
    public function setLicenseLimit(int|string $license_limit): void
    {
        $this->license_limit = (int)$license_limit;
    }

    /**
     * @return int
     */
    public function getLicenseLimit(): int
    {
        return $this->license_limit;
    }

    /**
     * @param int|string $site_count EDD may send numbers as strings.
     */
    public function setSiteCount(int|string $site_count): void
    {
        $this->site_count = (int)$site_count;
    }

    /**
     * @return int
     */
    public function getSiteCount(): int
    {
        return $this->site_count;
    }

    /**
     * @param int|string $activations_left
     */
    public function setActivationsLeft(int|string $activations_left): void
    {
        $this->activations_left = $activations_left;
    }

    /**
     * @return int|string
     */
    public function getActivationsLeft(): int|string
    {
        return $this->activations_left;
    }
}
