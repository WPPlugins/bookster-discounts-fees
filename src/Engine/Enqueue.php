<?php
namespace Bookster_Discounts_Fees\Engine;

use Bookster_Discounts_Fees\Features\Utils\SingletonTrait;
use Bookster\Features\Scripts\ScriptName;
use Bookster\Features\Scripts\EnqueueLogic;

/**
 * Enqueue
 *
 * @method static Enqueue get_instance()
 */
class Enqueue {
    use SingletonTrait;

    public const STYLE_DISCOUNTS_FEES = 'bookster/style/discounts-fees';
    public const FRONTEND_SCRIPT      = '@bookster/bookster-discounts-fees/frontend';
    public const ADMIN_SCRIPT         = '@bookster/bookster-discounts-fees/admin';

    /** @var EnqueueLogic */
    private $enqueue_logic;

    protected function __construct() {
        $this->enqueue_logic = EnqueueLogic::get_instance();

        if ( ! $this->enqueue_logic->is_prod() ) {
            return;
        }

        add_action( 'init', [ $this, 'register_all_scripts' ] );
        add_filter( 'pre_load_script_translations', [ $this, 'use_mo_file_for_script_translations' ], 10, 4 );

        add_filter( 'bookster_scripts_module_dependencies', [ $this, 'add_discounts_fees_module_deps' ], 10, 1 );
        add_action( 'bookster_after_enqueue_script', [ $this, 'add_discounts_fees_module' ], 10, 0 );
        add_action( 'bookster_after_enqueue_style', [ $this, 'add_discounts_fees_style' ], 10, 0 );
        add_action( 'bookster_after_localize_meta', [ $this, 'add_inline_translations' ], 10, 0 );
    }

    public function register_all_scripts() {
        wp_register_style( self::STYLE_DISCOUNTS_FEES, BOOKSTER_DISCOUNTS_FEES_PLUGIN_URL . 'assets/dist/discounts-fees/style.css', [], BOOKSTER_DISCOUNTS_FEES_VERSION );

        $deps = [ ScriptName::ES_MODULE_LIBS ];

        wp_register_script_module( self::FRONTEND_SCRIPT, BOOKSTER_DISCOUNTS_FEES_PLUGIN_URL . 'assets/dist/discounts-fees/frontend.js', $deps, BOOKSTER_DISCOUNTS_FEES_VERSION );
        // wp_set_script_translations( self::FRONTEND_SCRIPT, 'bookster-discounts-fees', BOOKSTER_DISCOUNTS_FEES_PLUGIN_PATH . 'languages' );
        if ( function_exists( 'wp_set_script_module_translations' ) ) {
            wp_set_script_module_translations( self::FRONTEND_SCRIPT, 'bookster-discounts-fees', BOOKSTER_DISCOUNTS_FEES_PLUGIN_PATH . 'languages' );
        }

        wp_register_script_module( self::ADMIN_SCRIPT, BOOKSTER_DISCOUNTS_FEES_PLUGIN_URL . 'assets/dist/discounts-fees/admin.js', $deps, BOOKSTER_DISCOUNTS_FEES_VERSION );
        // wp_set_script_translations( self::ADMIN_SCRIPT, 'bookster-discounts-fees', BOOKSTER_DISCOUNTS_FEES_PLUGIN_PATH . 'languages' );
        if ( function_exists( 'wp_set_script_module_translations' ) ) {
            wp_set_script_module_translations( self::ADMIN_SCRIPT, 'bookster-discounts-fees', BOOKSTER_DISCOUNTS_FEES_PLUGIN_PATH . 'languages' );
        }
    }

    public function add_discounts_fees_module_deps( array $deps ) {
        if ( is_admin() ) {
            $deps[] = self::ADMIN_SCRIPT;
        } else {
            $deps[] = self::FRONTEND_SCRIPT;
        }
        return $deps;
    }

    public function add_discounts_fees_module() {
        if ( is_admin() ) {
            wp_enqueue_script_module( self::ADMIN_SCRIPT );
        } else {
            wp_enqueue_script_module( self::FRONTEND_SCRIPT );
        }
    }

    public function add_discounts_fees_style() {
        wp_enqueue_style( self::STYLE_DISCOUNTS_FEES );
    }

    public function add_inline_translations() {
        if ( method_exists( $this->enqueue_logic, 'add_inline_script_translations' ) ) {
            $this->enqueue_logic->add_inline_script_translations( 'bookster-discounts-fees' );
        }
    }

    /**
     * Bookster Scripts is split into multiple files.
     * Thus it's not possible to use JSON file for translations.
     *
     * @param string $json_translations
     * @param string $file
     * @param string $handle
     * @param string $domain
     */
    public function use_mo_file_for_script_translations( $json_translations, $file, $handle, $domain ) {
        $all_handles = [
            self::ADMIN_SCRIPT,
            self::FRONTEND_SCRIPT,
        ];

        if ( 'bookster-discounts-fees' !== $domain || ! in_array( $handle, $all_handles, true ) ) {
            return $json_translations;
        }

        $translations = get_translations_for_domain( 'bookster-discounts-fees' );
        $messages     = [
            '' => [
                'domain' => 'messages',
            ],
        ];
        $entries      = $translations->entries;
        foreach ( $entries as $key => $entry ) {
            $messages[ $entry->singular ] = $entry->translations;
        }

        return wp_json_encode(
            [
                'domain'      => 'messages',
                'locale_data' => [
                    'messages' => $messages,
                ],
            ]
        );
    }
}
