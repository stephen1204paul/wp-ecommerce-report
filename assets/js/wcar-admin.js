/**
 * WooCommerce Advanced Reporting - Admin JavaScript
 * Version: 1.0.0
 */

(function($) {
    'use strict';

    // Namespace for the plugin
    window.WCAR = window.WCAR || {};

    /**
     * Main Admin Module
     */
    WCAR.Admin = {
        // Configuration
        config: {
            ajaxUrl: wcar_admin.ajax_url,
            nonce: wcar_admin.nonce,
            dateFormat: 'Y-m-d',
            debounceDelay: 300,
            toastDuration: 3000
        },

        // Cache DOM elements
        elements: {},

        /**
         * Initialize the admin module
         */
        init: function() {
            this.cacheElements();
            this.bindEvents();
            this.initDatePickers();
            this.initTabs();
            this.initTooltips();
            this.initSortableTables();
            this.initCharts();
        },

        /**
         * Cache DOM elements
         */
        cacheElements: function() {
            this.elements = {
                $document: $(document),
                $window: $(window),
                $body: $('body'),
                $wrapper: $('.wcar-admin-wrap'),
                $datePickers: $('.wcar-date-picker'),
                $tabs: $('.wcar-tabs'),
                $tables: $('.wcar-table'),
                $forms: $('.wcar-form'),
                $searchInputs: $('.wcar-search'),
                $notifications: $('.wcar-notifications')
            };
        },

        /**
         * Bind events
         */
        bindEvents: function() {
            // Form submission
            this.elements.$forms.on('submit', this.handleFormSubmit.bind(this));

            // Search inputs
            this.elements.$searchInputs.on('input', this.debounce(this.handleSearch.bind(this), this.config.debounceDelay));

            // Bulk actions
            this.elements.$wrapper.on('change', '.wcar-bulk-action-select', this.handleBulkAction.bind(this));

            // Table sorting
            this.elements.$wrapper.on('click', '.wcar-table th.sortable', this.handleTableSort.bind(this));

            // Tab navigation
            this.elements.$wrapper.on('click', '.wcar-tabs__link', this.handleTabClick.bind(this));

            // Close notifications
            this.elements.$wrapper.on('click', '.wcar-notification__close', this.handleNotificationClose.bind(this));

            // AJAX error handling
            $(document).ajaxError(this.handleAjaxError.bind(this));
        },

        /**
         * Initialize date pickers using Flatpickr
         */
        initDatePickers: function() {
            if (typeof flatpickr === 'undefined') {
                return;
            }

            this.elements.$datePickers.each(function() {
                const $input = $(this);
                const options = {
                    dateFormat: WCAR.Admin.config.dateFormat,
                    allowInput: true,
                    animate: false
                };

                // Check for date range
                if ($input.hasClass('wcar-date-range')) {
                    options.mode = 'range';
                }

                // Check for time selection
                if ($input.hasClass('wcar-datetime')) {
                    options.enableTime = true;
                    options.dateFormat = 'Y-m-d H:i';
                }

                // Custom options from data attributes
                if ($input.data('min-date')) {
                    options.minDate = $input.data('min-date');
                }

                if ($input.data('max-date')) {
                    options.maxDate = $input.data('max-date');
                }

                flatpickr(this, options);
            });
        },

        /**
         * Initialize tabs
         */
        initTabs: function() {
            this.elements.$tabs.each(function() {
                const $tabContainer = $(this);
                const $tabLinks = $tabContainer.find('.wcar-tabs__link');
                const $tabPanels = $tabContainer.find('.wcar-tabs__panel');

                // Set initial active tab
                const activeTab = window.location.hash || $tabLinks.first().attr('href');
                WCAR.Admin.activateTab($tabContainer, activeTab);
            });
        },

        /**
         * Activate a specific tab
         */
        activateTab: function($container, tabId) {
            const $tabLinks = $container.find('.wcar-tabs__link');
            const $tabPanels = $container.find('.wcar-tabs__panel');

            // Remove active classes
            $tabLinks.removeClass('wcar-tabs__link--active');
            $tabPanels.removeClass('wcar-tabs__panel--active');

            // Add active classes
            $tabLinks.filter('[href="' + tabId + '"]').addClass('wcar-tabs__link--active');
            $(tabId).addClass('wcar-tabs__panel--active');
        },

        /**
         * Initialize tooltips
         */
        initTooltips: function() {
            this.elements.$wrapper.find('[data-tooltip]').each(function() {
                const $element = $(this);
                const tooltip = $element.data('tooltip');

                $element.on('mouseenter', function() {
                    const $tooltip = $('<div class="wcar-tooltip">' + tooltip + '</div>');
                    $('body').append($tooltip);

                    const offset = $element.offset();
                    $tooltip.css({
                        top: offset.top - $tooltip.outerHeight() - 10,
                        left: offset.left + ($element.outerWidth() / 2) - ($tooltip.outerWidth() / 2)
                    }).addClass('wcar-tooltip--visible');
                }).on('mouseleave', function() {
                    $('.wcar-tooltip').remove();
                });
            });
        },

        /**
         * Initialize sortable tables
         */
        initSortableTables: function() {
            this.elements.$tables.each(function() {
                const $table = $(this);
                const $headers = $table.find('th.sortable');

                // Add sort indicators
                $headers.each(function() {
                    const $header = $(this);
                    if (!$header.find('.wcar-sort-icon').length) {
                        $header.append('<span class="wcar-sort-icon"></span>');
                    }
                });

                // Initialize DataTables if available
                if (typeof $.fn.DataTable !== 'undefined' && $table.hasClass('wcar-datatable')) {
                    $table.DataTable({
                        responsive: true,
                        pageLength: 25,
                        language: {
                            search: 'Search:',
                            lengthMenu: 'Show _MENU_ entries',
                            info: 'Showing _START_ to _END_ of _TOTAL_ entries'
                        }
                    });
                }
            });
        },

        /**
         * Initialize charts
         */
        initCharts: function() {
            if (typeof Chart === 'undefined') {
                return;
            }

            // Set default chart options
            Chart.defaults.font.family = "'Helvetica Neue', 'Helvetica', 'Arial', sans-serif";
            Chart.defaults.font.size = 12;
            Chart.defaults.color = '#666';
            Chart.defaults.plugins.legend.display = true;
            Chart.defaults.plugins.legend.position = 'bottom';
            Chart.defaults.responsive = true;
            Chart.defaults.maintainAspectRatio = false;
        },

        /**
         * Handle form submission
         */
        handleFormSubmit: function(e) {
            e.preventDefault();
            const $form = $(e.currentTarget);

            if (!this.validateForm($form)) {
                return false;
            }

            const formData = $form.serialize();
            const action = $form.data('action') || 'wcar_save_settings';

            this.ajax(action, formData, function(response) {
                if (response.success) {
                    WCAR.Admin.showNotification('success', response.data.message || 'Settings saved successfully!');
                } else {
                    WCAR.Admin.showNotification('error', response.data.message || 'An error occurred.');
                }
            });

            return false;
        },

        /**
         * Validate form
         */
        validateForm: function($form) {
            let isValid = true;
            const $requiredFields = $form.find('[required]');

            $requiredFields.each(function() {
                const $field = $(this);
                const value = $field.val();

                if (!value || value.trim() === '') {
                    $field.addClass('wcar-form__input--error');
                    isValid = false;
                } else {
                    $field.removeClass('wcar-form__input--error');
                }
            });

            // Email validation
            $form.find('input[type="email"]').each(function() {
                const $field = $(this);
                const email = $field.val();
                const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

                if (email && !emailRegex.test(email)) {
                    $field.addClass('wcar-form__input--error');
                    isValid = false;
                }
            });

            if (!isValid) {
                this.showNotification('error', 'Please fill in all required fields correctly.');
            }

            return isValid;
        },

        /**
         * Handle search input
         */
        handleSearch: function(e) {
            const $input = $(e.currentTarget);
            const query = $input.val();
            const target = $input.data('target');
            const action = $input.data('action') || 'wcar_search';

            if (query.length < 2 && query.length > 0) {
                return;
            }

            // Show loading state
            $input.addClass('wcar-loading');

            this.ajax(action, {
                query: query,
                target: target
            }, function(response) {
                $input.removeClass('wcar-loading');

                if (response.success) {
                    // Update search results
                    if (target) {
                        $(target).html(response.data.html);
                    }
                }
            });
        },

        /**
         * Handle bulk actions
         */
        handleBulkAction: function(e) {
            const $select = $(e.currentTarget);
            const action = $select.val();

            if (!action) {
                return;
            }

            const $checkedItems = $('.wcar-bulk-check:checked');
            if ($checkedItems.length === 0) {
                this.showNotification('warning', 'Please select at least one item.');
                $select.val('');
                return;
            }

            if (!confirm('Are you sure you want to perform this action?')) {
                $select.val('');
                return;
            }

            const ids = $checkedItems.map(function() {
                return $(this).val();
            }).get();

            this.ajax('wcar_bulk_action', {
                action: action,
                ids: ids
            }, function(response) {
                if (response.success) {
                    WCAR.Admin.showNotification('success', response.data.message);
                    // Reload the page or update the table
                    window.location.reload();
                }
            });

            $select.val('');
        },

        /**
         * Handle table sorting
         */
        handleTableSort: function(e) {
            const $header = $(e.currentTarget);
            const $table = $header.closest('table');
            const columnIndex = $header.index();
            const isAsc = $header.hasClass('sort-asc');

            // Update sort classes
            $table.find('th').removeClass('sort-asc sort-desc');
            $header.addClass(isAsc ? 'sort-desc' : 'sort-asc');

            // Sort table rows
            const $tbody = $table.find('tbody');
            const $rows = $tbody.find('tr').toArray();

            $rows.sort(function(a, b) {
                const aValue = $(a).find('td').eq(columnIndex).text();
                const bValue = $(b).find('td').eq(columnIndex).text();

                // Check if numeric
                const aNum = parseFloat(aValue.replace(/[^0-9.-]/g, ''));
                const bNum = parseFloat(bValue.replace(/[^0-9.-]/g, ''));

                if (!isNaN(aNum) && !isNaN(bNum)) {
                    return isAsc ? bNum - aNum : aNum - bNum;
                }

                // Text comparison
                return isAsc
                    ? bValue.localeCompare(aValue)
                    : aValue.localeCompare(bValue);
            });

            $tbody.empty().append($rows);
        },

        /**
         * Handle tab click
         */
        handleTabClick: function(e) {
            e.preventDefault();
            const $link = $(e.currentTarget);
            const $container = $link.closest('.wcar-tabs');
            const tabId = $link.attr('href');

            this.activateTab($container, tabId);

            // Update URL hash
            if (history.pushState) {
                history.pushState(null, null, tabId);
            } else {
                window.location.hash = tabId;
            }
        },

        /**
         * Handle notification close
         */
        handleNotificationClose: function(e) {
            $(e.currentTarget).closest('.wcar-notification').fadeOut(300, function() {
                $(this).remove();
            });
        },

        /**
         * Handle AJAX errors
         */
        handleAjaxError: function(event, jqXHR, settings, error) {
            console.error('AJAX Error:', error);
            this.showNotification('error', 'An error occurred. Please try again.');
        },

        /**
         * Show notification
         */
        showNotification: function(type, message, duration) {
            duration = duration || this.config.toastDuration;

            const $notification = $('<div class="wcar-notification wcar-notification--' + type + '">' +
                '<span class="wcar-notification__message">' + message + '</span>' +
                '<button class="wcar-notification__close">&times;</button>' +
                '</div>');

            $('body').append($notification);

            setTimeout(function() {
                $notification.addClass('wcar-notification--visible');
            }, 10);

            if (duration > 0) {
                setTimeout(function() {
                    $notification.fadeOut(300, function() {
                        $(this).remove();
                    });
                }, duration);
            }
        },

        /**
         * AJAX wrapper
         */
        ajax: function(action, data, callback, options) {
            options = options || {};

            const ajaxData = $.extend({
                action: action,
                nonce: this.config.nonce
            }, data);

            const ajaxOptions = $.extend({
                url: this.config.ajaxUrl,
                type: 'POST',
                dataType: 'json',
                data: ajaxData,
                beforeSend: function() {
                    if (options.showLoader) {
                        WCAR.Admin.showLoader();
                    }
                },
                success: function(response) {
                    if (callback) {
                        callback(response);
                    }
                },
                error: function(jqXHR, textStatus, errorThrown) {
                    console.error('AJAX Error:', textStatus, errorThrown);
                    WCAR.Admin.showNotification('error', 'An error occurred. Please try again.');
                },
                complete: function() {
                    if (options.showLoader) {
                        WCAR.Admin.hideLoader();
                    }
                }
            }, options);

            return $.ajax(ajaxOptions);
        },

        /**
         * Show loader
         */
        showLoader: function() {
            const $loader = $('<div class="wcar-loader"><div class="wcar-spinner"></div></div>');
            $('body').append($loader);
        },

        /**
         * Hide loader
         */
        hideLoader: function() {
            $('.wcar-loader').remove();
        },

        /**
         * Debounce function
         */
        debounce: function(func, delay) {
            let timeoutId;
            return function() {
                const context = this;
                const args = arguments;
                clearTimeout(timeoutId);
                timeoutId = setTimeout(function() {
                    func.apply(context, args);
                }, delay);
            };
        },

        /**
         * Throttle function
         */
        throttle: function(func, limit) {
            let inThrottle;
            return function() {
                const args = arguments;
                const context = this;
                if (!inThrottle) {
                    func.apply(context, args);
                    inThrottle = true;
                    setTimeout(() => inThrottle = false, limit);
                }
            };
        }
    };

    // Initialize on document ready
    $(document).ready(function() {
        WCAR.Admin.init();
    });

})(jQuery);