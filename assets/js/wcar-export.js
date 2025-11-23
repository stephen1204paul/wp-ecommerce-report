/**
 * WooCommerce Advanced Reporting - Export JavaScript
 * Version: 1.0.0
 */

(function($) {
    'use strict';

    // Extend WCAR namespace
    window.WCAR = window.WCAR || {};

    /**
     * Export Module
     */
    WCAR.Export = {
        // Export configuration
        config: {
            formats: ['csv', 'excel', 'pdf', 'json'],
            chunkSize: 1000,
            maxRetries: 3
        },

        // Current export job
        currentJob: null,

        /**
         * Initialize export module
         */
        init: function() {
            this.bindEvents();
            this.initProgressBar();
        },

        /**
         * Bind events
         */
        bindEvents: function() {
            // Export button clicks
            $('.wcar-export-btn').on('click', this.handleExportClick.bind(this));

            // Format selection
            $('#wcar-export-format').on('change', this.handleFormatChange.bind(this));

            // Cancel export
            $('.wcar-export-cancel').on('click', this.cancelExport.bind(this));

            // Schedule export
            $('.wcar-schedule-export').on('click', this.scheduleExport.bind(this));
        },

        /**
         * Initialize progress bar
         */
        initProgressBar: function() {
            if (!$('.wcar-export-progress').length) {
                $('body').append(
                    '<div class="wcar-export-progress" style="display: none;">' +
                    '<div class="wcar-export-progress__bar">' +
                    '<div class="wcar-export-progress__fill"></div>' +
                    '</div>' +
                    '<div class="wcar-export-progress__text">Preparing export...</div>' +
                    '<button class="wcar-export-progress__cancel">Cancel</button>' +
                    '</div>'
                );
            }
        },

        /**
         * Handle export click
         */
        handleExportClick: function(e) {
            e.preventDefault();
            const $button = $(e.currentTarget);
            const format = $button.data('format') || 'csv';
            const reportType = $button.data('report') || WCAR.Reports.currentReport.type;

            this.trigger(format, {
                report_type: reportType,
                filters: WCAR.Reports.currentReport.filters
            });
        },

        /**
         * Trigger export
         */
        trigger: function(format, params) {
            // Validate format
            if (!this.config.formats.includes(format)) {
                WCAR.Admin.showNotification('error', 'Invalid export format');
                return;
            }

            // Check if export is already running
            if (this.currentJob) {
                WCAR.Admin.showNotification('warning', 'An export is already in progress');
                return;
            }

            // Prepare export data
            const exportData = $.extend({
                format: format,
                timestamp: Date.now()
            }, params);

            // Show confirmation for large exports
            if (this.isLargeExport(params)) {
                if (!confirm('This export may take several minutes. Continue?')) {
                    return;
                }
            }

            // Start export
            this.startExport(exportData);
        },

        /**
         * Check if export is large
         */
        isLargeExport: function(params) {
            // Check if date range is more than 90 days
            if (params.filters && params.filters.date_from && params.filters.date_to) {
                const from = new Date(params.filters.date_from);
                const to = new Date(params.filters.date_to);
                const days = Math.ceil((to - from) / (1000 * 60 * 60 * 24));
                return days > 90;
            }
            return false;
        },

        /**
         * Start export
         */
        startExport: function(exportData) {
            const self = this;

            // Create job ID
            const jobId = 'export_' + exportData.timestamp;

            // Set current job
            this.currentJob = {
                id: jobId,
                format: exportData.format,
                status: 'preparing',
                progress: 0,
                chunks: [],
                retries: 0
            };

            // Show progress
            this.showProgress();

            // Get total count first
            WCAR.Admin.ajax('wcar_export_count', exportData, function(response) {
                if (response.success) {
                    self.currentJob.total = response.data.total;
                    self.currentJob.chunks = self.calculateChunks(response.data.total);
                    self.currentJob.status = 'processing';

                    // Start processing chunks
                    self.processChunks();
                } else {
                    self.handleExportError(response.data.message);
                }
            });
        },

        /**
         * Calculate chunks
         */
        calculateChunks: function(total) {
            const chunks = [];
            const chunkCount = Math.ceil(total / this.config.chunkSize);

            for (let i = 0; i < chunkCount; i++) {
                chunks.push({
                    index: i,
                    offset: i * this.config.chunkSize,
                    limit: this.config.chunkSize,
                    processed: false
                });
            }

            return chunks;
        },

        /**
         * Process chunks
         */
        processChunks: function() {
            const self = this;
            const chunk = this.getNextChunk();

            if (!chunk) {
                // All chunks processed
                this.finalizeExport();
                return;
            }

            // Update progress
            const progress = Math.round((chunk.index / this.currentJob.chunks.length) * 100);
            this.updateProgress(progress, `Processing chunk ${chunk.index + 1} of ${this.currentJob.chunks.length}...`);

            // Process chunk
            WCAR.Admin.ajax('wcar_export_chunk', {
                job_id: this.currentJob.id,
                format: this.currentJob.format,
                chunk: chunk
            }, function(response) {
                if (response.success) {
                    chunk.processed = true;
                    chunk.file = response.data.file;

                    // Process next chunk
                    self.processChunks();
                } else {
                    // Retry on failure
                    if (self.currentJob.retries < self.config.maxRetries) {
                        self.currentJob.retries++;
                        setTimeout(function() {
                            self.processChunks();
                        }, 2000);
                    } else {
                        self.handleExportError('Failed to process chunk ' + (chunk.index + 1));
                    }
                }
            });
        },

        /**
         * Get next unprocessed chunk
         */
        getNextChunk: function() {
            for (let i = 0; i < this.currentJob.chunks.length; i++) {
                if (!this.currentJob.chunks[i].processed) {
                    return this.currentJob.chunks[i];
                }
            }
            return null;
        },

        /**
         * Finalize export
         */
        finalizeExport: function() {
            const self = this;

            this.updateProgress(90, 'Finalizing export...');

            // Combine chunks and generate download
            WCAR.Admin.ajax('wcar_export_finalize', {
                job_id: this.currentJob.id,
                format: this.currentJob.format,
                chunks: this.currentJob.chunks.map(c => c.file)
            }, function(response) {
                if (response.success) {
                    self.updateProgress(100, 'Export complete!');

                    // Trigger download
                    self.downloadFile(response.data.download_url, response.data.filename);

                    // Clean up
                    setTimeout(function() {
                        self.hideProgress();
                        self.currentJob = null;
                    }, 2000);

                    // Show success notification
                    WCAR.Admin.showNotification('success', 'Export completed successfully!');
                } else {
                    self.handleExportError('Failed to finalize export');
                }
            });
        },

        /**
         * Download file
         */
        downloadFile: function(url, filename) {
            // Create temporary link and trigger download
            const link = document.createElement('a');
            link.href = url;
            link.download = filename;
            link.style.display = 'none';
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        },

        /**
         * Handle format change
         */
        handleFormatChange: function(e) {
            const format = $(e.currentTarget).val();

            // Show/hide format-specific options
            $('.wcar-export-options').hide();
            $('.wcar-export-options--' + format).show();

            // Update preview
            this.updateExportPreview(format);
        },

        /**
         * Update export preview
         */
        updateExportPreview: function(format) {
            const $preview = $('.wcar-export-preview');

            if (!$preview.length) {
                return;
            }

            let previewHtml = '<h4>Export Preview</h4>';

            switch (format) {
                case 'csv':
                    previewHtml += '<p>Data will be exported as comma-separated values.</p>';
                    previewHtml += '<p>Columns: Date, Order ID, Customer, Products, Total, Status</p>';
                    break;
                case 'excel':
                    previewHtml += '<p>Data will be exported as an Excel spreadsheet (.xlsx).</p>';
                    previewHtml += '<p>Multiple sheets will be created for different data types.</p>';
                    break;
                case 'pdf':
                    previewHtml += '<p>Data will be exported as a formatted PDF report.</p>';
                    previewHtml += '<p>Includes charts, tables, and summary statistics.</p>';
                    break;
                case 'json':
                    previewHtml += '<p>Data will be exported as JSON for programmatic use.</p>';
                    previewHtml += '<p>Includes all raw data and metadata.</p>';
                    break;
            }

            $preview.html(previewHtml);
        },

        /**
         * Schedule export
         */
        scheduleExport: function(e) {
            e.preventDefault();

            const $form = $('#wcar-schedule-export-form');
            const scheduleData = {
                format: $form.find('[name="format"]').val(),
                frequency: $form.find('[name="frequency"]').val(),
                time: $form.find('[name="time"]').val(),
                email: $form.find('[name="email"]').val(),
                report_type: $form.find('[name="report_type"]').val()
            };

            WCAR.Admin.ajax('wcar_schedule_export', scheduleData, function(response) {
                if (response.success) {
                    WCAR.Admin.showNotification('success', 'Export scheduled successfully!');
                    $form[0].reset();
                    WCAR.Export.loadScheduledExports();
                } else {
                    WCAR.Admin.showNotification('error', response.data.message);
                }
            });
        },

        /**
         * Load scheduled exports
         */
        loadScheduledExports: function() {
            WCAR.Admin.ajax('wcar_get_scheduled_exports', {}, function(response) {
                if (response.success) {
                    WCAR.Export.renderScheduledExports(response.data.exports);
                }
            });
        },

        /**
         * Render scheduled exports
         */
        renderScheduledExports: function(exports) {
            const $list = $('.wcar-scheduled-exports');

            if (!exports || exports.length === 0) {
                $list.html('<p>No scheduled exports.</p>');
                return;
            }

            let html = '<table class="wcar-table">';
            html += '<thead><tr>';
            html += '<th>Report</th>';
            html += '<th>Format</th>';
            html += '<th>Frequency</th>';
            html += '<th>Next Run</th>';
            html += '<th>Actions</th>';
            html += '</tr></thead><tbody>';

            exports.forEach(function(exp) {
                html += '<tr>';
                html += '<td>' + exp.report_type + '</td>';
                html += '<td>' + exp.format.toUpperCase() + '</td>';
                html += '<td>' + exp.frequency + '</td>';
                html += '<td>' + exp.next_run + '</td>';
                html += '<td>';
                html += '<button class="wcar-button wcar-button--small" data-id="' + exp.id + '" data-action="edit">Edit</button> ';
                html += '<button class="wcar-button wcar-button--small wcar-button--danger" data-id="' + exp.id + '" data-action="delete">Delete</button>';
                html += '</td>';
                html += '</tr>';
            });

            html += '</tbody></table>';
            $list.html(html);
        },

        /**
         * Cancel export
         */
        cancelExport: function() {
            if (!this.currentJob) {
                return;
            }

            if (confirm('Are you sure you want to cancel this export?')) {
                // Send cancel request
                WCAR.Admin.ajax('wcar_cancel_export', {
                    job_id: this.currentJob.id
                });

                // Clean up
                this.hideProgress();
                this.currentJob = null;

                WCAR.Admin.showNotification('info', 'Export cancelled');
            }
        },

        /**
         * Show progress
         */
        showProgress: function() {
            $('.wcar-export-progress').fadeIn();
        },

        /**
         * Hide progress
         */
        hideProgress: function() {
            $('.wcar-export-progress').fadeOut();
            $('.wcar-export-progress__fill').css('width', '0%');
            $('.wcar-export-progress__text').text('Preparing export...');
        },

        /**
         * Update progress
         */
        updateProgress: function(percent, message) {
            $('.wcar-export-progress__fill').css('width', percent + '%');
            $('.wcar-export-progress__text').text(message);
        },

        /**
         * Handle export error
         */
        handleExportError: function(message) {
            this.hideProgress();
            this.currentJob = null;
            WCAR.Admin.showNotification('error', message || 'Export failed');
        },

        /**
         * Quick export
         */
        quickExport: function(format) {
            // Get current view data
            const viewData = {
                report_type: WCAR.Reports.currentReport.type,
                filters: WCAR.Reports.currentReport.filters,
                visible_only: true
            };

            // For quick export, don't chunk - export visible data only
            WCAR.Admin.ajax('wcar_quick_export', $.extend({
                format: format
            }, viewData), function(response) {
                if (response.success) {
                    WCAR.Export.downloadFile(response.data.download_url, response.data.filename);
                    WCAR.Admin.showNotification('success', 'Export completed!');
                } else {
                    WCAR.Admin.showNotification('error', response.data.message);
                }
            }, {
                showLoader: true
            });
        }
    };

    // Initialize on document ready
    $(document).ready(function() {
        WCAR.Export.init();
    });

})(jQuery);