<?php
namespace Bookster_Discounts_Fees\Engine;

use Bookster_Discounts_Fees\Features\Utils\SingletonTrait;
use Bookster_Discounts_Fees\Features\CouponCheckThrottle;
use Bookster_Discounts_Fees\Services\DiscountsFeesService;
use Bookster\Engine\BEPages\ManagerPage;
use Bookster\Features\Auth\Caps;

/**
 * Handle Settings hooks for DiscountsFeesSettings
 */
class DiscountsFeesSettings {
    use SingletonTrait;

    private $discounts_fees_service;

    protected function __construct() {
        $this->discounts_fees_service = DiscountsFeesService::get_instance();

        add_filter( 'bookster_public_data', [ $this, 'add_pricing_public' ], 10, 1 );
        add_filter( 'bookster_manager_data', [ $this, 'add_pricing_manager' ], 10, 1 );
        add_filter( 'bookster_mobile_calendar_settings', [ $this, 'add_coupons_mobile' ], 10, 1 );
        add_filter( 'bookster_throttle_option_prefixes', [ CouponCheckThrottle::class, 'add_option_prefix' ], 10, 1 );

        if ( current_user_can( Caps::MANAGE_SHOP_RECORDS_CAP ) ) {
            add_filter( 'plugin_action_links_' . plugin_basename( BOOKSTER_DISCOUNTS_FEES_PLUGIN_FILE ), [ $this, 'add_action_links' ] );
        }
    }

    public function add_pricing_public( $public_data ) {
        $public_data['pricingSettings'] = $this->discounts_fees_service->public_settings();
        return $public_data;
    }

    public function add_pricing_manager( $manager_data ) {
        $manager_data['pricingSettings'] = $this->discounts_fees_service->get_settings();
        return $manager_data;
    }

    public function add_coupons_mobile( $settings ) {
        $settings['coupons'] = $this->discounts_fees_service->get_coupons_for_mobile();
        return $settings;
    }

    public function add_action_links( array $links ) {
        return array_merge(
            [
                'manage' => '<a href="' . admin_url( 'admin.php?page=' . ManagerPage::MENU_SLUG . '#/settings/discounts-fees' ) . '">' . __( 'Settings', 'bookster-discounts-fees' ) . '</a>',
            ],
            $links
        );
    }
}
