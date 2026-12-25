# Skit Consent

Cookie banner and content blocker for WordPress. Videos, maps and tracking
scripts stay blocked until your visitor agrees. Everything runs on your own
server: no account, no cloud, no page view limit.

**[Download the latest version](https://github.com/SaschaKohler/skit-consent/releases/latest/download/skit-consent.zip)** ·
[Website](https://diviskit.com/en/skit-consent/) ·
[Documentation](https://diviskit.com/en/docs/skit-consent/) ·
[Deutsch](https://diviskit.com/skit-consent/)

## Features

- **Cookie banner:** accessible, rendered on the server, four layouts, your own texts and colours
- **Content blocker:** YouTube, Vimeo, Google Maps, OpenStreetMap, Spotify, SoundCloud, Meta and X embeds become a placeholder with a "Load content" button
- **Script blocker:** holds back tracking scripts such as the Meta Pixel, and external stylesheets such as Google Fonts if you want
- **Google Consent Mode v2:** denied until consent in the EEA, the UK and Switzerland, granted elsewhere
- **Website scanner:** finds external services in your content and on the home page and suggests what to enable
- **Consent log:** an anonymous ID per decision, no IP address, CSV export
- **Divi 5:** a module for the consent settings button, and Divi's own map modules are blocked too
- Works with any theme and with page caches. English and German included

## Install

1. Download [`skit-consent.zip`](https://github.com/SaschaKohler/skit-consent/releases/latest/download/skit-consent.zip).
2. In WordPress, open *Plugins → Add New → Upload Plugin*, choose the ZIP and activate it.
3. Open *Skit Consent → Getting started* and follow the steps.

Requires WordPress 6.0 and PHP 7.4 or newer. Updates appear in your WordPress
dashboard. For that, the plugin asks shop.diviskit.com for the current version,
without sending your site address.

## For developers

Register your own service:

```php
add_filter( 'skit_consent_services', function ( $services ) {
    $services['mytracker'] = array(
        'label'    => 'My Tracker',
        'category' => 'marketing',                  // functional | analytics | marketing
        'pattern'  => '(cdn\.mytracker\.com)',
        'types'    => array( 'script', 'iframe' ),  // also: 'link'
        'default'  => 1,
        'provider' => 'Tracker Inc., Berlin',
        'purpose'  => 'Conversion tracking.',
    );
    return $services;
} );
```

Block a script by hand:

```html
<script type="text/plain" data-dkc-category="marketing" data-dkc-src="https://example.com/pixel.js"></script>
```

Shortcodes: `[skit_consent_preferences]` shows a button that reopens the
settings, `[skit_consent_services]` lists all services and cookies for your
privacy policy. In JavaScript, `window.DKConsent` offers `openPreferences()`,
`getConsent()`, `hasConsent()` and `revoke()`.

## Good to know

- Skit Consent is not a Google-certified CMP. If you show ads through AdSense,
  Ad Manager or AdMob in the EEA, the UK or Switzerland, Google requires one.
- No plugin can guarantee GDPR compliance. Skit Consent handles the technical
  part: asking, blocking, logging and withdrawing.

## Contributing

Bug reports and ideas are welcome as
[issues](https://github.com/SaschaKohler/skit-consent/issues). This repository
receives the code of each release, so please open an issue before you prepare
a pull request.

[Skit Consent Pro](https://shop.diviskit.com/item/skit-consent/) adds weekly
scans, opt-in statistics, service templates and a cookie policy generator. It
is a separate download and not part of this repository.

## License

[GPL-2.0-or-later](LICENSE)
