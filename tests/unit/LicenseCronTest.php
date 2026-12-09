<?php

declare(strict_types=1);

namespace Dwnload\Tests\EddSoftwareLicenseManager;

use Dwnload\EddSoftwareLicenseManager\Edd\LicenseManager;
use Dwnload\EddSoftwareLicenseManager\Edd\Models\LicenseStatus;
use Dwnload\Tests\EddSoftwareLicenseManager\Fixtures\EddResponse;
use Dwnload\Tests\EddSoftwareLicenseManager\Fixtures\LicenseManagerTestTrait;
use Dwnload\Tests\EddSoftwareLicenseManager\Fixtures\TestLicenseManager;
use WP_UnitTestCase;
use function _get_cron_array;
use function wp_clear_scheduled_hook;
use function wp_get_schedules;
use function wp_next_scheduled;

/**
 * The weekly license check.
 * @package Dwnload\Tests\EddSoftwareLicenseManager
 */
class LicenseCronTest extends WP_UnitTestCase
{

    use LicenseManagerTestTrait;

    private TestLicenseManager $manager;

    public function set_up(): void
    {
        parent::set_up();
        $this->resetLicenseState();
        wp_clear_scheduled_hook(LicenseManager::HOOK_WEEKLY, [self::PLUGIN_SLUG]);
        $this->manager = $this->createManager();
    }

    public function testRegistersAWeeklySchedule(): void
    {
        $this->manager->addHooks();

        $this->assertArrayHasKey('weekly', wp_get_schedules());
    }

    /**
     * It used to look the event up without its args, never find it, and schedule another on every request.
     */
    public function testSchedulesTheWeeklyCheckOnce(): void
    {
        $this->manager->runScheduleEvents();
        $this->manager->runScheduleEvents();
        $this->manager->runScheduleEvents();

        $this->assertNotFalse(wp_next_scheduled(LicenseManager::HOOK_WEEKLY, [self::PLUGIN_SLUG]));
        $this->assertSame(1, $this->countScheduledEvents());
    }

    public function testIgnoresOtherPlugins(): void
    {
        $this->storeLicense(slug: 'some-other-plugin');
        $this->mockEddApi(EddResponse::check(LicenseStatus::LICENSE_EXPIRED, EddResponse::EXPIRES_PAST));

        $this->manager->runCron('some-other-plugin');

        $this->assertSame([], $this->api_requests);
    }

    public function testDoesNothingWithoutAStoredKey(): void
    {
        $this->mockEddApi(EddResponse::check(LicenseStatus::LICENSE_VALID));

        $this->manager->runCron(self::PLUGIN_SLUG);

        $this->assertSame([], $this->api_requests);
    }

    public function testChecksAndStoresTheStoredKey(): void
    {
        $this->storeLicense();
        $this->mockEddApi(EddResponse::check(LicenseStatus::LICENSE_EXPIRED, EddResponse::EXPIRES_PAST));

        $this->manager->runCron(self::PLUGIN_SLUG);

        $this->assertSame(self::LICENSE_KEY, $this->api_requests[0]['license']);
        $this->assertSame(EddResponse::ITEM_ID, $this->api_requests[0]['item_id']);
        $this->assertSame(LicenseStatus::LICENSE_EXPIRED, $this->getStoredLicense()['status']);
    }

    /**
     * Count this plugin's weekly events in the cron array.
     * @return int
     */
    private function countScheduledEvents(): int
    {
        $count = 0;
        foreach ((array)_get_cron_array() as $hooks) {
            foreach ($hooks[LicenseManager::HOOK_WEEKLY] ?? [] as $event) {
                if (($event['args'] ?? []) === [self::PLUGIN_SLUG]) {
                    $count++;
                }
            }
        }

        return $count;
    }
}
