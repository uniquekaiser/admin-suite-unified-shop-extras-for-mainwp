<?php
declare(strict_types=1);

namespace Synergetic\MainWPProducts\MainWP;

use RuntimeException;
use Throwable;
use WP_Error;

/** All Dashboard forms and agent tools use the same access, preview and execution path. */
trait ModuleOperations
{
    private const PORTABLE = [
        'admin-suite' => ['content-duplicator' => ['enable_row_actions', 'enable_admin_bar'], 'media-download' => []],
        SiteInventory::SHOP => ['product-presentation' => ['sale_price_polish', 'pdp_detail_polish', 'pdp_cart_polish', 'bundle_polish'], 'category-faqs' => []],
    ];

    private static function moduleState(object $site, string $product): array
    {
        $inventory = self::liveInventory($site, $product);
        if ($inventory['active_edition'] !== 'pro') {
            throw new RuntimeException();
        }
        $reply = ManagedConnection::manage($site, $product, 'list_modules_v1');
        $data = $reply['result'] ?? [];
        if (($reply['ok'] ?? null) !== true || ($data['product'] ?? '') !== $product
            || !is_array($data['modules'] ?? null) || !is_string($data['checksum'] ?? null)
            || !preg_match('/\A[a-f0-9]{64}\z/', $data['checksum'])) {
            throw new RuntimeException();
        }
        $modules = [];
        foreach (self::PORTABLE[$product] as $id => $fields) {
            $row = $data['modules'][$id] ?? [];
            if (is_bool($row['enabled'] ?? null) && is_array($row['fields'] ?? null)) {
                $modules[$id] = ['enabled' => $row['enabled'], 'fields' => array_values(array_intersect($fields, $row['fields']))];
            }
        }
        return ['target' => self::target($site, $product), 'version' => $inventory['pro']['version'],
            'modules' => $modules, 'checksum' => $data['checksum']];
    }

    public static function listModules(array $input): array|WP_Error
    {
        $site = self::site($input['site_id']);
        try {
            return is_wp_error($site) ? $site : self::moduleState($site, $input['product']);
        } catch (Throwable) {
            return new WP_Error('modules_unavailable', 'Check the Pro module contract, child permissions and WooCommerce eligibility.');
        }
    }

    public static function setModule(array $input): array|WP_Error
    {
        // @wp-test feature=product-mcp-abilities scenario=modules
        $site = self::site($input['site_id'], true);
        if (is_wp_error($site)) {
            return $site;
        }
        $product = $input['product'];
        $id = $input['module'];
        $enabled = $input['enabled'];
        try {
            $before = self::moduleState($site, $product);
            if (!isset($before['modules'][$id]) || !is_bool($enabled)) {
                throw new RuntimeException();
            }
            $preview = ['target' => $before['target'], 'module' => $id, 'current_value' => $before['modules'][$id]['enabled'], 'new_value' => $enabled];
            $plan = ['action' => 'module', 'url' => $site->url, 'state' => $before] + $preview;
            return self::review($input, $plan, $preview, static function () use ($site, $product, $before, $id, $enabled) {
                return Onboarding::locked('site-' . $site->id, static function () use ($site, $product, $before, $id, $enabled) {
                    $payload = $id . ':' . (int) $enabled . ':' . $before['checksum'];
                    $reply = ManagedConnection::manage($site, $product, 'set_module_v1', $payload);
                    $after = self::moduleState($site, $product);
                    if (($reply['ok'] ?? false) !== true || ($after['modules'][$id]['enabled'] ?? null) !== $enabled) {
                        return new WP_Error('module_unconfirmed', 'Check current module state before retrying.');
                    }
                    do_action('syn_products_changed', (int) $site->id, $product);
                    return ['outcome' => 'verified', 'module' => $id, 'enabled' => $enabled] + $after;
                });
            });
        } catch (Throwable) {
            return new WP_Error('module_unavailable', 'Read supported modules and request a fresh preview.');
        }
    }

    private static function profiles(string $product): array
    {
        $rows = get_user_meta(get_current_user_id(), 'syn_profiles_' . $product, true);
        return is_array($rows) ? $rows : [];
    }

    public static function listProfiles(array $input): array
    {
        return ['profiles' => self::profiles($input['product'])];
    }

    /** Capture one chosen portable field. No host, child ID, raw settings or credentials are persisted. */
    public static function profile(array $input): array|WP_Error
    {
        // @wp-test feature=product-mcp-abilities scenario=profiles
        $product = $input['product'];
        $name = $input['profile'];
        $action = $input['operation'];
        $profiles = self::profiles($product);
        $old = $profiles[$name] ?? null;
        if (!preg_match('/\A[a-z][a-z0-9_-]{0,39}\z/', $name) || ($action !== 'capture' && !$old)) {
            return new WP_Error('profile_missing', 'Choose a valid profile.');
        }
        if ($action === 'delete') {
            return self::review($input, compact('action', 'product', 'name', 'profiles'), ['delete' => $name, 'product' => $product],
                static function () use ($product, $name, $profiles) {
                    unset($profiles[$name]);
                    return self::saveProfiles($product, $profiles);
                });
        }
        $site = self::site($input['site_id'] ?? 0, true);
        if (is_wp_error($site)) {
            return $site;
        }
        try {
            $field = $action === 'capture' ? ($input['field'] ?? self::SETTINGS[$product]) : $old['field'];
            $state = self::moduleState($site, $product);
            $module = array_key_first(self::PORTABLE[$product]);
            if (empty($state['modules'][$module]['enabled']) || !in_array($field, $state['modules'][$module]['fields'], true)) {
                throw new RuntimeException();
            }
            $before = self::readSetting($site, $product, $field);
            $plan = ['url' => $site->url] + compact('action', 'product', 'name', 'state', 'before', 'profiles');
            $preview = ['profile' => $name, 'operation' => $action, 'target' => $state['target'], 'module' => $module, 'field' => $field];
            if ($action === 'capture') {
                $profiles[$name] = ['field' => $field, 'value' => $before['value']];
                if (count($profiles) > 50) {
                    return new WP_Error('profile_limit', 'Delete an unused profile first.');
                }
                return self::review($input, $plan, $preview + ['previous' => $old, 'value' => $before['value']],
                    static fn () => self::saveProfiles($product, $profiles));
            }
            if ($action !== 'apply' || !is_bool($old['value'] ?? null)) {
                throw new RuntimeException();
            }
            return self::review($input, $plan, $preview + ['current_value' => $before['value'], 'new_value' => $old['value']],
                static fn () => self::writeSetting($site, $product, $before, $old['value'], $field));
        } catch (Throwable) {
            return new WP_Error('profile_incompatible', 'Enable the matching module first and verify field support.');
        }
    }

    private static function saveProfiles(string $product, array $profiles): array|WP_Error
    {
        update_user_meta(get_current_user_id(), 'syn_profiles_' . $product, $profiles);
        return self::profiles($product) === $profiles ? ['outcome' => 'saved'] : new WP_Error('profile_storage', 'Could not save profiles.');
    }
}
