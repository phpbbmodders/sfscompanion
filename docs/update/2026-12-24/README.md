# SFS Companion update screenshots — 12/24/2026

SFS Companion 1.2.0-dev with Stop Forum Spam 1.7.0-dev on phpBB 3.3.20 with prosilver. The board uses example fixture data, and the honeypot trips are examples.

The honeypot now covers the login form too. **Check the login form** is on by default. Only the hidden fields are checked on login, not the minimum time, since password managers often send the login form at once. A trip refuses the login, and the account named isn't restricted.

[<img src="sfscompanion-acp-honeypot-login.png" width="640" height="255" alt="The Honeypot settings with Check the login form highlighted and set to Yes, with its explanation" />](sfscompanion-acp-honeypot-login.png)

Login trips are listed with the other trips. They record the username that was tried, but no account or email address.

[<img src="sfscompanion-acp-honeypot-trips.png" width="640" height="450" alt="The Honeypot trips log with a login trip for jane_example at the top, above registration, post and private message trips" />](sfscompanion-acp-honeypot-trips.png)

Members the honeypot restricted can now only send private messages to staff: founders, administrators and moderators, or a group made up only of staff. A message to anyone else is refused with the reason.

[<img src="sfscompanion-pm-staff-only.png" width="640" height="414" alt="The Compose message page with regular_member as the recipient and the error: Your account can only send private messages to the board's administrators and moderators" />](sfscompanion-pm-staff-only.png)
