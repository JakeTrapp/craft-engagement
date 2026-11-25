# Follow-up for MCP support

- Review/rebase `agent/mcp-support` onto the `agent/review-security-tests` result before final approval; it advanced to `0e76073` during this pass. No merge/rebase was performed here.
- Run the database/integration and browser suites against this branch in the reviewed disposable test environment. The inherited runners here require DDEV, which is unavailable. Verify saved overrides and native field settings survive reload for all three types; verify editor, read-only, hidden-field, draft, peer-entry, and multisite restrictions.
- Test actual authenticated MCP discovery and calls with read/write/admin OAuth scopes, and a full Craft 5.12.0 installation if that compatibility is needed. Only the 5.12.0 serializer compatibility was exercised here.
- Resolve inherited Composer advisories with a compatible Craft/dependency upgrade: locked Craft 5.12.1 pins Twig to `~3.30.0`, blocking the attempted targeted update. Audit reported 9 Twig and 6 WebAuthn advisories; no advisories were ignored. This plugin's lockfile is a development/test lock and is not exported to customers; check the consuming site's own dependencies separately.
- Install the PHPStan executable if the inherited `composer phpstan` script is required; `craftcms/phpstan` supplies configuration only. No real credentials were discovered or rotated in this pass.
