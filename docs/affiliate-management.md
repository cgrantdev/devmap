# Affiliates dashboard

`/admin/affiliates` shows what affiliate programs report back to us: stores, orders, traffic, commissions and payouts. It sits next to the clicks we log ourselves, so clicks sent can be compared with sales credited.

## Who can see it

One login: `info@peptidemap.com`. It is the default in `config/affiliates.php`, so the server needs no setting.

- No role opens the page. An admin who is not that login gets a 403 and no sidebar link.
- `AFFILIATES_OWNER_EMAIL` in `.env` picks a different login, for example your local admin. Set but left empty, it closes the page to everyone.
- Other admins can't impersonate that login, edit it on `/admin/users`, or move its email to another account.
- Anyone with access to the server or the database can still read the data there. The page gate does not cover that.

## GoAffPro

Most of our vendors run their program on GoAffPro. One affiliate API key reads every store our affiliate account is enrolled in.

1. Sign in to the GoAffPro affiliate dashboard, open Settings, and create an API key.
2. Sign in to the site as the one login, open `/admin/affiliates`, paste the key and press **Connect**. Never commit the key, paste it in chat or put it in a log.

The page tries the key against GoAffPro before saving it, then pulls the stores and starts the first sync. **Key** at the top of the page replaces or removes it.

The key is stored encrypted in `affiliate_connections` and is never shown again, to anyone. Removing it keeps the data already synced. `GOAFFPRO_AFFILIATE_TOKEN` in `.env` still works as a fallback when no key is saved.

`php artisan affiliates:check` prints which endpoints answer and the field names they return. It prints no values. `php artisan affiliates:sync --full` re-reads everything.

The scheduler runs `affiliates:sync` daily at 04:00 UTC. Each run re-reads the last 90 days, so an order whose commission changed later is corrected.

A store is matched to a vendor when its website is on the same domain as the vendor's. Use **Vendor** on a row to set or change the match by hand. A match made by hand is kept.

A vendor we joined under a different GoAffPro email is not covered by this key.

### What the live API does

Checked on 24 Dec 2026. GoAffPro's published spec leaves most of this out.

- **60 calls a minute**, then it answers 429. The sync paces itself and waits when told to. A full run of about 30 stores is about 35 calls and takes under a minute.
- **Orders, payouts and totals** come in one call each for every store. **Traffic** is one call per store, because a visit row does not say which store it belongs to.
- **A visit** has the page it landed on and, when it ended in a sale, the order. It has no referrer and no sub ID.
- **An order** has no status. Approved, pending and rejected orders look the same.
- **Their totals can count fewer orders than their order list.** "Owed" comes from the totals (earned less paid), so a row says "Their totals count 3 of 5 orders" when the two disagree. We have not confirmed why. Check that store in the GoAffPro dashboard before chasing a payment.

## Other programs

Vendors on a custom dashboard have no feed yet. They show our own clicks and an estimate from the commission rate. Set the program label and rate with **Edit** on the row.

## Sorting and filtering

- Click a column heading to sort by it. Click again to flip the order. The choice sits in the page address, so a link keeps it.
- Sales, commission and owed sort by the number alone. A store paid in AUD is not converted to USD first.
- **Find a vendor** and **With orders only** narrow the Overview rows already on the page.

## Where the code is

| Path | What it does |
|---|---|
| `app/Services/GoAffProClient.php` | Calls the GoAffPro affiliate API. Read only. |
| `app/Services/Affiliates/GoAffProSync.php` | Copies stores, orders, traffic and payouts into the `affiliate_*` tables |
| `app/Console/Commands/SyncAffiliateStats.php` | `affiliates:sync` |
| `app/Console/Commands/CheckAffiliateApi.php` | `affiliates:check` |
| `app/Support/AffiliatesAccess.php` | The one-login rule |
| `app/Models/AffiliateConnection.php` | The saved API key, encrypted |
| `app/Http/Controllers/Admin/AffiliatesController.php` | The page |
