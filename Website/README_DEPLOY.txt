DIBIAA HUB WEBSITE DEPLOYMENT

1. Back up the current website files and database before replacing anything.
2. Upload the CONTENTS of this website folder to InfinityFree htdocs.
3. Copy includes/config.local.example.php to includes/config.local.php.
4. Fill DB_HOST, DB_NAME, DB_USER, DB_PASS from InfinityFree > MySQL Databases.
5. Fill Discord Client ID/Secret and Redirect URI. Redirect URI must exactly be:
   https://dibiaa.free.nf/discord-callback.php
6. Set BOT_API_URL to https://dibiaa-bot.onrender.com.
7. Generate one new long random API key. Set API_KEY and BOT_API_KEY to that value
   in config.local.php, and set API_KEY to the same value in Render.
   For Discord login, keep DISCORD_CLIENT_ID, DISCORD_CLIENT_SECRET and
   DISCORD_REDIRECT_URI identical between config.local.php and Render. The redirect
   URI must also exactly match the Discord Developer Portal entry.
8. Existing database: if database-upgrade.sql has never been imported, back up and import it first.
   Then import database-tenant-upgrade.sql once. This adds owner isolation fields and removes
   Tasks and Meetings tables/data. Do not re-import database-upgrade.sql if already applied.
   Brand-new database: import database.sql only; it already contains tenant columns and retired modules are absent.
9. Keep includes/config.local.php private. It is excluded from the ZIP and Git.
10. Turn PHP Display Errors OFF after troubleshooting.

RENDER BOT
1. Upload the bot folder to GitHub, excluding .env.
2. Set Render Root Directory to the bot project folder if needed.
3. Build command: npm install
4. Start command: npm start
5. Add all variables from .env.example in Render > Environment.
6. Enable Server Members Intent and Message Content Intent in Discord Developer Portal.
7. Make sure the bot has View Channels, Send Messages, Read Message History,
   Manage Channels, Attach Files and Embed Links in each managed server.
8. Redeploy Render after changing environment variables.

FEATURES
- Workspace records are scoped by Discord account owner and the selected Discord server.
- Tasks & Deadlines and Meetings are retired. Birthday/congratulations messages use the separate MySQL scheduler tables introduced by this build.
- Staff & Teams fetches Discord roles and live member membership from the bot API.
- Activity Logs pulls recent bot events from Render and saves them in MySQL.
- Ticket Manager pulls ticket channels and up to 1,000 recent messages per ticket
  when Sync Discord Tickets is clicked. Attachment metadata and URLs are saved. Closing a ticket
  snapshots its messages before deleting the Discord ticket channel.
- Excel export downloads an Excel-readable .xls workbook with ticket and message data. Reports lets you choose a panel; the all-panel export includes a combined worksheet with a leftmost serial number plus separate Discord Ticket ID (per-panel sequence), DIB-TKT Ticket Number, and actual Discord channel name, as well as panel-specific ticket and conversation worksheets.
- Bulk exports refresh ticket channel slugs and per-panel ticket numbers from Discord before reading the MySQL rows. The database remains the source for panel, form, user, message, and ticket data.
- Existing closed-ticket channel names can be recovered from the saved `.txt` transcript when **Sync from Discord** is run after deploying the paired bot update. New ticket columns are added automatically when the Transcripts page is opened; `database-transcripts-upgrade.sql` also includes them.
- Individual PDF and Excel transcript exports are available from the Tickets page.
- Integrations can send new-ticket and ticket-status events to Google Sheets through an Apps Script web app, or to a custom HTTPS webhook. Google Sheets traffic uses the Render bot relay; deploy the updated website and bot together, set BOT_API_URL to the Render service base URL, and keep website BOT_API_KEY equal to Render API_KEY. Integration settings stay in MySQL.
- For Google Sheets, deploy the Apps Script as a Web app (execute as you, access for anyone), save SPREADSHEET_ID and SHARED_SECRET in Script Properties, and use its deployed URL ending in /exec. If a test still reports that script.google.com cannot be resolved, upload this website build and redeploy the Render bot so the relay is active; keep your private config.local.php and database.
- Apps Script must read `properties.getProperty('SPREADSHEET_ID')` and `properties.getProperty('SHARED_SECRET')`; the actual Sheet ID and shared secret are values in Project Settings → Script Properties. The integration editor now shows relay errors returned by Render/Apps Script.
- Analytics filters ticket data by server, panel, status, and date range, and exports the matching tickets. The panel comparison query is compatible with MySQL strict grouping rules.
- Group Messages saves text, optional uploaded images, channel/DM targets, schedules and delivery logs in MySQL. It supports channel posts or a DM to a selected member; scheduled birthday and congratulations messages can also include an image.
- Message Automations stores rules in MySQL and syncs them to the Render bot when that page opens. It supports one-time date/time triggers, ticket created/claimed/closed events, member joins and role additions, with channel or member delivery. Enable Server Members Intent in Discord Developer Portal and keep Render online. Open the page after a bot redeploy to sync again.
- Google Sheets uses the authenticated Render relay. In Apps Script, call `getProperty('SPREADSHEET_ID')` and `getProperty('SHARED_SECRET')`; put the actual Sheet ID and shared secret in Script Properties as the values. The deployed URL must end in `/exec`; set BOT_API_URL to the Render service base URL and match website BOT_API_KEY to Render API_KEY. A Render 502 can mean the bot cannot reach Google over outbound HTTPS/DNS or the Apps Script deployment rejected the request.
- Ticket panel appearance and per-ticket welcome message appearance use separate colours and image URLs.
- Live Logs refreshes every 20 seconds while the page remains open.
- Tasks & Deadlines and Meetings have been retired. Birthday schedules are part of Group Messages and are stored separately in MySQL.

HOSTING LIMITATION
InfinityFree can challenge or block automated server-to-server requests. The website
 therefore pulls ticket transcripts, roles, members and bot events from Render when
the relevant page is opened/refreshed. This is near-live on demand, not a guaranteed
always-on push connection. For continuous event ingestion, use a PHP host that permits
server-to-server API traffic or a shared database/API service.
Scheduled-message records remain in MySQL. The bot keeps a synchronized worker cache so it does not need to poll InfinityFree. After a bot restart or redeploy, open Group Messages once to sync the saved schedules again. For schedule delivery while the service restarts or redeploys, attach a Render persistent disk and set `SCHEDULE_STORE_PATH=/var/data/scheduled-messages.json`; the bot must also stay online at each scheduled time. If the Render free service sleeps, use an always-on worker plan for unattended sends.
