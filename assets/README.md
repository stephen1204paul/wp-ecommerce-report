# WooCommerce Advanced Reporting - Assets

This directory contains all frontend assets for the WooCommerce Advanced Reporting Plugin.

## Directory Structure

```
assets/
├── css/
│   ├── wcar-admin.css        # Main admin styles
│   ├── wcar-charts.css       # Chart-specific styles
│   └── wcar-reports.css      # Report page styles
├── js/
│   ├── wcar-admin.js         # Main admin JavaScript
│   ├── wcar-reports.js       # Reports functionality
│   ├── wcar-export.js        # Export functionality
│   ├── wcar-settings.js      # Settings page JavaScript
│   └── vendor/
│       ├── chart.min.js      # Chart.js library (placeholder)
│       └── flatpickr.min.js  # Flatpickr date picker (placeholder)
└── images/
    ├── plugin-icon.svg       # Plugin icon
    ├── loading-spinner.svg   # Animated loading spinner
    ├── empty-state.svg       # Empty state illustration
    ├── chart-icon.svg        # Chart icon for UI
    └── export-icon.svg       # Export/download icon
```

## Vendor Libraries

The vendor libraries included are placeholders. Please download the actual libraries:

### Chart.js
- **Version**: 3.9.1 or later
- **Download**: https://www.chartjs.org/
- **CDN**: `https://cdn.jsdelivr.net/npm/chart.js`
- **NPM**: `npm install chart.js`

### Flatpickr
- **Version**: 4.6.13 or later
- **Download**: https://flatpickr.js.org/
- **CDN**: `https://cdn.jsdelivr.net/npm/flatpickr`
- **NPM**: `npm install flatpickr`
- **Note**: Don't forget to include the CSS file as well

## CSS Architecture

The CSS files use:
- **BEM naming convention**: `.wcar-component__element--modifier`
- **CSS Custom Properties** for theming
- **CSS Grid** and **Flexbox** for layouts
- **Mobile-first responsive design**
- **Dark mode support** via media queries

### Color Scheme
- Primary: `#0073aa` (WordPress blue)
- Success: `#46b450` (Green)
- Danger: `#dc3232` (Red)
- Warning: `#ffb900` (Yellow)
- Info: `#00a0d2` (Light blue)

## JavaScript Architecture

The JavaScript uses:
- **Namespaced modules**: `WCAR.Admin`, `WCAR.Reports`, etc.
- **jQuery in noConflict mode**
- **Modular structure** with separate concerns
- **ES5 syntax** for compatibility
- **AJAX wrapper** with error handling
- **Debounced/throttled** event handlers

## Usage in WordPress

### Enqueuing Scripts

```php
// In your PHP file
function wcar_enqueue_admin_scripts($hook) {
    if (strpos($hook, 'wcar') === false) {
        return;
    }

    // CSS
    wp_enqueue_style('wcar-admin', WCAR_PLUGIN_URL . 'assets/css/wcar-admin.css', array(), WCAR_VERSION);
    wp_enqueue_style('wcar-charts', WCAR_PLUGIN_URL . 'assets/css/wcar-charts.css', array(), WCAR_VERSION);
    wp_enqueue_style('wcar-reports', WCAR_PLUGIN_URL . 'assets/css/wcar-reports.css', array(), WCAR_VERSION);

    // JavaScript
    wp_enqueue_script('chart-js', WCAR_PLUGIN_URL . 'assets/js/vendor/chart.min.js', array(), '3.9.1', true);
    wp_enqueue_script('flatpickr', WCAR_PLUGIN_URL . 'assets/js/vendor/flatpickr.min.js', array(), '4.6.13', true);
    wp_enqueue_script('wcar-admin', WCAR_PLUGIN_URL . 'assets/js/wcar-admin.js', array('jquery'), WCAR_VERSION, true);
    wp_enqueue_script('wcar-reports', WCAR_PLUGIN_URL . 'assets/js/wcar-reports.js', array('wcar-admin'), WCAR_VERSION, true);
    wp_enqueue_script('wcar-export', WCAR_PLUGIN_URL . 'assets/js/wcar-export.js', array('wcar-admin'), WCAR_VERSION, true);
    wp_enqueue_script('wcar-settings', WCAR_PLUGIN_URL . 'assets/js/wcar-settings.js', array('wcar-admin'), WCAR_VERSION, true);

    // Localize script
    wp_localize_script('wcar-admin', 'wcar_admin', array(
        'ajax_url' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('wcar_nonce'),
        'plugin_url' => WCAR_PLUGIN_URL
    ));
}
add_action('admin_enqueue_scripts', 'wcar_enqueue_admin_scripts');
```

## Development

### Building for Production

For production, you should:
1. Minify CSS and JavaScript files
2. Combine vendor libraries
3. Optimize images
4. Add source maps for debugging

### Browser Support

The assets are designed to work with:
- Chrome 60+
- Firefox 60+
- Safari 12+
- Edge 79+
- WordPress 5.0+

## Image Optimization

SVG images are used for:
- Scalability across all screen sizes
- Small file sizes
- CSS styling capabilities
- Animation support

## Performance Considerations

- Scripts are loaded in the footer (`true` parameter)
- Styles are conditionally loaded only on plugin pages
- Debouncing is used for search and input events
- Lazy loading for charts and heavy components
- Chunked exports for large datasets

## Customization

To customize the appearance:
1. Override CSS variables in your theme
2. Use WordPress hooks to modify script behavior
3. Extend JavaScript modules via the WCAR namespace

## License

All custom code is licensed under GPL v2 or later.
Third-party libraries retain their original licenses.