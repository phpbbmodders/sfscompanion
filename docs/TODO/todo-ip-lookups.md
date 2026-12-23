# IP lookups: remaining work

The lookup service (`core/lookup.php`), its ACP settings page and the ACP lookup page are built. What's left of merging [phpbbmodders/whois](https://github.com/phpbbmodders/whois) and Peculiar_Investor's **MCP Post details enhanced** into SFS Companion:

## Who is online overlay

- Replace the Whois link on the Who is online page (`core.viewonline_modify_user_row`) with a Companion route keyed by session id, never a raw IP, showing the same lookups in an in-page overlay. Admins only.
- Optional Google map of the location, off by default (sends the coordinates to Google), with its own privacy line.
- Archive phpbbmodders/whois once this ships, pointing its README at SFS Companion.

## MCP post details panel

- A lookup panel under the post text in the MCP post details (`mcp_post_text_after`), loaded after the page from a Companion route keyed by post id, with a plain link when JavaScript is off.
- Replace the MCP IP link through `core.mcp_post_template_data`. The "other users from this IP" links have no event and stay as they are.
- New per-forum permission (`m_ip_lookup`, local and global like `m_info`), granted to the Standard and Full moderator roles and the Full admin role. The panel needs `m_info` in the forum plus `a_` or the new permission.
- Stop Forum Spam email lookup, off by default (sends the poster's email address). Send the plain address: the hashed-email lookup has been reported to give false "not listed" answers.
- A migration that copies MCP Post details enhanced's settings when present: the ip-api.com pro key, its on/off switches, and its cache time (hours, converted to minutes).
- README section "Coming from MCP Post details enhanced".
- Check whether the ACP user overview's IP link can be pointed at the lookup page without a core change; if not, document the missing event under `docs/events/`.
- Optional: the same panel on report details.
