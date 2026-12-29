<?php
declare(strict_types=1);

// Synthetic Dashboard, real selection, stale-state, switch, rollback and cached status logic.
namespace MainWP\Dashboard {
    class MainWP_DB {
        static function instance() { return new self(); }
        function get_website_by_id($id) {
            return in_array($id, [1, 2], true) ? (object) [
                'id' => $id, 'name' => 'fixture', 'url' => 'https://fixture.test', 'dtsSync' => time(),
                'plugins' => json_encode($GLOBALS['plugins'][$id]),
            ] : null;
        }
        function get_json_website_option($s, $k, $d) { return $d; }
        function update_website_values(...$args) {}
        function update_website_option($id, $key, $value) { $GLOBALS['cached'][$id][$key] = $value; return true; }
        function get_website_options_array($site, $keys) { return $GLOBALS['cached'][$site->id] ?? []; }
        function get_website_option($site, $key, $default) { return $key === 'support_advanced_sign' ? 1 : $default; }
    }
    class MainWP_Connect {
        static function fetch_url_authed($site, $action, ...$args) {
            global $product, $files, $reachable, $binder, $reads;
            ++$reads;
            $request = $binder(['function' => $action], $site, $action, [], true);
            $prefix = 'synergetic_' . str_replace('-', '_', $product);
            check($request[$prefix . '_operation'] === 'status_v1' && $site->verify_certificate === 1, 'status-only transport');
            if (!$reachable) return ['error' => 'offline'];
            return [$prefix => ['ok' => true, 'result' => [
                'product' => $product, 'contract_version' => 1, 'edition' => 'pro',
                'plugin_basename' => $files['pro'], 'version' => '3.2.0', 'woocommerce_eligible' => true,
                'capabilities' => ['status' => true],
                'license' => ['entitlement_active' => true, 'updates_allowed' => true, 'state' => 'valid'],
            ]]];
        }
    }
    class MainWP_System_Utility {
        static function can_edit_website($s) { return $s->id === 1; }
    }
}
namespace Synergetic\MainWPProducts\MainWP {
    class ManagedConnection {
        public static function ready($s) { return true; }
        public static function call($s, $action, $args) {
            global $plugins, $fail;
            if ($action === 'get_all_plugins') {
                return ['data' => $plugins[$s->id]];
            }
            foreach ($plugins[$s->id] as &$plugin) {
                if ($plugin['slug'] === $args['plugin'] && $plugin['slug'] !== $fail) {
                    $plugin['active'] = $args['action'] === 'activate';
                }
            }
            return [];
        }
    }
}
namespace {
    use Synergetic\MainWPProducts\MainWP\Abilities;
    use Synergetic\MainWPProducts\MainWP\Dashboard;
    use Synergetic\MainWPProducts\Release\PublisherCatalog;
    const DB_NAME = 'test', DAY_IN_SECONDS = 86400;
    class WP_Error {
        function __construct(public string $code, ...$rest) {}
        function get_error_code() { return $this->code; }
    }
    function is_wp_error($item) { return $item instanceof WP_Error; }
    function wp_json_encode($value) { return json_encode($value); }
    function wp_strip_all_tags($value) { return strip_tags($value); }
    function mainwp_current_user_can(...$args) { return true; }
    function get_current_user_id() { return $GLOBALS['actor']; }
    function set_transient($k, $v, $ttl) { $GLOBALS['cache'][$k] = $v; return true; }
    function get_transient($k) { return $GLOBALS['cache'][$k] ?? false; }
    function delete_transient($k) { unset($GLOBALS['cache'][$k]); return true; }
    function wp_parse_url($url, $component) { return parse_url($url, $component); }
    function wp_doing_cron() { return $GLOBALS['cron']; }
    function add_filter($name, $callback, ...$args) { $GLOBALS['binder'] = $callback; }
    function remove_filter(...$args) { unset($GLOBALS['binder']); }
    function wp_next_scheduled($name, $args) { return $GLOBALS['scheduled'][json_encode($args)] ?? false; }
    function wp_schedule_single_event($time, $name, $args) {
        check($name === 'syn_products_refresh', 'event name');
        $GLOBALS['scheduled'][json_encode($args)] = $time;
        ++$GLOBALS['queued'];
    }
    function do_action(...$args) { $GLOBALS['events'][] = $args; }
    function __($label, $domain) { return $label; }
    function current_user_can(...$args) { return true; }
    function plugin_basename($file) { return $file; }
    function check($ok, $name) { if (!$ok) throw new RuntimeException($name); }
    $wpdb = new class {
        public $options = 'options';
        function prepare($sql, $v) { return $sql; }
        function get_var($sql) { return '1'; }
    };
    require __DIR__ . '/../src/Release/PublisherCatalog.php';
    foreach (['ProductRequest', 'SiteInventory', 'Onboarding', 'Abilities', 'Dashboard'] as $file) {
        require __DIR__ . '/../src/MainWP/' . $file . '.php';
    }
    $actor = 1;
    foreach (PublisherCatalog::PRODUCTS as $product => $files) {
        $fail = '';
        $plugins[1] = $plugins[2] = [
            ['slug' => 'mainwp-child/mainwp-child.php', 'active' => true],
            ['slug' => $files['lite'], 'active' => true, 'version' => '3.2.0'],
            ['slug' => $files['pro'], 'active' => false, 'version' => '3.2.0'],
            ['slug' => 'woocommerce/woocommerce.php', 'active' => true, 'version' => '10.5.2'],
        ];
        $args = ['product' => $product, 'operation' => 'switch_pro', 'site_ids' => [1, 2]];
        $dry = ['dry_run' => true];
        check(is_wp_error(Abilities::bulk(['site_ids' => [1, 1]] + $args + $dry)), 'duplicate');
        $plan = Abilities::bulk($args + $dry);
        check(isset($plan['sites'][1]['skipped']) && !isset($plan['sites'][0]['preview_token']), 'scope');
        $confirm = $args + ['confirm' => true, 'preview_token' => $plan['preview_token']];
        $actor = 2;
        check(is_wp_error(Abilities::bulk($confirm)), 'operator');
        $actor = 1;
        check(is_wp_error(Abilities::bulk(['site_ids' => [1]] + $confirm)), 'selection');
        $results = Abilities::bulk($confirm);
        check(array_column($results['sites'], 'outcome') === ['edition_switched', 'skipped'], 'switch');
        check(is_wp_error(Abilities::bulk($confirm)), 'replay');
        $args['operation'] = 'switch_lite';
        $fail = $files['lite'];
        $plan = Abilities::bulk($args + $dry);
        $results = Abilities::bulk($args + ['confirm' => true, 'preview_token' => $plan['preview_token']]);
        check($results['sites'][0]['outcome'] === 'switch_rolled_back' && $plugins[1][2]['active'], 'rollback');
        $dashboard = (new ReflectionClass(Dashboard::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(Dashboard::class, 'file'))->setValue($dashboard, 'addon/addon.php');
        $scheduled = [];
        $queued = 0;
        $synced = MainWP\Dashboard\MainWP_DB::instance()->get_website_by_id(1);
        $dashboard->schedule($synced);
        $dashboard->schedule($synced);
        check($queued === 1 && isset($scheduled[json_encode([1, $product])]), 'deduplicated sync');
        $providers = $dashboard->providers([]);
        $read = $providers[$product === 'admin-suite' ? 'admin_suite' : 'shop_extras']['mainwp_products']['read_cached'];
        $rows = $read([1 => true, 2 => true]);
        check(array_keys($rows) === [1] && $rows[1]['state'] === 'unknown', 'cached scope');
        $reads = 0;
        $cron = false;
        $dashboard->automatic(1, $product);
        check($reads === 0, 'cron only');
        $cron = $reachable = true;
        $dashboard->automatic(1, $product);
        check($read([1 => true])[1]['state'] === 'good' && $reads === 1, 'read cached refreshed status');
        $reachable = false;
        $dashboard->automatic(1, $product);
        check($read([1 => true])[1]['state'] === 'unknown' && $reads === 2, 'unreachable refresh');
        check(isset($cached[1][Synergetic\MainWPProducts\MainWP\Onboarding::statusKey($product)]), 'keep previous snapshot');
        if ($product !== 'admin-suite') {
            $plugins[1][3]['active'] = false;
            $dashboard->automatic(1, $product);
            check($read([1 => true]) === [] && $reads === 2, 'shop eligibility');
            check(isset(Abilities::bulk($args + $dry)['sites'][0]['skipped']), 'ineligible');
        }
    }
    check(count($events) === 4, 'post-change refresh');
    echo "Dashboard operations contract passed.\n";
}
