# Email setup

Vendra sends verification links, reminders, alerts and payment notices by email. Without a mail service
they are only written to the log (`MAIL_MAILER=log`), and nothing reaches anyone.

## Brevo (free, works on Render's free plan)

Render's free plan blocks the usual mail ports (465/587), so Vendra sends through Brevo's HTTPS API
instead. Brevo's free plan allows 300 emails a day, with no card.

1. Create a free account at brevo.com. Ignore the paid plan pages.
2. **Settings → Senders, domains & dedicated IPs → Senders → Add sender**, e.g. `Vendra <you@gmail.com>`,
   and confirm the email Brevo sends. Don't add the Render address as a domain; it can't be authenticated.
3. **Settings → SMTP & API → API keys → Generate**: access **Restricted**, *Transactional email* = **All**,
   everything else **None**. Copy the key (shown once).
4. On the server:

   ```
   MAIL_MAILER=brevo
   BREVO_API_KEY=<key>
   MAIL_FROM_ADDRESS=<the verified sender>
   MAIL_FROM_NAME=Vendra
   ```

5. Redeploy, then **Vendra Control → System → Send a test email**. Errors are shown there word for word.

Sending from a Gmail address works, but some mail may land in Spam. A domain of your own, authenticated in
Brevo, fixes that later. The key expires after a year (or 90 days unused); create a new one the same way.

## SMTP

Where mail ports are open, any SMTP service works: `MAIL_MAILER=smtp` with `MAIL_HOST`, `MAIL_PORT`,
`MAIL_USERNAME`, `MAIL_PASSWORD` and `MAIL_FROM_ADDRESS`.

## If sending fails

Sign-up and email changes still go through; the owner can use **Send the link again** on the verify page,
which says plainly when sending failed.

## Limits and testing

- Brevo's free plan allows 300 emails a day. Past that, emails fail until the next day; the test button shows
  the error.
- To stop sending real emails (for example while testing), set `MAIL_MAILER=log` and redeploy.
