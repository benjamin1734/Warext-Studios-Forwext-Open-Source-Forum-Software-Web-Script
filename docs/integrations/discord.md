# Discord integration

Forwext supports Discord OAuth sign-in/account linking, bot-based guild role synchronization, and incoming-webhook notifications for newly published topics.

## Configure OAuth sign-in and account linking

1. Create a Discord application and copy its OAuth client ID and client secret.
2. In **Admin panel → Platform → System integrations → OAuth**, enable Discord, enter the client ID, save the client secret, and add this exact redirect URL to the Discord application and Forwext allowlist: `https://YOUR-FORUM-DOMAIN/oauth/discord/callback`.
3. A member can link Discord from **Account → Security → Connected accounts**. OAuth tokens are not retained; Forwext stores the verified Discord subject ID and provider profile details.

## Configure bot roles

1. Add a bot to the Discord application, invite it to the target server with **Manage Roles** permission, and move the bot's highest role above every role Forwext will manage.
2. Copy the server ID and bot token. In **System integrations → Discord server integration**, save the server ID and bot token. The token is stored in encrypted secret storage and is never displayed again.
3. Add role mappings one per line. Use `group:FORWEXT_GROUP_KEY=DISCORD_ROLE_ID` or `role:FORWEXT_ROLE_KEY=DISCORD_ROLE_ID`. For example: `group:registered=123456789012345678`.
4. Enable the Discord server mapping, then use **Test bot connection**. It checks that the bot can read the server and its roles.

Forwext synchronizes mapped roles when a Discord OAuth account is linked or used to sign in, after an administrator changes that member's groups or roles, and after reward automation grants or revokes a group/role. It adds and removes only mapped Discord roles; other roles remain untouched. The bot must be in the server, and Discord must allow it to manage each mapped role. This is event-driven synchronization; it does not periodically reconcile every linked account.

## Configure channel notifications

Create an incoming webhook for the destination channel and save its URL in the encrypted **Discord channel webhook URL** field. Enable **Send forum notifications to Discord** and use **Send webhook test message**. Forwext sends a message only after a new topic is visible; pending or rejected topics are not announced. Reply notifications are not sent.

OAuth credentials, the bot token, and the channel webhook URL are separate credentials. Do not share them in support logs or screenshots.
