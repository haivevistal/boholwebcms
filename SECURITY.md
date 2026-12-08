# Security policy

## Reporting a vulnerability

**Please don't open a public issue or pull request for a security problem.**

Report it privately instead:

- GitHub: **Security → Report a vulnerability** on this repository (private advisory), or
- Email **boholweb.wp@gmail.com** with the subject "BoholwebCMS security".

Include the BoholwebCMS version, what an attacker can do, and the steps to reproduce. We reply within 3 working days,
keep you informed while we fix it, and credit you in the changelog if you want.

## Supported versions

Security fixes go into the latest release. Update from **System Updates** in the admin, or with
`composer update` / a new download from https://boholwebcms.com.

## Keeping your site safe

- Never commit or upload `.env` — it holds your database password and `APP_KEY`.
- Point the web server at `public/` only.
- Set `APP_DEBUG=false` and `APP_ENV=production` on live sites.
- Give `roles.manage`, `extensions.install`, `extensions.edit_files` and `templates.edit_files` only to people you
  would trust with the whole server, and turn on two-factor sign-in for administrators.
