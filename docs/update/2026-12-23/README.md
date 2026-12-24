# SFS Companion update screenshots — 12/23/2026

SFS Companion 1.2.0-dev with Stop Forum Spam 1.7.0-dev on phpBB 3.3.20 with prosilver. The lookups are real answers for 8.8.8.8 (Google's public DNS address); the board uses example fixture data.

The IP links on the Spam blocks, SFS errors and Scan users pages now open one lookup page: Whois summary and full record, host name, location, Tor exit check, Stop Forum Spam and, with an ipapi.is key, a VPN check. Each service can be switched off under **IP lookups**.

[<img src="sfscompanion-acp-lookup.png" width="640" height="450" alt="The IP lookup page for 8.8.8.8 with the Whois summary, location, Tor, VPN and Stop Forum Spam results" />](sfscompanion-acp-lookup.png)

The Whois links on the Who is online page open the same lookup in an overlay on the page, for admins only.

[<img src="sfscompanion-viewonline-lookup.png" width="640" height="450" alt="The Who is online page dimmed behind an overlay showing the IP lookup for 8.8.8.8" />](sfscompanion-viewonline-lookup.png)

In the MCP, a post's details, report and approval pages show the lookup under the post text for moderators with the new **Can use the IP lookup** permission. It loads after the page.

[<img src="sfscompanion-mcp-lookup.png" width="640" height="336" alt="A post in the MCP with the IP lookup for 8.8.8.8 under the post text" />](sfscompanion-mcp-lookup.png)
