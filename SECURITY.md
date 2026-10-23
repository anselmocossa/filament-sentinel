# Security Policy

## Supported versions

| Version | Supported |
| ------- | --------- |
| 1.3.x   | Yes, fixes and security advisories |
| 1.2.x   | Security fixes only |
| < 1.2   | No |

Fixes land on the latest minor release. Please upgrade before reporting something you found on an older version.

## Reporting a vulnerability

Please do not open a public issue, discussion or pull request for a security problem.

Report it in one of two ways:

1. **GitHub private vulnerability reporting (preferred):** open
   [a draft advisory](https://github.com/anselmocossa/filament-sentinel/security/advisories/new).
   Only the maintainer sees it, the fix is prepared in a private fork, and you are credited on the published advisory.
2. **E-mail:** anselmo.cossa@enh.co.mz, with `[filament-sentinel]` in the subject.

Please include:

- the package version, plus the Filament, Laravel and PHP versions;
- the error page involved (500, 403, 404, 419, 503) and whether the request was authenticated;
- what was disclosed or what an attacker gains;
- the shortest steps that reproduce it, or a small proof of concept;
- the configuration that matters: `sentinel.show_exception_details`, `APP_DEBUG`, and whether the Livewire overlay is on.

### What to expect

- **First reply:** within 5 working days.
- **Assessment and severity:** within 10 working days of that reply.
- **Fix:** a patch release for a confirmed high or critical issue as soon as it is ready, lower severities on the next minor release.
- **Credit:** your name on the advisory and in the changelog, unless you prefer to stay anonymous.

If you get no reply within 10 working days, please send the e-mail again; it is a single maintainer, not a team.

## Scope

This package replaces error pages with ones that explain the error. An error page is shown to whoever triggered it, often unauthenticated, so **disclosure is the whole point of the boundary**: the page must explain enough to be useful and never more than the viewer is entitled to know.

**In scope:**

- Any exception detail, stack frame, file path, SQL statement, environment variable, configuration value, request header or session content shown on an error page while `sentinel.show_exception_details` is off. That is the central promise of this package.
- The same details reaching an unauthenticated visitor even when the setting is on, if the package is the reason the gate did not hold.
- The 403 page revealing more about a denial than the viewer should learn: a permission or role name, a policy class, a guard, or the existence of a record or resource that should not be discoverable.
- Reflected XSS or HTML injection through an exception message, a validation message, the request id, the `X-Request-Id` header, or `support_url` / `home_url`.
- Open redirect through `home_url` or `support_url` built from request input.
- An error page served from a shared cache to a different user, through cache headers the package sets on a personalised page.
- The request id being predictable or carrying data it should not, when it is used to correlate a report with a log entry.

**Out of scope:**

- `SENTINEL_SHOW_EXCEPTION_DETAILS=true` or `APP_DEBUG=true` in production. Switching diagnostics on is the operator's decision, and the package doing what the setting asks is not a defect. A leak while the setting is **off** is in scope.
- Wording, layout, branding or translation of an error page.
- The error itself. If your application throws a 500, the page reporting it is working.
- Findings against an unsupported version, or that depend on a deliberately insecure configuration of the host application.
- Vulnerabilities in Filament or Laravel themselves. Please report those upstream.

## Hardening in your own panel

Not vulnerabilities, but worth checking in production:

- Leave `sentinel.show_exception_details` unset, so it follows `APP_DEBUG` rather than being pinned on.
- Keep `APP_DEBUG=false` in production, which is what decides how much any error page may say.
- Point `support_url` and `home_url` at fixed, absolute URLs you control, never at something taken from the request.
- If you forward the request id to a support desk, treat it as a correlation key, not as proof of identity.
