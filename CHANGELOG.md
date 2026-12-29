# Changelog

## 0.3.0 - 2026-12-29

- [NEW] Manage supported Pro modules and reusable setting profiles from the Dashboard or MCP with preview and confirmation.
- [NEW] Review up to ten sites for installation, activation or edition switching with independent results.
- [NEW] Continue setup after Add Site and open eligible sites from Fleet status columns.
- [IMPROVE] Refresh signed status after MainWP sync and verified changes.
- [DEV] Generate and verify a signed publisher catalog from both stable product releases.

## 0.2.1 - 2026-12-28

- [FIX] Recognize licensed Unified Shop Extras Pro installations using either licensing adapter name when sourcing packages from the Dashboard.
- [FIX] Show a failed status when an incomplete refresh record has no error code.
- [COMPAT] Load the Admin Suite request helper only when the compatibility adapter is used.
- [DEV] Test signed status, license activation and reversible settings against both products' published Lite and Pro packages before release.

## 0.2.0 - 2026-11-27

- [NEW] List managed sites and check Lite, Pro, license, and WooCommerce eligibility through the MainWP MCP Bridge.
- [NEW] Use MCP to install or activate either edition one site at a time and activate Pro using a key already saved on the Dashboard.
- [NEW] Read and change Show duplicate actions in Admin Suite Pro and Sale price polish in Unified Shop Extras Pro on child sites running a compatible product build.
- [SECURITY] Require a fresh, single-use preview for MCP writes and refuse changes when the target, package, saved credential, or settings have changed.
- [COMPAT] Declare PHP 8.3 as the minimum required by MainWP Dashboard 6.5.

## 0.1.0 - 2026-11-27

- [NEW] View per-site Lite, Pro, and license status on the Admin Suite and Unified Shop Extras tabs. Unified Shop Extras site actions require active, supported WooCommerce.
- [NEW] Refresh product status over the signed MainWP Child connection and retain the last confirmed result when a child is unreachable.
- [NEW] Install Pro from a licensed Dashboard copy that matches the signed publisher manifest. Activate the installed edition in a separate step.
- [NEW] Confirm Pro activation on each child using a one-time key, an encrypted site override, or an encrypted product default.
- [NEW] Verify signed package catalogs even while Lite downloads are pending. Enable Lite installation per product once an approved download is available.
- [SECURITY] Require site edit access for remote operations. Verify delivered packages and expire temporary download links after use.
- [COMPAT] Requires MainWP Dashboard 6.5, WordPress 6.9, and PHP 8.2 or later.
