<?php
if ( ! defined( 'ABSPATH' ) ) { exit; } // Exit if accessed directly

/**
 * Class Disciple_Tools_Team_Module_Menu
 */
class Disciple_Tools_Team_Module_Menu {

    public $token = 'disciple_tools_team_module';
    public $page_title = 'Team Module';

    private static $_instance = null;

    /**
     * Disciple_Tools_Team_Module_Menu Instance
     *
     * Ensures only one instance of Disciple_Tools_Team_Module_Menu is loaded or can be loaded.
     *
     * @since 0.1.0
     * @static
     * @return Disciple_Tools_Team_Module_Menu instance
     */
    public static function instance() {
        if ( is_null( self::$_instance ) ) {
            self::$_instance = new self();
        }
        return self::$_instance;
    } // End instance()


    /**
     * Constructor function.
     * @access  public
     * @since   0.1.0
     */
    public function __construct() {

        add_action( 'admin_menu', array( $this, 'register_menu' ) );

        $this->page_title = __( 'Team Module', 'disciple-tools-team-module' );
    } // End __construct()


    /**
     * Loads the subnav page
     * @since 0.1
     */
    public function register_menu() {
        $this->page_title = __( 'Team Module', 'disciple-tools-team-module' );

        add_submenu_page( 'dt_extensions', $this->page_title, $this->page_title, 'manage_dt', $this->token, array( $this, 'content' ) );
    }

    /**
     * Menu stub. Replaced when Disciple.Tools Theme fully loads.
     */
    public function extensions_menu() {}

    /**
     * Builds page contents
     * @since 0.1
     */
    public function content() {

        if ( !current_user_can( 'manage_dt' ) ) { // manage dt is a permission that is specific to Disciple.Tools and allows admins, strategists and dispatchers into the wp-admin
            wp_die( 'You do not have sufficient permissions to access this page.' );
        }

        if ( isset( $_GET['tab'] ) ) {
            $tab = sanitize_key( wp_unslash( $_GET['tab'] ) );
        } else {
            $tab = 'general';
        }

        $link = 'admin.php?page='.$this->token.'&tab=';

        ?>
        <div class="wrap">
            <h2><?php echo esc_html( $this->page_title ) ?></h2>
            <h2 class="nav-tab-wrapper">
                <a href="<?php echo esc_attr( $link ) . 'general' ?>"
                   class="nav-tab <?php echo esc_html( ( $tab == 'general' || !isset( $tab ) ) ? 'nav-tab-active' : '' ); ?>"><?php esc_html_e( 'General', 'disciple-tools-team-module' ); ?></a>
            </h2>

            <?php
            switch ( $tab ) {
                case 'general':
                    $object = new Disciple_Tools_Team_Module_Tab_General();
                    $object->content();
                    break;
                default:
                    break;
            }
            ?>

        </div><!-- End wrap -->

        <?php
    }
}
Disciple_Tools_Team_Module_Menu::instance();

/**
 * Class Disciple_Tools_Team_Module_Tab_General
 */
class Disciple_Tools_Team_Module_Tab_General {
    public function content() {
        $this->save();
        ?>
        <div class="wrap">
            <div id="poststuff">
                <?php $this->main_column() ?>
            </div><!--poststuff end -->
        </div><!-- wrap end -->
        <?php
    }

    /**
     * Post types that can be assigned to teams, keyed by post type, with their plural label.
     * @return array<string, string>
     */
    private function get_assignable_post_types() {
        $post_types = array();
        foreach ( DT_Posts::get_post_types() as $post_type ) {
            if ( $post_type === Disciple_Tools_Team_Module_Base::post_type() ) {
                continue;
            }
            $settings = DT_Posts::get_post_settings( $post_type );
            $post_types[$post_type] = !is_wp_error( $settings ) && !empty( $settings['label_plural'] ) ? $settings['label_plural'] : $post_type;
        }
        return $post_types;
    }

    private function save() {
        if ( !isset( $_POST['dt_team_module_post_types_nonce'] ) ) {
            return;
        }
        check_admin_referer( 'dt_team_module_post_types', 'dt_team_module_post_types_nonce' );
        if ( !current_user_can( 'manage_dt' ) ) {
            return;
        }

        $enabled = isset( $_POST['enabled_post_types'] ) && is_array( $_POST['enabled_post_types'] )
            ? array_map( 'sanitize_key', wp_unslash( $_POST['enabled_post_types'] ) )
            : array();
        $required = Disciple_Tools_Team_Module_Base::required_post_types();

        $assignable = array_keys( $this->get_assignable_post_types() );
        $previously_disabled = Disciple_Tools_Team_Module_Base::get_disabled_post_types();

        // Keep post types that are switched off but not registered right now (their plugin is inactive), so they stay
        // off when it comes back.
        $disabled = array_values( array_diff( $previously_disabled, $assignable ) );
        foreach ( $assignable as $post_type ) {
            if ( !in_array( $post_type, $enabled, true ) && !in_array( $post_type, $required, true ) ) {
                $disabled[] = $post_type;
            }
        }
        update_option( Disciple_Tools_Team_Module_Base::DISABLED_POST_TYPES_OPTION, $disabled, true );

        $changed = array_merge( array_diff( $disabled, $previously_disabled ), array_diff( $previously_disabled, $disabled ) );
        $this->clear_settings_cache( array_intersect( $changed, $assignable ) );
        ?>
        <div class="notice notice-success is-dismissible">
            <p><?php esc_html_e( 'Settings saved.', 'disciple-tools-team-module' ); ?></p>
        </div>
        <?php
    }

    /**
     * The theme caches field and post type settings without expiry, so on a site with a persistent object cache the
     * teams field would otherwise keep its old state. Post type settings are cached per locale: clear every installed one.
     * @param string[] $post_types
     */
    private function clear_settings_cache( $post_types ) {
        if ( empty( $post_types ) ) {
            return;
        }
        $locales = array_merge( array( 'en_US', get_locale(), get_user_locale() ), get_available_languages() );
        if ( function_exists( 'dt_get_available_languages' ) ) {
            // Users choose their language from D.T's translations, which need not be installed WordPress languages.
            $locales = array_merge( $locales, array_keys( dt_get_available_languages( true ) ) );
        }
        $locales = array_unique( $locales );
        foreach ( $post_types as $post_type ) {
            wp_cache_delete( $post_type . '_field_settings' );
            // get_post_settings() is rebuilt from this cache, which holds the fields as well.
            wp_cache_delete( $post_type . '_type_settings' );
            foreach ( $locales as $locale ) {
                wp_cache_delete( $post_type . '_post_type_settings_' . $locale );
            }
        }
    }

    public function main_column() {
        $required = Disciple_Tools_Team_Module_Base::required_post_types();
        ?>
        <!-- Box -->
        <form method="post">
            <?php wp_nonce_field( 'dt_team_module_post_types', 'dt_team_module_post_types_nonce' ); ?>
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'Post Types', 'disciple-tools-team-module' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>
                            <p><?php esc_html_e( 'Choose which record types can be assigned to teams. Unchecked record types do not show the Teams field or the team list filters, and team members do not get access to them through their teams.', 'disciple-tools-team-module' ); ?></p>
                            <?php foreach ( $this->get_assignable_post_types() as $post_type => $label ) :
                                $is_required = in_array( $post_type, $required, true );
                                ?>
                                <p>
                                    <label>
                                        <input type="checkbox" name="enabled_post_types[]" value="<?php echo esc_attr( $post_type ); ?>"
                                            <?php checked( Disciple_Tools_Team_Module_Base::is_enabled_for_post_type( $post_type ) ); ?>
                                            <?php disabled( $is_required ); ?>>
                                        <?php echo esc_html( $label ); ?>
                                        <?php if ( $is_required ) : ?>
                                            <em>(<?php esc_html_e( 'always on: team membership is stored on contacts', 'disciple-tools-team-module' ); ?>)</em>
                                        <?php endif; ?>
                                    </label>
                                </p>
                            <?php endforeach; ?>
                            <p><?php esc_html_e( 'Existing team assignments are kept when a record type is unchecked, and apply again if it is checked again. While a record type is unchecked, saved filters and links that filter its records by team stop working.', 'disciple-tools-team-module' ); ?></p>
                            <?php submit_button( __( 'Save', 'disciple-tools-team-module' ) ); ?>
                        </td>
                    </tr>
                </tbody>
            </table>
        </form>
        <br>
        <!-- End Box -->
        <?php
    }
}
