# MainWP operations pilot

## Rocket.net staging · 29 December 2026

The approved test used MainWP Dashboard 6.5.3 and its existing signed Child connection to site 97. The shared WordPress MCP adapter executed the connector abilities. Temporary development ZIPs retained their base version numbers. Use the digests below to distinguish them from published files.

| Product | Signed operation and independent readback | Profile result |
| --- | --- | --- |
| Admin Suite Pro | Disabled Content Duplicator and enabled it again. Discovery also returned Media Download. | Captured `enable_row_actions=true`, changed it to false, observed rejection of the old apply preview and applied a new preview to restore true. |
| Unified Shop Extras Pro | Enabled Product Presentation on the eligible WooCommerce child and disabled it after testing. Discovery also returned Category FAQs. | Captured `sale_price_polish=false`, changed it to true and restored false. The first stale-preview call lost its connection. A second complete cycle confirmed the stale refusal and a successful fresh apply. |

Each module change used a separate preview and confirmation. Each product returned the expected state on a fresh signed read. Both test profiles were deleted and their absence checked. No activation, deactivation or replacement of license seats took place.

After restoring the released builds, the Dashboard tree matched its original 17 files. The two child trees matched the 353 and 516 files in the corresponding official releases. The original module order and the previously absent Product Presentation option were restored. All five tracked module and settings options matched the pre-test snapshot in a fresh request. Temporary ZIPs and snapshots were removed. Both products again returned live active entitlements on the released connector.

Site 97 already had both licenses. No other eligible connected unlicensed staging child with approved saved test keys was identified. The other staging candidate was disconnected. Fresh onboarding, new Elite Licenser registrations and interrupted activation recovery remain open. The MCP checks established persisted settings. Visual checks of the Posts actions and sale styling, copying to a different child, a hosted Fleet refresh and a hosted batch or switch remain open.

## Development artifacts

The initial Pro rows identify the hosted pilot. Lite was exercised locally. The final local product builds include an explicit refusal on module state encoding failure.

| Development ZIP | SHA-256 |
| --- | --- |
| Dashboard pilot build | `00df955d2c7c06a0bbbf5c2667b95c53a31d9df90bab4fa9a409ff9824b0a01e` |
| Final local connector after wizard and refresh refinements | `111ccce10cafdcd91707d2d104aadae76c6f61b8fda4f8c686f20fc32a99a8e5` |
| Admin Suite Lite 3.2.0 | `90dc1b96d51a709aada6ef52cae946558a1c8911ed7d5966e67cbd728d2ed7c7` |
| Admin Suite Pro 3.2.0 | `9d221a1622e248ba8ae32196a826044114d4ff68c5e8a1f79a65d32cbf4a2c3d` |
| Unified Shop Extras Lite 1.12.0 | `100beb41e11bf1edf9aebfbd4ee9c5717aba35b3974f40a592f787eb1c137945` |
| Unified Shop Extras Pro 1.12.0 | `11a6a243b33cdce45f42f1b318225167ae701e1b1b4f300a86e42fea5928790c` |
| Final local unified-shop-extras-1.12.0 | `e363ae231842821b74206d0619bcc364ad61fb33c155e4293b245f0b6ae23c3e` |
| Final local unified-shop-extras-lite-1.12.0 | `5b1a395dd4cd526ea8e350e1a41dc924beaa68c193ff9cfecb3ddd0aa4e05b8b` |
| Final local admin-suite-3.2.0 | `c4e882ea712c4f54d2637b809b9d5e882ff1feeaf3a0210a7aa1fde5e430b7d9` |

## Local evidence

- The [strict native package gate](release-compatibility.md) ran with the final connector and all four development archives without overlays. It checked both signed Pro module markers, mutations and restoration for the six named fields, tampered and stale module requests, unsupported fields, Lite refusals and the WooCommerce refusal. License tests used the fixture provider.
- PHP contracts covered Dashboard inventory, signed request construction, encrypted key selection, publisher validation, selection changes, cross-user confirmation, skipped sites, replay, switching and rollback. The selection and switching checks use synthetic MainWP data. The same fixture checked sync deduplication, cached Fleet reads, successful and failed cron refreshes and WooCommerce exclusion.
- A local Chromium check with the rendered panel and simulated AJAX replies covered the wizard handoff, Lite preselection, cancellation, batch confirmation and module redraw. Fleet’s local operations contract ran separately. No hosted Add Site form or dedicated MCP Bridge server was changed.
- The [catalog generator](publisher-catalog.md) downloaded both current stable release pairs with GitHub digest checks. A disposable signing key and corresponding verification pin verified revision 2 and both extracted Pro trees. The generator rejected a non-increasing revision. No publisher key or catalog was deployed.

## Operator workflow

Use **Manage modules** in a product tab on an eligible Pro site. Read supported fields, preview the desired state, confirm and check the returned value. Save a named profile from an enabled module. To reuse it, select another compatible site and review the field and proposed value before applying. See [MCP commands](mainwp-mcp.md).

On Add Site, Admin Suite Lite selection becomes available when the signed catalog supplies an approved Lite package. Finish connecting the site and follow the setup link in the same browser tab. Review the target before confirming installation. Unified Shop Extras appears only after eligible WooCommerce inventory is available. No installation runs during site creation.

Select up to ten eligible rows for a single operation. Inspect skips and individual outcomes. Switching requires both editions to be installed. Keep deployment single-site until the remaining hosted checks pass. A failed request may leave the outcome unknown. Re-read inventory before retrying.

The optional Fleet columns read the connector cache and link to one product and site. A normal MainWP sync and confirmed changes schedule a deduplicated signed status read through WP-Cron. A successful license activation already records the verified snapshot. An unreachable child leaves the last successful status intact. Use the manual status control when cron is delayed.
