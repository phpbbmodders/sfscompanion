# SFS Companion screenshots

Screenshots of SFS Companion 1.2.0-dev with Stop Forum Spam 1.7.0-dev on phpBB 3.3.20 with the prosilver style. The log entries and honeypot trips are examples. Click an image for the full size.

## Spam blocks

ACP » Extensions » SFS Companion » Spam blocks lists the registrations and posts that Stop Forum Spam blocked, with sorting, IP search and delete.

<a href="sfscompanion-acp-blocks.png"><img src="sfscompanion-acp-blocks.png" alt="The Spam blocks log in the ACP with four blocked registrations, each with username, IP and email" width="640" height="450"></a>

## SFS errors

ACP » Extensions » SFS Companion » SFS errors lists the times the Stop Forum Spam service could not be reached.

<a href="sfscompanion-acp-errors.png"><img src="sfscompanion-acp-errors.png" alt="The SFS errors log in the ACP with two Stop Forum Spam was down entries" width="640" height="450"></a>

## Settings

ACP » Extensions » SFS Companion » Settings sets how many days log entries are kept.

<a href="sfscompanion-acp-settings.png"><img src="sfscompanion-acp-settings.png" alt="The SFS Companion settings page with Prune log entries after set to 30 days" width="640" height="450"></a>

## Honeypot

ACP » Extensions » SFS Companion » Honeypot has the hidden-field and minimum-time checks for registrations, the login form, posts and private messages, the automatic IP bans and a button that deletes them.

<a href="sfscompanion-acp-honeypot.png"><img src="sfscompanion-acp-honeypot.png" alt="The Honeypot settings page with the honeypot checks, Automatic IP bans and Delete automatic bans sections" width="640" height="571"></a>

## Login form check

**Check the login form** (highlighted) puts the hidden fields on the login page. Only the hidden fields are checked there, not the minimum time, since password managers often send the login form at once. A trip refuses the login without restricting the account named.

<a href="sfscompanion-acp-honeypot-login.png"><img src="sfscompanion-acp-honeypot-login.png" alt="The Honeypot settings with Check the login form highlighted and set to Yes, with its explanation" width="640" height="255"></a>

## Honeypot trips

ACP » Extensions » SFS Companion » Honeypot trips lists every trip with the form, the check that tripped and how fast the form was sent. **Report** sends a trip to Stop Forum Spam after you confirm it. A login trip records the username that was tried, but no account or email address, so it can't be reported.

<a href="sfscompanion-acp-honeypot-trips.png"><img src="sfscompanion-acp-honeypot-trips.png" alt="The Honeypot trips log with five trips: a login trip for jane_example, one registration already reported and IP banned, and Report buttons on the others" width="640" height="450"></a>

## Private messages from restricted members

Members the honeypot moved into the restricted group can only send private messages to staff: founders, administrators and moderators, or a group made up only of staff. A message to anyone else is refused with this reason.

<a href="sfscompanion-pm-staff-only.png"><img src="sfscompanion-pm-staff-only.png" alt="The Compose message page with regular_member as the recipient and the error: Your account can only send private messages to the board's administrators and moderators" width="640" height="414"></a>

## IP lookups

ACP » Extensions » SFS Companion » IP lookups switches each lookup service on or off, takes the optional ip-api.com and ipapi.is keys, turns the MCP email check, the Who is online overlay and the embedded map on or off, and sets how long answers are cached. The privacy box names every service an address is sent to.

<a href="sfscompanion-acp-lookups.png"><img src="sfscompanion-acp-lookups.png" alt="The IP lookups settings page with the Privacy box, a Yes/No switch for each service, two API key fields, the Moderator Control Panel email check, the Who is online overlay and map switches, and the cache times" width="640" height="688"></a>

## IP lookup page

The IP links on the Spam blocks, SFS errors and Scan users pages open every lookup for that address, here Google's public DNS server 8.8.8.8, followed by the full Whois record.

<a href="sfscompanion-acp-lookup.png"><img src="sfscompanion-acp-lookup.png" alt="The IP lookup page for 8.8.8.8 showing AS15169, network 8.8.8.0/24, Google LLC, the abuse contact, host name dns.google, location Ashburn, Virginia, the connection flagged as a proxy and hosting, not a Tor exit, VPN check turned off, not listed at Stop Forum Spam, and the start of the ARIN Whois record" width="640" height="450"></a>

## Who is online lookup

On the Who is online page, the Whois link next to a visitor's IP address opens the same lookup on top of the page (admins only). The overlay can be turned off under IP lookups, and the link then opens phpBB's popup window as before.

<a href="sfscompanion-viewonline-lookup.png"><img src="sfscompanion-viewonline-lookup.png" alt="The Who is online page dimmed behind an overlay showing the IP lookup for 8.8.8.8, with the summary rows, a link to view the location on a map and the start of the ARIN Whois record" width="640" height="450"></a>

## MCP lookup panel

In the MCP, a post's details, report and approval pages show the IP lookup under the post text for moderators with **Can use the IP lookup**. The panel loads after the page, and the Whois record opens when clicked.

<a href="sfscompanion-mcp-lookup.png"><img src="sfscompanion-mcp-lookup.png" alt="A post in the MCP with the IP lookup for 8.8.8.8 under the post text: the summary rows, Stop Forum Spam results, a map link and the closed Whois record" width="640" height="336"></a>

## Profile lookup link

On a member's profile, administrators and moderators with the *Can check users via SFS database* permission get a Check via StopForumSpam button (highlighted).

<a href="sfscompanion-profile-link.png"><img src="sfscompanion-profile-link.png" alt="A member profile with a highlighted search button next to the username" width="640" height="53"></a>
