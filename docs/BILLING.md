# Billing runbook (manual GCash / bank payments)

How plans and payments work today, for whoever runs Vendra Control. There is no payment gateway yet:
money goes straight to the GCash or bank account set in *Control → Billing → How owners pay you*.

## Plans

| Plan | Price | Team | Auto-replies / month | Modules | Extras |
|---|---|---|---|---|---|
| Libre | Free | Owner only | 100 | 1 | Basic look, "Made with Vendra" line |
| Starter | ₱299 / month, ₱2,990 / year | Owner + 3 | 500 | All | Custom look, gallery, reports, CSV import, no badge |
| Pro | ₱699 / month, ₱6,990 / year | Owner + 10 | 2,000 | All | Everything, including Messenger |

New businesses get a 30-day Pro trial. Prices, limits and features are edited in *Control → Billing → Plans*
(passkey tap; super admin only). Limit and feature changes apply to every business on that plan at once;
price changes apply to the next payment.

## Confirming a payment

1. The owner pays, then sends the reference (and optionally a screenshot) in *Settings → Plan & billing*.
2. It appears in *Control → Billing → To confirm* and on the Overview.
3. Check your GCash or bank app that the exact amount arrived with that reference.
4. **Money arrived — confirm** (passkey tap). The plan starts or extends:
   - same plan and period while still active → added to the end of the current period;
   - during the free trial → paid time starts when the trial ends;
   - otherwise → starts today.
5. If nothing arrived, **Reject** with a reason. The owner sees the reason and can send again.

Every confirm, reject and screenshot view is in the audit log. Owners can send only one payment at a time; a new one is possible after it is confirmed or rejected.

## Reminders, grace and Libre

Runs daily (08:10 Manila) and after visits on hosts that sleep:

- 7 days before the end: one reminder (notification, email, dashboard banner).
- At the end: 7 days' grace; the business keeps its plan and sees a red banner.
- After grace: moved to Libre. Paid features pause; data, modules and settings are kept and come back on upgrade.

## Corrections

*Control → Businesses → (business) → Plan* sets the plan, period, state and dates directly, for refunds or
mistakes. Use it rarely; it is audit-logged.

## Before taking real money

Ask an accountant about BIR registration and official receipts. Vendra doesn't issue official receipts.

To change prices, edit the plan in Control → Billing → Plans; businesses see the new price on their next payment.

New businesses start on a 30-day Pro trial automatically; no payment is needed until it ends.
