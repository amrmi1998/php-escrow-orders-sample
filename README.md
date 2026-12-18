# PHP Escrow Orders — Educational Sample

A simplified, self-contained illustration of an **escrow-style order workflow** in plain PHP + MySQL (PDO): a client places an order, pays a deposit, work progresses through explicit states, and funds are only "released" after client approval.

> ⚠️ This is a fresh, simplified teaching sample. It is **not** production code and contains no real config, credentials, or client data. I run a production version of this concept (accounts, deposits, order tracking) for my agency — that code stays private.

## Problem → Solution
Freelance/agency work has a trust gap: clients fear paying upfront, providers fear working unpaid. An escrow workflow solves it with explicit order states and money held until approval:

```
pending_deposit → in_progress → delivered → approved (funds released)
                                    ↘ revision_requested → delivered …
any state → cancelled (deposit refunded per policy)
```

## Stack
PHP 8 · PDO (prepared statements everywhere) · MySQL · no framework — deliberately readable

## What's inside
- `schema.sql` — `users`, `orders`, `order_events` tables
- `src/Database.php` — PDO factory reading config from environment variables
- `src/OrderService.php` — state machine: create order, confirm deposit, deliver, approve/release, request revision, cancel — every transition validated + logged to `order_events`
- `demo.php` — CLI walkthrough of the full lifecycle

## Run the demo
```bash
mysql -u root -p < schema.sql
DB_HOST=127.0.0.1 DB_NAME=escrow_sample DB_USER=root DB_PASS=your_local_password php demo.php
```
Copy `.env.example` for the variable names. Never commit real credentials.

## Design notes
- **State machine first:** invalid transitions throw — money can never be released from the wrong state.
- **Audit log:** every transition writes an `order_events` row (who, from → to, when).
- **Amounts in minor units** (piasters/cents) as integers — no float money bugs.

By [Amr Mohamed Ibrahim](https://nexadigital.agency/amr/) — Full-Stack Developer & Designer.
