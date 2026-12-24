# SFS Companion

[![Tests](https://github.com/phpbbmodders/sfscompanion/actions/workflows/tests.yml/badge.svg)](https://github.com/phpbbmodders/sfscompanion/actions/workflows/tests.yml) [![Lint](https://github.com/phpbbmodders/sfscompanion/actions/workflows/lint.yml/badge.svg)](https://github.com/phpbbmodders/sfscompanion/actions/workflows/lint.yml)

Companion tools for the Stop Forum Spam extension: browse what it blocked, look up or remove suspected spammers, and catch bots with a honeypot.

## Features

- **Spam blocks / SFS errors** — two ACP log pages, filtered from phpBB's own log table down to just what `phpbbmodders/stopforumspam` has logged, with sort, IP search, delete, and an auto-prune cron job
- **Scan users** — lists recently-registered users and checks each one against StopForumSpam inline, with a one-click report-and-remove action
- **Check SFS** — a manual lookup link on member profiles and in the ACP user overview (gated by a dedicated `m_chk_sfs` permission, so it can be delegated to moderators without full admin rights)
- **Honeypot** — hidden fields real users never see, plus a minimum time between showing a form and submitting it, on registration, login, posting and private messages. Registrations and logins that trip a check are rejected; the login form checks only the hidden fields, since password managers often submit it instantly. On posts and PMs the account is quietly moved into a hidden group that can't post or reply and can send PMs only to staff (administrators and moderators, by name or as a group of only staff), and staff are notified if it already had enough posts to look established. The honeypot can be turned off entirely, or per form. Administrators and moderators are never restricted or banned; their trips are still logged.
- **Honeypot trips** — an ACP log of every trip with the username, email, IP, browser, which check tripped and how fast the form was sent, plus the subject and an excerpt for posts and PMs. A **Report** button sends a trip to Stop Forum Spam after you confirm it; trips are deleted automatically after 30 days by default.
- **Automatic IP bans** — after a set number of trips (3 within 24 hours by default) from the same IP, or optionally the same IP and email, or the same IP, email or username, the IP is banned for 30 days (adjustable, or permanent). By default only hidden-field trips count. The bans carry the admin-side reason `SFS Companion honeypot auto-ban` and show the visitor no reason, and one button in the ACP deletes all of them while leaving other bans alone.
- **IP lookups** — the IP links on the Spam blocks, SFS errors and Scan users pages, the Whois links on the Who is online page (in an in-page overlay, admins only) and the post IP link in the MCP open one page with the address's Whois summary (autonomous system, network, organisation, abuse contact) and full record, host name, location, Tor exit check, Stop Forum Spam listing and, with an ipapi.is key, VPN check. The MCP post details, report details and approval pages also show the lookups under the post text, loaded after the page, for moderators with the new **Can use the IP lookup** permission; that panel can also check the poster's email address at Stop Forum Spam. Each service can be switched off, answers are cached for an adjustable time, and private addresses are never sent anywhere.

## Screenshots

<a href="docs/images/screenshots/sfscompanion-acp-honeypot-trips.png"><img src="docs/images/screenshots/sfscompanion-acp-honeypot-trips.png" alt="The Honeypot trips log in the ACP" width="640" height="450"></a>

<a href="docs/images/screenshots/sfscompanion-acp-blocks.png"><img src="docs/images/screenshots/sfscompanion-acp-blocks.png" alt="The Spam blocks log in the ACP" width="640" height="450"></a>

<a href="docs/images/screenshots/sfscompanion-acp-lookup.png"><img src="docs/images/screenshots/sfscompanion-acp-lookup.png" alt="The IP lookup page for 8.8.8.8 with the Whois summary, location, Tor, VPN and Stop Forum Spam results" width="640" height="450"></a>

<a href="docs/images/screenshots/sfscompanion-viewonline-lookup.png"><img src="docs/images/screenshots/sfscompanion-viewonline-lookup.png" alt="The IP lookup for 8.8.8.8 open in an overlay on the Who is online page" width="640" height="450"></a>

<a href="docs/images/screenshots/sfscompanion-mcp-lookup.png"><img src="docs/images/screenshots/sfscompanion-mcp-lookup.png" alt="A post in the MCP with the IP lookup for 8.8.8.8 under the post text" width="640" height="336"></a>

<a href="docs/images/screenshots/sfscompanion-acp-honeypot.png"><img src="docs/images/screenshots/sfscompanion-acp-honeypot.png" alt="The Honeypot settings page in the ACP" width="640" height="571"></a>

<a href="docs/images/screenshots/sfscompanion-profile-link.png"><img src="docs/images/screenshots/sfscompanion-profile-link.png" alt="The Stop Forum Spam lookup button on a member's profile, highlighted" width="640" height="53"></a>

More, with captions: [all screenshots](docs/images/screenshots/README.md).

## Requirements

- phpBB 3.3.20 or later
- PHP 8.1 or later
- [phpbbmodders/stopforumspam](https://github.com/phpbbmodders/stopforumspam) installed and enabled. This extension won't enable without it.

## Installation

1. Copy the extension to `/ext/phpbbmodders/sfscompanion`
2. In the Administration Control Panel, go to **Customise → Manage extensions**
3. Enable the **SFS Companion** extension (`phpbbmodders/stopforumspam` must already be enabled)
4. Set the log prune interval under **ACP → Extensions → SFS Companion → Settings**, the honeypot options under **Honeypot**, and which lookups run under **IP lookups**

### Coming from phpbbmodders/honeypot

The honeypot is now part of SFS Companion. Disable and delete the data of the old **Honeypot** extension, delete `/ext/phpbbmodders/honeypot`, then install or update SFS Companion. Its old log entries and restricted group are not carried over.

### Coming from phpbbmodders/whois

The Who is online lookup is also part of SFS Companion. [phpbbmodders/whois](https://github.com/phpbbmodders/whois) stays available on its own for boards that only want the Whois lookup. To switch to SFS Companion, disable and delete the data of the **Whois Lookup** extension, then delete `/ext/phpbbmodders/whois`; both replace the same Whois link, so don't keep them enabled together. Its settings are not carried over: set them again under **IP lookups**.

### Coming from MCP Post details enhanced

The MCP lookup panel replaces Peculiar_Investor's **MCP Post details enhanced** (`claudeai/mcpipinfo`). Update SFS Companion first: its migration copies that extension's settings when they are still in the database (its ip-api.com key, its location and Stop Forum Spam switches, its email check and its cache time, hours turned into minutes). Then disable **MCP Post details enhanced**, delete its data, and delete `/ext/claudeai/mcpipinfo`. If you deleted its data before updating, set the options again under **IP lookups**.

The panel needs **Can view post details** in the forum, as before, plus the new **Can use the IP lookup** permission (or any admin permission). The Standard and Full Moderator roles get it; give it to custom moderator roles under **ACP → Permissions** if they should see the panel.

## Privacy

The IP lookups send the address being looked up to outside services, only when staff open it (or, in the MCP, open a post), and only for the services switched on under **ACP → Extensions → SFS Companion → IP lookups**:

| Lookup | Sent to | On by default |
|--------|---------|---------------|
| Whois | IANA and the regional registry that owns the address (ARIN, RIPE NCC, APNIC, LACNIC or AFRINIC) | Yes |
| Host name | The server's own DNS resolver | Yes |
| Location | [ip-api.com](https://ip-api.com/docs/legal), over plain HTTP unless a paid key is set | Yes |
| Tor exit check | Nothing: the [Tor Project](https://www.torproject.org/about/privacy_policy/)'s public exit list is downloaded and checked locally | Yes |
| Stop Forum Spam | [Stop Forum Spam](https://www.stopforumspam.com/privacy), through the Stop Forum Spam extension | Yes |
| Stop Forum Spam email check (MCP only) | [Stop Forum Spam](https://www.stopforumspam.com/privacy), the poster's email address; it isn't shown to moderators | No |
| VPN check | [ipapi.is](https://ipapi.is/privacy.html); needs a key | No |
| Embedded map on the Who is online lookup | Google, from the viewing admin's browser (the location's coordinates) | No |

Private and reserved addresses are never sent. The Who is online lookup also shows a plain link to the location on Google Maps; nothing goes to Google unless it is clicked. Answers are kept only in the board's cache, under hashed names, for the cache time set on the same page (0 keeps nothing); lookups are not logged. Mention the services you keep on in your board's privacy policy.

## Upgrading from rmcgirr83/stopforumspam

Stop Forum Spam is now installed as `phpbbmodders/stopforumspam`. Upgrade in this order, or the board can fail to load while SFS Companion points at a disabled extension:

1. Disable **SFS Companion**
2. Disable the old **Stop Forum Spam** (do **not** delete its data)
3. Upload the new Stop Forum Spam to `/ext/phpbbmodders/stopforumspam` and this version of SFS Companion to `/ext/phpbbmodders/sfscompanion`
4. Enable **Stop Forum Spam**, then **SFS Companion**
5. Delete the `/ext/rmcgirr83/stopforumspam` folder and purge the board cache

## TODO

Ideas not yet built, practical and speculative alike: [`docs/TODO.md`](docs/TODO.md).

## Contributing

Contributions are welcome!

- **Bug reports**: [Open an issue](https://github.com/phpbbmodders/sfscompanion/issues).
- **Everything else** (questions, feature requests, ideas, general discussion): [Use Discussions](https://github.com/orgs/phpbbmodders/discussions), or the [community forum](https://www.phpbbmodders.com/community/).
- Pull requests are welcome for bug fixes or discussed features.

## Acknowledgments

- Built from two original extensions by Sheer: [phpbb3.1-3.2-Stop_Spam_Register](https://github.com/AlexSheer/phpbb3.1-3.2-Stop_Spam_Register) (the log-viewer piece) and [phpbb3.2-Stopforumspam](https://github.com/AlexSheer/phpbb3.2-Stopforumspam) (the scanner/finder piece), reworked to delegate all StopForumSpam API calls to [phpbbmodders/stopforumspam](https://github.com/phpbbmodders/stopforumspam)'s own service instead of duplicating that logic.
- The honeypot comes from the separate [phpbbmodders/honeypot](https://github.com/phpbbmodders/honeypot) extension, now merged in.
- The IP lookups come from [phpbbmodders/whois](https://github.com/phpbbmodders/whois), based on the [Your own Whois function](https://phpbb3bbcodes.com/snippet-your-own-whois-function-t3112) snippet by SpIdErPiGgY and used with their permission, and from the **MCP Post details enhanced** extension by Peculiar_Investor (rate-limit handling, Stop Forum Spam blacklist detection and hashed cache names), merged in with their permission.
- Code review, bug fixes, and documentation assisted by [Claude](https://www.anthropic.com/claude).

## License

This extension is licensed under the **GNU General Public License v2.0**.

See [license.txt](license.txt) for more information.
