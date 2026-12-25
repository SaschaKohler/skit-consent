=== Skit Consent – Cookie Banner & Content Blocker ===
Contributors: diviskit
Tags: cookie consent, gdpr, cookie banner, consent mode, dsgvo
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.9.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Cookie banner with Google Consent Mode v2, a blocker for YouTube, Google Maps and more, and a consent log. No account, no cloud.

== Description ==

Skit Consent asks your visitors before external content loads. Videos, maps and tracking scripts stay blocked until someone agrees. Everything runs on your own server.

**What it does**

* **Cookie banner** – accessible, server-rendered dialog in four layouts (bar, card, modal, corner) with your own texts and colors. It only shows categories your site really uses and can offer a choice per service
* **Website scanner** – searches your content (including Divi modules and Theme Builder layouts) and the rendered home page for external services and suggests what to enable
* **Content blocker** – replaces YouTube, Vimeo, Google Maps, OpenStreetMap, Spotify, SoundCloud, Meta and X/Twitter embeds with a placeholder and a “Load content” button
* **Script blocker** – holds back tracking scripts such as the Meta Pixel until consent is given. External stylesheets (e.g. Google Fonts) can be blocked too
* **Google Consent Mode v2** – regional defaults: denied until consent in the EEA, the UK and Switzerland, granted elsewhere
* **Consent log** – records every decision with an anonymous ID and no IP address, with CSV export
* **Service declaration** – provider, purpose, privacy link and cookie list per service, in the banner and as a table via `[skit_consent_services]`
* **Custom services** – add any third-party service in the settings, no code needed
* **Divi** – native Divi 5 module for the consent settings button. Divi’s own map module is blocked as well
* **Withdrawing consent** – floating button, footer link or `[skit_consent_preferences]`

**Lean by design**

* One small CSS file and one small JavaScript file, no framework
* Works with any theme and with page caches
* English and German included

**Good to know**

* Skit Consent is not a Google-certified CMP. If you show ads through AdSense, Ad Manager or AdMob in the EEA, the UK or Switzerland, Google requires a certified one
* The plugin gives you the technical tools. Which services need consent on your site is a legal question it cannot answer for you

== External services ==

The plugin itself sends no data to third parties. If you enter a Google Tag Manager or GA4 ID in the settings, your pages load the respective script from googletagmanager.com, using Consent Mode v2 with the defaults described above. This is off until you enter an ID. [Google Terms](https://policies.google.com/terms), [Google Privacy Policy](https://policies.google.com/privacy).

== Skit Consent Pro ==

The free version covers everything you need to collect consent. [Skit Consent Pro](https://shop.diviskit.com/item/skit-consent/) takes over the ongoing work: a weekly scan with email alerts, opt-in statistics, 30+ service templates, a cookie policy generator, banner A/B tests and regional banner display. Your settings and the consent log are kept when you upgrade.

== Installation ==

1. Upload the plugin ZIP under *Plugins → Add New → Upload Plugin* and activate it.
2. Open *Skit Consent → Getting started* (with Diviskit installed: *Diviskit → Consent*).
3. Follow the steps: legal pages, tracking (optional), blocker, services, appearance, test.

== Frequently Asked Questions ==

= Do I need an account or a license key? =

No. The free version works without either, and there is no page view limit.

= Is the free version enough as a consent manager? =

Yes. It asks, blocks, logs and lets visitors change their choice. Pro only takes over ongoing work such as the weekly scan. The exception: ads through AdSense, Ad Manager or AdMob need a Google-certified CMP, which neither edition is.

= Does Google load before consent? =

If you enter a GTM or GA4 ID in the settings, the Google tag loads with everything “denied” (Consent Mode “advanced”). To contact Google only after consent, leave the fields empty, keep your own Google code and enable the “Google Analytics” or “Google Tag Manager” service.

= Does it work with caching plugins? =

Yes. The server always delivers the blocked version, and the visitor’s browser unlocks content after consent.

= Is my site GDPR compliant with this plugin? =

No plugin can guarantee that. Skit Consent handles the technical part: asking, blocking, logging and withdrawing. Have the legal part checked if you are unsure.

= How do I block the Divi map module? =

Enable the “Google Maps” service. Since 1.9.0 this covers iframes, scripts that load the Maps API and Divi’s map modules.

== Changelog ==

= 1.9.2 =
* Fixed: the “Functional” category is no longer pre-selected. Visitors who open “Customize” and save now allow only what they switched on themselves
* Fixed: “Always allow YouTube” allows only this service, not all services of the category
* Fixed: the standard codes of Meta Pixel and Google Tag Manager are blocked as well when the service is enabled, and the scanner finds them
* Recommended: raise the consent version by 1 after the update so that visitors decide again

= 1.9.1 =
* Changed: safer output of the colour settings and other code cleanup for wordpress.org. Nothing changes on your website

= 1.9.0 =
* New: English user interface. German is included as a translation and unchanged
* New: the “Google Maps” service also blocks Divi’s map and fullwidth map modules, including maps that load on scroll
* New: the “Google Maps” service blocks scripts that load the Maps API. Maps by other plugins stay empty until the visitor agrees
* New: the scanner detects Divi map modules
* Changed: texts that were never saved follow the site language. A site set to English that relied on the German defaults now shows English

= 1.8.1 =
* New: free version as a direct download from diviskit.com with updates in the WordPress dashboard

= 1.8.0 =
* New: service status “Without consent” for cookieless services
* New: the banner lists the plugin’s own consent storage under “Necessary”
