## Changelog

5.2.2 - 2026-12-07
- Escaped the website name in Microsoft Teams scheduled report messages, and the alert, metric and report names in Microsoft Teams alert messages

5.2.1 - 2026-11-23
- Updated translations

5.2.0 - 2026-07-20
- Encrypted Microsoft Teams system settings and added a migration for existing plaintext values.
- Added code to harden the URL check for Microsoft Teams

5.1.0 - 2025-05-25
- Replaced inline Microsoft Teams report expiry note with emails notices for client secret expiry.

5.0.6 - 2025-04-27
- Added code to harden the URL check for Microsoft Teams

5.0.5 - 2026-03-30
- Fixed exception when module, action and idsite is not defined when setting js variables

5.0.4 - 2026-03-30
- Added code to add notification if using deprecated Microsoft Teams webhook URL and also send an email via migration

5.0.3 - 2026-03-26
- Added code to ensure workflow webhook URL works as expected, as webhook URL is deprecated

5.0.2 - 2026-02-16
- Added code to disallow I/P as host in Microsoft Teams webhook URL

5.0.1 - 2026-01-09
- New release for plugin to show up correctly on marketplace

5.0.0 - 2026-01-05
- Initial release to send scheduled reports and Custom Alerts to a Microsoft Teams channel 
