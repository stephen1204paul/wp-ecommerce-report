<?php
/**
 * Reorder Report Template
 *
 * @package WCAR
 * @since 1.0.0
 */

if (!defined('ABSPATH')) {
    exit;
}

// Get inventory reports instance
$inventory_reports = new WCAR_Inventory_Reports();

// Get reorder recommendations
$recommendations = $inventory_reports->get_reorder_recommendations();

// Separate by urgency
$high_urgency = array_filter($recommendations, function($r) { return $r['urgency'] === 'high'; });
$medium_urgency = array_filter($recommendations, function($r) { return $r['urgency'] === 'medium'; });

// Calculate totals
$total_items = count($recommendations);
$total_quantity = array_sum(array_column($recommendations, 'recommended_quantity'));

// Handle CSV export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="reorder-report-' . date('Y-m-d') . '.csv"');

    $output = fopen('php://output', 'w');

    // Headers
    fputcsv($output, array(
        'Product Name',
        'SKU',
        'Current Stock',
        'Reorder Point',
        'Recommended Quantity',
        'Avg Daily Sales',
        'Lead Time (Days)',
        'Days Until Stockout',
        'Urgency'
    ));

    // Data
    foreach ($recommendations as $item) {
        fputcsv($output, array(
            $item['product_name'],
            $item['sku'],
            $item['current_stock'],
            $item['reorder_point'],
            $item['recommended_quantity'],
            $item['avg_daily_sales'],
            $item['lead_time_days'],
            $item['days_until_stockout'] < 999 ? $item['days_until_stockout'] : 'N/A',
            $item['urgency']
        ));
    }

    fclose($output);
    exit;
}

// Handle purchase order generation
if (isset($_POST['generate_po']) && !empty($_POST['selected_products'])) {
    $selected_ids = array_map('intval', $_POST['selected_products']);
    $selected_items = array_filter($recommendations, function($r) use ($selected_ids) {
        return in_array($r['product_id'], $selected_ids);
    });

    // Generate PO content (simplified)
    $po_content = "PURCHASE ORDER\n";
    $po_content .= "Date: " . date('Y-m-d') . "\n";
    $po_content .= "PO Number: PO-" . date('YmdHis') . "\n\n";
    $po_content .= "Items to Order:\n";
    $po_content .= "----------------------------------------\n";

    foreach ($selected_items as $item) {
        $po_content .= sprintf(
            "%s (SKU: %s)\nQuantity: %d units\n\n",
            $item['product_name'],
            $item['sku'] ?: 'N/A',
            $item['recommended_quantity']
        );
    }

    // Download PO
    header('Content-Type: text/plain');
    header('Content-Disposition: attachment; filename="purchase-order-' . date('YmdHis') . '.txt"');
    echo $po_content;
    exit;
}
?>

<div class="wcar-reorder-report wrap">
    <h1>
        <?php esc_html_e('Reorder Report', 'wcar'); ?>
        <a href="<?php echo esc_url(add_query_arg('export', 'csv', $_SERVER['REQUEST_URI'])); ?>" class="page-title-action">
            <?php esc_html_e('Export CSV', 'wcar'); ?>
        </a>
    </h1>

    <!-- Summary Cards -->
    <div class="reorder-summary">
        <div class="summary-card urgent">
            <div class="card-icon">
                <span class="dashicons dashicons-warning"></span>
            </div>
            <div class="card-content">
                <h3><?php esc_html_e('High Urgency', 'wcar'); ?></h3>
                <div class="card-value"><?php echo count($high_urgency); ?></div>
                <div class="card-detail"><?php esc_html_e('Products need immediate reordering', 'wcar'); ?></div>
            </div>
        </div>

        <div class="summary-card medium">
            <div class="card-icon">
                <span class="dashicons dashicons-clock"></span>
            </div>
            <div class="card-content">
                <h3><?php esc_html_e('Medium Urgency', 'wcar'); ?></h3>
                <div class="card-value"><?php echo count($medium_urgency); ?></div>
                <div class="card-detail"><?php esc_html_e('Products to reorder soon', 'wcar'); ?></div>
            </div>
        </div>

        <div class="summary-card total">
            <div class="card-icon">
                <span class="dashicons dashicons-cart"></span>
            </div>
            <div class="card-content">
                <h3><?php esc_html_e('Total Items', 'wcar'); ?></h3>
                <div class="card-value"><?php echo $total_items; ?></div>
                <div class="card-detail">
                    <?php printf(esc_html__('%d total units needed', 'wcar'), $total_quantity); ?>
                </div>
            </div>
        </div>
    </div>

    <?php if (empty($recommendations)): ?>
        <div class="no-reorders">
            <span class="dashicons dashicons-yes-alt"></span>
            <h2><?php esc_html_e('No Products Need Reordering', 'wcar'); ?></h2>
            <p><?php esc_html_e('All products are adequately stocked based on current sales velocity and lead times.', 'wcar'); ?></p>
        </div>
    <?php else: ?>

    <!-- Reorder Table -->
    <form method="post" action="">
        <div class="tablenav top">
            <div class="alignleft actions">
                <button type="submit" name="generate_po" class="button button-primary">
                    <?php esc_html_e('Generate Purchase Order', 'wcar'); ?>
                </button>
                <span class="description"><?php esc_html_e('Select products below to include in PO', 'wcar'); ?></span>
            </div>
        </div>

        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <td class="check-column">
                        <input type="checkbox" id="cb-select-all" />
                    </td>
                    <th><?php esc_html_e('Product', 'wcar'); ?></th>
                    <th><?php esc_html_e('SKU', 'wcar'); ?></th>
                    <th><?php esc_html_e('Current Stock', 'wcar'); ?></th>
                    <th><?php esc_html_e('Reorder Point', 'wcar'); ?></th>
                    <th><?php esc_html_e('Recommended Qty', 'wcar'); ?></th>
                    <th><?php esc_html_e('Sales Velocity', 'wcar'); ?></th>
                    <th><?php esc_html_e('Lead Time', 'wcar'); ?></th>
                    <th><?php esc_html_e('Days to Stockout', 'wcar'); ?></th>
                    <th><?php esc_html_e('Urgency', 'wcar'); ?></th>
                    <th><?php esc_html_e('Actions', 'wcar'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($recommendations as $item): ?>
                <tr class="reorder-row urgency-<?php echo esc_attr($item['urgency']); ?>">
                    <th scope="row" class="check-column">
                        <input type="checkbox" name="selected_products[]" value="<?php echo esc_attr($item['product_id']); ?>" />
                    </th>
                    <td>
                        <strong>
                            <a href="<?php echo esc_url(get_edit_post_link($item['product_id'])); ?>">
                                <?php echo esc_html($item['product_name']); ?>
                            </a>
                        </strong>
                        <div class="row-actions">
                            <span class="edit">
                                <a href="<?php echo esc_url(get_edit_post_link($item['product_id'])); ?>">
                                    <?php esc_html_e('Edit', 'wcar'); ?>
                                </a> |
                            </span>
                            <span class="view">
                                <a href="<?php echo esc_url(get_permalink($item['product_id'])); ?>">
                                    <?php esc_html_e('View', 'wcar'); ?>
                                </a> |
                            </span>
                            <span class="history">
                                <a href="#" onclick="viewSalesHistory(<?php echo esc_attr($item['product_id']); ?>); return false;">
                                    <?php esc_html_e('Sales History', 'wcar'); ?>
                                </a>
                            </span>
                        </div>
                    </td>
                    <td><?php echo esc_html($item['sku'] ?: '-'); ?></td>
                    <td class="stock-level">
                        <span class="<?php echo $item['current_stock'] <= 0 ? 'out-of-stock' : ''; ?>">
                            <?php echo esc_html($item['current_stock']); ?>
                        </span>
                    </td>
                    <td><?php echo esc_html($item['reorder_point']); ?></td>
                    <td class="recommended-qty">
                        <strong><?php echo esc_html($item['recommended_quantity']); ?></strong>
                        <br>
                        <button type="button" class="button button-small adjust-qty" data-product="<?php echo esc_attr($item['product_id']); ?>">
                            <?php esc_html_e('Adjust', 'wcar'); ?>
                        </button>
                    </td>
                    <td>
                        <?php echo number_format($item['avg_daily_sales'], 1); ?>
                        <span class="units-per-day"><?php esc_html_e('units/day', 'wcar'); ?></span>
                    </td>
                    <td>
                        <?php echo esc_html($item['lead_time_days']); ?>
                        <span class="days-label"><?php esc_html_e('days', 'wcar'); ?></span>
                    </td>
                    <td>
                        <?php if ($item['days_until_stockout'] < 999): ?>
                            <span class="days-remaining <?php echo $item['days_until_stockout'] <= 7 ? 'critical' : ''; ?>">
                                <?php echo esc_html($item['days_until_stockout']); ?>
                            </span>
                        <?php else: ?>
                            <span class="days-remaining">-</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="urgency-badge urgency-<?php echo esc_attr($item['urgency']); ?>">
                            <?php echo esc_html(ucfirst($item['urgency'])); ?>
                        </span>
                    </td>
                    <td>
                        <button type="button" class="button button-small create-po-single" data-product="<?php echo esc_attr($item['product_id']); ?>">
                            <?php esc_html_e('Create PO', 'wcar'); ?>
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="tablenav bottom">
            <div class="alignleft actions">
                <button type="submit" name="generate_po" class="button button-primary">
                    <?php esc_html_e('Generate Purchase Order', 'wcar'); ?>
                </button>
            </div>
        </div>
    </form>

    <?php endif; ?>

    <!-- Supplier Information Section -->
    <div class="supplier-info">
        <h2><?php esc_html_e('Supplier Quick Reference', 'wcar'); ?></h2>
        <p class="description">
            <?php esc_html_e('Configure supplier information and lead times in product settings for accurate reorder recommendations.', 'wcar'); ?>
        </p>

        <div class="info-cards">
            <div class="info-card">
                <h3><?php esc_html_e('Lead Time Configuration', 'wcar'); ?></h3>
                <p><?php esc_html_e('Set lead times for each product to calculate accurate reorder points. Default is 7 days if not specified.', 'wcar'); ?></p>
            </div>

            <div class="info-card">
                <h3><?php esc_html_e('Safety Stock', 'wcar'); ?></h3>
                <p><?php esc_html_e('Safety stock is calculated based on your low stock threshold settings. Increase for critical products.', 'wcar'); ?></p>
            </div>

            <div class="info-card">
                <h3><?php esc_html_e('Order Frequency', 'wcar'); ?></h3>
                <p><?php esc_html_e('Recommendations assume ordering for 30 days of stock. Adjust quantities based on your ordering schedule.', 'wcar'); ?></p>
            </div>
        </div>
    </div>
</div>

<!-- Adjust Quantity Modal -->
<div id="adjust-qty-modal" class="wcar-modal" style="display: none;">
    <div class="modal-content compact">
        <span class="close">&times;</span>
        <h2><?php esc_html_e('Adjust Order Quantity', 'wcar'); ?></h2>
        <form id="adjust-qty-form">
            <input type="hidden" id="adjust-product-id" />
            <div class="form-field">
                <label><?php esc_html_e('New Quantity:', 'wcar'); ?></label>
                <input type="number" id="new-quantity" min="1" />
            </div>
            <div class="form-field">
                <label><?php esc_html_e('Notes:', 'wcar'); ?></label>
                <textarea id="adjustment-notes" rows="3"></textarea>
            </div>
            <div class="form-actions">
                <button type="button" class="button button-primary" onclick="saveQuantityAdjustment()">
                    <?php esc_html_e('Save', 'wcar'); ?>
                </button>
                <button type="button" class="button" onclick="closeModal()">
                    <?php esc_html_e('Cancel', 'wcar'); ?>
                </button>
            </div>
        </form>
    </div>
</div>

<style>
.wcar-reorder-report {
    padding: 20px;
}

.reorder-summary {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.summary-card {
    background: #fff;
    border: 1px solid #ddd;
    border-radius: 8px;
    padding: 20px;
    display: flex;
    align-items: center;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
}

.summary-card.urgent {
    border-left: 4px solid #d54e21;
}

.summary-card.medium {
    border-left: 4px solid #ff9800;
}

.summary-card.total {
    border-left: 4px solid #0073aa;
}

.card-icon {
    font-size: 36px;
    margin-right: 15px;
    color: #666;
}

.summary-card.urgent .card-icon {
    color: #d54e21;
}

.summary-card.medium .card-icon {
    color: #ff9800;
}

.card-content h3 {
    margin: 0 0 10px 0;
    font-size: 14px;
    color: #666;
}

.card-value {
    font-size: 32px;
    font-weight: bold;
    color: #333;
}

.card-detail {
    font-size: 12px;
    color: #999;
    margin-top: 5px;
}

.no-reorders {
    background: #fff;
    padding: 60px;
    text-align: center;
    border: 1px solid #ddd;
    border-radius: 8px;
}

.no-reorders .dashicons {
    font-size: 64px;
    color: #4caf50;
}

.no-reorders h2 {
    margin: 20px 0 10px;
}

.reorder-row.urgency-high {
    background-color: #ffebee !important;
}

.reorder-row.urgency-medium {
    background-color: #fff3e0 !important;
}

.stock-level {
    font-weight: bold;
}

.out-of-stock {
    color: #d54e21;
}

.recommended-qty {
    font-size: 16px;
}

.recommended-qty strong {
    display: block;
    margin-bottom: 5px;
}

.units-per-day,
.days-label {
    font-size: 11px;
    color: #666;
    display: block;
}

.days-remaining {
    font-weight: bold;
    font-size: 16px;
}

.days-remaining.critical {
    color: #d54e21;
}

.urgency-badge {
    display: inline-block;
    padding: 4px 8px;
    border-radius: 3px;
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
}

.urgency-badge.urgency-high {
    background: #d54e21;
    color: white;
}

.urgency-badge.urgency-medium {
    background: #ff9800;
    color: white;
}

.supplier-info {
    margin-top: 40px;
    background: #fff;
    padding: 25px;
    border: 1px solid #ddd;
    border-radius: 8px;
}

.info-cards {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 20px;
    margin-top: 20px;
}

.info-card {
    background: #f9f9f9;
    padding: 20px;
    border-radius: 4px;
}

.info-card h3 {
    margin-top: 0;
    color: #333;
}

.info-card p {
    color: #666;
    font-size: 14px;
    line-height: 1.6;
}

/* Modal styles */
.wcar-modal {
    position: fixed;
    z-index: 99999;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    overflow: auto;
    background-color: rgba(0,0,0,0.4);
}

.modal-content {
    background-color: #fefefe;
    margin: 10% auto;
    padding: 20px;
    border: 1px solid #888;
    width: 80%;
    max-width: 500px;
    border-radius: 4px;
}

.modal-content.compact {
    max-width: 400px;
}

.close {
    color: #aaa;
    float: right;
    font-size: 28px;
    font-weight: bold;
    cursor: pointer;
}

.close:hover,
.close:focus {
    color: black;
}

.form-field {
    margin-bottom: 15px;
}

.form-field label {
    display: block;
    margin-bottom: 5px;
    font-weight: 600;
}

.form-field input,
.form-field textarea {
    width: 100%;
}

.form-actions {
    margin-top: 20px;
    text-align: right;
}

.form-actions button {
    margin-left: 10px;
}

.description {
    color: #666;
    font-style: italic;
    margin-top: 5px;
}
</style>

<script>
jQuery(document).ready(function($) {
    // Select all checkboxes
    $('#cb-select-all').on('click', function() {
        $('input[name="selected_products[]"]').prop('checked', this.checked);
    });

    // Adjust quantity modal
    $('.adjust-qty').on('click', function() {
        var productId = $(this).data('product');
        var currentQty = $(this).closest('tr').find('.recommended-qty strong').text();

        $('#adjust-product-id').val(productId);
        $('#new-quantity').val(currentQty);
        $('#adjust-qty-modal').show();
    });

    // Create single PO
    $('.create-po-single').on('click', function() {
        var productId = $(this).data('product');
        $('input[name="selected_products[]"]').prop('checked', false);
        $('input[name="selected_products[]"][value="' + productId + '"]').prop('checked', true);
        $('button[name="generate_po"]').click();
    });

    // Modal close
    $('.close').on('click', function() {
        $('#adjust-qty-modal').hide();
    });

    $(window).on('click', function(event) {
        if (event.target.id === 'adjust-qty-modal') {
            $('#adjust-qty-modal').hide();
        }
    });
});

function saveQuantityAdjustment() {
    // In a real implementation, this would save via AJAX
    var productId = jQuery('#adjust-product-id').val();
    var newQty = jQuery('#new-quantity').val();

    // Update the display
    jQuery('button[data-product="' + productId + '"]')
        .closest('tr')
        .find('.recommended-qty strong')
        .text(newQty);

    closeModal();
}

function closeModal() {
    jQuery('#adjust-qty-modal').hide();
}

function viewSalesHistory(productId) {
    // In a real implementation, this would load via AJAX
    alert('Sales history for product ' + productId + ' would be displayed here.');
}
</script>