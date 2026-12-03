# Klaviyo (owner, 2 Dec 2026)

Klaviyo sends Gimme Gimme's marketing emails. The site keeps it up to date from the server; nothing loads in the
browser for it, so the cookie banner is unchanged.

## What runs

`gimme:klaviyo-sync` every minute (`App\Tracking\Klaviyo`):

1. **Leavers are unsubscribed.** A player Klaviyo has as subscribed who is no longer in `App\Support\EmailAudience`
   (unticked email marketing, self-excluded, on a break, on hold, closed, became staff) is unsubscribed from the list.
   A changed email address unsubscribes the old one.
2. **Joiners are subscribed.** A player in `EmailAudience` not yet sent is added to the list with the date they agreed
   (`historical_import`, so Klaviyo doesn't send its own confirmation email), first name on the profile. Up to 300 a minute.
3. **Paid ticket orders** of subscribed players go as a `Placed Order` event, once each (`unique_id` = order number),
   value in GBP = real money only (total less bonus credit), with the competitions and ticket counts. A refused
   order is tried every minute five times, then hourly.

Only changes are sent (`klaviyo_profiles`, `klaviyo_orders`), so a player who unsubscribes from a Klaviyo email is
not subscribed again unless they tick the box on the site again. Only email, first name and order details leave the
site. Logs hold the HTTP status only, never Klaviyo's reply or the key.

## Setup (Forge environment, by the owner)

```
KLAVIYO_PRIVATE_KEY=   # Klaviyo → Settings → API keys → private key with Full access to Lists, Profiles, Events, Subscriptions
KLAVIYO_LIST_ID=T35GYP # "Email List"
```

Without both, the job does nothing.

## In Klaviyo

- Account currency GBP. Sending domain `mail.gimmegimmeprizes.co.uk` (DNS at Hostinger), from hello@gimmegimmeprizes.co.uk.
- Templates `GG · …`: 18+, postal entry, Safer Play and Terms in the footer, plus unsubscribe and the company address.
- Campaigns are sent only to "Email List", and are scheduled only after the owner has checked them.

## Sign-ups from visitors

Klaviyo's own popup isn't used: it needs Klaviyo's script on the site and would add people to the list without the
site's 18+ and self-exclusion checks. The site's own popup (`JoinPopup.astro`) invites signed-out visitors to join
instead; whoever ticks email marketing at sign-up reaches the list through the sync, and the welcome series
("Gimme Gimme Prizes | Email Welcome Series", triggered by joining Email List) follows.
