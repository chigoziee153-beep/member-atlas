# Member Atlas

A WordPress membership directory for professional associations. Members control their own listings, administrators review changes and visitors can search approved profiles by name, specialty and city.

**Portfolio project · Chigozie Emmanuel** · [Portfolio](https://chigozieportfolio.com.ng) · GPL-2.0-or-later

![Member Atlas directory showing six fictional profiles](docs/1280.png)

[Mobile screenshot](docs/375.png)

## Try it without WordPress

Download the repository and open [docs/index.html](docs/index.html) in a browser. Search for **Architect**, filter by **Lagos**, then reset. The preview uses six fictional profiles and local JavaScript. The installed plugin uses PHP and SQL, works without JavaScript and starts empty. To host the preview on GitHub Pages, publish the **docs** folder on the main branch.

## Install on a test site

Requires single-site WordPress 6.4+, PHP 8.1+ and a WordPress-compatible MySQL or MariaDB database. No API keys, npm or Composer needed.

1. In **Plugins → Add New Plugin → Upload Plugin**, upload the install ZIP and activate Member Atlas. Alternatively copy the project folder to wp-content/plugins/member-atlas.
2. Create a page called **Directory** and put `[member_atlas]` in a Shortcode block. Use a wide page template for a multi-column layout.
3. On a separate **My profile** page add `[member_atlas_profile]`. Publish both pages and add them to navigation. Use normal WordPress pages, not a template widget.
4. Use an existing Subscriber account or enable WordPress registration on a sandbox under **Settings → General** with **Subscriber** as the default role. The plugin respects your registration policy and never stores passwords. If registration is closed only invited users can sign in.
5. Exclude the profile page and signed-in traffic from page caches. Exclude the directory too unless your cache is invalidated on listing changes.

## Three-minute walkthrough

- As a subscriber, visit My profile. Enter a public name, specialty, city and bio. Optionally add an HTTPS website. Agree to publication and submit.
- In another browser as an administrator, open **Users → Member Atlas → Pending**. Inspect the content and choose Approve or Reject.
- As a visitor, search the Directory. Only approved profiles appear. City is an exact filter and name or specialty uses a partial match.
- Edit the listing as its owner. It disappears until reviewed again. Try approving an outdated copy in an old browser tab to see stale changes rejected.
- Administrators can unpublish a listing. Members can correct and resubmit rejected profiles or permanently remove their own listing without closing the account.

## Engineering notes

- **member-atlas.php** registers shortcodes, activation, account deletion and the authenticated admin-post handler. Requests use POST, a WordPress nonce, capability checks and safe redirects.
- **store.php** creates a prefixed member_atlas table with dbDelta. The WordPress user ID is the primary key, so each account has at most one listing. The server derives ownership from the signed-in account. Moderation requires manage_options.
- A submission becomes pending. Approval makes it public. Rejection or withdrawal hides it. Each update changes a UUID revision in the same SQL statement. A stale reviewer cannot accidentally approve newer content.
- **screens.php** renders search, profile forms and a paginated admin queue. The public query selects only public fields. Inputs are validated, SQL values are prepared and outputs are escaped for their HTML context.
- Composite indexes cover status with name, city or update time. Leading-wildcard LIKE searches can still scan matching records. For a large directory, measure with EXPLAIN and evaluate full-text search or a separate index. Pagination uses LIMIT and OFFSET.
- The `member_atlas_page_size` filter adjusts the public page size from 1 to 48. The `member_atlas_changed` action receives the member ID and resulting status after a successful form change.

## Tests

[Integration suite](tests/integration.php) · [GitHub Actions workflow](.github/workflows/tests.yml)

The suite exercises 25 checks including anonymous access, owner isolation, invalid input, markup removal, stale reviews, search filters, pagination and deletion. CI provisions a temporary MySQL database and WordPress site. The demo accounts are temporary and removed after tests.

On a **disposable, empty WordPress site only**, activate the plugin and run these commands from the WordPress root with WP-CLI installed. The suite creates test users including an administrator. Do not run on a client site.

```sh
wp config set ATLAS_TEST true --raw
wp eval-file wp-content/plugins/member-atlas/tests/integration.php
wp config delete ATLAS_TEST
```

## Scope and data retention

This is a portfolio demonstration of a moderated directory. It does not implement paid membership, identity verification, ticketing, spam protection or a full privacy export workflow. Review your site's privacy, anti-spam and caching settings before collecting real data. Removing a WordPress account removes its listing. Deactivation and uninstall retain the table by default. To deliberately erase it, back up first and set `define( 'MEMBER_ATLAS_PURGE', true );` in wp-config.php before deleting the plugin through WordPress.

Built with AI assistance. The sample profiles are fictional and no client data is included.
