<?php

namespace SocialWatermarkPro\Admin;

defined( 'ABSPATH' ) || exit;

use SocialWatermarkPro\Utilities\CacheManager;

/**
 * Class SettingsPage
 * @package SocialWatermarkPro\Admin
 */
class SettingsPage {

    /**
     * The cache manager instance.
     *
     * @var CacheManager
     */
    private $cache_manager;

    /**
     * SettingsPage constructor.
     *
     * @param CacheManager $cache_manager
     */
    public function __construct( CacheManager $cache_manager ) {
        $this->cache_manager = $cache_manager;
        add_action( 'admin_menu', [ $this, 'add_settings_page' ] );
        add_action( 'admin_init', [ $this, 'register_settings' ] );
        add_action( 'admin_post_swp_clear_cache', [ $this->cache_manager, 'handle_clear_cache_request' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_scripts' ] );
        add_action( 'wp_ajax_swp_preview', [ $this, 'ajax_preview' ] );
    }

    /**
     * Enqueues scripts and styles for the settings page.
     *
     * @param string $hook_suffix The current admin page.
     */
    public function enqueue_scripts( $hook_suffix ) {
        // The hook_suffix for our page is 'settings_page_social-watermark-pro'
        if ( 'settings_page_social-watermark-pro' !== $hook_suffix ) {
            return;
        }
        wp_enqueue_media();
        // Localize data for AJAX preview
        wp_register_script( 'swp-admin-preview', false ); // placeholder handle for inline script
        wp_enqueue_script( 'swp-admin-preview' );
        $data = [
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'swp_preview' ),
        ];
        wp_add_inline_script( 'swp-admin-preview', 'window.SWP_PREVIEW = ' . wp_json_encode( $data ) . ';', 'before' );
    }

    /**
     * Adds the settings page to the admin menu.
     */
    public function add_settings_page() {
        add_options_page(
            __( 'Social Watermark', 'social-watermark-pro' ),
            __( 'Social Watermark', 'social-watermark-pro' ),
            'manage_options',
            'social-watermark-pro',
            [ $this, 'render_settings_page' ]
        );
    }

    /**
     * Renders the settings page.
     */
    public function render_settings_page() {
        ?>
        <div class="wrap">
            <h1><?php echo esc_html__( 'Social Watermark Settings', 'social-watermark-pro' ); ?></h1>
            <?php settings_errors( 'swp_settings' ); ?>
            <form method="post" action="options.php">
                <?php
                settings_fields( 'swp_settings' );
                do_settings_sections( 'social-watermark-pro' );
                submit_button();
                ?>
            </form>

            <hr />

            <h2><?php echo esc_html__( 'Live Preview', 'social-watermark-pro' ); ?></h2>
            <p><?php echo esc_html__( 'Preview how your watermark will look on a sample image.', 'social-watermark-pro' ); ?></p>
            <p>
                <button type="button" class="button button-secondary" id="swp_regen_preview"><?php echo esc_html__( 'Regenerate Preview', 'social-watermark-pro' ); ?></button>
            </p>
            <div id="swp_preview_container" style="max-width: 640px; border: 1px solid #ccd0d4; padding: 8px; background: #fff; min-height: 50px;">
                <img id="swp_preview_img" src="" alt="<?php echo esc_attr__( 'Watermark Preview', 'social-watermark-pro' ); ?>" style="max-width: 100%; height: auto; display: none;" />
                <div id="swp_preview_status" style="color:#646970; font-style: italic;"></div>
            </div>

            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="swp_clear_cache">
                <?php wp_nonce_field( 'swp_clear_cache' ); ?>
                <h2><?php echo esc_html__( 'Cache Management', 'social-watermark-pro' ); ?></h2>
                <p><?php echo esc_html__( 'Clear all watermarked images from the cache. This will force regeneration on next request.', 'social-watermark-pro' ); ?></p>
                <?php submit_button( __( 'Clear Watermark Cache', 'social-watermark-pro' ), 'delete' ); ?>
            </form>
        </div>
        <script>
        jQuery(function($){
            function requestPreview() {
                $('#swp_preview_status').text('<?php echo esc_js( __( 'Generating preview…', 'social-watermark-pro' ) ); ?>');
                $('#swp_preview_img').hide();
                $.post(window.SWP_PREVIEW.ajaxUrl, {
                    action: 'swp_preview',
                    _ajax_nonce: window.SWP_PREVIEW.nonce
                }).done(function(resp){
                    if (resp && resp.success && resp.data && resp.data.url) {
                        var url = resp.data.url + '&_cb=' + Date.now();
                        $('#swp_preview_img').attr('src', url).show();
                        $('#swp_preview_status').text('');
                    } else {
                        var msg = (resp && resp.data && resp.data.message) ? resp.data.message : '<?php echo esc_js( __( 'Failed to generate preview.', 'social-watermark-pro' ) ); ?>';
                        $('#swp_preview_status').text(msg);
                    }
                }).fail(function(){
                    $('#swp_preview_status').text('<?php echo esc_js( __( 'AJAX error while generating preview.', 'social-watermark-pro' ) ); ?>');
                });
            }
            $('#swp_regen_preview').on('click', requestPreview);
            // Auto-generate on load
            requestPreview();
        });
        </script>
        <?php
    }

    /**
     * Registers the plugin settings.
     */
    public function register_settings() {
        register_setting(
            'swp_settings',
            'swp_settings',
            [
                'sanitize_callback' => [ $this, 'sanitize_settings' ],
                'capability'        => 'manage_options',
            ]
        );

        add_settings_section(
            'swp_general_section',
            __( 'General Settings', 'social-watermark-pro' ),
            null,
            'social-watermark-pro'
        );

        add_settings_field(
            'swp_watermark_image',
            __( 'Watermark Image', 'social-watermark-pro' ),
            [ $this, 'render_watermark_image_field' ],
            'social-watermark-pro',
            'swp_general_section'
        );

        add_settings_field(
            'swp_watermark_position',
            __( 'Watermark Position', 'social-watermark-pro' ),
            [ $this, 'render_watermark_position_field' ],
            'social-watermark-pro',
            'swp_general_section'
        );

        add_settings_field(
            'swp_watermark_opacity',
            __( 'Watermark Opacity', 'social-watermark-pro' ),
            [ $this, 'render_watermark_opacity_field' ],
            'social-watermark-pro',
            'swp_general_section'
        );

        add_settings_field(
            'swp_watermark_margin',
            __( 'Watermark Margin', 'social-watermark-pro' ),
            [ $this, 'render_watermark_margin_field' ],
            'social-watermark-pro',
            'swp_general_section'
        );

        add_settings_field(
            'swp_post_types',
            __( 'Enable for Post Types', 'social-watermark-pro' ),
            [ $this, 'render_post_types_field' ],
            'social-watermark-pro',
            'swp_general_section'
        );

        add_settings_field(
            'swp_jpeg_quality',
            __( 'JPEG Quality', 'social-watermark-pro' ),
            [ $this, 'render_jpeg_quality_field' ],
            'social-watermark-pro',
            'swp_general_section'
        );
    }

    /**
     * Renders the watermark image field.
     */
    public function render_watermark_image_field() {
        $options = get_option( 'swp_settings' );
        $image_id = isset( $options['swp_watermark_image'] ) ? $options['swp_watermark_image'] : '';
        echo '<input type="hidden" id="swp_watermark_image" name="swp_settings[swp_watermark_image]" value="' . esc_attr( $image_id ) . '" />';
        echo '<button type="button" class="button" id="swp_upload_image_button">' . esc_html__( 'Upload Image', 'social-watermark-pro' ) . '</button>';
        echo '<div id="swp_watermark_preview"></div>';
        if ( $image_id ) {
            $image = wp_get_attachment_image_src( $image_id, 'thumbnail' );
            echo '<img src="' . esc_url( $image[0] ) . '" />';
        }
        ?>
        <script>
            jQuery(document).ready(function($){
                var frame;
                $('#swp_upload_image_button').on('click', function(e){
                    e.preventDefault();
                    if (frame) {
                        frame.open();
                        return;
                    }
                    frame = wp.media({
                        title: '<?php echo esc_js( __( 'Select or Upload Watermark', 'social-watermark-pro' ) ); ?>',
                        button: { text: '<?php echo esc_js( __( 'Use this watermark', 'social-watermark-pro' ) ); ?>' },
                        multiple: false
                    });
                    frame.on('select', function(){
                        var attachment = frame.state().get('selection').first().toJSON();
                        $('#swp_watermark_image').val(attachment.id);
                        $('#swp_watermark_preview').html('<img src="' + attachment.sizes.thumbnail.url + '" />');
                    });
                    frame.open();
                });
            });
        </script>
        <?php
    }

    /**
     * Renders the watermark position field.
     */
    public function render_watermark_position_field() {
        $options = get_option( 'swp_settings' );
        $position = isset( $options['swp_watermark_position'] ) ? $options['swp_watermark_position'] : 'bottom-right';
        $positions = [
            'top-left'      => __( 'Top Left', 'social-watermark-pro' ),
            'top-center'    => __( 'Top Center', 'social-watermark-pro' ),
            'top-right'     => __( 'Top Right', 'social-watermark-pro' ),
            'middle-left'   => __( 'Middle Left', 'social-watermark-pro' ),
            'center'        => __( 'Center', 'social-watermark-pro' ),
            'middle-right'  => __( 'Middle Right', 'social-watermark-pro' ),
            'bottom-left'   => __( 'Bottom Left', 'social-watermark-pro' ),
            'bottom-center' => __( 'Bottom Center', 'social-watermark-pro' ),
            'bottom-right'  => __( 'Bottom Right', 'social-watermark-pro' ),
        ];
        echo '<select id="swp_watermark_position" name="swp_settings[swp_watermark_position]">';
        foreach ( $positions as $value => $label ) {
            echo '<option value="' . esc_attr( $value ) . '" ' . selected( $position, $value, false ) . '>' . esc_html( $label ) . '</option>';
        }
        echo '</select>';
    }

    /**
     * Renders the watermark opacity field.
     */
    public function render_watermark_opacity_field() {
        $options = get_option( 'swp_settings' );
        $opacity = isset( $options['swp_watermark_opacity'] ) ? $options['swp_watermark_opacity'] : 75;
        echo '<input type="range" id="swp_watermark_opacity" name="swp_settings[swp_watermark_opacity]" min="0" max="100" value="' . esc_attr( $opacity ) . '" />';
    }

    /**
     * Renders the watermark margin field.
     */
    public function render_watermark_margin_field() {
        $options = get_option( 'swp_settings' );
        $margin = isset( $options['swp_watermark_margin'] ) ? $options['swp_watermark_margin'] : 10;
        echo '<input type="number" id="swp_watermark_margin" name="swp_settings[swp_watermark_margin]" value="' . esc_attr( $margin ) . '" />';
    }

    /**
     * Renders the post types field.
     */
    public function render_post_types_field() {
        $options = get_option( 'swp_settings' );
        $post_types = get_post_types( [ 'public' => true ], 'objects' );
        $enabled_post_types = isset( $options['swp_post_types'] ) ? $options['swp_post_types'] : [];

        foreach ( $post_types as $post_type ) {
            echo '<label>';
            echo '<input type="checkbox" name="swp_settings[swp_post_types][]" value="' . esc_attr( $post_type->name ) . '" ' . checked( in_array( $post_type->name, $enabled_post_types ), true, false ) . ' />';
            echo esc_html( $post_type->label );
            echo '</label><br />';
        }
    }

    /**
     * Renders the JPEG quality slider field.
     */
    public function render_jpeg_quality_field() {
        $options = get_option( 'swp_settings' );
        $quality = isset( $options['swp_jpeg_quality'] ) ? (int) $options['swp_jpeg_quality'] : 85;
        $quality = max( 0, min( 100, $quality ) );
        echo '<input type="range" id="swp_jpeg_quality" name="swp_settings[swp_jpeg_quality]" min="0" max="100" value="' . esc_attr( $quality ) . '" />';
        echo ' <span id="swp_jpeg_quality_value">' . esc_html( $quality ) . '</span>%';
        ?>
        <script>
            jQuery(document).ready(function($){
                $('#swp_jpeg_quality').on('input change', function(){
                    $('#swp_jpeg_quality_value').text($(this).val());
                });
            });
        </script>
        <?php
    }
    /**
     * Sanitize and validate settings input.
     *
     * @param array $input Raw input from the settings form.
     * @return array Sanitized settings.
     */
    public function sanitize_settings( $input ) {
        if ( ! current_user_can( 'manage_options' ) ) {
            // Hard fail if user cannot manage options
            add_settings_error( 'swp_settings', 'swp_permission', __( 'You are not allowed to update these settings.', 'social-watermark-pro' ), 'error' );
            return get_option( 'swp_settings', [] );
        }

        $output = [];

        // Watermark Image (attachment ID) + validation
        if ( isset( $input['swp_watermark_image'] ) ) {
            $attachment_id = absint( $input['swp_watermark_image'] );
            if ( $attachment_id ) {
                $file_path = get_attached_file( $attachment_id );
                if ( ! $file_path || ! file_exists( $file_path ) ) {
                    add_settings_error( 'swp_settings', 'swp_missing_watermark', __( 'Selected watermark image could not be found. Please re-select and save.', 'social-watermark-pro' ), 'error' );
                } else {
                    // Warn if watermark dimensions exceed 1/3 of typical social share size (1200x630 => 400x210)
                    $meta = wp_get_attachment_metadata( $attachment_id );
                    $wm_w = isset( $meta['width'] ) ? (int) $meta['width'] : 0;
                    $wm_h = isset( $meta['height'] ) ? (int) $meta['height'] : 0;
                    if ( $wm_w > 400 || $wm_h > 210 ) {
                        add_settings_error( 'swp_settings', 'swp_watermark_too_large', __( 'Warning: The selected watermark is large. For best results, use a watermark no larger than 400×210 (1/3 of 1200×630).', 'social-watermark-pro' ), 'warning' );
                    }
                    $output['swp_watermark_image'] = $attachment_id;
                }
            } else {
                $output['swp_watermark_image'] = 0;
            }
        }

        // Watermark Position (allowlist)
        $allowed_positions = [
            'top-left', 'top-center', 'top-right',
            'middle-left', 'center', 'middle-right',
            'bottom-left', 'bottom-center', 'bottom-right',
        ];
        if ( isset( $input['swp_watermark_position'] ) ) {
            $position = sanitize_text_field( $input['swp_watermark_position'] );
            if ( in_array( $position, $allowed_positions, true ) ) {
                $output['swp_watermark_position'] = $position;
            } else {
                add_settings_error( 'swp_settings', 'swp_invalid_position', __( 'Invalid watermark position selected.', 'social-watermark-pro' ) );
            }
        }

        // Watermark Opacity (0-100)
        if ( isset( $input['swp_watermark_opacity'] ) ) {
            $opacity = absint( $input['swp_watermark_opacity'] );
            if ( $opacity < 0 || $opacity > 100 ) {
                add_settings_error( 'swp_settings', 'swp_invalid_opacity', __( 'Opacity must be between 0 and 100.', 'social-watermark-pro' ), 'error' );
                $opacity = max( 0, min( 100, $opacity ) );
            }
            $output['swp_watermark_opacity'] = $opacity;
        }

        // Watermark Margin (integer >= 0)
        if ( isset( $input['swp_watermark_margin'] ) ) {
            $margin = intval( $input['swp_watermark_margin'] );
            if ( $margin < 0 ) {
                add_settings_error( 'swp_settings', 'swp_invalid_margin', __( 'Margin must be a non-negative number.', 'social-watermark-pro' ), 'error' );
                $margin = 0;
            }
            $output['swp_watermark_margin'] = $margin;
        }

        // Enabled Post Types (array of slugs intersecting with public post types)
        if ( isset( $input['swp_post_types'] ) && is_array( $input['swp_post_types'] ) ) {
            $sanitized = array_map( 'sanitize_key', $input['swp_post_types'] );
            $public_post_types = get_post_types( [ 'public' => true ] );
            $output['swp_post_types'] = array_values( array_intersect( $sanitized, $public_post_types ) );
        } else {
            $output['swp_post_types'] = [];
        }

        // JPEG Quality (0-100)
        if ( isset( $input['swp_jpeg_quality'] ) ) {
            $quality = absint( $input['swp_jpeg_quality'] );
            if ( $quality < 0 || $quality > 100 ) {
                add_settings_error( 'swp_settings', 'swp_invalid_quality', __( 'JPEG quality must be between 0 and 100.', 'social-watermark-pro' ), 'error' );
                $quality = max( 0, min( 100, $quality ) );
            }
            $output['swp_jpeg_quality'] = $quality;
        }

        return $output;
    }

    /**
     * AJAX handler to generate a live preview image.
     */
    public function ajax_preview() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => __( 'Insufficient permissions.', 'social-watermark-pro' ) ], 403 );
        }
        check_ajax_referer( 'swp_preview' );

        // Ensure directories exist and purge expired previews first
        $this->cache_manager->ensure_directory_exists();
        $this->cache_manager->purge_expired_previews( 3600 ); // 1 hour

        $options = get_option( 'swp_settings' );
        $watermark_id = $options['swp_watermark_image'] ?? 0;
        if ( ! $watermark_id ) {
            wp_send_json_error( [ 'message' => __( 'Please select a watermark image and save settings first.', 'social-watermark-pro' ) ], 400 );
        }

        // Try to find a sample post from enabled post types that has a featured image
        $enabled_post_types = $options['swp_post_types'] ?? [];
        $original_image_path = '';
        if ( ! empty( $enabled_post_types ) ) {
            $args = [
                'post_type'      => $enabled_post_types,
                'posts_per_page' => 5,
                'post_status'    => 'publish',
                'orderby'        => 'date',
                'order'          => 'DESC',
                'fields'         => 'ids',
            ];
            $posts = get_posts( $args );
            if ( $posts ) {
                foreach ( $posts as $pid ) {
                    $thumb_id = get_post_thumbnail_id( $pid );
                    if ( $thumb_id ) {
                        $p = get_attached_file( $thumb_id );
                        if ( $p && file_exists( $p ) ) {
                            $original_image_path = $p;
                            break;
                        }
                    }
                }
            }
        }

        // Fallback to plugin assets/sample.jpg
        if ( ! $original_image_path ) {
            $plugin_path = plugin_dir_path( dirname( __DIR__ ) ); // src/Admin -> plugin root
            $sample_path = trailingslashit( $plugin_path ) . 'assets/sample.jpg';
            if ( file_exists( $sample_path ) ) {
                $original_image_path = $sample_path;
            }
        }

        if ( ! $original_image_path ) {
            wp_send_json_error( [ 'message' => __( 'No suitable sample image found. Add a featured image to at least one enabled post type or include assets/sample.jpg.', 'social-watermark-pro' ) ], 404 );
        }

        // Build settings for preview
        $settings = [
            'watermark_id' => $watermark_id,
            'position'     => $options['swp_watermark_position'] ?? 'bottom-right',
            'opacity'      => $options['swp_watermark_opacity'] ?? 75,
            'margin'       => $options['swp_watermark_margin'] ?? 10,
            'quality'      => isset( $options['swp_jpeg_quality'] ) ? (int) $options['swp_jpeg_quality'] : 85,
            'preview'      => true,
            'format'       => 'jpeg',
        ];

        $watermarker = new \SocialWatermarkPro\Image\Watermarker();
        $url = $watermarker->create_watermarked_image( $original_image_path, $settings );

        if ( ! $url ) {
            wp_send_json_error( [ 'message' => __( 'Failed to generate preview image.', 'social-watermark-pro' ) ], 500 );
        }

        wp_send_json_success( [ 'url' => $url ] );
    }
}
