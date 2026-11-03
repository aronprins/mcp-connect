=== MCP Connect ===
Requires at least: 6.9
Tested up to: 7.1
Requires PHP: 7.4
Requires Plugins: mcp-adapter
Stable tag: 1.1.1
License: GPLv2 or later

Connect Claude and other AI apps to WordPress through the MCP Adapter, with guided setup and full control over what they can do.

== Description ==

MCP Connect builds on the official MCP Adapter plugin (WordPress.org slug: mcp-adapter), which it requires. WordPress won't activate MCP Connect until the adapter is active, and won't let you deactivate the adapter from the Plugins screen while MCP Connect is active. If the adapter still goes missing (deleted via FTP, deactivated with WP-CLI), every admin screen shows a warning with a one-click fix.

= Guided setup =

Tools → MCP Connect opens a guided setup until an AI app has connected: choose what the AI may do (Read only / Read and write / Everything), create a login (a dedicated user with an Application Password), then copy-ready instructions for Claude (web, desktop & mobile), Claude Desktop, Claude Code, WP-CLI and other MCP apps. A server self-test checks the endpoint and login, and a live indicator shows when your AI app connects.

= Tabs =

* Overview: connection status, Pause AI access (refuses every MCP request until resumed), Revoke all access.
* Abilities: 35 abilities with their own on/off switches; abilities from WordPress core and other plugins can be exposed or hidden, labelled as tool, resource or prompt, and optionally listed as named tools.
* Connections & logins: the default MCP address plus extra addresses, each with its own abilities, "who may connect" rule (MCP Connect logins only, chosen users, chosen roles, or anyone) and instructions for the AI. The default address can be switched off. Multiple AI logins, each with "new password" and "revoke".
* Settings: protected custom fields, activity log, MCP error log, MCP request log, sessions per user, session timeout, WP-CLI (STDIO) connection on/off, tool name prefix.
* Activity: every change made through abilities.

= Updates =

MCP Connect updates itself from its GitHub releases (github.com/aronprins/mcp-connect). New versions appear under Dashboard → Updates like any other plugin, and can install automatically.

= Abilities =

* Posts & pages (any post type): list types, find, get, create, update, trash, restore, permanently delete, list and restore revisions
* Media: find, upload from URL, edit details, delete
* Categories, tags & custom taxonomies: list, find, create, update, delete
* Comments: find, approve/unapprove/spam/trash, reply, delete
* Classic menus: list, add item, remove item
* Users: find (off by default, personal data)
* Site settings: read, update (title, tagline, homepage, timezone, formats, reading/discussion). Site URL, admin email and permalinks are deliberately not changeable.
* Plugins & themes: list plugins, activate, deactivate, list themes
* Block editor reference: list block types and block patterns

= Safety =

* Switched-off abilities are not registered at all.
* Every ability checks the normal WordPress capabilities of the connected user.
* By default only passwords created by MCP Connect can use MCP; other Application Passwords are refused.
* Extra connections don't include the adapter's generic discover/execute tools, so they can only use the abilities ticked for them.
* Abilities are tagged read-only / destructive, so AI apps can ask for approval on destructive tools.
* MCP Connect and the MCP Adapter cannot be deactivated through the plugin abilities.

== Installation ==

1. Install and activate the MCP Adapter (Plugins → Add New, search "MCP Adapter"). After uploading MCP Connect, WordPress also offers an "Install dependencies" link on the Plugins screen.
2. Upload and activate MCP Connect. You are taken to Tools → MCP Connect to finish setup.

Claude's web and mobile apps connect from Anthropic's servers, so the site must be publicly reachable over HTTPS. For local or private sites use the Claude Desktop, Claude Code or WP-CLI option.

== Troubleshooting ==

If the self-test says the login was rejected and your host uses Apache with PHP-CGI/FastCGI, the Authorization header is probably being dropped. Add this to the top of .htaccess:

SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1

== Translations ==

MCP Connect is fully translatable (text domain `mcp-connect`) and ships with Dutch (nl_NL). It follows each user's own admin language. To add a language, translate `languages/mcp-connect.pot` with a tool such as Poedit and save the result as `languages/mcp-connect-{locale}.po` and `.mo`, or put the files in `wp-content/languages/plugins/`, where they survive updates and take precedence.

== Changelog ==

= 1.1.1 =
* Updates: update checks now read a small update.json from each GitHub release instead of the GitHub API, so sites on shared hosting no longer run into GitHub's rate limit.
* Updates: a release is only offered when its mcp-connect.zip is attached; GitHub's source zip is no longer used as a fallback.
* Updates: "View details" no longer shows the changelog twice.
* Fixed PHP 8.4 deprecation notices.

= 1.1.0 =
* Updates from GitHub releases: update notices, one-click and automatic updates, "View details" with changelog.
* Connections: extra MCP addresses with their own abilities, access rules and AI instructions; the default address can be switched off.
* Who may connect: MCP Connect logins only (new default), chosen users, chosen roles or anyone.
* Multiple AI logins with per-login new password and revoke.
* Pause AI access switch.
* Other plugins' abilities can be listed as named tools; resources and prompts are labelled.
* Settings for MCP error and request logging, sessions, the WP-CLI connection and the tool name prefix.
* WP-CLI tab in the connection instructions.
* Instructions for the AI, sent when an app connects.
* Fully translatable, with a complete Dutch (nl_NL) translation included.

= 1.0.0 =
* First release.

== Developers ==

* `mcp_connect_definitions` – add, change or remove ability definitions.
* `mcp_connect_post_types` – limit or extend the post types content abilities can touch.
