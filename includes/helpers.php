<?php

/**
 * Load google fonts.
 */

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

class Image_Gallery_Helper
{

    private static $instance;

    /**
     * Registers the plugin.
     */
    public static function register()
    {
        if (null === self::$instance) {
            self::$instance = new self;
        }
        return self::$instance;
    }

    /**
     * The Constructor.
     */
    public function __construct()
    {
        add_action('admin_enqueue_scripts', array($this, 'enqueues'));
    }

    /**
     * Load fonts.
     *
     * @access public
     */
    public function enqueues()
    {
        global $pagenow;

        /**
         * Only for admin add/edit pages/posts
         */
        $query_string = isset($_SERVER['QUERY_STRING']) ? (string) $_SERVER['QUERY_STRING'] : '';

        if ($pagenow == 'post-new.php' || $pagenow == 'post.php' || $pagenow == 'site-editor.php' || ($pagenow == 'themes.php' && '' !== $query_string && strpos($query_string, 'gutenberg-edit-site') !== false)) {

            $controls_asset_path = IMAGEGALLERY_BLOCK_ADMIN_PATH . '/dist/modules.asset.php';
            if (!file_exists($controls_asset_path)) {
                return;
            }

            // `include` (not `include_once`) — `include_once` returns bool on a repeat
            // include, which would break the array access below.
            $controls_dependencies = include $controls_asset_path;
            if (!is_array($controls_dependencies)) {
                return;
            }
            $controls_dependencies = wp_parse_args(
                $controls_dependencies,
                array('dependencies' => array(), 'version' => IMAGEGALLERY_BLOCK_VERSION)
            );

            wp_register_script(
                "imagegallery-block-controls-util",
                IMAGEGALLERY_BLOCK_ADMIN_URL . '/dist/modules.js',
                array_merge($controls_dependencies['dependencies']),
                $controls_dependencies['version'],
                true
            );

            /*
             * `ImageGalleryBlockLocalize`, not `EssentialBlocksLocalize`.
             *
             * wp_localize_script() prints a plain global `var`. Every Essential
             * Blocks plugin printed the same name, so the last one printed replaced
             * everyone else's data, and the controls bundles read it lazily, long
             * after every `-js-extra` block has run. The build rebinds the bundle's
             * free `EssentialBlocksLocalize` / `eb_conditional_localize` references
             * onto `ImageGalleryBlockLocalize` / `ImageGalleryBlockConditionalLocalize`
             * (config/localize.js, config/modules.webpack.config.js); keep the
             * names in sync.
             */
            wp_localize_script('imagegallery-block-controls-util', 'ImageGalleryBlockLocalize', array(
                'eb_wp_version' => (float) get_bloginfo('version'),
                'rest_rootURL' => get_rest_url(),
                // EBIconPicker drops Font Awesome (and blanks fa- values) unless this is set.
                'fontAwesome'  => 'true',
                // StyleComponent builds the editor media queries from this; without
                // it they become `max-width: undefinedpx` and the browser drops every
                // tablet and mobile rule.
                'responsiveBreakpoints' => self::get_responsive_breakpoints(),
                // The controls bundle and the inserter preview (src/example.js) build
                // image paths from this.
                'eb_plugins_url'        => IMAGEGALLERY_BLOCK_ADMIN_URL,
                // typography-control-v2 hides the Google font list only on "false".
                'googleFont'            => 'true',
                // ebConditionalRegisterBlockType() destructures `all_blocks` and
                // supportPanel indexes `all_blocks_default`; both must be objects.
                'all_blocks'            => (object) array(),
                'all_blocks_default'    => (object) array(),
            ));

            if ($pagenow == 'post-new.php' || $pagenow == 'post.php') {
                wp_localize_script('imagegallery-block-controls-util', 'ImageGalleryBlockConditionalLocalize', array(
                    'editor_type' => 'edit-post'
                ));
            } else if ($pagenow == 'site-editor.php' || $pagenow == 'themes.php') {
                wp_localize_script('imagegallery-block-controls-util', 'ImageGalleryBlockConditionalLocalize', array(
                    'editor_type' => 'edit-site'
                ));
            }

            wp_enqueue_style(
                'image-gallery-block-controls-css',
                IMAGEGALLERY_BLOCK_ADMIN_URL . '/dist/modules.css',
                array(),
                $controls_dependencies['version'],
                'all'
            );

            // Icon picker styles (filter item icons). Plugin-prefixed handle so a sibling
            // EB plugin's build can't take its place.
            wp_enqueue_style(
                'image-gallery-block-iconpicker-css',
                IMAGEGALLERY_BLOCK_ADMIN_URL . 'dist/style-modules.css',
                array('image-gallery-block-controls-css'),
                $controls_dependencies['version'],
                'all'
            );
        }
    }

    /**
     * Responsive breakpoints handed to the editor controls.
     *
     * Defaults match the values the frontend style handler generates against
     * (lib/style-handler/style-handler.php: tablet 1024, mobile 767), so the
     * editor preview and the frontend stay in agreement. If Essential Blocks is
     * active and the user has customised its breakpoints, honour that instead.
     *
     * @return array{tablet:int,mobile:int}
     */
    public static function get_responsive_breakpoints()
    {
        $breakpoints = array(
            'tablet' => 1024,
            'mobile' => 767,
        );

        $eb_settings = get_option('eb_settings', array());
        if (empty($eb_settings['responsiveBreakpoints'])) {
            return $breakpoints;
        }

        $saved = $eb_settings['responsiveBreakpoints'];
        if (is_string($saved)) {
            $saved = json_decode($saved, true);
        }
        if (!is_array($saved)) {
            return $breakpoints;
        }

        // Validate before casting: absint() would turn a negative width into a
        // positive one, so -5 must be rejected outright rather than become 5.
        foreach (array('tablet', 'mobile') as $device) {
            if (isset($saved[$device]) && is_numeric($saved[$device]) && (int) $saved[$device] > 0) {
                $breakpoints[$device] = (int) $saved[$device];
            }
        }

        return $breakpoints;
    }

    /**
     * Kept for backward compatibility.
     *
     * Uses version_compare() instead of a float cast — `(float) '6.10'` is 6.1,
     * which compares wrongly against 6.2+.
     */
    public static function get_block_register_path($blockname, $blockPath)
    {
        if (version_compare(get_bloginfo('version'), '5.8', '<')) {
            return $blockname;
        }

        return $blockPath;
    }

    /**
     * Register a block from its block.json directory in a way that works on
     * every supported WordPress version.
     *
     * register_block_type() only accepts a block.json path since WP 5.8;
     * register_block_type_from_metadata() covers WP 5.5 - 5.7.
     *
     * @param string $block_path Absolute path to the directory holding block.json.
     * @param array  $args       Block type registration args.
     * @return WP_Block_Type|false
     */
    public static function register_block($block_path, $args = array())
    {
        if (version_compare(get_bloginfo('version'), '5.8', '>=')) {
            return register_block_type($block_path, $args);
        }

        if (function_exists('register_block_type_from_metadata')) {
            return register_block_type_from_metadata($block_path, $args);
        }

        return false;
    }
}
Image_Gallery_Helper::register();
