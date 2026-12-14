# Facebook Messenger setup

Messenger chats sent to a business's Facebook Page come into the same Vendra inbox as website chats.
The Messenger Platform itself is free.

## 1. Turn it on for the platform (once)

1. At developers.facebook.com, create an app: type **Business**, use case
   **Engage with customers on Messenger from Meta**.
2. **App settings → Basic → App secret → Show**, copy it.
3. Choose a verify token: any long random text.
4. On the server set `FB_APP_SECRET` and `FB_VERIFY_TOKEN`, then redeploy.
5. In the app: **Use cases → Messenger → Customize → Messenger API Settings → Configure webhooks**:
   - Callback URL: shown in **Vendra Control → System → Messenger**
     (`https://<your-site>/webhooks/messenger`)
   - Verify token: the same text as `FB_VERIFY_TOKEN`
   - **Verify and save.** On a sleeping free host, open the site once first so it answers in time.

## 2. Connect a business's Page

1. In **Messenger API Settings → Generate access tokens**, connect the Page and click **Generate**.
   Use this token, not one from the Graph API Explorer (that is a personal token).
2. The owner pastes it in **Vendra → Settings → Messenger → Connect Messenger**.
   Vendra reads the Page from the token, checks it with Facebook, stores it encrypted and subscribes the
   Page to `messages`. If Facebook refuses the subscription, tick **messages** under **Add subscriptions**.

| Message | Meaning |
|---|---|
| Personal (user) token | Generate the token next to the Page instead. |
| Invalid or expired | Generate a new token and paste all of it. |
| Already connected to another business | That Page is linked elsewhere; disconnect it there first. |
| Meta says the webhook couldn't be verified | The verify token differs from `FB_VERIFY_TOKEN`, or the server was asleep: open the site, wait for it to load, and try again. |

## 3. Before opening it to every business

Without approval (Standard Access) it works only for Pages whose admins have a role on the app
(add testers under **App roles**). For every business:

1. **Business Verification** (a registered business, e.g. DTI).
2. **App Review** for `pages_messaging`, `pages_show_list` and `pages_manage_metadata`.

Messenger needs the Pro plan (or a plan with the `messenger` feature). If a business moves to a plan
without it, its Page stays connected but new chats are not fetched until it upgrades again.

## Managing a connection

- The Page token never appears in Vendra after saving; it is stored encrypted and hidden from exports.
- To stop Messenger for a business, the owner clicks **Disconnect** in Settings → Messenger; the token is deleted.
