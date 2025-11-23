<?php
/**
 * Cost Management Template
 *
 * @package WooCommerce_Advanced_Reporting
 * @subpackage Templates/Admin
 */

if (!defined('ABSPATH')) {
    exit;
}

// Initialize cost manager
$cost_manager = new WCAR_Cost_Manager();

// Get parameters
$action = isset($_GET['action']) ? sanitize_text_field($_GET['action']) : 'products';
$page_num = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
$search = isset($_GET['s']) ? sanitize_text_field($_GET['s']) : '';
$category = isset($_GET['category']) ? intval($_GET['category']) : 0;

// Items per page
$per_page = 50;

// Get gateway fees configuration
$gateway_fees = $cost_manager->get_gateway_fees_config();

// Get default margin setting
$default_margin = get_option('wcar_default_margin', 30);
?>

<div class="wcar-cost-management">
    <!-- Header -->
    <div class="wcar-report-header">
        <h2><?php _e('Cost Management', 'wc-advanced-reporting'); ?></h2>

        <!-- Navigation Tabs -->
        <div class="wcar-tabs">
            <a href="?page=wc-advanced-reports&tab=costs&action=products"
               class="wcar-tab <?php echo $action === 'products' ? 'active' : ''; ?>">
                <?php _e('Product Costs', 'wc-advanced-reporting'); ?>
            </a>
            <a href="?page=wc-advanced-reports&tab=costs&action=gateway"
               class="wcar-tab <?php echo $action === 'gateway' ? 'active' : ''; ?>">
                <?php _e('Gateway Fees', 'wc-advanced-reporting'); ?>
            </a>
            <a href="?page=wc-advanced-reports&tab=costs&action=settings"
               class="wcar-tab <?php echo $action === 'settings' ? 'active' : ''; ?>">
                <?php _e('Settings', 'wc-advanced-reporting'); ?>
            </a>
        </div>
    </div>

    <?php if ($action === 'products'): ?>
    <!-- Product Costs Management -->
    <div class="wcar-product-costs">
        <!-- Toolbar -->
        <div class="wcar-toolbar">
            <div class="wcar-search">
                <form method="get" action="">
                    <input type="hidden" name="page" value="wc-advanced-reports">
                    <input type="hidden" name="tab" value="costs">
                    <input type="hidden" name="action" value="products">
                    <input type="text" name="s" value="<?php echo esc_attr($search); ?>"
                           placeholder="<?php _e('Search products...', 'wc-advanced-reporting'); ?>">
                    <button type="submit" class="button"><?php _e('Search', 'wc-advanced-reporting'); ?></button>
                </form>
            </div>

            <div class="wcar-actions">
                <button class="button wcar-bulk-edit-btn">
                    <span class="dashicons dashicons-edit"></span> <?php _e('Bulk Edit', 'wc-advanced-reporting'); ?>
                </button>
                <button class="button wcar-import-btn">
                    <span class="dashicons dashicons-upload"></span> <?php _e('Import CSV', 'wc-advanced-reporting'); ?>
                </button>
                <button class="button wcar-export-btn">
                    <span class="dashicons dashicons-download"></span> <?php _e('Export CSV', 'wc-advanced-reporting'); ?>
                </button>
            </div>
        </div>

        <!-- Products Table -->
        <?php
        // Get products
        $args = array(
            'post_type' => array('product', 'product_variation'),
            'posts_per_page' => $per_page,
            'paged' => $page_num,
            'post_status' => 'publish',
            's' => $search
        );

        if ($category) {
            $args['tax_query'] = array(
                array(
                    'taxonomy' => 'product_cat',
                    'field' => 'term_id',
                    'terms' => $category
                )
            );
        }

        $products_query = new WP_Query($args);
        $products = $products_query->posts;
        ?>

        <div class="wcar-table-container">
            <form id="wcar-costs-form">
                <table class="wcar-data-table wcar-editable-table">
                    <thead>
                        <tr>
                            <th><input type="checkbox" id="wcar-select-all"></th>
                            <th><?php _e('SKU', 'wc-advanced-reporting'); ?></th>
                            <th><?php _e('Product Name', 'wc-advanced-reporting'); ?></th>
                            <th><?php _e('Price', 'wc-advanced-reporting'); ?></th>
                            <th><?php _e('Cost (COGS)', 'wc-advanced-reporting'); ?></th>
                            <th><?php _e('Gross Margin', 'wc-advanced-reporting'); ?></th>
                            <th><?php _e('Actions', 'wc-advanced-reporting'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($products as $product_post):
                            $product = wc_get_product($product_post->ID);
                            if (!$product) continue;

                            $price = $product->get_price();
                            $cost = $cost_manager->get_product_cost($product_post->ID);
                            $margin = $price > 0 ? (($price - $cost) / $price) * 100 : 0;
                            $sku = $product->get_sku();
                        ?>
                        <tr data-product-id="<?php echo $product_post->ID; ?>">
                            <td><input type="checkbox" class="wcar-product-select" value="<?php echo $product_post->ID; ?>"></td>
                            <td><?php echo $sku ?: '-'; ?></td>
                            <td>
                                <a href="<?php echo admin_url('post.php?post=' . $product_post->ID . '&action=edit'); ?>" target="_blank">
                                    <?php echo esc_html($product->get_name()); ?>
                                </a>
                            </td>
                            <td><?php echo wc_price($price); ?></td>
                            <td class="wcar-cost-cell">
                                <span class="wcar-cost-display"><?php echo wc_price($cost); ?></span>
                                <input type="number" step="0.01" min="0"
                                       class="wcar-cost-input" style="display:none;"
                                       value="<?php echo $cost; ?>"
                                       data-product-id="<?php echo $product_post->ID; ?>">
                            </td>
                            <td>
                                <span class="wcar-margin <?php echo wcar_get_margin_class($margin); ?>"
                                      data-margin="<?php echo $margin; ?>">
                                    <?php echo round($margin, 2); ?>%
                                </span>
                            </td>
                            <td>
                                <button type="button" class="button button-small wcar-edit-cost"
                                        data-product-id="<?php echo $product_post->ID; ?>">
                                    <?php _e('Edit', 'wc-advanced-reporting'); ?>
                                </button>
                                <button type="button" class="button button-small wcar-save-cost"
                                        data-product-id="<?php echo $product_post->ID; ?>" style="display:none;">
                                    <?php _e('Save', 'wc-advanced-reporting'); ?>
                                </button>
                                <button type="button" class="button button-small wcar-cancel-edit"
                                        data-product-id="<?php echo $product_post->ID; ?>" style="display:none;">
                                    <?php _e('Cancel', 'wc-advanced-reporting'); ?>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </form>

            <!-- Pagination -->
            <?php if ($products_query->max_num_pages > 1): ?>
            <div class="wcar-pagination">
                <?php
                echo paginate_links(array(
                    'base' => add_query_arg('paged', '%#%'),
                    'format' => '',
                    'current' => $page_num,
                    'total' => $products_query->max_num_pages,
                    'prev_text' => __('&laquo; Previous', 'wc-advanced-reporting'),
                    'next_text' => __('Next &raquo;', 'wc-advanced-reporting')
                ));
                ?>
            </div>
            <?php endif; ?>
        </div>

        <!-- Bulk Edit Modal -->
        <div id="wcar-bulk-edit-modal" class="wcar-modal" style="display:none;">
            <div class="wcar-modal-content">
                <span class="wcar-modal-close">&times;</span>
                <h3><?php _e('Bulk Edit Costs', 'wc-advanced-reporting'); ?></h3>
                <form id="wcar-bulk-edit-form">
                    <div class="wcar-form-field">
                        <label><?php _e('Update Method:', 'wc-advanced-reporting'); ?></label>
                        <select id="wcar-bulk-method">
                            <option value="fixed"><?php _e('Set Fixed Cost', 'wc-advanced-reporting'); ?></option>
                            <option value="percentage"><?php _e('Set by Margin %', 'wc-advanced-reporting'); ?></option>
                            <option value="increase"><?php _e('Increase by Amount', 'wc-advanced-reporting'); ?></option>
                            <option value="decrease"><?php _e('Decrease by Amount', 'wc-advanced-reporting'); ?></option>
                        </select>
                    </div>
                    <div class="wcar-form-field">
                        <label><?php _e('Value:', 'wc-advanced-reporting'); ?></label>
                        <input type="number" step="0.01" id="wcar-bulk-value" required>
                    </div>
                    <div class="wcar-form-actions">
                        <button type="submit" class="button button-primary"><?php _e('Apply', 'wc-advanced-reporting'); ?></button>
                        <button type="button" class="button wcar-modal-cancel"><?php _e('Cancel', 'wc-advanced-reporting'); ?></button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Import Modal -->
        <div id="wcar-import-modal" class="wcar-modal" style="display:none;">
            <div class="wcar-modal-content">
                <span class="wcar-modal-close">&times;</span>
                <h3><?php _e('Import Costs from CSV', 'wc-advanced-reporting'); ?></h3>
                <form id="wcar-import-form" enctype="multipart/form-data">
                    <div class="wcar-form-field">
                        <label><?php _e('CSV File:', 'wc-advanced-reporting'); ?></label>
                        <input type="file" name="csv_file" accept=".csv" required>
                    </div>
                    <div class="wcar-help-text">
                        <p><?php _e('CSV format: SKU or Product_ID, Product_Name, Cost', 'wc-advanced-reporting'); ?></p>
                        <p><?php _e('The first row should contain column headers.', 'wc-advanced-reporting'); ?></p>
                    </div>
                    <div class="wcar-form-actions">
                        <button type="submit" class="button button-primary"><?php _e('Import', 'wc-advanced-reporting'); ?></button>
                        <button type="button" class="button wcar-modal-cancel"><?php _e('Cancel', 'wc-advanced-reporting'); ?></button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <?php elseif ($action === 'gateway'): ?>
    <!-- Gateway Fees Configuration -->
    <div class="wcar-gateway-fees">
        <form id="wcar-gateway-fees-form">
            <table class="wcar-data-table">
                <thead>
                    <tr>
                        <th><?php _e('Payment Gateway', 'wc-advanced-reporting'); ?></th>
                        <th><?php _e('Percentage Fee (%)', 'wc-advanced-reporting'); ?></th>
                        <th><?php _e('Fixed Fee', 'wc-advanced-reporting'); ?></th>
                        <th><?php _e('Estimated Monthly Cost', 'wc-advanced-reporting'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($gateway_fees as $gateway_id => $config): ?>
                    <tr>
                        <td>
                            <strong><?php echo esc_html($config['title']); ?></strong>
                            <br>
                            <small><?php echo esc_html($gateway_id); ?></small>
                        </td>
                        <td>
                            <input type="number" step="0.01" min="0" max="100"
                                   name="gateway_fees[<?php echo $gateway_id; ?>][percentage]"
                                   value="<?php echo $config['percentage']; ?>"
                                   class="wcar-percentage-input">
                        </td>
                        <td>
                            <input type="number" step="0.01" min="0"
                                   name="gateway_fees[<?php echo $gateway_id; ?>][fixed]"
                                   value="<?php echo $config['fixed']; ?>"
                                   class="wcar-fixed-input">
                        </td>
                        <td class="wcar-estimated-cost" data-gateway="<?php echo $gateway_id; ?>">
                            <?php
                            // Calculate estimated monthly cost based on last 30 days
                            $last_month_volume = wcar_get_gateway_volume($gateway_id, 30);
                            $estimated_cost = ($last_month_volume['amount'] * $config['percentage'] / 100) +
                                            ($last_month_volume['count'] * $config['fixed']);
                            echo wc_price($estimated_cost);
                            ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div class="wcar-form-actions">
                <button type="submit" class="button button-primary"><?php _e('Save Gateway Fees', 'wc-advanced-reporting'); ?></button>
                <span class="wcar-save-status"></span>
            </div>
        </form>

        <div class="wcar-gateway-info">
            <h3><?php _e('Common Gateway Fee Structures', 'wc-advanced-reporting'); ?></h3>
            <table class="wcar-info-table">
                <tr>
                    <td><strong>Stripe / PayPal:</strong></td>
                    <td>2.9% + $0.30 per transaction</td>
                </tr>
                <tr>
                    <td><strong>Square:</strong></td>
                    <td>2.6% + $0.10 per transaction</td>
                </tr>
                <tr>
                    <td><strong>Authorize.Net:</strong></td>
                    <td>2.9% + $0.30 per transaction</td>
                </tr>
                <tr>
                    <td><strong>Bank Transfer / COD:</strong></td>
                    <td>Usually 0% + $0.00</td>
                </tr>
            </table>
        </div>
    </div>

    <?php elseif ($action === 'settings'): ?>
    <!-- Cost Settings -->
    <div class="wcar-cost-settings">
        <form id="wcar-cost-settings-form">
            <h3><?php _e('Default Settings', 'wc-advanced-reporting'); ?></h3>

            <div class="wcar-setting-group">
                <label for="wcar-default-margin">
                    <?php _e('Default Profit Margin %:', 'wc-advanced-reporting'); ?>
                    <span class="wcar-tooltip" title="<?php _e('Used to estimate cost when no cost is set', 'wc-advanced-reporting'); ?>">?</span>
                </label>
                <input type="number" step="1" min="0" max="100"
                       id="wcar-default-margin"
                       name="default_margin"
                       value="<?php echo $default_margin; ?>">
                <p class="description">
                    <?php _e('This margin will be used to estimate product costs when not explicitly set.', 'wc-advanced-reporting'); ?>
                </p>
            </div>

            <div class="wcar-setting-group">
                <label for="wcar-shipping-allocation">
                    <?php _e('Shipping Cost Allocation Method:', 'wc-advanced-reporting'); ?>
                </label>
                <select id="wcar-shipping-allocation" name="shipping_allocation">
                    <option value="proportional" <?php selected(get_option('wcar_shipping_allocation', 'proportional'), 'proportional'); ?>>
                        <?php _e('Proportional to Order Value', 'wc-advanced-reporting'); ?>
                    </option>
                    <option value="equal" <?php selected(get_option('wcar_shipping_allocation'), 'equal'); ?>>
                        <?php _e('Equal Distribution', 'wc-advanced-reporting'); ?>
                    </option>
                    <option value="weight" <?php selected(get_option('wcar_shipping_allocation'), 'weight'); ?>>
                        <?php _e('By Product Weight', 'wc-advanced-reporting'); ?>
                    </option>
                </select>
                <p class="description">
                    <?php _e('How shipping costs are allocated to individual products for profit calculations.', 'wc-advanced-reporting'); ?>
                </p>
            </div>

            <div class="wcar-setting-group">
                <label>
                    <input type="checkbox" name="include_taxes_in_costs"
                           <?php checked(get_option('wcar_include_taxes_in_costs', false)); ?>>
                    <?php _e('Include taxes in cost calculations', 'wc-advanced-reporting'); ?>
                </label>
                <p class="description">
                    <?php _e('Whether to include tax amounts when calculating net profit.', 'wc-advanced-reporting'); ?>
                </p>
            </div>

            <div class="wcar-setting-group">
                <label for="wcar-fixed-daily-costs">
                    <?php _e('Fixed Daily Operating Costs:', 'wc-advanced-reporting'); ?>
                </label>
                <input type="number" step="0.01" min="0"
                       id="wcar-fixed-daily-costs"
                       name="daily_fixed_costs"
                       value="<?php echo get_option('wcar_daily_fixed_costs', 100); ?>">
                <p class="description">
                    <?php _e('Daily fixed costs for break-even analysis (rent, salaries, etc.)', 'wc-advanced-reporting'); ?>
                </p>
            </div>

            <div class="wcar-form-actions">
                <button type="submit" class="button button-primary"><?php _e('Save Settings', 'wc-advanced-reporting'); ?></button>
                <span class="wcar-save-status"></span>
            </div>
        </form>

        <div class="wcar-settings-tools">
            <h3><?php _e('Cost Management Tools', 'wc-advanced-reporting'); ?></h3>

            <div class="wcar-tool">
                <h4><?php _e('Recalculate All Margins', 'wc-advanced-reporting'); ?></h4>
                <p><?php _e('Recalculate profit margins for all products based on current costs and prices.', 'wc-advanced-reporting'); ?></p>
                <button class="button" id="wcar-recalculate-margins">
                    <?php _e('Recalculate Margins', 'wc-advanced-reporting'); ?>
                </button>
            </div>

            <div class="wcar-tool">
                <h4><?php _e('Apply Default Margin', 'wc-advanced-reporting'); ?></h4>
                <p><?php _e('Set costs for products without costs based on the default margin setting.', 'wc-advanced-reporting'); ?></p>
                <button class="button" id="wcar-apply-default-margin">
                    <?php _e('Apply to Products', 'wc-advanced-reporting'); ?>
                </button>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<script>
jQuery(document).ready(function($) {
    // Select all checkbox
    $('#wcar-select-all').on('change', function() {
        $('.wcar-product-select').prop('checked', $(this).prop('checked'));
    });

    // Edit cost inline
    $('.wcar-edit-cost').on('click', function() {
        var productId = $(this).data('product-id');
        var row = $(this).closest('tr');

        row.find('.wcar-cost-display').hide();
        row.find('.wcar-cost-input').show();
        $(this).hide();
        row.find('.wcar-save-cost, .wcar-cancel-edit').show();
    });

    // Cancel edit
    $('.wcar-cancel-edit').on('click', function() {
        var productId = $(this).data('product-id');
        var row = $(this).closest('tr');

        row.find('.wcar-cost-display').show();
        row.find('.wcar-cost-input').hide();
        row.find('.wcar-edit-cost').show();
        $(this).hide();
        row.find('.wcar-save-cost').hide();
    });

    // Save cost
    $('.wcar-save-cost').on('click', function() {
        var productId = $(this).data('product-id');
        var row = $(this).closest('tr');
        var cost = row.find('.wcar-cost-input').val();

        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'wcar_update_product_cost',
                product_id: productId,
                cost: cost,
                nonce: '<?php echo wp_create_nonce('wcar_admin_nonce'); ?>'
            },
            success: function(response) {
                if (response.success) {
                    row.find('.wcar-cost-display').text('<?php echo get_woocommerce_currency_symbol(); ?>' + parseFloat(cost).toFixed(2));
                    row.find('.wcar-margin').text(response.data.margin + '%');
                    row.find('.wcar-margin').attr('data-margin', response.data.margin);

                    // Update margin class
                    var marginClass = 'low';
                    if (response.data.margin >= 40) marginClass = 'excellent';
                    else if (response.data.margin >= 25) marginClass = 'good';
                    else if (response.data.margin >= 15) marginClass = 'average';
                    else if (response.data.margin < 0) marginClass = 'negative';

                    row.find('.wcar-margin').removeClass('excellent good average low negative').addClass(marginClass);

                    row.find('.wcar-cost-display').show();
                    row.find('.wcar-cost-input').hide();
                    row.find('.wcar-edit-cost').show();
                    row.find('.wcar-save-cost, .wcar-cancel-edit').hide();
                } else {
                    alert(response.data);
                }
            }
        });
    });

    // Bulk edit
    $('.wcar-bulk-edit-btn').on('click', function() {
        var selected = $('.wcar-product-select:checked');
        if (selected.length === 0) {
            alert('<?php _e('Please select products to edit', 'wc-advanced-reporting'); ?>');
            return;
        }
        $('#wcar-bulk-edit-modal').show();
    });

    // Bulk edit form
    $('#wcar-bulk-edit-form').on('submit', function(e) {
        e.preventDefault();

        var method = $('#wcar-bulk-method').val();
        var value = $('#wcar-bulk-value').val();
        var products = {};

        $('.wcar-product-select:checked').each(function() {
            var productId = $(this).val();
            var row = $(this).closest('tr');
            var currentCost = parseFloat(row.find('.wcar-cost-input').val()) || 0;
            var price = parseFloat(row.find('.wcar-cost-input').data('price')) || 0;
            var newCost = currentCost;

            switch(method) {
                case 'fixed':
                    newCost = parseFloat(value);
                    break;
                case 'percentage':
                    newCost = price * (1 - parseFloat(value) / 100);
                    break;
                case 'increase':
                    newCost = currentCost + parseFloat(value);
                    break;
                case 'decrease':
                    newCost = Math.max(0, currentCost - parseFloat(value));
                    break;
            }

            products[productId] = newCost;
        });

        // Save bulk changes
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'wcar_bulk_update_costs',
                products: products,
                nonce: '<?php echo wp_create_nonce('wcar_admin_nonce'); ?>'
            },
            success: function(response) {
                if (response.success) {
                    location.reload();
                } else {
                    alert(response.data);
                }
            }
        });
    });

    // Import CSV
    $('.wcar-import-btn').on('click', function() {
        $('#wcar-import-modal').show();
    });

    $('#wcar-import-form').on('submit', function(e) {
        e.preventDefault();

        var formData = new FormData(this);
        formData.append('action', 'wcar_import_costs');
        formData.append('nonce', '<?php echo wp_create_nonce('wcar_admin_nonce'); ?>');

        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: function(response) {
                if (response.success) {
                    alert(response.data.message);
                    location.reload();
                } else {
                    alert(response.data.message);
                }
            }
        });
    });

    // Export CSV
    $('.wcar-export-btn').on('click', function() {
        window.location.href = ajaxurl + '?action=wcar_export_costs&nonce=<?php echo wp_create_nonce('wcar_admin_nonce'); ?>';
    });

    // Gateway fees form
    $('#wcar-gateway-fees-form').on('submit', function(e) {
        e.preventDefault();

        var formData = $(this).serialize();

        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: formData + '&action=wcar_update_gateway_fees&nonce=<?php echo wp_create_nonce('wcar_admin_nonce'); ?>',
            success: function(response) {
                if (response.success) {
                    $('.wcar-save-status').html('<span class="success"><?php _e('Settings saved successfully', 'wc-advanced-reporting'); ?></span>');
                } else {
                    $('.wcar-save-status').html('<span class="error"><?php _e('Error saving settings', 'wc-advanced-reporting'); ?></span>');
                }
            }
        });
    });

    // Cost settings form
    $('#wcar-cost-settings-form').on('submit', function(e) {
        e.preventDefault();

        var formData = $(this).serialize();

        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: formData + '&action=wcar_update_cost_settings&nonce=<?php echo wp_create_nonce('wcar_admin_nonce'); ?>',
            success: function(response) {
                if (response.success) {
                    $('.wcar-save-status').html('<span class="success"><?php _e('Settings saved successfully', 'wc-advanced-reporting'); ?></span>');
                } else {
                    $('.wcar-save-status').html('<span class="error"><?php _e('Error saving settings', 'wc-advanced-reporting'); ?></span>');
                }
            }
        });
    });

    // Modal controls
    $('.wcar-modal-close, .wcar-modal-cancel').on('click', function() {
        $('.wcar-modal').hide();
    });

    $(window).on('click', function(e) {
        if ($(e.target).hasClass('wcar-modal')) {
            $('.wcar-modal').hide();
        }
    });
});
</script>

<style>
.wcar-cost-management {
    padding: 20px;
    background: #f1f1f1;
}

.wcar-report-header {
    background: white;
    padding: 15px 20px;
    border-radius: 5px;
    margin-bottom: 20px;
}

.wcar-tabs {
    display: flex;
    gap: 10px;
    margin-top: 15px;
}

.wcar-tab {
    padding: 8px 15px;
    background: #f0f0f0;
    text-decoration: none;
    color: #333;
    border-radius: 3px;
    transition: background 0.2s;
}

.wcar-tab:hover {
    background: #e0e0e0;
}

.wcar-tab.active {
    background: #0073aa;
    color: white;
}

.wcar-toolbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    background: white;
    padding: 15px 20px;
    border-radius: 5px;
    margin-bottom: 20px;
}

.wcar-search form {
    display: flex;
    gap: 10px;
}

.wcar-actions {
    display: flex;
    gap: 10px;
}

.wcar-table-container {
    background: white;
    padding: 20px;
    border-radius: 5px;
}

.wcar-data-table {
    width: 100%;
    border-collapse: collapse;
}

.wcar-data-table th {
    background: #f8f8f8;
    padding: 12px;
    text-align: left;
    font-weight: 500;
    border-bottom: 2px solid #ddd;
}

.wcar-data-table td {
    padding: 12px;
    border-bottom: 1px solid #eee;
}

.wcar-cost-input {
    width: 100px;
}

.wcar-margin {
    display: inline-block;
    padding: 3px 8px;
    border-radius: 3px;
    font-size: 11px;
    font-weight: 500;
}

.wcar-margin.excellent {
    background: #d4f4dd;
    color: #1e7e34;
}

.wcar-margin.good {
    background: #d1ecf1;
    color: #0c5460;
}

.wcar-margin.average {
    background: #fff3cd;
    color: #856404;
}

.wcar-margin.low {
    background: #f8d7da;
    color: #721c24;
}

.wcar-margin.negative {
    background: #dc3232;
    color: white;
}

.wcar-pagination {
    margin-top: 20px;
    text-align: center;
}

.wcar-modal {
    position: fixed;
    z-index: 999999;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    background: rgba(0, 0, 0, 0.5);
}

.wcar-modal-content {
    background: white;
    margin: 10% auto;
    padding: 20px;
    width: 500px;
    max-width: 90%;
    border-radius: 5px;
    position: relative;
}

.wcar-modal-close {
    position: absolute;
    right: 15px;
    top: 15px;
    font-size: 28px;
    cursor: pointer;
    color: #999;
}

.wcar-modal-close:hover {
    color: #333;
}

.wcar-form-field {
    margin-bottom: 20px;
}

.wcar-form-field label {
    display: block;
    margin-bottom: 5px;
    font-weight: 500;
}

.wcar-form-field input,
.wcar-form-field select {
    width: 100%;
    padding: 8px;
    border: 1px solid #ddd;
    border-radius: 3px;
}

.wcar-form-actions {
    display: flex;
    gap: 10px;
    margin-top: 20px;
}

.wcar-help-text {
    background: #f8f8f8;
    padding: 10px;
    border-radius: 3px;
    margin-bottom: 20px;
}

.wcar-help-text p {
    margin: 5px 0;
    font-size: 13px;
    color: #666;
}

.wcar-gateway-info,
.wcar-cost-settings {
    background: white;
    padding: 20px;
    border-radius: 5px;
}

.wcar-info-table {
    width: 100%;
    margin-top: 15px;
}

.wcar-info-table td {
    padding: 8px;
    border-bottom: 1px solid #eee;
}

.wcar-setting-group {
    margin-bottom: 30px;
}

.wcar-setting-group label {
    display: block;
    margin-bottom: 8px;
    font-weight: 500;
}

.wcar-setting-group input[type="number"],
.wcar-setting-group select {
    width: 300px;
}

.wcar-setting-group .description {
    margin-top: 5px;
    color: #666;
    font-size: 13px;
}

.wcar-tooltip {
    display: inline-block;
    width: 16px;
    height: 16px;
    background: #666;
    color: white;
    text-align: center;
    border-radius: 50%;
    font-size: 11px;
    line-height: 16px;
    cursor: help;
    margin-left: 5px;
}

.wcar-settings-tools {
    margin-top: 40px;
    padding-top: 20px;
    border-top: 1px solid #ddd;
}

.wcar-tool {
    margin-bottom: 30px;
    padding: 15px;
    background: #f8f8f8;
    border-radius: 3px;
}

.wcar-tool h4 {
    margin-top: 0;
    margin-bottom: 10px;
}

.wcar-tool p {
    color: #666;
    margin-bottom: 15px;
}

.wcar-save-status {
    margin-left: 10px;
}

.wcar-save-status .success {
    color: #46b450;
}

.wcar-save-status .error {
    color: #dc3232;
}

@media (max-width: 768px) {
    .wcar-toolbar {
        flex-direction: column;
        gap: 15px;
    }

    .wcar-actions {
        width: 100%;
        justify-content: center;
    }
}
</style>

<?php
/**
 * Helper function to get gateway volume
 */
function wcar_get_gateway_volume($gateway_id, $days) {
    global $wpdb;

    $end_date = current_time('Y-m-d H:i:s');
    $start_date = date('Y-m-d H:i:s', strtotime("-{$days} days"));

    $result = $wpdb->get_row($wpdb->prepare("
        SELECT COUNT(p.ID) as count, SUM(pm.meta_value) as amount
        FROM {$wpdb->posts} p
        INNER JOIN {$wpdb->postmeta} pm_gateway ON p.ID = pm_gateway.post_id AND pm_gateway.meta_key = '_payment_method'
        INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_order_total'
        WHERE p.post_type = 'shop_order'
            AND p.post_status IN ('wc-completed', 'wc-processing')
            AND p.post_date BETWEEN %s AND %s
            AND pm_gateway.meta_value = %s
    ", $start_date, $end_date, $gateway_id), ARRAY_A);

    return array(
        'count' => intval($result['count']),
        'amount' => floatval($result['amount'])
    );
}
?>