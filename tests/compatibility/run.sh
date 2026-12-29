#!/usr/bin/env bash
set -euo pipefail
cd /tmp
wp() { php -d memory_limit=512M /inputs/wp.phar --allow-root --skip-themes --quiet "$@"; }
install_site() {
    local dir=$1 prefix=$2
    cp -r /usr/src/wordpress "$dir"
    cd "$dir"
    wp config create --dbname=fixture --dbhost=127.0.0.1 --dbuser=fixture --dbpass=fixture \
        --dbprefix="$prefix" --skip-check --skip-salts --extra-php <<'PHP'
define('DISABLE_WP_CRON', true);
define('WP_ENVIRONMENT_TYPE', 'local');
define('WP_HTTP_BLOCK_EXTERNAL', true);
define('MAINWP_PACKAGE_FIXTURE', true);
$_SERVER['HTTPS']='on';
PHP
    wp core install --url="https://$dir.test" --title=Fixture --admin_user=qa_admin \
        --admin_password=disposable-only --admin_email=qa-child@example.test --skip-email
    cd ..
}
unpack() {
    php -r '$z=new ZipArchive; if ($z->open($argv[1])!==true || !$z->extractTo($argv[2])) exit(1);' "$1" "$2/wp-content/plugins"
}
php -r '$k=openssl_pkey_new(["private_key_bits"=>2048]); openssl_pkey_export_to_file($k,"/tmp/key.pem"); file_put_contents("/tmp/pub",base64_encode(openssl_pkey_get_details($k)["key"]));'
install_site dashboard dash_
unpack /inputs/mainwp.*.zip dashboard
unpack /inputs/connector.zip dashboard
wp --path=dashboard plugin activate mainwp admin-suite-unified-shop-extras-for-mainwp
i=0
for input in "$@"; do
    slug=${input%:*}
    version=${input#*:}
    ((++i))
    echo "Checking $slug $version"
    dir=child$i
    install_site "$dir" "site${i}_"
    unpack /inputs/mainwp-child.*.zip "$dir"
    unpack "/inputs/$slug.zip" "$dir"
    mkdir -p "$dir/wp-content/mu-plugins"
    cp /inputs/provider.php "$dir/wp-content/mu-plugins/"
    wp --path="$dir" user create qa_subscriber subscriber@example.test --role=subscriber --user_pass=fixture --porcelain >/dev/null
    wp --path="$dir" plugin activate mainwp-child
    wp --path="$dir" option update mainwp_child_pubkey "$(cat pub)"
    if [[ $slug = unified-shop-extras* ]]; then
        unpack /inputs/woocommerce.*.zip "$dir"
        wp --path="$dir" plugin activate woocommerce
        wp --path="$dir" option update uwe_enabled_modules '["class-product-presentation.php"]' --format=json
    else
        wp --path="$dir" option update synergetic_admin_suite_enabled_modules '["class-as-content-duplicator.php"]' --format=json
    fi
    wp --path="$dir" plugin activate "$slug"
    wp --path="$dir" plugin is-active "$slug"
    if [[ $slug != *-lite ]]; then
        wp --path="$dir" eval-file /inputs/source.php "$slug" "$version" denied | grep -Fx MAINWP_SOURCE_OK
    fi
    echo "Testing signed status and actions ($slug)"
    expected=MAINWP_PRO_OK
    if [[ $slug = *-lite ]]; then expected=MAINWP_REFUSAL_OK; fi
    receipt=$(wp --path=dashboard eval-file /inputs/verify.php "$dir" "$slug" "$version" normal)
    grep -Fx "$expected" <<<"$receipt"
    if [[ $expected == MAINWP_PRO_OK && ${MAINWP_REQUIRE_MODULES:-0} == 1 ]]; then
        grep -Fx MODULES_OK <<<"$receipt"
    fi
    if [[ $slug != *-lite ]]; then
        wp --path="$dir" eval-file /inputs/source.php "$slug" "$version" ready | grep -Fx MAINWP_SOURCE_OK
    fi
    if [[ $slug = unified-shop-extras ]]; then
        echo "Testing WooCommerce refusal"
        wp --path="$dir" plugin deactivate woocommerce
        wp --path=dashboard eval-file /inputs/verify.php "$dir" "$slug" "$version" ineligible | grep -Fx MAINWP_REFUSAL_OK
    fi
done
