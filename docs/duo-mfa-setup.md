# Duo MFA setup

Forwext supports Duo Universal Prompt as an optional second factor for accounts that are already required to complete MFA. Duo does not replace the account password or enroll a user automatically.

## Duo application setup

1. Create a **Web SDK** application in the Duo Admin Panel.
2. Copy its Client ID, Client Secret, and API hostname into **Admin panel → System integrations → MFA / Duo**. The secret is stored encrypted.
3. Register this exact HTTPS redirect URI in the Duo application:
   `https://your-forum.example/mfa/duo/callback`
   Include the site's configured installation subpath when applicable.
4. Enable Duo only after the redirect URI and credentials have been saved. The MFA page will then offer Duo Universal Prompt.

For the account lookup, Forwext sends the member's Forwext username as the Duo username. Keep those usernames aligned in Duo. If the Duo account is missing, disabled, or denied, sign-in does not complete.

The callback is bound to short-lived, secure, HTTP-only browser cookies and an OIDC state/nonce. Provider errors, expired challenges, and failed identity checks do not create a Forwext session. Production setup requires HTTPS and outbound HTTPS access to the configured Duo API host.
