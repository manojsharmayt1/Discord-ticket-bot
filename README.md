# Dibiaa Hub

Dibiaa Hub contains two parts: a Discord ticket bot and a PHP website/dashboard.

## GitHub Repository Structure

Recommended structure after extracting the ZIP files:

```text
Dibiaa-Hub/
├── README.md
├── .gitignore
├── ticket-bot/
│   ├── package.json
│   ├── index.js
│   ├── src/
│   └── ...
└── website/
    ├── index.php
    ├── assets/
    ├── includes/
    └── ...
```

You can upload `ticket-bot.zip` and `website.zip` as archives, but extracting them into the folders above is recommended. Render cannot deploy directly from a ZIP archive as its application root.

## 1. Discord Ticket Bot

**Hosting:** Render

Suggested Render configuration:

| Setting | Value |
|---|---|
| Runtime | Node |
| Root Directory | `ticket-bot` |
| Build Command | `npm install` |
| Start Command | `npm start` |

Check that `package.json` contains a valid `start` script. If the package uses a different entry point or command, follow the package's instructions.

## 2. Website

**Hosting:** InfinityFree

1. Extract `website.zip`.
2. Open the extracted folder.
3. Upload the files and folders inside it to `htdocs`.
4. Preserve the folder structure.
5. Configure the MySQL connection using a private configuration file.
6. Import the SQL file included in the package, if provided.

Upload the contents of the website folder, not an extra outer folder, if the site should open at your main domain.

## Environment Variables

Add the variables required by the bot in **Render → Web Service → Environment**.

| Variable | Description |
|---|---|
| `DISCORD_TOKEN` | Discord bot token |
| `API_KEY` | Private API/shared secret, if used by the code |
| `WEBSITE_API_URL` | Website API endpoint |
| `DISCORD_CLIENT_ID` | Discord application client ID |
| `DISCORD_CLIENT_SECRET` | Discord OAuth2 client secret |
| `DISCORD_REDIRECT_URI` | Exact OAuth2 callback URL |
| `PUBLIC_BASE_URL` | Public Render service URL |

Render automatically provides `PORT` to a web service. Your Node.js server should use `process.env.PORT`, for example:

```js
const PORT = process.env.PORT || 3000;

app.listen(PORT, "0.0.0.0", () => {
  console.log(`Server running on port ${PORT}`);
});
```

You normally do not need to add `PORT` manually in Render.

### Example `.env.example`

Use placeholders only:

```env
DISCORD_TOKEN=YOUR_DISCORD_BOT_TOKEN
API_KEY=YOUR_PRIVATE_API_KEY
WEBSITE_API_URL=https://YOUR-WEBSITE-DOMAIN/api
DISCORD_CLIENT_ID=YOUR_DISCORD_CLIENT_ID
DISCORD_CLIENT_SECRET=YOUR_DISCORD_CLIENT_SECRET
DISCORD_REDIRECT_URI=https://YOUR-RENDER-SERVICE/YOUR-OAUTH-CALLBACK
PUBLIC_BASE_URL=https://YOUR-RENDER-SERVICE
```

Replace these example values with the values and routes used by the actual source code. The callback route must exist in the deployed application. Register the exact same redirect URI in Discord Developer Portal under OAuth2 Redirects.

## Discord OAuth2 Setup

1. Open Discord Developer Portal and select your application.
2. Open **OAuth2**.
3. Add the exact callback URL used by your deployed application under **Redirects**.
4. Set the same URL as `DISCORD_REDIRECT_URI` in Render.
5. Confirm that the website and bot use matching API/shared-secret settings.
6. Test the complete login flow. Do not assume OAuth is working until it succeeds.

## Database Setup

1. Create a MySQL database in your hosting control panel.
2. Import the SQL file supplied with the website package, if available.
3. Configure the database host, name, username, and password in a private configuration file.
4. Test the website's database connection.

The exact SQL filename and database schema depend on the files in the website package.

## Security

Never upload live secrets to GitHub. Keep these private:

- `.env` and `.env.local`
- `config.local.php` or any file containing live credentials
- Discord bot token and OAuth client secret
- API keys and shared secrets
- Database passwords
- Backups containing credentials

Commit an `.env.example` containing placeholders instead. Add private files to `.gitignore`. If a secret was ever pushed to a public repository, rotate or revoke it. Deleting the file alone does not make the exposed secret safe.

## Deployment Checklist

### Render

- [ ] Extract bot files into `ticket-bot/`.
- [ ] Confirm `package.json` and its start script.
- [ ] Set Root Directory to `ticket-bot`.
- [ ] Set build and start commands.
- [ ] Add required environment variables.
- [ ] Deploy and review logs.
- [ ] Test a real endpoint that exists in the bot application.

### InfinityFree

- [ ] Extract website files.
- [ ] Upload the website contents to `htdocs`.
- [ ] Configure private database credentials.
- [ ] Import the supplied SQL file, if available.
- [ ] Test the homepage and dashboard.
- [ ] Test Discord login and website-to-bot API requests.

### Discord

- [ ] Invite the bot to the correct server with required permissions.
- [ ] Confirm the bot is online.
- [ ] Confirm commands are registered.
- [ ] Test ticket panel creation and ticket creation.
- [ ] Test website and bot communication.

## Troubleshooting

| Issue | Check |
|---|---|
| Render build fails | Dependencies, `package.json`, build logs |
| Render service fails to start | Start command and runtime logs |
| Bot is offline | `DISCORD_TOKEN` and Discord connection logs |
| Website database error | Database host, credentials, and SQL import |
| Discord login fails | Client ID, client secret, and exact redirect URI |
| Website cannot reach bot | API URL, API key, and endpoint |
| Uptime monitor reports Down | Monitor an endpoint that exists and returns a successful HTTP status |

## Important

This README describes the intended deployment arrangement. Verify environment variable names, API routes, and callback paths against the actual source code before deployment.

**Project:** Dibiaa Hub
