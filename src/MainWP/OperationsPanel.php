<?php
declare(strict_types=1);
namespace Synergetic\MainWPProducts\MainWP;

final class OperationsPanel
{
    private const ACTION = 'syn_products_manage';

    public static function boot(string $file): void
    {
        add_action('wp_ajax_' . self::ACTION, static function () use ($file): void {
            check_ajax_referer(self::ACTION);
            $name = sanitize_key(wp_unslash($_POST['tool'] ?? ''));
            $args = json_decode(wp_unslash((string) ($_POST['params'] ?? '')), true);
            if (!current_user_can('manage_options') || !\mainwp_current_user_can('extension', dirname(plugin_basename($file)))
                || !is_array($args) || !in_array($name, ['list-modules', 'set-module', 'get-setting', 'update-setting', 'profile', 'list-profiles', 'bulk-onboard'], true)) {
                wp_send_json_error('Request unavailable.', 403);
            }
            $ability = wp_get_ability(Abilities::SLUG . '/' . $name);
            if (!$ability) {
                wp_send_json_error('Ability unavailable.', 400);
            }
            $result = $ability->execute($args);
            if (is_wp_error($result)) {
                wp_send_json_error($result->get_error_code(), 409);
            }
            wp_send_json_success($result);
        });
    }

    public static function render(string $file, string $product, bool $lite, bool $pro): void
    {
        if (!function_exists('wp_get_ability')) {
            return;
        }
        wp_enqueue_script('syn-products', plugins_url('assets/operations.js', $file), [], (string) filemtime(dirname($file) . '/assets/operations.js'), true);
        ?>
        <div id="syn-products" data-product="<?php echo esc_attr($product); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce(self::ACTION)); ?>">
            <p><label>For 1–10 selected sites
            <select id="syn-operation">
                <?php if ($lite) : ?><option value="install_lite">Install Lite</option><?php endif; ?>
                <?php if ($pro) : ?><option value="install_pro">Install Pro</option><?php endif; ?>
                <option value="activate_lite">Activate Lite</option>
                <option value="activate_pro">Activate Pro</option>
                <option value="activate_license">Activate saved Pro license</option>
                <option value="switch_lite">Switch to installed Lite</option>
                <option value="switch_pro">Switch to installed Pro</option>
            </select></label>
            <button type="button" class="button" id="syn-batch">Preview selection</button></p>
            <section id="syn-modules"></section>
            <pre role="status" style="white-space:pre-wrap"></pre>
        </div>
        <?php
    }
}
