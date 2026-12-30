# Security Policy

## Reporting a vulnerability

Please don’t report security problems in public issues.

Use GitHub’s [private vulnerability reporting](https://github.com/JakeTrapp/craft-engagement/security/advisories/new) instead. Include:

- The Engagement and Craft CMS versions
- What an attacker could do, and what access they’d need
- Steps to reproduce it on a site you own

You can expect a first reply within a week, and updates while a fix is in progress.

## Supported versions

Security fixes go into the latest release of Engagement. Please update to it before reporting, and check that the problem is still there.

## Severity

Reports are rated critical, high, moderate or low. After a fix is released, update within:

| Severity | Recommended update timing |
| --- | --- |
| Critical | As soon as possible |
| High | Within 30 days |
| Moderate | Within 90 days |
| Low | At your convenience |

## Disclosure

Security advisories are published 30 days after the release that contains the fix. Please don’t share details before then. Reporters are credited in the advisory unless they ask not to be. There’s no paid bounty.

## Out of scope

- Problems that need an administrator account or `allowAdminChanges` turned on
- Vulnerabilities in Craft CMS or third-party libraries (please report those to their maintainers)
- Output from automated scanners without a demonstrated impact
