# Change Log
All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](http://keepachangelog.com/)
and this project adheres to [Semantic Versioning](http://semver.org/).

## 3.0.2 - 2026-12-09
### Fixed
- Removing (or replacing) a license key and saving the settings left the old license status and expiry behind. They're now cleared when the saved key no longer matches the stored license (#86).
- Browsers and password managers (1Password, Bitwarden, Dashlane, LastPass, Proton Pass) no longer try to autofill or save the license key field (#85).

### Added
- "Clear License" button, shown when there's stored license data. It deletes the stored key, status and expiry (without deactivating on the store) and empties the field (#86).
- `License::deleteLicense()`, `AbstractLicenceManager::clearLicense()`, `LicenseStatus::LICENSE_CLEAR`, `LicenseManager::SETTINGS_SECTION_ID` and `LicenseManager::AUTOFILL_IGNORE_ATTRIBUTES` (#85, #86).

## 3.0.1 - 2026-12-09
### Fixed
- A failed activation (e.g. a valid key for another product, or an expired key) was saved as the license, with that key's expiry date and status. Failed activations and deactivations are no longer stored, and the reason is shown instead (#81).
- "Check License Status" no longer overwrites the stored license's status and expiry when checking a different key (#81).
- "Check License Status" reported a `valid` license as "License status is unknown." (#82).
- `expires: false` and numeric strings in EDD responses no longer cause a fatal error (#82).
- The license key field's `pattern` is now validated before sending, and in the AJAX handler (#80).
- Fix the `%4$s` placeholder in the `update-available` string (#80).

### Updated
- The license script no longer uses jQuery (#80).
- License buttons are now `<button>` elements, with a real `disabled` attribute and no duplicate ids. `AbstractLicenceManager::buildSubmitButton()` gains an optional `$disabled` argument (#80).
- Activating or deactivating no longer saves the settings form. The status updates in place, and leaving the page with an unsaved license key shows a warning (#81).
- The AJAX handler reads request data through wp-utilities' `HttpFoundationRequestTrait` instead of `$_POST` (#80).
- Apply Rector rules (#77).

### Added
- PHPCS ruleset and CI workflow (#77, #78).
- PHPUnit tests for the license scenarios, against a mocked EDD store (#82).

## 3.0.0 - 2026-12-09
### Updated
- Bump min PHP version to 8.4.
- Require `thefrosty/wp-utilities` ^4.4 and `dwnload/wp-settings-api` ^4.2 (drops v3 support).
- Dev dependencies: PHPUnit ^11.1, WordPress ^7.1.

### Fixed
- Harden the license AJAX handler: capability check, and only the plugin that owns the request responds (#65).
- Weekly license cron no longer reschedules on every request, and only checks its own plugin (#66).
- Lifetime licenses are no longer treated as expired (#67).
- Fatal error on `check_license` responses missing limit fields (#68).
- License status is saved on the first check (#69).
- Use `esc_url_raw()` for outbound request URLs (#70).
- Escape license status and button attributes on output (#71).
- License button AJAX error handling (#72).
- Handle null/partial data in `PluginUpdater` (#75).

## 2.0.0 - 2023-11-15
- Bump min PHP version to 8.0.

## 1.4.0 - 2019-01-03
### Updated
- `thefrosty/wp-utilties` to v^1.3.1.
- `dwnload/wp-settings-api` to v^2.6.0.
- Bump min PHP version to 7.1.

## 1.3.0 - 2017-11-07
### Updated
- Update CSS to better reflect design on license page.
- Update JS to work with AJAX calls to the EDD store API.
- Add paragraph wrapper to the button for license management.
- Update LicenseManger class with better sanitization on AJAX action, and correct location of assets.
- Switch icon to spinner at 2x size in LicenseManger class.
- Add check for license key obfuscation before AJAX send.
- Make sure AJAX call always dies.

## 1.2.0 - 2017-11-06
### Updated
- Changed methods in PluginUpdater from snake case to camel case.
- Fixed incorrect variable variable calling plugin_data in PluginUpdater.

## 1.1.0 - 2017-08-17
### Updated
- Moved PluginData into the Models directory.

### Added
- The new License Manager and its license response models for responses from an EDD Api.

## 1.0.0 - 2017-08-13
- Initial commit.
### Added
- PluginUpdater (forked from EDD_SL_Plugin_Updater.php)