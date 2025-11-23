/**
 * WooCommerce Advanced Reporting - Settings JavaScript
 * Version: 1.0.0
 */

(function($) {
    'use strict';

    // Extend WCAR namespace
    window.WCAR = window.WCAR || {};

    /**
     * Settings Module
     */
    WCAR.Settings = {
        // Settings configuration
        config: {
            autosave: false,
            autosaveDelay: 2000,
            validateOnChange: true
        },

        // Unsaved changes flag
        hasUnsavedChanges: false,

        /**
         * Initialize settings module
         */
        init: function() {
            this.bindEvents();
            this.initColorPickers();
            this.initConditionalFields();
            this.initCodeEditor();
            this.loadCurrentSettings();
        },

        /**
         * Bind events
         */
        bindEvents: function() {
            // Settings form submission
            $('#wcar-settings-form').on('submit', this.handleSettingsSave.bind(this));

            // Individual setting change
            $('.wcar-setting-field').on('change', this.handleFieldChange.bind(this));

            // Test email
            $('.wcar-test-email').on('click', this.sendTestEmail.bind(this));

            // Import settings
            $('#wcar-import-settings').on('click', this.importSettings.bind(this));

            // Export settings
            $('#wcar-export-settings').on('click', this.exportSettings.bind(this));

            // Reset settings
            $('.wcar-reset-settings').on('click', this.resetSettings.bind(this));

            // Tab switching
            $('.wcar-settings-tab').on('click', this.handleTabSwitch.bind(this));

            // License activation
            $('#wcar-activate-license').on('click', this.activateLicense.bind(this));

            // Clear cache
            $('#wcar-clear-cache').on('click', this.clearCache.bind(this));

            // Warn before leaving with unsaved changes
            $(window).on('beforeunload', this.handleBeforeUnload.bind(this));
        },

        /**
         * Initialize color pickers
         */
        initColorPickers: function() {
            $('.wcar-color-picker').each(function() {
                const $input = $(this);

                // Create color picker wrapper
                const $wrapper = $('<div class="wcar-color-picker-wrapper"></div>');
                const $preview = $('<div class="wcar-color-picker-preview"></div>');

                $input.wrap($wrapper);
                $input.after($preview);

                // Set initial color
                const color = $input.val() || '#000000';
                $preview.css('background-color', color);

                // Use native color input if supported
                if ($input.attr('type') === 'color') {
                    $input.on('input', function() {
                        $preview.css('background-color', $input.val());
                    });
                } else {
                    // Fallback to text input with color validation
                    $input.on('input', function() {
                        const value = $input.val();
                        if (/^#[0-9A-F]{6}$/i.test(value)) {
                            $preview.css('background-color', value);
                        }
                    });
                }
            });
        },

        /**
         * Initialize conditional fields
         */
        initConditionalFields: function() {
            $('.wcar-conditional-field').each(function() {
                const $field = $(this);
                const condition = $field.data('condition');
                const target = $field.data('condition-target');
                const value = $field.data('condition-value');

                // Set up observer
                $(target).on('change', function() {
                    const targetValue = $(this).val();
                    const shouldShow = WCAR.Settings.evaluateCondition(condition, targetValue, value);

                    if (shouldShow) {
                        $field.closest('.wcar-form__group').slideDown();
                    } else {
                        $field.closest('.wcar-form__group').slideUp();
                    }
                });

                // Initial check
                $(target).trigger('change');
            });
        },

        /**
         * Evaluate condition
         */
        evaluateCondition: function(condition, targetValue, value) {
            switch (condition) {
                case 'equals':
                    return targetValue === value;
                case 'not_equals':
                    return targetValue !== value;
                case 'contains':
                    return targetValue.indexOf(value) !== -1;
                case 'checked':
                    return targetValue === 'on' || targetValue === '1';
                case 'not_checked':
                    return targetValue !== 'on' && targetValue !== '1';
                default:
                    return true;
            }
        },

        /**
         * Initialize code editor
         */
        initCodeEditor: function() {
            $('.wcar-code-editor').each(function() {
                const $textarea = $(this);
                const mode = $textarea.data('mode') || 'css';

                // Check if CodeMirror is available
                if (typeof CodeMirror !== 'undefined') {
                    const editor = CodeMirror.fromTextArea(this, {
                        mode: mode,
                        theme: 'monokai',
                        lineNumbers: true,
                        lineWrapping: true,
                        matchBrackets: true,
                        autoCloseBrackets: true,
                        indentUnit: 4,
                        tabSize: 4
                    });

                    // Update textarea on change
                    editor.on('change', function() {
                        $textarea.val(editor.getValue());
                        $textarea.trigger('change');
                    });
                }
            });
        },

        /**
         * Load current settings
         */
        loadCurrentSettings: function() {
            // Mark settings as loaded
            this.hasUnsavedChanges = false;

            // Load any dynamic settings
            this.loadDynamicOptions();
        },

        /**
         * Load dynamic options
         */
        loadDynamicOptions: function() {
            // Load product options for filters
            WCAR.Admin.ajax('wcar_get_product_options', {}, function(response) {
                if (response.success) {
                    const $select = $('#wcar-default-products');
                    $select.empty();

                    response.data.products.forEach(function(product) {
                        $select.append('<option value="' + product.id + '">' + product.name + '</option>');
                    });
                }
            });
        },

        /**
         * Handle settings save
         */
        handleSettingsSave: function(e) {
            e.preventDefault();

            const $form = $(e.currentTarget);
            const formData = new FormData($form[0]);

            // Add action
            formData.append('action', 'wcar_save_settings');
            formData.append('nonce', wcar_admin.nonce);

            // Validate form
            if (!this.validateSettings($form)) {
                return false;
            }

            // Show saving state
            const $submitBtn = $form.find('button[type="submit"]');
            const originalText = $submitBtn.text();
            $submitBtn.text('Saving...').prop('disabled', true);

            // Save settings
            $.ajax({
                url: wcar_admin.ajax_url,
                type: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                success: function(response) {
                    if (response.success) {
                        WCAR.Admin.showNotification('success', 'Settings saved successfully!');
                        WCAR.Settings.hasUnsavedChanges = false;
                    } else {
                        WCAR.Admin.showNotification('error', response.data.message || 'Failed to save settings');
                    }
                },
                error: function() {
                    WCAR.Admin.showNotification('error', 'An error occurred while saving settings');
                },
                complete: function() {
                    $submitBtn.text(originalText).prop('disabled', false);
                }
            });

            return false;
        },

        /**
         * Validate settings
         */
        validateSettings: function($form) {
            let isValid = true;
            const errors = [];

            // Validate email fields
            $form.find('input[type="email"]').each(function() {
                const $field = $(this);
                const value = $field.val();

                if (value && !WCAR.Settings.isValidEmail(value)) {
                    isValid = false;
                    errors.push('Invalid email: ' + $field.attr('name'));
                    $field.addClass('error');
                }
            });

            // Validate number fields
            $form.find('input[type="number"]').each(function() {
                const $field = $(this);
                const value = parseFloat($field.val());
                const min = parseFloat($field.attr('min'));
                const max = parseFloat($field.attr('max'));

                if (min && value < min) {
                    isValid = false;
                    errors.push($field.attr('name') + ' must be at least ' + min);
                    $field.addClass('error');
                }

                if (max && value > max) {
                    isValid = false;
                    errors.push($field.attr('name') + ' must be at most ' + max);
                    $field.addClass('error');
                }
            });

            // Validate URL fields
            $form.find('input[type="url"]').each(function() {
                const $field = $(this);
                const value = $field.val();

                if (value && !WCAR.Settings.isValidUrl(value)) {
                    isValid = false;
                    errors.push('Invalid URL: ' + $field.attr('name'));
                    $field.addClass('error');
                }
            });

            // Show errors
            if (!isValid) {
                errors.forEach(function(error) {
                    WCAR.Admin.showNotification('error', error);
                });
            }

            return isValid;
        },

        /**
         * Handle field change
         */
        handleFieldChange: function(e) {
            const $field = $(e.currentTarget);

            // Mark as having unsaved changes
            this.hasUnsavedChanges = true;

            // Validate on change if enabled
            if (this.config.validateOnChange) {
                this.validateField($field);
            }

            // Autosave if enabled
            if (this.config.autosave) {
                this.triggerAutosave();
            }

            // Handle special fields
            if ($field.hasClass('wcar-live-preview')) {
                this.updateLivePreview($field);
            }
        },

        /**
         * Validate individual field
         */
        validateField: function($field) {
            const type = $field.attr('type');
            const value = $field.val();
            let isValid = true;

            switch (type) {
                case 'email':
                    isValid = !value || this.isValidEmail(value);
                    break;
                case 'url':
                    isValid = !value || this.isValidUrl(value);
                    break;
                case 'number':
                    const min = parseFloat($field.attr('min'));
                    const max = parseFloat($field.attr('max'));
                    const numValue = parseFloat(value);
                    isValid = (!min || numValue >= min) && (!max || numValue <= max);
                    break;
            }

            if (isValid) {
                $field.removeClass('error');
            } else {
                $field.addClass('error');
            }

            return isValid;
        },

        /**
         * Update live preview
         */
        updateLivePreview: function($field) {
            const target = $field.data('preview-target');
            const property = $field.data('preview-property');
            const value = $field.val();

            if (target && property) {
                $(target).css(property, value);
            }
        },

        /**
         * Trigger autosave
         */
        triggerAutosave: function() {
            clearTimeout(this.autosaveTimeout);

            this.autosaveTimeout = setTimeout(function() {
                $('#wcar-settings-form').submit();
            }, this.config.autosaveDelay);
        },

        /**
         * Send test email
         */
        sendTestEmail: function(e) {
            e.preventDefault();

            const $button = $(e.currentTarget);
            const email = $('#wcar-test-email-address').val();

            if (!email || !this.isValidEmail(email)) {
                WCAR.Admin.showNotification('error', 'Please enter a valid email address');
                return;
            }

            $button.prop('disabled', true).text('Sending...');

            WCAR.Admin.ajax('wcar_send_test_email', {
                email: email
            }, function(response) {
                $button.prop('disabled', false).text('Send Test Email');

                if (response.success) {
                    WCAR.Admin.showNotification('success', 'Test email sent successfully!');
                } else {
                    WCAR.Admin.showNotification('error', response.data.message || 'Failed to send test email');
                }
            });
        },

        /**
         * Import settings
         */
        importSettings: function(e) {
            e.preventDefault();

            const $fileInput = $('#wcar-import-file');
            const file = $fileInput[0].files[0];

            if (!file) {
                WCAR.Admin.showNotification('error', 'Please select a file to import');
                return;
            }

            if (file.type !== 'application/json') {
                WCAR.Admin.showNotification('error', 'Please select a valid JSON file');
                return;
            }

            const reader = new FileReader();
            reader.onload = function(e) {
                try {
                    const settings = JSON.parse(e.target.result);

                    // Validate settings structure
                    if (!settings.version || !settings.data) {
                        throw new Error('Invalid settings file format');
                    }

                    // Import settings
                    WCAR.Admin.ajax('wcar_import_settings', {
                        settings: JSON.stringify(settings)
                    }, function(response) {
                        if (response.success) {
                            WCAR.Admin.showNotification('success', 'Settings imported successfully!');
                            setTimeout(function() {
                                window.location.reload();
                            }, 1500);
                        } else {
                            WCAR.Admin.showNotification('error', response.data.message);
                        }
                    });

                } catch (error) {
                    WCAR.Admin.showNotification('error', 'Invalid settings file: ' + error.message);
                }
            };

            reader.readAsText(file);
        },

        /**
         * Export settings
         */
        exportSettings: function(e) {
            e.preventDefault();

            WCAR.Admin.ajax('wcar_export_settings', {}, function(response) {
                if (response.success) {
                    // Create and download JSON file
                    const data = JSON.stringify(response.data.settings, null, 2);
                    const blob = new Blob([data], { type: 'application/json' });
                    const url = window.URL.createObjectURL(blob);
                    const link = document.createElement('a');
                    link.href = url;
                    link.download = 'wcar-settings-' + Date.now() + '.json';
                    link.click();
                    window.URL.revokeObjectURL(url);

                    WCAR.Admin.showNotification('success', 'Settings exported successfully!');
                } else {
                    WCAR.Admin.showNotification('error', response.data.message);
                }
            });
        },

        /**
         * Reset settings
         */
        resetSettings: function(e) {
            e.preventDefault();

            if (!confirm('Are you sure you want to reset all settings to defaults? This action cannot be undone.')) {
                return;
            }

            WCAR.Admin.ajax('wcar_reset_settings', {}, function(response) {
                if (response.success) {
                    WCAR.Admin.showNotification('success', 'Settings reset to defaults');
                    setTimeout(function() {
                        window.location.reload();
                    }, 1500);
                } else {
                    WCAR.Admin.showNotification('error', response.data.message);
                }
            });
        },

        /**
         * Handle tab switch
         */
        handleTabSwitch: function(e) {
            e.preventDefault();

            const $tab = $(e.currentTarget);
            const target = $tab.data('target');

            // Update active states
            $('.wcar-settings-tab').removeClass('active');
            $tab.addClass('active');

            // Show target panel
            $('.wcar-settings-panel').hide();
            $(target).show();

            // Save current tab
            localStorage.setItem('wcar_settings_tab', target);
        },

        /**
         * Activate license
         */
        activateLicense: function(e) {
            e.preventDefault();

            const licenseKey = $('#wcar-license-key').val();

            if (!licenseKey) {
                WCAR.Admin.showNotification('error', 'Please enter a license key');
                return;
            }

            const $button = $(e.currentTarget);
            $button.prop('disabled', true).text('Activating...');

            WCAR.Admin.ajax('wcar_activate_license', {
                license_key: licenseKey
            }, function(response) {
                $button.prop('disabled', false).text('Activate License');

                if (response.success) {
                    WCAR.Admin.showNotification('success', 'License activated successfully!');
                    $('.wcar-license-status').html('<span class="active">Active</span>');
                } else {
                    WCAR.Admin.showNotification('error', response.data.message);
                }
            });
        },

        /**
         * Clear cache
         */
        clearCache: function(e) {
            e.preventDefault();

            if (!confirm('Are you sure you want to clear all cached data?')) {
                return;
            }

            WCAR.Admin.ajax('wcar_clear_cache', {}, function(response) {
                if (response.success) {
                    WCAR.Admin.showNotification('success', 'Cache cleared successfully!');
                } else {
                    WCAR.Admin.showNotification('error', response.data.message);
                }
            });
        },

        /**
         * Handle before unload
         */
        handleBeforeUnload: function(e) {
            if (this.hasUnsavedChanges) {
                const message = 'You have unsaved changes. Are you sure you want to leave?';
                e.returnValue = message;
                return message;
            }
        },

        /**
         * Validate email
         */
        isValidEmail: function(email) {
            return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
        },

        /**
         * Validate URL
         */
        isValidUrl: function(url) {
            try {
                new URL(url);
                return true;
            } catch (e) {
                return false;
            }
        }
    };

    // Initialize on document ready
    $(document).ready(function() {
        if ($('.wcar-settings').length) {
            WCAR.Settings.init();
        }
    });

})(jQuery);