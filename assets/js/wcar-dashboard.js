/**
 * WooCommerce Advanced Reporting - Dashboard JavaScript
 *
 * @package WooCommerce_Advanced_Reporting
 */

(function($) {
    'use strict';

    var WCARDashboard = {
        /**
         * Initialize dashboard
         */
        init: function() {
            this.initDateRangePicker();
            this.initWidgetManagement();
            this.initRealtimeUpdates();
            this.initCharts();
            this.bindEvents();
            this.initSortableWidgets();
        },

        /**
         * Initialize date range picker
         */
        initDateRangePicker: function() {
            // Initialize flatpickr for custom date inputs
            if (typeof flatpickr !== 'undefined') {
                flatpickr('#custom-start-date', {
                    dateFormat: 'Y-m-d',
                    maxDate: 'today',
                    onChange: function(selectedDates, dateStr) {
                        $('#custom-end-date').flatpickr().set('minDate', dateStr);
                    }
                });

                flatpickr('#custom-end-date', {
                    dateFormat: 'Y-m-d',
                    maxDate: 'today'
                });
            }

            // Date range dropdown toggle
            $('.date-range-toggle').on('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                $('.date-range-dropdown').slideToggle(200);
                $('.export-dropdown').hide();
            });

            // Date range selection
            $('.date-range-dropdown a').on('click', function(e) {
                e.preventDefault();
                var range = $(this).data('range');

                if (range) {
                    $('.date-range-dropdown a').removeClass('active');
                    $(this).addClass('active');
                    WCARDashboard.updateDateRange(range);
                }
            });

            // Custom range apply
            $('.apply-custom-range').on('click', function(e) {
                e.preventDefault();
                var startDate = $('#custom-start-date').val();
                var endDate = $('#custom-end-date').val();

                if (startDate && endDate) {
                    WCARDashboard.updateDateRange('custom', startDate, endDate);
                }
            });

            // Close dropdowns when clicking outside
            $(document).on('click', function() {
                $('.date-range-dropdown, .export-dropdown').hide();
            });
        },

        /**
         * Update date range
         */
        updateDateRange: function(range, startDate, endDate) {
            var params = {
                action: 'wcar_get_dashboard_data',
                nonce: wcar_dashboard_vars.nonce,
                range: range
            };

            if (range === 'custom' && startDate && endDate) {
                params.start_date = startDate;
                params.end_date = endDate;
            }

            if ($('#comparison-mode').is(':checked')) {
                params.comparison = 'true';
            }

            // Show loading state
            $('.wcar-widgets-container').addClass('loading');

            $.ajax({
                url: wcar_dashboard_vars.ajax_url,
                type: 'POST',
                data: params,
                success: function(response) {
                    if (response.success) {
                        WCARDashboard.updateDashboardData(response.data);
                        $('.date-range-dropdown').hide();
                        $('.range-label').text(response.data.date_range.label);
                    }
                },
                complete: function() {
                    $('.wcar-widgets-container').removeClass('loading');
                }
            });
        },

        /**
         * Update dashboard data
         */
        updateDashboardData: function(data) {
            // Update metrics cards
            this.updateMetrics(data.metrics, data.comparison);

            // Refresh all widgets
            $('.wcar-widget').each(function() {
                var widgetId = $(this).data('widget-id');
                WCARDashboard.refreshWidget(widgetId);
            });
        },

        /**
         * Update metrics
         */
        updateMetrics: function(metrics, comparison) {
            // Update each metric card
            $('.metric-card').each(function(index) {
                var metricKeys = ['total_sales', 'total_orders', 'avg_order_value', 'new_customers'];
                var key = metricKeys[index];

                if (metrics[key] !== undefined) {
                    var $card = $(this);
                    var value = metrics[key];

                    // Update value
                    if (key === 'total_sales' || key === 'avg_order_value') {
                        $card.find('.metric-value').html(WCARDashboard.formatCurrency(value));
                    } else {
                        $card.find('.metric-value').text(WCARDashboard.formatNumber(value));
                    }

                    // Update comparison if available
                    if (comparison && comparison.changes[key] !== undefined) {
                        var change = comparison.changes[key];
                        var $change = $card.find('.metric-change');

                        $change.removeClass('positive negative')
                               .addClass(change >= 0 ? 'positive' : 'negative');

                        $change.find('.dashicons')
                               .removeClass('dashicons-arrow-up-alt dashicons-arrow-down-alt')
                               .addClass(change >= 0 ? 'dashicons-arrow-up-alt' : 'dashicons-arrow-down-alt');

                        $change.find('span:last').text(Math.abs(change).toFixed(1) + '%');

                        // Update comparison value
                        if (comparison.metrics[key] !== undefined) {
                            var prevValue = comparison.metrics[key];
                            if (key === 'total_sales' || key === 'avg_order_value') {
                                $card.find('.metric-comparison').html(
                                    'Previous: ' + WCARDashboard.formatCurrency(prevValue)
                                );
                            } else {
                                $card.find('.metric-comparison').text(
                                    'Previous: ' + WCARDashboard.formatNumber(prevValue)
                                );
                            }
                        }
                    }
                }
            });
        },

        /**
         * Initialize widget management
         */
        initWidgetManagement: function() {
            // Widget collapse/expand
            $('.widget-collapse').on('click', function(e) {
                e.preventDefault();
                var $widget = $(this).closest('.wcar-widget');
                var $content = $widget.find('.widget-content');
                var $icon = $(this).find('.dashicons');

                $content.slideToggle(200, function() {
                    if ($content.is(':visible')) {
                        $icon.removeClass('dashicons-arrow-down-alt2').addClass('dashicons-arrow-up-alt2');
                        $content.removeClass('collapsed');
                    } else {
                        $icon.removeClass('dashicons-arrow-up-alt2').addClass('dashicons-arrow-down-alt2');
                        $content.addClass('collapsed');
                    }

                    WCARDashboard.saveWidgetPreferences();
                });
            });

            // Widget refresh
            $('.widget-refresh').on('click', function(e) {
                e.preventDefault();
                var widgetId = $(this).data('widget');
                WCARDashboard.refreshWidget(widgetId);
            });

            // Widget remove
            $('.widget-remove').on('click', function(e) {
                e.preventDefault();
                if (confirm('Are you sure you want to remove this widget?')) {
                    var $widget = $(this).closest('.wcar-widget');
                    $widget.fadeOut(200, function() {
                        $(this).remove();
                        WCARDashboard.saveWidgetPreferences();
                    });
                }
            });

            // Add widget button
            $('.add-widget-btn').on('click', function(e) {
                e.preventDefault();
                WCARDashboard.showAddWidgetDialog();
            });
        },

        /**
         * Refresh widget
         */
        refreshWidget: function(widgetId) {
            var $widget = $('.wcar-widget[data-widget-id="' + widgetId + '"]');
            var $loading = $widget.find('.widget-loading');
            var $body = $widget.find('.widget-body');

            $loading.show();

            $.ajax({
                url: wcar_dashboard_vars.ajax_url,
                type: 'POST',
                data: {
                    action: 'wcar_refresh_widget',
                    nonce: wcar_dashboard_vars.nonce,
                    widget_id: widgetId,
                    range: wcar_dashboard_vars.date_range.range,
                    start_date: wcar_dashboard_vars.date_range.start,
                    end_date: wcar_dashboard_vars.date_range.end
                },
                success: function(response) {
                    if (response.success) {
                        $body.html(response.data.html);
                        WCARDashboard.reinitializeWidgetCharts(widgetId);
                    }
                },
                complete: function() {
                    $loading.hide();
                }
            });
        },

        /**
         * Initialize sortable widgets
         */
        initSortableWidgets: function() {
            if (typeof $.fn.sortable !== 'undefined') {
                $('#wcar-widgets').sortable({
                    handle: '.widget-header',
                    placeholder: 'widget-placeholder',
                    forcePlaceholderSize: true,
                    opacity: 0.7,
                    cursor: 'move',
                    update: function() {
                        WCARDashboard.saveWidgetPreferences();
                    }
                });
            }
        },

        /**
         * Save widget preferences
         */
        saveWidgetPreferences: function() {
            var layout = [];
            var collapsed = [];
            var hidden = [];

            $('.wcar-widget').each(function() {
                var widgetId = $(this).data('widget-id');
                layout.push(widgetId);

                if ($(this).find('.widget-content').hasClass('collapsed')) {
                    collapsed.push(widgetId);
                }
            });

            $.ajax({
                url: wcar_dashboard_vars.ajax_url,
                type: 'POST',
                data: {
                    action: 'wcar_save_widget_preferences',
                    nonce: wcar_dashboard_vars.nonce,
                    preferences: {
                        layout: layout,
                        collapsed: collapsed,
                        hidden: hidden
                    }
                }
            });
        },

        /**
         * Initialize real-time updates
         */
        initRealtimeUpdates: function() {
            // Update real-time stats every 30 seconds
            setInterval(function() {
                WCARDashboard.updateRealtimeStats();
            }, 30000);
        },

        /**
         * Update real-time statistics
         */
        updateRealtimeStats: function() {
            $.ajax({
                url: wcar_dashboard_vars.ajax_url,
                type: 'POST',
                data: {
                    action: 'wcar_get_realtime_stats',
                    nonce: wcar_dashboard_vars.nonce
                },
                success: function(response) {
                    if (response.success) {
                        $('.realtime-stat').each(function() {
                            var stat = $(this).find('.stat-value').data('stat');
                            if (response.data[stat] !== undefined) {
                                var value = response.data[stat];
                                var formatted = '';

                                switch(stat) {
                                    case 'todays_revenue':
                                        formatted = WCARDashboard.formatCurrency(value);
                                        break;
                                    case 'conversion_rate':
                                        formatted = value.toFixed(2) + '%';
                                        break;
                                    default:
                                        formatted = WCARDashboard.formatNumber(value);
                                }

                                $(this).find('.stat-value').html(formatted);
                            }
                        });
                    }
                }
            });
        },

        /**
         * Initialize charts
         */
        initCharts: function() {
            // Chart type switcher
            $('.chart-type-btn').on('click', function(e) {
                e.preventDefault();
                $('.chart-type-btn').removeClass('active');
                $(this).addClass('active');

                var chartType = $(this).data('type');
                var canvasId = $(this).closest('.widget-sales-chart').find('canvas').attr('id');

                if (window.wcarCharts && canvasId) {
                    window.wcarCharts.updateChartType(canvasId, chartType);
                }
            });

            // Fullscreen chart
            $('.fullscreen-chart').on('click', function(e) {
                e.preventDefault();
                var $container = $(this).closest('.chart-container');
                WCARDashboard.toggleFullscreen($container);
            });

            // Export chart
            $('.export-chart').on('click', function(e) {
                e.preventDefault();
                var canvasId = $(this).closest('.widget-sales-chart').find('canvas').attr('id');
                if (window.wcarCharts && canvasId) {
                    window.wcarCharts.exportChart(canvasId);
                }
            });
        },

        /**
         * Bind general events
         */
        bindEvents: function() {
            // Refresh dashboard
            $('.refresh-dashboard').on('click', function(e) {
                e.preventDefault();
                location.reload();
            });

            // Comparison mode toggle
            $('#comparison-mode').on('change', function() {
                var range = wcar_dashboard_vars.date_range.range || '7d';
                WCARDashboard.updateDateRange(range);
            });

            // Export menu toggle
            $('.export-toggle').on('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                $('.export-dropdown').slideToggle(200);
                $('.date-range-dropdown').hide();
            });

            // Export actions
            $('.export-dropdown a').on('click', function(e) {
                e.preventDefault();
                var exportType = $(this).data('export');
                WCARDashboard.exportDashboard(exportType);
            });

            // Widget settings
            $('.widget-settings').on('click', function(e) {
                e.preventDefault();
                WCARDashboard.showWidgetSettings();
            });
        },

        /**
         * Export dashboard
         */
        exportDashboard: function(type) {
            var url = wcar_dashboard_vars.ajax_url;
            var params = {
                action: 'wcar_export_dashboard',
                nonce: wcar_dashboard_vars.nonce,
                type: type,
                range: wcar_dashboard_vars.date_range.range,
                start_date: wcar_dashboard_vars.date_range.start,
                end_date: wcar_dashboard_vars.date_range.end
            };

            // Create form and submit
            var form = $('<form>', {
                method: 'POST',
                action: url
            });

            $.each(params, function(key, value) {
                $('<input>').attr({
                    type: 'hidden',
                    name: key,
                    value: value
                }).appendTo(form);
            });

            form.appendTo('body').submit().remove();
        },

        /**
         * Toggle fullscreen
         */
        toggleFullscreen: function(element) {
            if (!document.fullscreenElement) {
                element[0].requestFullscreen().catch(err => {
                    console.error('Error attempting to enable fullscreen:', err);
                });
            } else {
                document.exitFullscreen();
            }
        },

        /**
         * Reinitialize widget charts
         */
        reinitializeWidgetCharts: function(widgetId) {
            // Reinitialize any charts in the refreshed widget
            if (window.wcarCharts) {
                window.wcarCharts.initWidgetCharts(widgetId);
            }
        },

        /**
         * Show add widget dialog
         */
        showAddWidgetDialog: function() {
            // Implementation for showing add widget dialog
            alert('Add widget dialog - to be implemented');
        },

        /**
         * Show widget settings
         */
        showWidgetSettings: function() {
            // Implementation for widget settings dialog
            alert('Widget settings - to be implemented');
        },

        /**
         * Format currency
         */
        formatCurrency: function(amount) {
            var formatted = parseFloat(amount).toFixed(wcar_dashboard_vars.decimals);

            // Add thousand separators
            var parts = formatted.split('.');
            parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, wcar_dashboard_vars.thousand_separator);

            // Join with decimal separator
            formatted = parts.join(wcar_dashboard_vars.decimal_separator);

            // Apply currency format
            var format = wcar_dashboard_vars.price_format;
            formatted = format.replace('%1$s', wcar_dashboard_vars.currency_symbol)
                             .replace('%2$s', formatted);

            return formatted;
        },

        /**
         * Format number
         */
        formatNumber: function(number) {
            return parseInt(number).toLocaleString();
        }
    };

    // Initialize when document is ready
    $(document).ready(function() {
        WCARDashboard.init();
    });

    // Make some methods globally accessible
    window.WCARDashboard = WCARDashboard;

})(jQuery);