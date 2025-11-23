<?php
/**
 * Scheduled Reports Settings Template
 *
 * @package WooCommerce_Advanced_Reports
 * @subpackage Templates/Admin
 */

defined('ABSPATH') || exit;

// Get scheduler instance
$scheduler = WCAR_Scheduler::get_instance();

// Get scheduled reports
$scheduled_reports = $scheduler->get_scheduled_reports(array('status' => 'all'));

// Get available frequencies
$frequencies = $scheduler->get_frequencies();

// Get activity logs
$activity_logs = $scheduler->get_activity_logs(20);

// Handle messages
$message = $_GET['message'] ?? '';
$error = $_GET['error'] ?? '';
?>

<div class="wrap wcar-scheduled-reports">
    <h1 class="wp-heading-inline"><?php _e('Scheduled Reports', 'woocommerce-advanced-reports'); ?></h1>
    <a href="#" class="page-title-action" id="add-new-schedule">
        <?php _e('Add New Schedule', 'woocommerce-advanced-reports'); ?>
    </a>

    <hr class="wp-header-end">

    <?php if ($message): ?>
        <div class="notice notice-success is-dismissible">
            <p><?php
                switch ($message) {
                    case 'scheduled':
                        _e('Report scheduled successfully.', 'woocommerce-advanced-reports');
                        break;
                    case 'deleted':
                        _e('Scheduled report deleted.', 'woocommerce-advanced-reports');
                        break;
                    case 'test_sent':
                        _e('Test report sent successfully.', 'woocommerce-advanced-reports');
                        break;
                    case 'updated':
                        _e('Schedule updated successfully.', 'woocommerce-advanced-reports');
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
                    case 'scheduling_failed':
                        _e('Failed to schedule report.', 'woocommerce-advanced-reports');
                        break;
                    case 'delete_failed':
                        _e('Failed to delete scheduled report.', 'woocommerce-advanced-reports');
                        break;
                    case 'test_failed':
                        _e('Failed to send test report.', 'woocommerce-advanced-reports');
                        break;
                    default:
                        echo esc_html($error);
                }
            ?></p>
        </div>
    <?php endif; ?>

    <!-- Scheduled Reports List -->
    <div class="wcar-card">
        <h2><?php _e('Active Schedules', 'woocommerce-advanced-reports'); ?></h2>

        <?php if (empty($scheduled_reports)): ?>
            <p><?php _e('No scheduled reports found. Click "Add New Schedule" to create one.', 'woocommerce-advanced-reports'); ?></p>
        <?php else: ?>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th><?php _e('Name', 'woocommerce-advanced-reports'); ?></th>
                        <th><?php _e('Report Type', 'woocommerce-advanced-reports'); ?></th>
                        <th><?php _e('Frequency', 'woocommerce-advanced-reports'); ?></th>
                        <th><?php _e('Recipients', 'woocommerce-advanced-reports'); ?></th>
                        <th><?php _e('Format', 'woocommerce-advanced-reports'); ?></th>
                        <th><?php _e('Next Run', 'woocommerce-advanced-reports'); ?></th>
                        <th><?php _e('Last Run', 'woocommerce-advanced-reports'); ?></th>
                        <th><?php _e('Status', 'woocommerce-advanced-reports'); ?></th>
                        <th><?php _e('Actions', 'woocommerce-advanced-reports'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($scheduled_reports as $report): ?>
                        <tr>
                            <td>
                                <strong><?php echo esc_html($report['name']); ?></strong>
                            </td>
                            <td>
                                <?php echo esc_html(ucwords(str_replace('_', ' ', $report['report_type']))); ?>
                            </td>
                            <td>
                                <?php echo esc_html($frequencies[$report['frequency']]['label'] ?? $report['frequency']); ?>
                            </td>
                            <td>
                                <?php
                                $recipients = array_slice($report['recipients'], 0, 2);
                                echo esc_html(implode(', ', $recipients));
                                if (count($report['recipients']) > 2) {
                                    echo sprintf(' +%d more', count($report['recipients']) - 2);
                                }
                                ?>
                            </td>
                            <td>
                                <span class="badge badge-format">
                                    <?php echo strtoupper(esc_html($report['format'])); ?>
                                </span>
                            </td>
                            <td>
                                <?php
                                if ($report['next_run']) {
                                    $next_run = strtotime($report['next_run']);
                                    $time_diff = $next_run - current_time('timestamp');

                                    if ($time_diff > 0) {
                                        echo sprintf(
                                            '<span title="%s">%s</span>',
                                            esc_attr(date('Y-m-d H:i:s', $next_run)),
                                            human_time_diff(current_time('timestamp'), $next_run)
                                        );
                                    } else {
                                        echo '<span class="text-warning">Due now</span>';
                                    }
                                } else {
                                    echo '—';
                                }
                                ?>
                            </td>
                            <td>
                                <?php
                                if ($report['last_run']) {
                                    $last_run = strtotime($report['last_run']);
                                    echo sprintf(
                                        '<span title="%s">%s ago</span>',
                                        esc_attr(date('Y-m-d H:i:s', $last_run)),
                                        human_time_diff($last_run, current_time('timestamp'))
                                    );
                                } else {
                                    echo '—';
                                }
                                ?>
                            </td>
                            <td>
                                <?php if ($report['status'] === 'active'): ?>
                                    <span class="status-badge status-active">Active</span>
                                <?php else: ?>
                                    <span class="status-badge status-inactive">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="row-actions">
                                    <a href="#" class="edit-schedule" data-id="<?php echo esc_attr($report['id']); ?>">
                                        <?php _e('Edit', 'woocommerce-advanced-reports'); ?>
                                    </a>
                                    |
                                    <form method="post" action="<?php echo admin_url('admin-post.php'); ?>" style="display: inline;">
                                        <?php wp_nonce_field('wcar_test_report_' . $report['id'], 'nonce'); ?>
                                        <input type="hidden" name="action" value="wcar_test_scheduled_report">
                                        <input type="hidden" name="report_id" value="<?php echo esc_attr($report['id']); ?>">
                                        <button type="submit" class="button-link">
                                            <?php _e('Test', 'woocommerce-advanced-reports'); ?>
                                        </button>
                                    </form>
                                    |
                                    <a href="<?php echo wp_nonce_url(
                                        add_query_arg(array(
                                            'action' => 'wcar_delete_scheduled_report',
                                            'report_id' => $report['id']
                                        ), admin_url('admin-post.php')),
                                        'wcar_delete_report_' . $report['id']
                                    ); ?>" class="delete-link" onclick="return confirm('<?php esc_attr_e('Are you sure you want to delete this scheduled report?', 'woocommerce-advanced-reports'); ?>');">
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

    <!-- Add/Edit Schedule Modal -->
    <div id="schedule-modal" class="wcar-modal" style="display: none;">
        <div class="wcar-modal-content">
            <div class="wcar-modal-header">
                <h2><?php _e('Schedule Report', 'woocommerce-advanced-reports'); ?></h2>
                <button type="button" class="wcar-modal-close">&times;</button>
            </div>

            <form method="post" action="<?php echo admin_url('admin-post.php'); ?>" id="schedule-form">
                <?php wp_nonce_field('wcar_schedule_report', 'nonce'); ?>
                <input type="hidden" name="action" value="wcar_schedule_report">
                <input type="hidden" name="report_id" id="report_id" value="">

                <div class="wcar-modal-body">
                    <div class="wcar-form-group">
                        <label for="schedule_name">
                            <?php _e('Schedule Name', 'woocommerce-advanced-reports'); ?>
                            <span class="required">*</span>
                        </label>
                        <input type="text" name="name" id="schedule_name" class="regular-text" required>
                        <p class="description">
                            <?php _e('A descriptive name for this scheduled report', 'woocommerce-advanced-reports'); ?>
                        </p>
                    </div>

                    <div class="wcar-form-group">
                        <label for="report_type">
                            <?php _e('Report Type', 'woocommerce-advanced-reports'); ?>
                            <span class="required">*</span>
                        </label>
                        <select name="report_type" id="report_type" required>
                            <option value=""><?php _e('Select report type...', 'woocommerce-advanced-reports'); ?></option>
                            <option value="sales"><?php _e('Sales Report', 'woocommerce-advanced-reports'); ?></option>
                            <option value="revenue"><?php _e('Revenue Report', 'woocommerce-advanced-reports'); ?></option>
                            <option value="products"><?php _e('Products Report', 'woocommerce-advanced-reports'); ?></option>
                            <option value="customers"><?php _e('Customers Report', 'woocommerce-advanced-reports'); ?></option>
                            <option value="summary"><?php _e('Summary Report (All)', 'woocommerce-advanced-reports'); ?></option>
                        </select>
                    </div>

                    <div class="wcar-form-group">
                        <label for="frequency">
                            <?php _e('Frequency', 'woocommerce-advanced-reports'); ?>
                            <span class="required">*</span>
                        </label>
                        <select name="frequency" id="frequency" required>
                            <option value=""><?php _e('Select frequency...', 'woocommerce-advanced-reports'); ?></option>
                            <?php foreach ($frequencies as $key => $freq): ?>
                                <option value="<?php echo esc_attr($key); ?>">
                                    <?php echo esc_html($freq['label']); ?>
                                </option>
                            <?php endforeach; ?>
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
                        <label for="format">
                            <?php _e('Export Format', 'woocommerce-advanced-reports'); ?>
                            <span class="required">*</span>
                        </label>
                        <select name="format" id="format" required>
                            <option value="csv"><?php _e('CSV', 'woocommerce-advanced-reports'); ?></option>
                            <option value="xlsx"><?php _e('Excel (XLSX)', 'woocommerce-advanced-reports'); ?></option>
                            <option value="pdf"><?php _e('PDF', 'woocommerce-advanced-reports'); ?></option>
                        </select>
                    </div>

                    <div class="wcar-form-group">
                        <h3><?php _e('Report Parameters', 'woocommerce-advanced-reports'); ?></h3>

                        <label for="date_range">
                            <?php _e('Date Range', 'woocommerce-advanced-reports'); ?>
                        </label>
                        <select name="parameters[date_range]" id="date_range">
                            <option value="last_30_days"><?php _e('Last 30 Days', 'woocommerce-advanced-reports'); ?></option>
                            <option value="last_7_days"><?php _e('Last 7 Days', 'woocommerce-advanced-reports'); ?></option>
                            <option value="last_month"><?php _e('Last Month', 'woocommerce-advanced-reports'); ?></option>
                            <option value="this_month"><?php _e('This Month', 'woocommerce-advanced-reports'); ?></option>
                            <option value="last_year"><?php _e('Last Year', 'woocommerce-advanced-reports'); ?></option>
                            <option value="this_year"><?php _e('This Year', 'woocommerce-advanced-reports'); ?></option>
                            <option value="custom"><?php _e('Custom Range', 'woocommerce-advanced-reports'); ?></option>
                        </select>

                        <div id="custom_date_range" style="display: none; margin-top: 10px;">
                            <label for="start_date"><?php _e('Start Date', 'woocommerce-advanced-reports'); ?></label>
                            <input type="date" name="parameters[start_date]" id="start_date" class="regular-text">

                            <label for="end_date"><?php _e('End Date', 'woocommerce-advanced-reports'); ?></label>
                            <input type="date" name="parameters[end_date]" id="end_date" class="regular-text">
                        </div>
                    </div>

                    <div class="wcar-form-group">
                        <label>
                            <input type="checkbox" name="status" value="active" checked>
                            <?php _e('Active (schedule is enabled)', 'woocommerce-advanced-reports'); ?>
                        </label>
                    </div>
                </div>

                <div class="wcar-modal-footer">
                    <button type="button" class="button button-secondary wcar-modal-close">
                        <?php _e('Cancel', 'woocommerce-advanced-reports'); ?>
                    </button>
                    <button type="submit" class="button button-primary">
                        <?php _e('Schedule Report', 'woocommerce-advanced-reports'); ?>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Activity Log -->
    <div class="wcar-card">
        <h2><?php _e('Recent Activity', 'woocommerce-advanced-reports'); ?></h2>

        <?php if (empty($activity_logs)): ?>
            <p><?php _e('No activity logged yet.', 'woocommerce-advanced-reports'); ?></p>
        <?php else: ?>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th><?php _e('Date', 'woocommerce-advanced-reports'); ?></th>
                        <th><?php _e('Report', 'woocommerce-advanced-reports'); ?></th>
                        <th><?php _e('Action', 'woocommerce-advanced-reports'); ?></th>
                        <th><?php _e('Message', 'woocommerce-advanced-reports'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($activity_logs as $log): ?>
                        <tr>
                            <td>
                                <?php echo esc_html(date('Y-m-d H:i:s', strtotime($log['timestamp']))); ?>
                            </td>
                            <td>
                                <?php
                                $report = $scheduler->get_scheduled_report($log['report_id']);
                                echo $report ? esc_html($report['name']) : '—';
                                ?>
                            </td>
                            <td>
                                <span class="badge badge-<?php echo esc_attr($log['action']); ?>">
                                    <?php echo esc_html(ucfirst($log['action'])); ?>
                                </span>
                            </td>
                            <td>
                                <?php echo esc_html($log['message']); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<style>
.wcar-scheduled-reports {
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

.status-badge {
    display: inline-block;
    padding: 3px 8px;
    border-radius: 3px;
    font-size: 12px;
    font-weight: 600;
    text-transform: uppercase;
}

.status-active {
    background: #d4edda;
    color: #155724;
}

.status-inactive {
    background: #f8d7da;
    color: #721c24;
}

.badge {
    display: inline-block;
    padding: 2px 6px;
    border-radius: 2px;
    font-size: 11px;
    font-weight: 600;
}

.badge-format {
    background: #e3f2fd;
    color: #0d47a1;
}

.badge-sent {
    background: #d4edda;
    color: #155724;
}

.badge-failed {
    background: #f8d7da;
    color: #721c24;
}

.badge-scheduled {
    background: #fff3cd;
    color: #856404;
}

.delete-link {
    color: #dc3545;
}

.delete-link:hover {
    color: #c82333;
}

.text-warning {
    color: #ff9800;
    font-weight: 600;
}
</style>

<script>
jQuery(document).ready(function($) {
    // Add new schedule
    $('#add-new-schedule').on('click', function(e) {
        e.preventDefault();
        $('#report_id').val('');
        $('#schedule-form')[0].reset();
        $('#schedule-modal').fadeIn();
    });

    // Edit schedule
    $('.edit-schedule').on('click', function(e) {
        e.preventDefault();
        var reportId = $(this).data('id');
        // Load report data and populate form
        // This would require an AJAX call to get the report details
        $('#report_id').val(reportId);
        $('#schedule-modal').fadeIn();
    });

    // Close modal
    $('.wcar-modal-close').on('click', function() {
        $('#schedule-modal').fadeOut();
    });

    // Close modal on outside click
    $('#schedule-modal').on('click', function(e) {
        if ($(e.target).hasClass('wcar-modal')) {
            $(this).fadeOut();
        }
    });

    // Date range selector
    $('#date_range').on('change', function() {
        if ($(this).val() === 'custom') {
            $('#custom_date_range').slideDown();
        } else {
            $('#custom_date_range').slideUp();
        }
    });

    // Form validation
    $('#schedule-form').on('submit', function(e) {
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