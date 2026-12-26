# Domain Availability

[![Latest Version on Packagist][ico-version]][link-packagist]
[![Tests][ico-tests]][link-tests]
[![Total Downloads][ico-downloads]][link-downloads]
[![Software License][ico-license]](LICENSE.md)

A lightweight PHP library for checking domain name availability using [RDAP](https://about.icann.org/en/rdap) (1,200+ TLDs via the IANA RDAP bootstrap registry) with automatic WHOIS fallback for ccTLDs not yet covered by RDAP.

## Requirements

- PHP 8.1 or higher
- `ext-filter` (enabled by default in PHP)
- `ext-curl` (optional, used by `RdapClient` when available; falls back to PHP streams)
- `ext-intl` (optional, only required for internationalized/IDN domain names)

## Installation

```bash
composer require helgesverre/domain-availability
```

## Usage

### RDAP with WHOIS fallback (Recommended)

`DomainAvailability::withRdap()` queries the authoritative RDAP server for any TLD in the bundled [IANA RDAP DNS bootstrap](https://data.iana.org/rdap/dns.json) (1,200+ TLDs including `.com`, `.net`, `.org`, `.dev`, `.app`, `.ai`, `.uk`, `.no`, `.fr`, `.nl`, `.ca`, `.au`, `.in`, `.xyz`, and all Identity Digital/gTLDs), using standard HTTP `200`/`404` responses.

For ccTLDs not yet listed in IANA's RDAP bootstrap (such as `.de`, `.se`, `.dk`, `.eu`, `.io`, `.me`, `.us`), it automatically falls back to port-43 WHOIS using the bundled `servers.json`.

```php
<?php

require './vendor/autoload.php';

use Helge\Service\DomainAvailability;

$service = DomainAvailability::withRdap();

if ($service->isAvailable('helgesverre.com')) {
    echo 'Domain is available';
} else {
    echo 'Domain is already taken!';
}
```

### Quick DNS pre-check

Pass `true` as the second argument to run a fast `gethostbyname()` check before querying RDAP/WHOIS. If a DNS record resolves, the domain is immediately reported as unavailable; otherwise it proceeds with the RDAP/WHOIS lookup.

```php
$service->isAvailable('helgesverre.com', true);
```

### Listing supported TLDs

```php
$tlds = $service->supportedTlds(); // 1,200+ TLDs (RDAP + WHOIS)
```

### Customizing data files or clients

You can supply your own refreshed [IANA RDAP bootstrap file](https://data.iana.org/rdap/dns.json), [Public Suffix List](https://publicsuffix.org/list/public_suffix_list.dat), WHOIS server list, or custom client implementations:

```php
use Helge\Client\RdapClient;
use Helge\Client\SimpleWhoisClient;
use Helge\Loader\JsonLoader;
use Helge\Loader\RdapBootstrapLoader;
use Helge\Service\DomainAvailability;

$service = DomainAvailability::withRdap(
    rdapClient: new RdapClient(timeout: 5),
    rdapLoader: new RdapBootstrapLoader('/path/to/rdap.json'),
    whoisClient: new SimpleWhoisClient(),
    whoisLoader: new JsonLoader('/path/to/servers.json'),
    publicSuffixListPath: '/path/to/public_suffix_list.dat',
);
```

### WHOIS only (Legacy)

If you only want port-43 WHOIS lookups without RDAP:

```php
<?php

require './vendor/autoload.php';

use Helge\Client\SimpleWhoisClient;
use Helge\Loader\JsonLoader;
use Helge\Service\DomainAvailability;

$whoisClient = new SimpleWhoisClient();
$dataLoader = new JsonLoader('vendor/helgesverre/domain-availability/src/data/servers.json');

$service = new DomainAvailability($whoisClient, $dataLoader);

if ($service->isAvailable('helgesverre.com')) {
    echo 'Domain is available';
} else {
    echo 'Domain is already taken!';
}
```

## Notes

- **Rate limiting:** Both RDAP and WHOIS servers enforce per-IP rate limits. RDAP returns HTTP `429` (which throws an `\Exception`), whereas WHOIS servers may temporarily block or throttle excessive requests. For high-volume production lookups, consider using a dedicated registrar API.
- **Exceptions:**
  - `\InvalidArgumentException` is thrown if the domain's TLD is not a valid public suffix.
  - `\Exception` is thrown if no RDAP or WHOIS endpoint is configured for the TLD, if a request fails, or if an RDAP server returns HTTP `429`.

## Testing

```bash
composer install
vendor/bin/phpunit --testsuite unit
```

## Credits

- [Helge Sverre](https://helgesverre.com)
- Domain parsing powered by [jeremykendall/php-domain-parser](https://github.com/jeremykendall/php-domain-parser)

## License

The MIT License (MIT). Please see [LICENSE.md](LICENSE.md) for more information.

[ico-version]: https://img.shields.io/packagist/v/helgesverre/domain-availability.svg?style=flat-square
[ico-tests]: https://img.shields.io/github/actions/workflow/status/HelgeSverre/Domain-Availability/tests.yml?branch=main&style=flat-square&label=tests
[ico-license]: https://img.shields.io/badge/license-MIT-brightgreen.svg?style=flat-square
[ico-downloads]: https://img.shields.io/packagist/dt/helgesverre/domain-availability.svg?style=flat-square

[link-packagist]: https://packagist.org/packages/helgesverre/domain-availability
[link-tests]: https://github.com/HelgeSverre/Domain-Availability/actions/workflows/tests.yml
[link-downloads]: https://packagist.org/packages/helgesverre/domain-availability
