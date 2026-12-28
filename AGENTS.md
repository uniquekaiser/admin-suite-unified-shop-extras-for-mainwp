# MainWP connector

Preserve the single-site scope, authenticated Child transport, product-specific permissions, WooCommerce gate and credential redaction. Keep public test fixtures synthetic. Never commit private releases, keys or local configuration.

## Required compatibility checks

Follow [release compatibility](docs/release-compatibility.md) and syn-release for every release. Run the PHP contract suite, package tests and the native signed compatibility runner with the final connector ZIP against both current product releases. Test all four archives without overlays. Record versions, SHA-256, refusals and gaps. Compare the runner revision pinned by each product with the current gate when it changes.

The release workflow must publish only the tested artifact after mainwp-compatibility succeeds. Missing private access or an unsupported release blocks publication. Never trigger publication to debug a check. A local synthetic pass is separate from Rocket.net and Elite Licenser acceptance.
