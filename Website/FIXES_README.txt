DIBIAA HUB - WEBSITE UPDATE

DEPLOYMENT
1. Back up the current website files and database.
2. Copy the contents of this htdocs folder into the hosting htdocs directory.
3. Keep your existing private includes/config.local.php file on the server.
4. If it does not exist, copy includes/config.local.example.php to
   includes/config.local.php and enter the current database, Discord OAuth,
   bot API URL and matching API key values there. These private values override
   the compatibility defaults used by the existing installation.
5. The Settings page does not send database host/name, service addresses,
   passwords or API keys to the browser. Keep config.local.php private.
6. Because the previous supplied website archive included live credentials,
   rotate the database password, Discord application client secret and API key.
   Update the private website config and Render environment with the new values.
7. The profile preferences table is created automatically when Settings loads.
   Existing ticket, panel and transcript tables are not reset by this update.

CHANGES
- Ticket close reads metadata from the welcome message attached to its button and
  carries that message reference through confirmation/reason forms. It falls back
  to the latest 1,000 channel messages. New metadata is compressed; old records load.
- Settings now offer a dashboard nickname and light/dark theme.
- Database and bot service addresses and credentials are no longer shown in
  the browser-facing Settings page.
- Discord branding, server actions, panel filters and transcript labels/actions
  have responsive icon layouts and improved dropdown positioning.
- Existing panel and ticket records remain in the database.
