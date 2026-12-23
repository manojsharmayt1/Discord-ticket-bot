Dibiaa Bot website files. See ../README_HINGLISH.txt for exact installation steps.
Upload the CONTENTS of this htdocs directory into the hosting account's htdocs directory.


IMPORTANT CONFIGURATION NOTE
1. Copy includes/config.local.example.php to includes/config.local.php.
2. Fill DB_HOST, DB_NAME, DB_USER, DB_PASS from InfinityFree MySQL Databases.
3. Fill the Discord OAuth credentials and set API_KEY and BOT_API_KEY to the same newly generated secret used as Render API_KEY.
4. Do not paste secrets into config.php or commit config.local.php to GitHub.
5. The config.php file loads config.local.php and defines defaults only when a value is not already defined.

RETIRED MODULES
- Tasks & Deadlines, Meetings and Birthdays have been removed from the website.
- Import database-upgrade.sql once after taking a database backup to permanently remove their tables and related activity-log rows.

Workspace data is isolated by Discord account owner and server ID. Tasks, Meetings and Birthdays are retired.
