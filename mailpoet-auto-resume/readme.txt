=== MailPoet Auto-Resume ===
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0-or-later

Resume MailPoet sending automatically after it was paused by a sending error.

== Description ==
When MailPoet pauses sending after an error (for example when the SMTP provider's daily limit is reached), this plugin resumes it after the time you choose (1–48 hours). It checks every hour with WP-Cron.

Tools → MailPoet Auto-Resume:
* on/off switch and "resume after" hours,
* current status (running/paused, error, planned resume time),
* "Save and resume sending now" button,
* history of the last 20 resumes.

Tip: set MailPoet → Settings → Send With → sending frequency below your provider's daily limit (e.g. 4 emails every 30 minutes for 200 a day), so sending rarely pauses at all.

== Changelog ==
= 1.0.0 =
* First release (moved out of the HT Neon plugin).
