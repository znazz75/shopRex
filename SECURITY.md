# Security

## Reporting a vulnerability

Please report it in private, not as a public issue or pull request:

1. Open the [Security tab](../../security) of this repository.
2. Choose **Report a vulnerability** and describe what an attacker can do, in
   which version, and the steps to reproduce it.

If that button is missing, open an issue that only asks for a private contact,
without any details of the problem.

Use a test shop with made-up data. Never try anything on a shop that belongs to
somebody else, and never send real customer data.

## What to expect

shopRex is a private, non-commercial project by one person. There is no
guaranteed response time and no reward. A confirmed problem is fixed in the
next release and named in the [changelog](CHANGELOG.md), with your name if you
like.

## Supported versions

Only the [latest release](../../releases/latest) gets fixes. Versions before
4.00 can't be updated and are no longer supported.

## Known by design

- Whoever may edit pages in the back office can put any HTML and JavaScript into
  the shop.
- Managers can send a newsletter with any HTML to all subscribers.
- The links for downloads and for leaving the newsletter work without signing in:
  who has the link has the access.
- Whoever can run `bin/shoprex` on the server has full rights without signing in.

What has been checked so far: [docs/SECURITY_AUDIT.md](docs/SECURITY_AUDIT.md) and
[docs/AUDIT-3.13.de.md](docs/AUDIT-3.13.de.md) (German). No outside professional
has audited the code; see the [disclaimer](README.md#disclaimer).
