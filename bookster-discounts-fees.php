<?php
/**
 * Bookster Discounts and Fees
 *
 * @package             Bookster_Discounts_Fees
 * @author              WPBookster
 * @copyright           Copyright 2023-2024, Bookster
 *
 * @wordpress-plugin
 * Plugin Name:         Bookster Discounts and Fees
 * Plugin URI:          https://wpbookster.com/
 * Description:         Official Bookster Discounts and Fees addon - Add discount and fees to your Bookings.
 * Version:             3.5.0
 * Requires at least:   6.7
 * Requires PHP:        7.4
 * Author:              WPBookster
 * Author URI:          https://wpbookster.com/about
 * Text Domain:         bookster-discounts-fees
 */

if ( ! defined( 'ABSPATH' ) ) {
    die( 'We\'re sorry, but you can not directly access this file.' );
}

define( 'BOOKSTER_DISCOUNTS_FEES_VERSION', '3.5.0' );

define( 'BOOKSTER_DISCOUNTS_FEES_PLUGIN_FILE', __FILE__ );
define( 'BOOKSTER_DISCOUNTS_FEES_PLUGIN_PATH', plugin_dir_path( BOOKSTER_DISCOUNTS_FEES_PLUGIN_FILE ) );
define( 'BOOKSTER_DISCOUNTS_FEES_PLUGIN_URL', plugin_dir_url( BOOKSTER_DISCOUNTS_FEES_PLUGIN_FILE ) );
define( 'BOOKSTER_DISCOUNTS_FEES_PLUGIN_BASENAME', plugin_basename( BOOKSTER_DISCOUNTS_FEES_PLUGIN_FILE ) );

add_action(
    'init',
    function() {
        load_plugin_textdomain( 'bookster-discounts-fees', false, dirname( BOOKSTER_DISCOUNTS_FEES_PLUGIN_BASENAME ) . '/languages' );
    }
);

function bookster_discounts_fees_activate( $network_wide ) {
    if ( class_exists( '\Bookster_Discounts_Fees\Engine\ActDeact' ) ) {
        \Bookster_Discounts_Fees\Engine\ActDeact::activate( $network_wide );
    }
}
function bookster_discounts_fees_deactivate( $network_wide ) {
    if ( class_exists( '\Bookster_Discounts_Fees\Engine\ActDeact' ) ) {
        \Bookster_Discounts_Fees\Engine\ActDeact::deactivate( $network_wide );
    }
}
function bookster_discounts_fees_uninstall() {
    if ( class_exists( '\Bookster_Discounts_Fees\Engine\ActDeact' ) ) {
        \Bookster_Discounts_Fees\Engine\ActDeact::uninstall();
    }
}
register_activation_hook( BOOKSTER_DISCOUNTS_FEES_PLUGIN_FILE, 'bookster_discounts_fees_activate' );
register_deactivation_hook( BOOKSTER_DISCOUNTS_FEES_PLUGIN_FILE, 'bookster_discounts_fees_deactivate' );
register_uninstall_hook( BOOKSTER_DISCOUNTS_FEES_PLUGIN_FILE, 'bookster_discounts_fees_uninstall' );

require_once BOOKSTER_DISCOUNTS_FEES_PLUGIN_PATH . 'vendor/autoload.php';
if ( ! wp_installing() ) {
    add_action(
        'plugins_loaded',
        function () {
            /** Require Dependencies: (min.any < ver < max.any) => OK */
            $max_bookster_version = '4.0';
            $min_bookster_version = '3.5';

            if ( ! defined( 'BOOKSTER_VERSION' ) ) {
                add_action(
                    'admin_notices',
                    function() {
                        echo wp_kses_post(
                            sprintf(
                                '<div class="notice notice-error"><p>%s</p></div>',
                                __( '"Bookster - Discounts and Fees" requires Bookster plugin installed and activated.', 'bookster-discounts-fees' )
                            )
                        );
                    }
                );

                return;
            }

            if ( ! version_compare( $min_bookster_version . '.any', BOOKSTER_VERSION, '<' ) ) {
                add_action(
                    'admin_notices',
                    function() use ( $min_bookster_version ) {
                        $notice = sprintf(
                            /* translators: %1$s - Bookster Discounts and Fees Version. %2$s - Minimum Supporting Bookster Version */
                            __( '"Bookster - Discounts and Fees %1$s" requires Bookster version %2$s. Please update Bookster plugin!', 'bookster-discounts-fees' ),
                            BOOKSTER_DISCOUNTS_FEES_VERSION,
                            $min_bookster_version
                        );

                        echo wp_kses_post(
                            sprintf(
                                '<div class="notice notice-error"><p>%s</p></div>',
                                $notice
                            )
                        );
                    }
                );

                return;
            }//end if

            if ( ! version_compare( BOOKSTER_VERSION, $max_bookster_version . '.any', '<' ) ) {
                add_action(
                    'admin_notices',
                    function() {
                        $notice = sprintf(
                            /* translators: %s - Bookster Version */
                            __( '"Bookster %s" requires new addon version. Please update Bookster Discounts and Fees!', 'bookster-discounts-fees' ),
                            BOOKSTER_VERSION
                        );

                        echo wp_kses_post(
                            sprintf(
                                '<div class="notice notice-error"><p>%s</p></div>',
                                $notice
                            )
                        );
                    }
                );

                return;
            }//end if

            if ( class_exists( '\Bookster\Features\Addons\AddonGate' ) && ! \Bookster\Features\Addons\AddonGate::allows( 'bookster-discounts-fees', BOOKSTER_DISCOUNTS_FEES_VERSION, 2 ) ) {
                return;
            }

            // Make sure Bookster classes loaded.
            if ( class_exists( '\Bookster\Initialize' ) ) {
                \Bookster_Discounts_Fees\Initialize::get_instance();
            }
        }
    );
}//end if
