# Manage products through MainWP MCP

Use the [MainWP MCP Bridge](https://github.com/uniquekaiser/mainwp-mcp-bridge) on the Dashboard with a supported WordPress MCP Adapter. The add-on registers the `synergetic-mainwp-products` WordPress abilities namespace with the bridge. In dedicated-server mode the bridge publishes these abilities under `/wp-json/mcp/mainwp`. In existing-server mode, use the adapter's ability discovery and execution tools with the full WordPress ability ID.

Authenticate as a WordPress administrator with access to the MainWP extension. The add-on uses MainWP site visibility and checks edit access before changing a site. The bridge's safe mode and tool policy also apply. The MainWP native Remote MCP catalog is separate from the bridge.

| WordPress ability suffix | Dedicated MCP tool | What an agent can do |
| --- | --- | --- |
| `list-modules` | `synergetic_mainwp_products__list_modules` | Discover supported Pro modules, their current states and portable fields. |
| `set-module` | `synergetic_mainwp_products__set_module` | Set an explicit boolean `enabled` on one `module` and verify a fresh signed read. |
| `list-profiles` | `synergetic_mainwp_products__list_profiles` | List the current operator’s saved values for one product. |
| `profile` | `synergetic_mainwp_products__profile` | Capture one field, apply a saved value or delete the profile. |
| `bulk-onboard` | `synergetic_mainwp_products__bulk_onboard` | Preview and confirm one onboarding operation on up to ten explicit sites. |
| `list-sites` | `synergetic_mainwp_products__list_sites` | List scoped site IDs, Lite and Pro states, cached licensing and WooCommerce eligibility for one product. |
| `get-status` | `synergetic_mainwp_products__get_status` | Read one site's synced inventory and signed live license status when the child supports it. |
| `onboard-site` | `synergetic_mainwp_products__onboard_site` | Install an approved Lite or Pro package, activate an installed edition, or activate the Pro license from a saved key. |
| `get-setting` | `synergetic_mainwp_products__get_setting` | Read the approved setting for one site and product. |
| `update-setting` | `synergetic_mainwp_products__update_setting` | Preview and change the approved setting and verify it on the child. |

Use `admin-suite` or `unified-shop-extras` as the product. For onboarding, request one operation per call with `install_lite`, `install_pro`, `activate_lite`, `activate_pro`, or `activate_license`. Installation uses the [publisher catalog](publisher-catalog.md). Pro is packaged from the active, licensed Dashboard copy. License activation uses the encrypted site override or product default saved in the Dashboard.

Settings use the product's own settings validation and a checksum from the child. This pilot exposes the Content Duplicator **Show duplicate actions** toggle (`enable_row_actions`) in Admin Suite Pro and the Product Presentation **Sale price polish** toggle (`sale_price_polish`) in Unified Shop Extras Pro. The module must be enabled on a managed product build with the signed settings contract. Unified Shop Extras also requires an eligible WooCommerce site.

## Development contract

Use the matching child builds for module discovery, changes and named fields. The published 0.2.1 connector has the original five abilities. Omit `field` on the original setting calls to keep using their pilot defaults.

| Product | Toggleable module | Named boolean fields while enabled |
| --- | --- | --- |
| Admin Suite | `content-duplicator` | `enable_row_actions`, `enable_admin_bar` |
| Admin Suite | `media-download` | None |
| Unified Shop Extras | `product-presentation` | `sale_price_polish`, `pdp_detail_polish`, `pdp_cart_polish`, `bundle_polish` |
| Unified Shop Extras | `category-faqs` | None |

For example, preview enabling Product Presentation on a selected, eligible test site. Substitute its MainWP ID.

```json
{"site_id":1,"product":"unified-shop-extras","module":"product-presentation","enabled":true,"dry_run":true}
```

Use `profile` with a lowercase name beginning with a letter, up to 40 letters, digits, underscores or hyphens. Set `operation` to `capture` with a source `site_id` and `field`, then `apply` with the target `site_id`. Preview and approve each operation separately. A profile contains one field and boolean value. Each operator can store 50 per product. Review the previous value before replacing a profile. Use `delete` with just the product, profile and approval parameters. Enable a required module separately.

For `bulk-onboard` use `site_ids` in place of `site_id`. Inspect the sites and skips. Confirm using the same ordered selection within five minutes. The connector rechecks each site's permissions, eligibility, inventory and source. Results are independent. A batch runs sequentially in one request. If interrupted, read every target before preparing a new selection. Both onboarding tools also support `switch_lite` and `switch_pro` between installed editions. The connector verifies the old edition is inactive before activating its replacement. It attempts rollback only when it confirms both editions are inactive and the original version is unchanged.

## Approve a change

1. Call the write ability with the site, product, intended operation or value, and `dry_run: true`. Show the returned changes to the operator and get their approval.
2. Use the same arguments with `confirm: true` and the original `preview_token`, omitting `dry_run`. On the dedicated bridge with confirmation required, this call issues the bridge's `confirmation_token`. Resubmit the same arguments with both tokens and `user_confirmed: true` to apply the change. On a shared server the add-on token and `confirm: true` apply the change.
3. Read status or the setting after the write. If the preview expires or the underlying state changes, request a fresh preview and approval.

The add-on preview expires after five minutes and is bound to the WordPress user, target, operation and observed state. License keys are entered through the Dashboard and stay out of MCP arguments and results. Confirmed previews are single-use.

## Local verification

WordPress 7.1.3, MainWP Dashboard and Child 6.5, MainWP MCP Bridge 0.5.0, and MCP Adapter 0.7.2 ran in a disposable fixture. The [runtime checks](../tests/mcp-abilities-runtime.php) installed and separately activated Lite and Pro for both products, activated the Pro licenses using saved fixture keys and a simulated provider, and confirmed entitlement through signed Child requests. The checks also refused a subscriber, an out-of-scope site, a replayed or mismatched preview, and Unified Shop Extras operations after WooCommerce was deactivated.

Authenticated MCP HTTP calls discovered all five tools and completed preview, confirmation, signed setting update, and readback for both products on the dedicated bridge. The shared Adapter endpoint also completed an Admin Suite setting change through generic ability execution. See [the development pilot](operations-pilot.md) for hosted module and profile evidence and the outstanding fresh activation check.
