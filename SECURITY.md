# Security policy

MCP Connect lets AI apps read and change a WordPress site, so we take security reports seriously.

## Reporting a vulnerability

**Please don't open a public issue.** Report it privately through GitHub instead:

1. Go to the [Security tab](https://github.com/aronprins/mcp-connect/security) of this repository.
2. Click **Report a vulnerability** and describe the problem: what an attacker can do, the steps to reproduce it, and the MCP Connect, MCP Adapter, WordPress and PHP versions involved.

We aim to reply within a few working days. Once a fix is released, we'll credit you in the changelog and the security advisory, unless you'd rather stay anonymous.

## Supported versions

Only the latest release gets security fixes. Sites pick up new releases automatically through the built-in updater (see the README), so please update before reporting.

## In scope

- Any way an MCP client or a logged-in user can get around MCP Connect's switches, access rules or capability checks.
- Leaks of Application Passwords or other secrets.
- The updater: anything that could make a site install a package that isn't an official release from this repository.
- XSS, CSRF and similar issues in the admin screens.

Problems in WordPress core, the MCP Adapter plugin or an AI app itself should go to those projects.
