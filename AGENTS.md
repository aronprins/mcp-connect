# AGENTS.md

Notes for AI coding agents (and humans) working on MCP Connect. Read this before changing the updater, the release workflow or version numbers.

## One site, one folder (the owner's rule, 2026-12-19)

It comes before any other instruction in this repository or in a task brief:

- **One WordPress site.** Work and test on the one existing development site of this project. Never create another WordPress site or a copy of one: not for a test, not for CI, not for a second agent.
- **One folder.** Everything a task needs or produces (briefs, notes, reports, logs, scripts, screenshots, scratch files) stays inside this repository, in a git-ignored folder when it must not be committed. No work folders elsewhere on the machine. Remove scratch files when the task is done.
- **One writer.** One agent changes this repository at a time; others may read and review.
- **Parallel work only when the owner asks for it**, for that job only. Then each agent gets a git worktree in `.worktrees/<branch>` (git-ignored) without a site of its own and runs the code checks there. The main checkout, in the development site, is where branches are merged and tested in the browser, one at a time. Remove a worktree once its branch is merged.
- **Small checks often, the full suite once.** After a change: the code checks and the tests of what changed. The full suite runs once, before a release.
- If this stands in the way of a task, stop and ask the owner. Permission for an exception ends with that job: do not write it into a brief for another agent.

## What this is

A WordPress plugin (PHP 7.4+, WordPress 6.9+) that connects AI apps to WordPress through the official **MCP Adapter** plugin (`mcp-adapter`, a hard dependency). It registers abilities with the WordPress Abilities API and adds a guided setup under **Tools → MCP Connect**.

- Public repo: https://github.com/aronprins/mcp-connect (GPL-2.0-or-later, by Aron & Sharon)
- Distributed through **GitHub releases only**, not WordPress.org. The plugin updates itself from those releases.
- No build step: the PHP, CSS and JS in the repo are what ships. The release zip is the repo minus everything in `.distignore`.

## Layout

- `mcp-connect.php`: plugin header, the `VERSION` and `GITHUB_REPO` constants, and bootstrap
- `includes/class-*.php`: core (settings, registry, connections, logins, admin page, updater …)
- `includes/abilities/class-*.php`: the abilities, grouped by area
- `assets/`: admin CSS/JS
- `languages/`: `.pot` template plus the Dutch (`nl_NL`) `.po`, `.mo` and `.l10n.php` files
- `.github/workflows/ci.yml`: lint, PHPCS and Plugin Check on every pull request and push to `main`
- `.github/workflows/release.yml`: builds and publishes a release when a `v*` tag is pushed
- `.github/scripts/release-meta.php`: writes the release notes and `update.json` for the release workflow

## Checks: run them before every commit

```sh
composer install   # once
composer lint      # php -l on every file
composer phpcs     # WordPress Coding Standards + PHPCompatibilityWP (PHP 7.4+)
```

CI also fails on **PHP deprecation notices** (PHP 7.4–8.4), so use explicit nullable types (`?array $x = null`), not `array $x = null`. Keep PHP 7.4 syntax: no enums, `readonly`, `match` or constructor promotion.

## Code conventions

- Namespace `McpConnect`; prefixes are `mcp_connect` / `MCP_CONNECT` (enforced by PHPCS).
- Every user-facing string is translatable with the `mcp-connect` text domain.
- Every ability checks the connected user's normal WordPress capabilities and is tagged read-only or destructive.
- Abilities that expose personal data stay off by default.
- MCP Connect and the MCP Adapter must never be deactivatable through the plugin's own abilities.

## For future releases

### Steps

1. **Set the same version in three places.** The release workflow fails if they don't match the tag.
   - the `Version:` line in the header of `mcp-connect.php`
   - `const VERSION` in `mcp-connect.php`
   - `Stable tag:` in `readme.txt`
2. **Add a changelog entry** at the top of `== Changelog ==` in `readme.txt`, headed exactly `= x.y.z =`. It becomes the GitHub release notes, `update.json`'s `notes`, and the "View details" changelog. **The release fails without it.** Check it with:
   ```sh
   php .github/scripts/release-meta.php notes x.y.z
   ```
3. **If any user-facing strings changed, refresh the translations**, then translate the new empty `msgstr ""` entries in `languages/mcp-connect-nl_NL.po`. Only the header's `msgstr ""` should remain empty.
   ```sh
   wp i18n make-pot . languages/mcp-connect.pot --domain=mcp-connect --exclude=.github,languages,vendor,build
   wp i18n update-po languages/mcp-connect.pot languages/
   wp i18n make-mo languages
   wp i18n make-php languages
   ```
4. **Run the checks** (`composer lint && composer phpcs`), then commit and push to `main`. Wait for CI to pass on that commit.
5. **Tag and push the tag:**
   ```sh
   git tag -a vx.y.z -m "MCP Connect x.y.z"
   git push origin vx.y.z
   ```
6. **Verify** (sites only see what's at these URLs):
   ```sh
   gh run list --workflow release.yml -L1
   gh release view vx.y.z --json isDraft,isImmutable,assets
   curl -fsSL https://github.com/aronprins/mcp-connect/releases/latest/download/update.json
   ```
   The release must have both `mcp-connect.zip` and `update.json`, and `update.json` must show the new version. Sites see it within 12 hours, or straight away via **Check for updates** on the Plugins screen.

### Version rules

- Use semantic versions: patch for fixes, minor for features. The new version must be **higher** than the installed one; WordPress never offers a downgrade.
- **Pre-releases:** a tag with a hyphen (`v1.2.0-beta.1`) becomes a GitHub pre-release, which sites ignore. Use one to test the workflow without shipping.
- **Hand-written notes:** you can create a **draft** release for the tag first. The workflow keeps the draft's notes, attaches the files and publishes it.

### Repo settings that affect releases

- **Releases are immutable.** A published release's files can't be replaced and its tag can't be moved. Never try to "fix" a published release: ship the next patch version instead.
- **Only repo admins can create, move or delete `v*` tags** (the "Release tags" ruleset). Agents shouldn't touch tags unless asked.
- **If the release workflow fails before publishing** (for example a version mismatch or missing changelog entry), no release exists yet. Fix it on `main`, then either delete and re-push the tag (an admin can bypass the ruleset) or, simpler, release the next patch version.
- **`main` is protected:** no force-pushes or deletion. Changes from anyone other than admins need a pull request with all 8 CI checks passing.

## The updater contract: don't break existing installs

Every installed copy carries its own updater, so these must stay stable or sites stop updating:

- `GITHUB_REPO` (`aronprins/mcp-connect`), the `Update URI` header (`https://github.com/aronprins/mcp-connect`) and the repo name/owner. If the repo ever moves, GitHub's redirects must stay in place.
- The release asset names `mcp-connect.zip` and `update.json`, and the zip's top folder `mcp-connect/` containing `mcp-connect.php`. The release workflow checks this.
- The `update.json` fields read by `Updater::from_update_json()`: `version`, `tag`, `requires`, `tested`, `requires_php`, `published`, `notes` and `sections`. Only add fields; never rename or remove them.
- **How a check works:**
  1. The updater fetches `github.com/…/releases/latest/download/update.json`, a plain download that isn't rate limited.
  2. If that fails, it falls back to the GitHub REST API (60 requests per hour per IP).
  3. A release without `mcp-connect.zip` is never offered. Don't re-add GitHub's source zip as a fallback.
- Results are cached in the `mcp_connect_github_release` site transient: 6 hours after a successful check, 1 hour after an error.

## Housekeeping

- Don't commit `vendor/`, `build/`, `.claude/` or `.claude/settings.local.json` (they're in `.gitignore`).
- Development-only files must be listed in `.distignore` so they stay out of the release zip. The zip should contain only the plugin files plus `LICENSE`.
- Security issues are reported privately via GitHub's "Report a vulnerability" (see `SECURITY.md`); never discuss them in public issues.
