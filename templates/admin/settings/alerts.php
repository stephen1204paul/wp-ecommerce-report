<?php
/**
 * Alerts Configuration Template
 *
 * @package WooCommerce_Advanced_Reports
 * @subpackage Templates/Admin
 */

defined('ABSPATH') || exit;

// Get alerts instance
$alerts = WCAR_Alerts::get_instance();

// Get all configured alerts
$configured_alerts = $alerts->get_alerts(array('enabled' => 'all'));

// Get available alert types
$alert_types = $alerts->get_alert_types();

// Get alert history
$alert_history = $alerts->get_alert_history(null, 20);

// Handle messages
$message = $_GET['message'] ?? '';
$error = $_GET['error'] ?? '';
?>

<div class="wrap wcar-alerts">
    <h1 class="wp-heading-inline"><?php _e('Alert Configuration', 'woocommerce-advanced-reports'); ?></h1>
    <a href="#" class="page-title-action" id="add-new-alert">
        <?php _e('Add New Alert', 'woocommerce-advanced-reports'); ?>
    </a>

    <hr class="wp-header-end">

    <?php if ($message): ?>
        <div class="notice notice-success is-dismissible">
            <p><?php
                switch ($message) {
                    case 'alert_created':
                        _e('Alert created successfully.', 'woocommerce-advanced-reports');
                        break;
                    case 'alert_updated':
                        _e('Alert updated successfully.', 'woocommerce-advanced-reports');
                        break;
                    case 'alert_deleted':
                        _e('Alert deleted successfully.', 'woocommerce-advanced-reports');
                        break;
                    default:
                        echo esc_html($message);
                }
            ?></p>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="notice notice-error is-dismissible">
            <p><?php
                switch ($error) {
                    case 'creation_failed':
                        _e('Failed to create alert.', 'woocommerce-advanced-reports');
                        break;
                    case 'update_failed':
                        _e('Failed to update alert.', 'woocommerce-advanced-reports');
                        break;
                    case 'delete_failed':
                        _e('Failed to delete alert.', 'woocommerce-advanced-reports');
                        break;
                    default:
                        echo esc_html($error);
                }
            ?></p>
        </div>
    <?php endif; ?>

    <!-- Alert Types Overview -->
    <div class="wcar-card">
        <h2><?php _e('Available Alert Types', 'woocommerce-advanced-reports'); ?></h2>
        <div class="alert-types-grid">
            <?php foreach ($alert_types as $key => $type): ?>
                <div class="alert-type-card">
                    <h3><?php echo esc_html($type['label']); ?></h3>
                    <p><?php echo esc_html($type['description']); ?></p>
                    <div class="alert-type-meta">
                        <span class="frequency">
                            <?php _e('Check:', 'woocommerce-advanced-reports'); ?>
                            <?php echo esc_html(ucfirst($type['check_frequency'])); ?>
                        </span>
                        <span class="threshold-type">
                            <?php _e('Type:', 'woocommerce-advanced-reports'); ?>
                            <?php echo esc_html(ucfirst($type['threshold_type'])); ?>
                        </span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Configured Alerts -->
    <div class="wcar-card">
        <h2><?php _e('Configured Alerts', 'woocommerce-advanced-reports'); ?></h2>

        <?php if (empty($configured_alerts)): ?>
            <p><?php _e('No alerts configured. Click "Add New Alert" to create one.', 'woocommerce-advanced-reports'); ?></p>
        <?php else: ?>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th><?php _e('Name', 'woocommerce-advanced-reports'); ?></th>
                        <th><?php _e('Type', 'woocommerce-advanced-reports'); ?></th>
                        <th><?php _e('Threshold', 'woocommerce-advanced-reports'); ?></th>
                        <th><?php _e('Recipients', 'woocommerce-advanced-reports'); ?></th>
                        <th><?php _e('Last Triggered', 'woocommerce-advanced-reports'); ?></th>
                        <th><?php _e('Trigger Count', 'woocommerce-advanced-reports'); ?></th>
                        <th><?php _e('Status', 'woocommerce-advanced-reports'); ?></th>
                        <th><?php _e('Actions', 'woocommerce-advanced-reports'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($configured_alerts as $alert): ?>
                        <tr>
                            <td>
                                <strong><?php echo esc_html($alert['name']); ?></strong>
                            </td>
                            <td>
                                <?php echo esc_html($alert_types[$alert['type']]['label'] ?? $alert['type']); ?>
                            </td>
                            <td>
                                <?php
                                $threshold = $alert['threshold'];
                                $threshold_type = $alert_types[$alert['type']]['threshold_type'] ?? 'number';

                                switch ($threshold_type) {
                                    case 'currency':
                                        echo wc_price($threshold);
                                        break;
                                    case 'percentage':
                                        echo esc_html($threshold) . '%';
                                        break;
                                    case 'auto':
                                        echo 'Auto';
                                        break;
                                    default:
                                        echo esc_html($threshold);
                                }
                                ?>
                                <small>(<?php echo esc_html($alert['comparison']); ?>)</small>
                            </td>
                            <td>
                                <?php
                                $recipients = array_slice($alert['recipients'], 0, 2);
                                echo esc_html(implode(', ', $recipients));
                                if (count($alert['recipients']) > 2) {
                                    echo sprintf(' +%d more', count($alert['recipients']) - 2);
                                }
                                ?>
                            </td>
                            <td>
                                <?php
                                if ($alert['last_triggered']) {
                                    $last_triggered = strtotime($alert['last_triggered']);
                                    echo sprintf(
                                        '<span title="%s">%s ago</span>',
                                        esc_attr(date('Y-m-d H:i:s', $last_triggered)),
                                        human_time_diff($last_triggered, current_time('timestamp'))
                                    );
                                } else {
                                    echo '—';
                                }
                                ?>
                            </td>
                            <td>
                                <span class="trigger-count">
                                    <?php echo esc_html($alert['trigger_count']); ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($alert['enabled']): ?>
                                    <span class="status-badge status-enabled">Enabled</span>
                                <?php else: ?>
                                    <span class="status-badge status-disabled">Disabled</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="row-actions">
                                    <a href="#" class="edit-alert" data-id="<?php echo esc_attr($alert['id']); ?>"
                                       data-alert='<?php echo esc_attr(json_encode($alert)); ?>'>
                                        <?php _e('Edit', 'woocommerce-advanced-reports'); ?>
                                    </a>
                                    |
                                    <a href="<?php echo wp_nonce_url(
                                        add_query_arg(array(
                                            'action' => 'wcar_delete_alert',
                                            'alert_id' => $alert['id']
                                        ), admin_url('admin-post.php')),
                                        'wcar_delete_alert_' . $alert['id']
                                    ); ?>" class="delete-link" onclick="return confirm('<?php esc_attr_e('Are you sure you want to delete this alert?', 'woocommerce-advanced-reports'); ?>');">
                                        <?php _e('Delete', 'woocommerce-advanced-reports'); ?>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <!-- Alert History -->
    <div class="wcar-card">
        <h2><?php _e('Alert History', 'woocommerce-advanced-reports'); ?></h2>

        <?php if (empty($alert_history)): ?>
            <p><?php _e('No alerts have been triggered yet.', 'woocommerce-advanced-reports'); ?></p>
        <?php else: ?>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th><?php _e('Triggered At', 'woocommerce-advanced-reports'); ?></th>
                        <th><?php _e('Alert', 'woocommerce-advanced-reports'); ?></th>
                        <th><?php _e('Type', 'woocommerce-advanced-reports'); ?></th>
                        <th><?php _e('Value', 'woocommerce-advanced-reports'); ?></th>
                        <th><?php _e('Message', 'woocommerce-advanced-reports'); ?></th>
                        <th><?php _e('Notified', 'woocommerce-advanced-reports'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($alert_history as $history): ?>
                        <tr>
                            <td>
                                <?php echo esc_html(date('Y-m-d H:i:s', strtotime($history['triggered_at']))); ?>
                            </td>
                            <td>
                                <?php echo esc_html($history['alert_name'] ?? '—'); ?>
                            </td>
                            <td>
                                <?php echo esc_html($alert_types[$history['alert_type']]['label'] ?? $history['alert_type']); ?>
                            </td>
                            <td>
                                <?php echo esc_html($history['value'] ?? '—'); ?>
                            </td>
                            <td>
                                <?php echo esc_html($history['message'] ?? '—'); ?>
                            </td>
                            <td>
                                <?php if ($history['notified']): ?>
                                    <span class="dashicons dashicons-yes" style="color: #46b450;"></span>
                                <?php else: ?>
                                    <span class="dashicons dashicons-no-alt" style="color: #dc3232;"></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <!-- Add/Edit Alert Modal -->
    <div id="alert-modal" class="wcar-modal" style="display: none;">
        <div class="wcar-modal-content">
            <div class="wcar-modal-header">
                <h2><?php _e('Configure Alert', 'woocommerce-advanced-reports'); ?></h2>
                <button type="button" class="wcar-modal-close">&times;</button>
            </div>

            <form method="post" action="<?php echo admin_url('admin-post.php'); ?>" id="alert-form">
                <?php wp_nonce_field('wcar_create_alert', 'nonce'); ?>
                <input type="hidden" name="action" value="wcar_create_alert" id="alert_action">
                <input type="hidden" name="alert_id" id="alert_id" value="">

                <div class="wcar-modal-body">
                    <div class="wcar-form-group">
                        <label for="alert_name">
                            <?php _e('Alert Name', 'woocommerce-advanced-reports'); ?>
                            <span class="required">*</span>
                        </label>
                        <input type="text" name="name" id="alert_name" class="regular-text" required>
                        <p class="description">
                            <?php _e('A descriptive name for this alert', 'woocommerce-advanced-reports'); ?>
                        </p>
                    </div>

                    <div class="wcar-form-group">
                        <label for="alert_type">
                            <?php _e('Alert Type', 'woocommerce-advanced-reports'); ?>
                            <span class="required">*</span>
                        </label>
                        <select name="type" id="alert_type" required>
                            <option value=""><?php _e('Select alert type...', 'woocommerce-advanced-reports'); ?></option>
                            <?php foreach ($alert_types as $key => $type): ?>
                                <option value="<?php echo esc_attr($key); ?>"
                                        data-threshold-type="<?php echo esc_attr($type['threshold_type']); ?>">
                                    <?php echo esc_html($type['label']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <p class="description" id="alert_type_description"></p>
                    </div>

                    <div class="wcar-form-group" id="threshold_group">
                        <label for="threshold">
                            <?php _e('Threshold Value', 'woocommerce-advanced-reports'); ?>
                            <span class="required">*</span>
                        </label>
                        <div class="threshold-input-group">
                            <span class="threshold-prefix" style="display: none;"></span>
                            <input type="text" name="threshold" id="threshold" class="regular-text">
                            <span class="threshold-suffix" style="display: none;"></span>
                        </div>
                        <p class="description" id="threshold_description"></p>
                    </div>

                    <div class="wcar-form-group">
                        <label for="comparison">
                            <?php _e('Comparison', 'woocommerce-advanced-reports'); ?>
                        </label>
                        <select name="comparison" id="comparison">
                            <option value="less_than"><?php _e('Less Than', 'woocommerce-advanced-reports'); ?></option>
                            <option value="greater_than"><?php _e('Greater Than', 'woocommerce-advanced-reports'); ?></option>
                            <option value="equal_to"><?php _e('Equal To', 'woocommerce-advanced-reports'); ?></option>
                            <option value="not_equal_to"><?php _e('Not Equal To', 'woocommerce-advanced-reports'); ?></option>
                        </select>
                    </div>

                    <div class="wcar-form-group">
                        <label for="recipients">
                            <?php _e('Recipients', 'woocommerce-advanced-reports'); ?>
                            <span class="required">*</span>
                        </label>
                        <textarea name="recipients" id="recipients" rows="3" class="large-text" required></textarea>
                        <p class="description">
                            <?php _e('Enter email addresses separated by commas', 'woocommerce-advanced-reports'); ?>
                        </p>
                    </div>

                    <div class="wcar-form-group">
                        <label for="cooldown">
                            <?php _e('Cooldown Period (minutes)', 'woocommerce-advanced-reports'); ?>
                        </label>
                        <input type="number" name="cooldown" id="cooldown" class="small-text" value="60" min="5">
                        <p class="description">
                            <?php _e('Minimum time between alert triggers', 'woocommerce-advanced-reports'); ?>
                        </p>
                    </div>

                    <div class="wcar-form-group">
                        <label>
                            <input type="checkbox" name="enabled" id="alert_enabled" value="1" checked>
                            <?php _e('Enable this alert', 'woocommerce-advanced-reports'); ?>
                        </label>
                    </div>
                </div>

                <div class="wcar-modal-footer">
                    <button type="button" class="button button-secondary wcar-modal-close">
                        <?php _e('Cancel', 'woocommerce-advanced-reports'); ?>
                    </button>
                    <button type="submit" class="button button-primary">
                        <?php _e('Save Alert', 'woocommerce-advanced-reports'); ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
.wcar-alerts {
    max-width: 1200px;
}

.wcar-card {
    background: #fff;
    border: 1px solid #ccd0d4;
    box-shadow: 0 1px 3px rgba(0,0,0,0.04);
    margin: 20px 0;
    padding: 20px;
}

.wcar-card h2 {
    margin-top: 0;
    padding-bottom: 10px;
    border-bottom: 1px solid #e1e1e1;
}

.alert-types-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
    gap: 20px;
    margin-top: 20px;
}

.alert-type-card {
    border: 1px solid #ddd;
    border-radius: 4px;
    padding: 15px;
    background: #f9f9f9;
    transition: all 0.3s;
}

.alert-type-card:hover {
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
    background: #fff;
}

.alert-type-card h3 {
    margin-top: 0;
    margin-bottom: 10px;
    color: #23282d;
    font-size: 14px;
}

.alert-type-card p {
    margin-bottom: 10px;
    color: #666;
    font-size: 12px;
    line-height: 1.5;
}

.alert-type-meta {
    display: flex;
    justify-content: space-between;
    font-size: 11px;
    color: #999;
    border-top: 1px solid #e1e1e1;
    padding-top: 10px;
    margin-top: 10px;
}

.wcar-modal {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0,0,0,0.5);
    z-index: 100000;
    display: flex;
    align-items: center;
    justify-content: center;
}

.wcar-modal-content {
    background: #fff;
    border-radius: 4px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.7);
    max-width: 600px;
    width: 90%;
    max-height: 90vh;
    overflow-y: auto;
}

.wcar-modal-header {
    padding: 20px;
    border-bottom: 1px solid #ddd;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.wcar-modal-header h2 {
    margin: 0;
}

.wcar-modal-close {
    background: none;
    border: none;
    font-size: 24px;
    cursor: pointer;
    color: #666;
}

.wcar-modal-close:hover {
    color: #000;
}

.wcar-modal-body {
    padding: 20px;
}

.wcar-modal-footer {
    padding: 20px;
    border-top: 1px solid #ddd;
    text-align: right;
}

.wcar-modal-footer .button {
    margin-left: 10px;
}

.wcar-form-group {
    margin-bottom: 20px;
}

.wcar-form-group label {
    display: block;
    margin-bottom: 5px;
    font-weight: 600;
}

.wcar-form-group .required {
    color: #dc3545;
}

.wcar-form-group .description {
    margin-top: 5px;
    color: #666;
    font-style: italic;
}

.threshold-input-group {
    display: flex;
    align-items: center;
}

.threshold-prefix,
.threshold-suffix {
    padding: 5px 10px;
    background: #f1f1f1;
    border: 1px solid #ddd;
    color: #666;
}

.threshold-prefix {
    border-right: none;
    border-radius: 3px 0 0 3px;
}

.threshold-suffix {
    border-left: none;
    border-radius: 0 3px 3px 0;
}

.status-badge {
    display: inline-block;
    padding: 3px 8px;
    border-radius: 3px;
    font-size: 12px;
    font-weight: 600;
    text-transform: uppercase;
}

.status-enabled {
    background: #d4edda;
    color: #155724;
}

.status-disabled {
    background: #f8d7da;
    color: #721c24;
}

.trigger-count {
    display: inline-block;
    padding: 2px 6px;
    background: #e3f2fd;
    color: #0d47a1;
    border-radius: 3px;
    font-size: 11px;
    font-weight: 600;
}

.delete-link {
    color: #dc3545;
}

.delete-link:hover {
    color: #c82333;
}
</style>

<script>
jQuery(document).ready(function($) {
    var alertTypes = <?php echo json_encode($alert_types); ?>;

    // Add new alert
    $('#add-new-alert').on('click', function(e) {
        e.preventDefault();
        $('#alert_action').val('wcar_create_alert');
        $('#alert_id').val('');
        $('#alert-form')[0].reset();
        $('#alert-form').attr('action', '<?php echo admin_url('admin-post.php'); ?>');
        $('#alert-modal').fadeIn();
    });

    // Edit alert
    $('.edit-alert').on('click', function(e) {
        e.preventDefault();
        var alertData = $(this).data('alert');

        // Change form action for update
        $('#alert_action').val('wcar_update_alert');
        $('#alert_id').val(alertData.id);

        // Update nonce for update action
        $('#alert-form').attr('action', '<?php echo admin_url('admin-post.php'); ?>');

        // Populate form fields
        $('#alert_name').val(alertData.name);
        $('#alert_type').val(alertData.type).trigger('change');
        $('#threshold').val(alertData.threshold);
        $('#comparison').val(alertData.comparison);
        $('#recipients').val(alertData.recipients.join(', '));
        $('#cooldown').val(alertData.cooldown_minutes);
        $('#alert_enabled').prop('checked', alertData.enabled == 1);

        $('#alert-modal').fadeIn();
    });

    // Close modal
    $('.wcar-modal-close').on('click', function() {
        $('#alert-modal').fadeOut();
    });

    // Close modal on outside click
    $('#alert-modal').on('click', function(e) {
        if ($(e.target).hasClass('wcar-modal')) {
            $(this).fadeOut();
        }
    });

    // Alert type change handler
    $('#alert_type').on('change', function() {
        var type = $(this).val();
        if (type && alertTypes[type]) {
            var alertType = alertTypes[type];

            // Update description
            $('#alert_type_description').text(alertType.description);

            // Update threshold field based on type
            var thresholdType = alertType.threshold_type;
            var $prefix = $('.threshold-prefix');
            var $suffix = $('.threshold-suffix');
            var $thresholdInput = $('#threshold');

            // Reset
            $prefix.hide().text('');
            $suffix.hide().text('');
            $('#threshold_description').text('');

            switch (thresholdType) {
                case 'currency':
                    $prefix.text('<?php echo get_woocommerce_currency_symbol(); ?>').show();
                    $('#threshold_description').text('Enter amount in ' + '<?php echo get_woocommerce_currency(); ?>');
                    break;

                case 'percentage':
                    $suffix.text('%').show();
                    $('#threshold_description').text('Enter percentage value (0-100)');
                    break;

                case 'number':
                    $('#threshold_description').text('Enter numeric value');
                    break;

                case 'auto':
                    $('#threshold_group').hide();
                    break;

                default:
                    $('#threshold_group').show();
            }

            if (thresholdType !== 'auto') {
                $('#threshold_group').show();
            }
        }
    });

    // Form validation
    $('#alert-form').on('submit', function(e) {
        var recipients = $('#recipients').val();
        var emails = recipients.split(',');
        var validEmails = true;

        // Validate email addresses
        emails.forEach(function(email) {
            email = email.trim();
            if (email && !isValidEmail(email)) {
                validEmails = false;
            }
        });

        if (!validEmails) {
            e.preventDefault();
            alert('Please enter valid email addresses');
            return false;
        }
    });

    function isValidEmail(email) {
        var re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        return re.test(email);
    }
});
</script>