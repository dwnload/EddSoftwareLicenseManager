# EDD Software License Manager

[![PHP from Packagist](https://img.shields.io/packagist/php-v/dwnload/edd-software-license-manager.svg)]()
[![Latest Stable Version](https://img.shields.io/packagist/v/dwnload/edd-software-license-manager.svg)](https://packagist.org/packages/dwnload/edd-software-license-manager)
[![Total Downloads](https://img.shields.io/packagist/dt/dwnload/edd-software-license-manager.svg)](https://packagist.org/packages/dwnload/edd-software-license-manager)
[![License](https://img.shields.io/packagist/l/dwnload/edd-software-license-manager.svg)](https://packagist.org/packages/dwnload/edd-software-license-manager)

A PHP class abstraction for managing WordPress plugin licenses and auto-updates that are sold on an Easy Digital Downloads store.

## Package Installation (via Composer)

To install this package, edit your `composer.json` file:

```json
{
    "require": {
        "dwnload/edd-software-license-manager": "^3.0"
    }
}
```

Or run:

`$ composer require dwnload/edd-software-license-manager`

### How to use this package

```php
use Dwnload\EddSoftwareLicenseManager\Edd\License;
use Dwnload\EddSoftwareLicenseManager\Edd\LicenseManager;
use Dwnload\EddSoftwareLicenseManager\Edd\PluginUpdater;
use TheFrosty\WpUtilities\Plugin\PluginFactory;

$plugin = PluginFactory::create('my-plugin-slug');
$data = [
    'api_url' => 'https://frosty.media/',
    'license' => License::getLicenseKey($plugin->getSlug()),
    'item_name' => 'Custom Login Style Pack #1', // Name of this plugin (matching your EDD Download title).
    'author' => 'Frosty Media',
    'item_id' => 123, // The EDD Download ID.
    'version' => '1.0.0',
];

$plugin
    ->add(new LicenseManager($plugin, $data))
    ->add(new PluginUpdater($data['api_url'], __FILE__, $data))
    ->initialize();
```
