# Load test: up to 1,000 visitors, with orders and emails

Measured on 2027-01-01 with shopRex 3.15. Raw numbers:
[load-test-3.15.json](load-test-3.15.json).

**Result:** on a small two-core server, 1,000 visitors at the same time got
half of their pages within 12 ms, without a single error. All 758 orders of
run B went through, each with its PDF invoice and its email. This needed a
suitable Apache setting: with only 40 processes the shop became very slow at
500 visitors, although the processor was mostly idle.

These are measurements from one setup, not a promise. Your server, your
catalogue and your visitors will give other numbers.

## Setup

- Server: virtual machine, 2 cores (Intel N200), 2 GB RAM, Ubuntu 26.04,
  Apache 2.4 (prefork), PHP 8.5 with OPcache, MySQL 8.4, all on one machine
- Load: [k6](https://k6.io) 2.4 on a second computer in the same local network
- shopRex with its demo products and a large stock, plain HTTP
- Emails went to a local test mailbox (Mailpit) on the same server

Each simulated visitor opens the home page with its CSS, JavaScript and one
image, then a category and a product, and pauses 5 to 15 seconds after each
page. About a third put the product into the cart, some others search. Every
tenth visit orders: it fills in the checkout form as a guest and pays by bank
transfer. The shop then books the stock, creates the invoice and sends the
email. Visitors who are done start again. Each step lasted 120 seconds, and
all its visitors arrived within the first 8 seconds.

## shopRex 5.00: three shops with 250 visitors each, and 16 staff

Measured on 2027-01-02, same server and Apache setting as run B, 120 seconds,
twice. Raw numbers: [load-test-5.00.json](load-test-5.00.json).

One installation with three addresses: the main shop, one in a subfolder and
one on another host. Each had 250 visitors, 750 together. At the same time two
admins, four managers and ten people from customer service worked in the back
office, nine of them limited to one shop: they opened orders, changed their
status (with an email to the customer), edited products and answered messages.

| Run | Page requests/s | Median | 95 % within | Slowest | Errors | Orders per shop | Failed orders | CPU |
|--:|--:|--:|--:|--:|--:|--:|--:|--:|
| 1 | 57.0 | 1,087 ms | 8,185 ms | 15,376 ms | 0% | 52 / 50 / 48 | 0 | 68 % |
| 2 | 59.6 | 917 ms | 7,143 ms | 14,435 ms | 0% | 59 / 60 / 58 | 0 | 71 % |

| Back office | Requests | Median | 95 % within | Forms saved | Refused because somebody else was faster |
|--:|--:|--:|--:|--:|--:|
| 1 | 324 | 600 ms | 8,439 ms | 39 | 0 |
| 2 | 322 | 594 ms | 8,551 ms | 36 | 1 |

**Correct, but slow.** All 327 orders got an invoice with a number of its own
and their email, the stock all shops share went down by exactly the items
sold, and nothing ended up in the wrong shop. But visitors had to wait: a real
browser saw the page after 2.7 seconds, 112 ms without load.

The limit was the number of Apache processes, not the processor: all 140 were
taken, up to 1,733 connections waited in line, and in such moments the
processor was sometimes more than 90 % idle. A process also stays taken for a
second after its last answer (`KeepAliveTimeout 1`), and since 4.00 every new
visitor fetches six files from this server. That makes the numbers worse than
those of 3.15 below. At least 471 MB of memory stayed available. For this many
visitors on one server, use PHP-FPM with Apache's event module (not measured
here), which doesn't keep a PHP process waiting for idle connections.

## shopRex 4.00: one run with 250 visitors

Measured on 2027-01-02, same server and Apache setting as run B, 120 seconds.
Raw numbers: [load-test-4.00.json](load-test-4.00.json).

| Visitors | Page requests/s | Median | 95 % within | Slowest | Errors | Orders | Failed orders | CPU |
|--:|--:|--:|--:|--:|--:|--:|--:|--:|
| 250 | 22.8 | 17 ms | 5,663 ms | 8,393 ms | 0% | 69 | 0 | 34 % |

All 69 orders got their invoice, with 69 different numbers, and their email,
and exactly the 69 items sold were taken from stock. The product, search,
cart and checkout pages answered 95 % of their requests within 35 ms, placing
an order took up to 135 ms. The home page took up to 8.4 seconds in the first
rush, longer than with 3.15: since 4.00, Bootstrap and the icons come from
the shop itself, so the simulated visitors fetch six files instead of three
from this server. All 250 came within 8 seconds, and for a moment all 140
Apache processes were busy. Browsers keep these files, the simulated visitors
don't.

## Run B: 140 Apache processes

`MaxRequestWorkers 140`, `ListenBacklog 2048`, `KeepAliveTimeout 1`

| Visitors | Page requests/s | Median | 95 % within | Slowest | Errors | Orders | Failed orders | CPU |
|--:|--:|--:|--:|--:|--:|--:|--:|--:|
| 250 | 24.8 | 14 ms | 1,651 ms | 2,846 ms | 0% | 79 | 0 | 26 % |
| 500 | 49.6 | 12 ms | 752 ms | 1,621 ms | 0% | 152 | 0 | 42 % |
| 750 | 74.5 | 12 ms | 1,343 ms | 1,970 ms | 0% | 239 | 0 | 49 % |
| 1,000 | 97.5 | 12 ms | 1,773 ms | 4,851 ms | 0% | 288 | 0 | 55 % |

A real browser opening the shop during the test saw the page after 110 to
116 ms (104 ms without load). At least 549 MB of memory stayed available.

By page, with 1,000 visitors:

| Page | Requests | Median | 95 % within |
|---|--:|--:|--:|
| Home page | 3,517 | 13 ms | 2,519 ms |
| Category | 3,517 | 12 ms | 2,063 ms |
| Product | 3,517 | 12 ms | 31 ms |
| Search | 620 | 11 ms | 26 ms |
| Add to cart and cart page | 2,554 | 10 ms | 26 ms |
| Checkout form | 323 | 13 ms | 32 ms |
| Place the order and confirmation page | 576 | 36 ms | 97 ms |

The slow 5 % are mostly home pages. Connections queued up mainly at the start
of each step, when all visitors arrived almost at once and Apache was still
starting processes.

## Run A: 40 Apache processes

`MaxRequestWorkers 40`, `ListenBacklog 511`, `KeepAliveTimeout 1`

| Visitors | Page requests/s | Median | 95 % within | Slowest | Errors | Orders | Failed orders | CPU |
|--:|--:|--:|--:|--:|--:|--:|--:|--:|
| 50 | 5.0 | 15 ms | 21 ms | 307 ms | 0% | 10 | 0 | 11 % |
| 100 | 10.1 | 14 ms | 21 ms | 459 ms | 0% | 23 | 0 | 15 % |
| 200 | 20.0 | 14 ms | 1,261 ms | 2,064 ms | 0% | 62 | 0 | 23 % |
| 300 | 29.3 | 14 ms | 1,929 ms | 3,629 ms | 0% | 82 | 0 | 29 % |
| 500 | 27.0 | 3,861 ms | 40,637 ms | 43,976 ms | 0% | 59 | 0 | 21 % |

At 500 visitors all 40 processes were busy and up to about 500 connections
waited for one. Two page loads in the real browser took longer than 30
seconds. The run was stopped by hand after that. Orders still did not fail.

## What this means for your server

- If the shop is slow while the processor is idle, look at
  `MaxRequestWorkers` first. Apache writes "server reached MaxRequestWorkers
  setting" into its error log.
- Keep it below MySQL's `max_connections` (151 by default) and small enough
  for your memory. Here, one process needed about 2 to 4 MB of its own.
- A short `KeepAliveTimeout` frees processes sooner.

## A bug found on the way

The first trial showed that orders for the same product placed at the same
moment could fail. That is fixed in 3.15 and covered by a test, see the
[changelog](../CHANGELOG.md).

## Limits of this test

- Three products, two categories, one payment method. PayPal and Stripe were
  not part of it.
- No HTTPS, no internet connection in between, no real email delivery.
- Response times do not include the time a connection waited to be accepted
  before it was established. The browser times do.
- Another virtual machine was running on the same host.
- Two minutes per step show the load of a rush, not of a whole day.
