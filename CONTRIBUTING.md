# Contributing to MCP Connect

Thanks for helping out! Bug reports, translations and pull requests are all welcome.

## Reporting bugs and ideas

Open an [issue](https://github.com/aronprins/mcp-connect/issues/new/choose). For bugs, include the MCP Connect, MCP Adapter, WordPress and PHP versions, which AI app you use, and the steps to reproduce. **Security problems go through private reporting instead, see [SECURITY.md](SECURITY.md).**

## Development setup

You need PHP 7.4+, [Composer](https://getcomposer.org/) and a WordPress 6.9+ site with the [MCP Adapter](https://wordpress.org/plugins/mcp-adapter/) plugin active.

```sh
git clone https://github.com/aronprins/mcp-connect.git wp-content/plugins/mcp-connect
cd wp-content/plugins/mcp-connect
composer install
```

The plugin has no build step: the PHP, CSS and JS in the repository are what ships.

## Coding standards

The code follows the [WordPress Coding Standards](https://developer.wordpress.org/coding-standards/) and must stay compatible with PHP 7.4. Before opening a pull request, run:

```sh
composer lint    # PHP syntax check
composer phpcs   # WordPress Coding Standards + PHP compatibility
composer phpcbf  # fixes what it can automatically
```

The same checks run on every pull request.

A few project conventions:

- Every user-facing string is translatable with the `mcp-connect` text domain.
- Every ability checks the connected user's normal WordPress capabilities. Abilities that change or delete things are tagged as such.
- Keep new abilities off by default if they expose personal data.

## Pull requests

- Keep each pull request focused on one change, and describe what it changes and why.
- Don't bump version numbers or edit the changelog; that happens at release time.
- If you change user-facing strings, you don't need to update the translation files. We refresh them before each release.

## Translations

See the **Translations** section in the [README](README.md). Send a new or updated `.po` file as a pull request.

## License

By contributing, you agree that your contributions are licensed under the [GPL-2.0-or-later](LICENSE), like the rest of the plugin.
