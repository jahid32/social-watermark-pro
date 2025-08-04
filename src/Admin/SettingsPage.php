<?php

namespace SocialWatermarkPro\Admin;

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
        add_action( 'admin_post_swp_clear_cache', [ $this->cache_manager, 'clear_cache' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_scripts' ] );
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
            <?php if ( isset( $_GET['swp_cache_cleared'] ) && 'true' === $_GET['swp_cache_cleared'] ) : ?>
                <div class="notice notice-success is-dismissible">
                    <p><?php esc_html_e( 'Watermark cache cleared successfully.', 'social-watermark-pro' ); ?></p>
                </div>
            <?php endif; ?>
            <form method="post" action="options.php">
                <?php
                settings_fields( 'swp_settings' );
                do_settings_sections( 'social-watermark-pro' );
                submit_button();
                ?>
            </form>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="swp_clear_cache">
                <?php wp_nonce_field( 'swp_clear_cache' ); ?>
                <h2><?php echo esc_html__( 'Cache Management', 'social-watermark-pro' ); ?></h2>
                <p><?php echo esc_html__( 'Clear all watermarked images from the cache. This will force regeneration on next request.', 'social-watermark-pro' ); ?></p>
                <?php submit_button( __( 'Clear Watermark Cache', 'social-watermark-pro' ), 'delete' ); ?>
            </form>
        </div>
        <?php
    }

    /**
     * Registers the plugin settings.
     */
    public function register_settings() {
        register_setting( 'swp_settings', 'swp_settings' );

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
}
