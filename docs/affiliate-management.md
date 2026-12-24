# Affiliates dashboard

`/admin/affiliates` shows what affiliate programs report back to us: stores, orders, traffic, commissions and payouts. It sits next to the clicks we log ourselves, so clicks sent can be compared with sales credited.

## Who can see it

One login. Set its email in `.env`:

```
AFFILIATES_OWNER_EMAIL=
```

- No role opens the page. An admin who is not that login gets a 403 and no sidebar link.
- With the setting empty, nobody gets in.
- Other admins can't impersonate that login, edit it on `/admin/users`, or move its email to another account.
- Anyone with access to the server or the database can still read the data there. The page gate does not cover that.

## GoAffPro

Most of our vendors run their program on GoAffPro. One affiliate API key reads every store our affiliate account is enrolled in.

1. Sign in to the GoAffPro affiliate dashboard, open Settings, and create an API key.
2. Put it in `.env` on the server. Never commit it, paste it in chat or put it in a log.

```
GOAFFPRO_AFFILIATE_TOKEN=
```

3. Run `php artisan affiliates:check`. It prints which endpoints answer and the field names they return. It prints no values.
4. Run `php artisan affiliates:sync --full` once, or press **Sync all** on the page.

After that the scheduler runs `affiliates:sync` daily at 04:00 UTC. Each run re-reads the last 90 days, so an order whose commission changed later is corrected.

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

## Where the code is

| Path | What it does |
|---|---|
| `app/Services/GoAffProClient.php` | Calls the GoAffPro affiliate API. Read only. |
| `app/Services/Affiliates/GoAffProSync.php` | Copies stores, orders, traffic and payouts into the `affiliate_*` tables |
| `app/Console/Commands/SyncAffiliateStats.php` | `affiliates:sync` |
| `app/Console/Commands/CheckAffiliateApi.php` | `affiliates:check` |
| `app/Support/AffiliatesAccess.php` | The one-login rule |
| `app/Http/Controllers/Admin/AffiliatesController.php` | The page |
