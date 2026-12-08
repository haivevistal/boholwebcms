# Contributing to BoholwebCMS

Thanks for wanting to help! BoholwebCMS is maintained by [BoholwebWP](https://boholwebwp.com).

## Ask first — before any pull request

**Pull requests that weren't agreed on first are closed automatically.** This keeps the core small, stable and safe.

1. **Open an issue** describing the bug or the change you'd like to make.
2. Wait for a maintainer to reply and add the **`approved`** label to your issue.
3. Then open your pull request and link the issue (`Fixes #123`). A maintainer reviews every change before it is merged;
   nothing is merged automatically.

Security problems: **don't** use issues or pull requests — see [SECURITY.md](SECURITY.md).

## Good to know

- Extensions and templates don't need to go into the core: build them as packages
  (see the README, "Writing an extension" / "Writing a template") and publish them on the
  [BoholwebCMS Marketplace](https://boholwebcms.com/marketplace).
- Run the tests before you send a change: `php tests/standalone/run.php` and `php artisan test`.
- Never include `.env`, database dumps, logs, keys or anything from `storage/`.
- By contributing you agree that your contribution is licensed under the [MIT License](LICENSE).
