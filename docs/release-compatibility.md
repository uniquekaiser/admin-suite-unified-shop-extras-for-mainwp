# MainWP release compatibility

A product release must ship working Child operations in both editions. The connector must consume those operations from the ZIPs customers install. Missing credentials, missing assets or partial tests block publication.

## Release sequence

1. Build Lite and Pro in the product release job. Its compatibility job uses the reviewed runner pinned from this repository, resolves the latest stable connector release and verifies the ZIP digest supplied by GitHub. It tests the exact candidate archives from the build job.
2. For a connector release, build once and pass the same artifact to the compatibility and publish jobs. Verify both private repositories' latest stable releases. The job uses the Actions secret `MAINWP_PRODUCTS_READ_TOKEN` only during download. Give a fine-grained token **Contents read** for the two product repositories only. Do not use a personal login, publish private ZIPs, expose the credential on pull requests or pass it to the test containers.
3. Publish only after the appropriate compatibility job passes. Review the immutable test revision in both product workflows when this runner changes. Keep an overlapping contract during upgrades so the currently released counterpart continues to work. Record the candidate source revision, asset digests, compatibility outcome and run URL. Regenerate the signed catalog from the exact published packages before deploying from the Dashboard.
4. For the first rollout, merge the runner first, then release the two products against connector v0.2.0. Require both product releases and the read credential before publishing the next connector. Earlier product packages lack handlers and must fail this gate. Existing sites still have inventory while awaiting a supported update.

## Local checks

Use a fresh, private temporary directory for each download. The runner requires Python 3.10+, Docker with Linux amd64 containers, curl and authenticated GitHub CLI for downloads. Shell examples run at the connector root. Replace paths with the local final ZIPs and remove temporary downloads after the run.

```sh
python3 -B tests/compatibility/test_packages.py
python3 -B tests/compatibility/fetch.py connector /tmp/clean-run/released-addon
python3 tests/compatibility/check.py --connector /tmp/clean-run/released-addon/*.zip --packages /path/to/final-product-zips --product admin-suite
python3 tests/compatibility/check.py --connector /tmp/clean-run/released-addon/*.zip --packages /path/to/final-product-zips --product unified-shop-extras
python3 -B tests/compatibility/fetch.py products /tmp/clean-run/released-products
python3 tests/compatibility/check.py --connector dist/*.zip --packages /tmp/clean-run/released-products
```

Omit `--product` to require all four ZIPs. Use `--cache` for the pinned WordPress plugin downloads. SHA-256 checks still apply. A coordinated development run may supply all five candidate ZIPs. Never overlay source files onto a packaged edition.

## What a pass proves

The runner uses digest-pinned WordPress 7.1.2 with PHP 8.3, MariaDB 11.4, WP-CLI 2.12, Dashboard and Child 6.5, and WooCommerce 10.5.2. It creates disposable sites on an isolated Docker loopback network with generated connection keys. The test invokes the packaged request binder, native Dashboard signer and Child dispatch in separate WordPress processes. CLI simulates HTTPS termination and an isolated provider intercepts licensing. No real license seats are used.

- Check edition, plugin path, version, capability and license response through the connector inventory parser. Verify all five WordPress abilities are registered.
- Deny unsigned, legacy, modified, unauthorized and replayed activation requests. Verify provider rejection, entitlement readback, existing-license protection and Pro source eligibility before and after activation.
- Reverse one pilot field in each Pro product, refuse modified and stale requests, independently read back and restore. Refuse activation and settings on Lite or when WooCommerce is inactive.
- The gate does not certify a live HTTPS connection, remote ZIP delivery, the external MCP Bridge, a real Elite Licenser seat, the publisher key, Fleet or a wider WordPress/MainWP matrix. Those require their separate acceptance checks.

## Local P0 results

Both the v0.2.0 release ZIP and the revised connector build passed with candidates based on Admin Suite 3.1.3 and Unified Shop Extras 1.11.9. The four original release ZIPs were rejected for missing Child handlers. Candidate builds retain the source version until a separate release. The two sets of packages are distinct.

The connector recognizes the current Unified Shop Extras licensing adapter and the previous name. The product keeps the previous name as a Pro-only alias for the v0.2.0 Dashboard source check.

See the [roadmap](development-plan.md), [publisher catalog](publisher-catalog.md) and [MCP guide](mainwp-mcp.md) for remaining work.

## Development module gate

Run `python -B tests/compatibility/check.py --connector PATH_TO_FINAL_ZIP --packages DIRECTORY_OF_FOUR_ZIPS --require-modules`. The strict mode requires both Pro module markers. Keep the default overlap check for legacy stable counterparts. See [pilot evidence](operations-pilot.md). Both product workflows currently pin `d247440cb365199f1fcae134fae04db28ec20509`. The new checks extend the Python runner, shell receipt and signed verification script. Pin their reviewed commit after it is available remotely. Require strict mode for the connector once both latest product releases support it. Do not run the publication workflow to test this transition.
