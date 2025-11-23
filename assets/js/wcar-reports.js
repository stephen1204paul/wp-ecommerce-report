/**
 * WooCommerce Advanced Reporting - Reports JavaScript
 * Version: 1.0.0
 */

(function($) {
    'use strict';

    // Extend WCAR namespace
    window.WCAR = window.WCAR || {};

    /**
     * Reports Module
     */
    WCAR.Reports = {
        // Current report settings
        currentReport: {
            type: 'sales',
            period: '7days',
            filters: {},
            page: 1,
            perPage: 25,
            sortBy: 'date',
            sortOrder: 'desc'
        },

        // Cache for report data
        cache: {},

        /**
         * Initialize reports module
         */
        init: function() {
            this.bindEvents();
            this.loadSavedFilters();
            this.initReportTabs();
            this.initComparisonToggle();
            this.loadInitialReport();
        },

        /**
         * Bind events
         */
        bindEvents: function() {
            // Report type switching
            $('.wcar-report-type-selector').on('change', this.handleReportTypeChange.bind(this));

            // Filter application
            $('.wcar-filter-bar__apply').on('click', this.applyFilters.bind(this));
            $('.wcar-filter-bar__reset').on('click', this.resetFilters.bind(this));

            // Quick filter pills
            $('.wcar-filter-pill').on('click', this.handleQuickFilter.bind(this));

            // Pagination
            $(document).on('click', '.wcar-pagination__btn', this.handlePagination.bind(this));

            // Sorting
            $(document).on('click', '.wcar-data-table__th--sortable', this.handleSort.bind(this));

            // Export
            $('.wcar-export__btn').on('click', this.toggleExportMenu.bind(this));
            $('.wcar-export__option').on('click', this.handleExport.bind(this));

            // Print
            $('.wcar-print-btn').on('click', this.handlePrint.bind(this));

            // Date range presets
            $('.wcar-date-preset').on('click', this.handleDatePreset.bind(this));

            // Comparison toggle
            $('#wcar-comparison-toggle').on('change', this.toggleComparison.bind(this));

            // Auto-refresh
            $('#wcar-auto-refresh').on('change', this.toggleAutoRefresh.bind(this));
        },

        /**
         * Handle report type change
         */
        handleReportTypeChange: function(e) {
            const $select = $(e.currentTarget);
            const reportType = $select.val();

            this.currentReport.type = reportType;
            this.currentReport.page = 1; // Reset to first page

            this.loadReport();
        },

        /**
         * Apply filters
         */
        applyFilters: function(e) {
            e.preventDefault();

            const filters = this.collectFilters();
            this.currentReport.filters = filters;
            this.currentReport.page = 1; // Reset to first page

            // Save filters
            this.saveFilters(filters);

            // Load filtered report
            this.loadReport();
        },

        /**
         * Reset filters
         */
        resetFilters: function(e) {
            e.preventDefault();

            // Clear all filter inputs
            $('.wcar-filter-bar__input').val('');
            $('.wcar-filter-bar__select').prop('selectedIndex', 0);

            // Clear saved filters
            this.currentReport.filters = {};
            this.clearSavedFilters();

            // Reload report
            this.loadReport();
        },

        /**
         * Collect filter values
         */
        collectFilters: function() {
            const filters = {};

            // Date range
            const dateFrom = $('#wcar-date-from').val();
            const dateTo = $('#wcar-date-to').val();
            if (dateFrom) filters.date_from = dateFrom;
            if (dateTo) filters.date_to = dateTo;

            // Product filter
            const product = $('#wcar-filter-product').val();
            if (product) filters.product_id = product;

            // Category filter
            const category = $('#wcar-filter-category').val();
            if (category) filters.category_id = category;

            // Customer filter
            const customer = $('#wcar-filter-customer').val();
            if (customer) filters.customer_id = customer;

            // Status filter
            const status = $('#wcar-filter-status').val();
            if (status) filters.status = status;

            // Custom filters
            $('.wcar-custom-filter').each(function() {
                const $input = $(this);
                const name = $input.attr('name');
                const value = $input.val();
                if (value) {
                    filters[name] = value;
                }
            });

            return filters;
        },

        /**
         * Handle quick filter
         */
        handleQuickFilter: function(e) {
            const $pill = $(e.currentTarget);
            const period = $pill.data('period');

            // Update active state
            $('.wcar-filter-pill').removeClass('wcar-filter-pill--active');
            $pill.addClass('wcar-filter-pill--active');

            // Set date range based on period
            const dates = this.calculateDateRange(period);
            $('#wcar-date-from').val(dates.from);
            $('#wcar-date-to').val(dates.to);

            // Apply filters
            this.applyFilters(e);
        },

        /**
         * Calculate date range
         */
        calculateDateRange: function(period) {
            const today = new Date();
            const from = new Date();
            const to = new Date();

            switch (period) {
                case 'today':
                    // Today only
                    break;
                case 'yesterday':
                    from.setDate(today.getDate() - 1);
                    to.setDate(today.getDate() - 1);
                    break;
                case '7days':
                    from.setDate(today.getDate() - 7);
                    break;
                case '30days':
                    from.setDate(today.getDate() - 30);
                    break;
                case 'this_month':
                    from.setDate(1);
                    break;
                case 'last_month':
                    from.setMonth(today.getMonth() - 1, 1);
                    to.setDate(0); // Last day of previous month
                    break;
                case 'this_quarter':
                    const quarter = Math.floor(today.getMonth() / 3);
                    from.setMonth(quarter * 3, 1);
                    break;
                case 'this_year':
                    from.setMonth(0, 1);
                    break;
                case 'last_year':
                    from.setFullYear(today.getFullYear() - 1, 0, 1);
                    to.setFullYear(today.getFullYear() - 1, 11, 31);
                    break;
            }

            return {
                from: this.formatDate(from),
                to: this.formatDate(to)
            };
        },

        /**
         * Format date
         */
        formatDate: function(date) {
            const year = date.getFullYear();
            const month = String(date.getMonth() + 1).padStart(2, '0');
            const day = String(date.getDate()).padStart(2, '0');
            return `${year}-${month}-${day}`;
        },

        /**
         * Handle pagination
         */
        handlePagination: function(e) {
            e.preventDefault();
            const $btn = $(e.currentTarget);

            if ($btn.prop('disabled')) {
                return;
            }

            const page = $btn.data('page');
            if (page) {
                this.currentReport.page = parseInt(page);
                this.loadReport(false); // Don't reset filters
            }
        },

        /**
         * Handle sorting
         */
        handleSort: function(e) {
            const $header = $(e.currentTarget);
            const field = $header.data('field');

            if (this.currentReport.sortBy === field) {
                // Toggle sort order
                this.currentReport.sortOrder = this.currentReport.sortOrder === 'asc' ? 'desc' : 'asc';
            } else {
                // New sort field
                this.currentReport.sortBy = field;
                this.currentReport.sortOrder = 'desc';
            }

            this.loadReport(false); // Don't reset filters
        },

        /**
         * Handle export
         */
        handleExport: function(e) {
            e.preventDefault();
            const $option = $(e.currentTarget);
            const format = $option.data('format');

            // Close dropdown
            $('.wcar-export__dropdown').removeClass('wcar-export__dropdown--open');

            // Trigger export
            WCAR.Export.trigger(format, this.currentReport);
        },

        /**
         * Toggle export menu
         */
        toggleExportMenu: function(e) {
            e.preventDefault();
            e.stopPropagation();

            const $dropdown = $(e.currentTarget).siblings('.wcar-export__dropdown');
            $dropdown.toggleClass('wcar-export__dropdown--open');

            // Close on outside click
            $(document).one('click', function() {
                $dropdown.removeClass('wcar-export__dropdown--open');
            });
        },

        /**
         * Handle print
         */
        handlePrint: function(e) {
            e.preventDefault();

            // Prepare print view
            const $printArea = $('.wcar-reports__container').clone();

            // Remove non-printable elements
            $printArea.find('.wcar-filter-bar, .wcar-reports__actions, .wcar-pagination').remove();

            // Create print window
            const printWindow = window.open('', '_blank');
            printWindow.document.write('<html><head><title>Report - ' + this.currentReport.type + '</title>');
            printWindow.document.write('<link rel="stylesheet" href="' + wcar_admin.plugin_url + '/assets/css/wcar-admin.css">');
            printWindow.document.write('<link rel="stylesheet" href="' + wcar_admin.plugin_url + '/assets/css/wcar-reports.css">');
            printWindow.document.write('<style>@media print { body { margin: 20px; } }</style>');
            printWindow.document.write('</head><body>');
            printWindow.document.write($printArea.html());
            printWindow.document.write('</body></html>');
            printWindow.document.close();

            // Wait for styles to load then print
            printWindow.onload = function() {
                printWindow.print();
                printWindow.close();
            };
        },

        /**
         * Handle date preset
         */
        handleDatePreset: function(e) {
            e.preventDefault();
            const $preset = $(e.currentTarget);
            const period = $preset.data('period');

            const dates = this.calculateDateRange(period);
            $('#wcar-date-from').val(dates.from);
            $('#wcar-date-to').val(dates.to);
        },

        /**
         * Toggle comparison
         */
        toggleComparison: function(e) {
            const isEnabled = $(e.currentTarget).prop('checked');

            if (isEnabled) {
                $('.wcar-comparison-period').slideDown();
                this.loadComparisonData();
            } else {
                $('.wcar-comparison-period').slideUp();
                $('.wcar-comparison').hide();
            }
        },

        /**
         * Load comparison data
         */
        loadComparisonData: function() {
            const comparisonPeriod = $('#wcar-comparison-period').val();

            WCAR.Admin.ajax('wcar_get_comparison_data', {
                report_type: this.currentReport.type,
                period: comparisonPeriod,
                filters: this.currentReport.filters
            }, function(response) {
                if (response.success) {
                    WCAR.Reports.renderComparison(response.data);
                }
            }, {
                showLoader: true
            });
        },

        /**
         * Render comparison
         */
        renderComparison: function(data) {
            // Update comparison indicators throughout the report
            $('.wcar-comparison').each(function() {
                const $element = $(this);
                const metric = $element.data('metric');

                if (data[metric]) {
                    const current = data[metric].current;
                    const previous = data[metric].previous;
                    const change = ((current - previous) / previous * 100).toFixed(1);

                    let changeClass = 'neutral';
                    let arrow = 'flat';

                    if (change > 0) {
                        changeClass = 'positive';
                        arrow = 'up';
                    } else if (change < 0) {
                        changeClass = 'negative';
                        arrow = 'down';
                    }

                    $element.html(
                        '<span class="wcar-comparison__value">' + current + '</span>' +
                        '<span class="wcar-comparison__change wcar-comparison__change--' + changeClass + '">' +
                        '<span class="wcar-comparison__arrow wcar-comparison__arrow--' + arrow + '"></span>' +
                        Math.abs(change) + '%' +
                        '</span>'
                    );

                    $element.show();
                }
            });
        },

        /**
         * Toggle auto-refresh
         */
        toggleAutoRefresh: function(e) {
            const isEnabled = $(e.currentTarget).prop('checked');

            if (isEnabled) {
                const interval = parseInt($('#wcar-refresh-interval').val()) * 1000;
                this.autoRefreshInterval = setInterval(function() {
                    WCAR.Reports.loadReport(false);
                }, interval);
            } else {
                clearInterval(this.autoRefreshInterval);
            }
        },

        /**
         * Load report
         */
        loadReport: function(resetFilters) {
            const self = this;

            // Show loading state
            $('.wcar-reports__container').addClass('wcar-loading');

            const data = {
                report_type: this.currentReport.type,
                page: this.currentReport.page,
                per_page: this.currentReport.perPage,
                sort_by: this.currentReport.sortBy,
                sort_order: this.currentReport.sortOrder,
                filters: resetFilters ? {} : this.currentReport.filters
            };

            WCAR.Admin.ajax('wcar_get_report', data, function(response) {
                $('.wcar-reports__container').removeClass('wcar-loading');

                if (response.success) {
                    self.renderReport(response.data);
                } else {
                    WCAR.Admin.showNotification('error', response.data.message || 'Failed to load report');
                }
            });
        },

        /**
         * Render report
         */
        renderReport: function(data) {
            // Update summary metrics
            if (data.summary) {
                this.renderSummary(data.summary);
            }

            // Update chart
            if (data.chart) {
                this.renderChart(data.chart);
            }

            // Update table
            if (data.table) {
                this.renderTable(data.table);
            }

            // Update pagination
            if (data.pagination) {
                this.renderPagination(data.pagination);
            }
        },

        /**
         * Render summary
         */
        renderSummary: function(summary) {
            $('.wcar-report-summary').html(
                summary.map(function(item) {
                    return '<div class="wcar-report-summary__item">' +
                        '<div class="wcar-report-summary__label">' + item.label + '</div>' +
                        '<div class="wcar-report-summary__value">' + item.value + '</div>' +
                        (item.change ? '<div class="wcar-report-summary__change">' + item.change + '</div>' : '') +
                        '</div>';
                }).join('')
            );
        },

        /**
         * Render chart
         */
        renderChart: function(chartData) {
            if (typeof Chart === 'undefined') {
                return;
            }

            const canvas = document.getElementById('wcar-report-chart');
            if (!canvas) {
                return;
            }

            // Destroy existing chart
            if (this.chart) {
                this.chart.destroy();
            }

            // Create new chart
            this.chart = new Chart(canvas, {
                type: chartData.type || 'line',
                data: chartData.data,
                options: chartData.options || {}
            });
        },

        /**
         * Render table
         */
        renderTable: function(tableHtml) {
            $('.wcar-report-table').html(tableHtml);
        },

        /**
         * Render pagination
         */
        renderPagination: function(pagination) {
            let html = '<div class="wcar-pagination__info">Showing ' +
                pagination.from + ' to ' + pagination.to + ' of ' + pagination.total + ' entries</div>';

            html += '<div class="wcar-pagination__controls">';

            // Previous button
            html += '<button class="wcar-pagination__btn" data-page="' + (pagination.current - 1) + '"' +
                (pagination.current === 1 ? ' disabled' : '') + '>Previous</button>';

            // Page numbers
            for (let i = 1; i <= pagination.pages; i++) {
                if (i === 1 || i === pagination.pages ||
                    (i >= pagination.current - 2 && i <= pagination.current + 2)) {
                    html += '<button class="wcar-pagination__btn' +
                        (i === pagination.current ? ' wcar-pagination__btn--active' : '') +
                        '" data-page="' + i + '">' + i + '</button>';
                } else if (i === pagination.current - 3 || i === pagination.current + 3) {
                    html += '<span class="wcar-pagination__ellipsis">...</span>';
                }
            }

            // Next button
            html += '<button class="wcar-pagination__btn" data-page="' + (pagination.current + 1) + '"' +
                (pagination.current === pagination.pages ? ' disabled' : '') + '>Next</button>';

            html += '</div>';

            $('.wcar-pagination').html(html);
        },

        /**
         * Initialize report tabs
         */
        initReportTabs: function() {
            $('.wcar-report-tab').on('click', function(e) {
                e.preventDefault();
                const $tab = $(this);
                const reportType = $tab.data('report');

                // Update active state
                $('.wcar-report-tab').removeClass('wcar-report-tab--active');
                $tab.addClass('wcar-report-tab--active');

                // Load report
                WCAR.Reports.currentReport.type = reportType;
                WCAR.Reports.loadReport();
            });
        },

        /**
         * Initialize comparison toggle
         */
        initComparisonToggle: function() {
            // Set default comparison period
            const defaultPeriod = 'previous_period';
            $('#wcar-comparison-period').val(defaultPeriod);
        },

        /**
         * Load initial report
         */
        loadInitialReport: function() {
            // Set default date range (last 30 days)
            const dates = this.calculateDateRange('30days');
            $('#wcar-date-from').val(dates.from);
            $('#wcar-date-to').val(dates.to);

            // Load report
            this.loadReport();
        },

        /**
         * Save filters to local storage
         */
        saveFilters: function(filters) {
            localStorage.setItem('wcar_report_filters', JSON.stringify(filters));
        },

        /**
         * Load saved filters
         */
        loadSavedFilters: function() {
            const savedFilters = localStorage.getItem('wcar_report_filters');
            if (savedFilters) {
                this.currentReport.filters = JSON.parse(savedFilters);
                this.applyFiltersToUI(this.currentReport.filters);
            }
        },

        /**
         * Apply filters to UI
         */
        applyFiltersToUI: function(filters) {
            $.each(filters, function(key, value) {
                const $input = $('[name="' + key + '"], #wcar-' + key.replace(/_/g, '-'));
                if ($input.length) {
                    $input.val(value);
                }
            });
        },

        /**
         * Clear saved filters
         */
        clearSavedFilters: function() {
            localStorage.removeItem('wcar_report_filters');
        }
    };

    // Initialize on document ready
    $(document).ready(function() {
        if ($('.wcar-reports').length) {
            WCAR.Reports.init();
        }
    });

})(jQuery);