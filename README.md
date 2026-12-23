# Member Atlas

A WordPress directory for professional associations. Members maintain their listings, administrators review each revision, and visitors search approved profiles by name, specialty or city.

[Try the directory](https://chigoziee153-beep.github.io/member-atlas/) · [Mobile view](docs/375.png) · [Project overview](https://chigozieportfolio.com.ng/projects/member-atlas/) · [License](LICENSE)

![Member Atlas directory with search controls and six fictional member profiles](docs/1280.png)

**Try it in 30 seconds.** Search for **Architect** and select **Lagos**. You should see Ada Okafor. Reset the filters to see all six fictional profiles. The [browser preview](docs/index.html) runs locally in JavaScript. The WordPress plugin starts with an empty database and handles searches on the server.

## What happens when a member edits a published listing?

The listing returns to the review queue and disappears from public search. A reviewer who still has the old version open cannot accidentally approve the new text. Each update replaces the revision token, and the database checks that token before accepting a review.

| Follow the request | Where to look |
| --- | --- |
| Register shortcodes, verify the nonce and route form submissions | [member-atlas.php](member-atlas.php) |
| Validate fields, enforce ownership and match the revision in SQL | [store.php](store.php) |
| Render the directory, profile form and moderation queue | [screens.php](screens.php) |

## Install on a test site

Use single-site WordPress 6.4+, PHP 8.1+ and MySQL or MariaDB. No API keys, npm or Composer are needed.

1. Copy the project into `wp-content/plugins/member-atlas/` and activate **Member Atlas** in Plugins.
2. Publish two pages with Shortcode blocks. Use `[member_atlas]` on **Directory** and `[member_atlas_profile]` on **My profile**.
3. Sign in as a Subscriber and submit a fictional profile with publication consent. The site’s existing registration settings apply.
4. As an administrator, go to **Users → Member Atlas → Pending** and approve the listing. Search for it in a signed-out window.
5. Edit the listing as its owner and repeat the search to check that the review rule holds.

Keep signed-in traffic and profile pages out of the page cache. Invalidate cached directory results on changes or exclude the directory too.

## Storage and search

The prefixed `member_atlas` table uses the WordPress user ID as its primary key. Each account can own one listing. City matches exactly, while name and specialty allow partial matches. Leading wildcards can force scans, so check query plans with `EXPLAIN` before scaling up.

- Filter `member_atlas_page_size` sets the public page size from 1 to 48.
- Action `member_atlas_changed` receives the member ID and resulting status after a successful form change.

## Integration tests

The [25 checks](tests/integration.php) cover ownership, input validation, stale approvals, search, pagination and deletion. The [CI workflow](.github/workflows/tests.yml) provisions WordPress and MySQL.

**Use a disposable, empty site only.** The suite creates temporary users, including an administrator. With WP-CLI installed and the plugin active, run from the WordPress root.

```sh
wp config set ATLAS_TEST true --raw
wp eval-file wp-content/plugins/member-atlas/tests/integration.php
wp config delete ATLAS_TEST
```

## Scope and data retention

Members can remove their listing without closing their account. Deleting a WordPress user also removes the listing. Deactivation and uninstall retain the table by default. To erase it, back up the database first and add `define( 'MEMBER_ATLAS_PURGE', true );` to `wp-config.php` before deleting the plugin through WordPress.

This portfolio project does not provide payments, identity verification, ticketing, spam protection or a full privacy export workflow. Review those needs before collecting real member data.

Built with AI assistance by [Maduba Chigozie Emmanuel](https://chigozieportfolio.com.ng/). All sample profiles are fictional.
