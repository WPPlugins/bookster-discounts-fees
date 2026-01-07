<?php
namespace Bookster_Discounts_Fees;

use Bookster_Discounts_Fees\Features\Utils\SingletonTrait;
use Bookster\Features\Enums\AddonStatusEnum;

/** Bookster Discounts n Fees Initialize */
class Initialize {
    use SingletonTrait;

    /** The Constructor that load the engine classes */
    protected function __construct() {
        \Bookster_Discounts_Fees\Engine\ActDeact::get_instance();
        \Bookster_Discounts_Fees\Engine\Enqueue::get_instance();
        \Bookster_Discounts_Fees\Engine\RestAPI::get_instance();
        \Bookster_Discounts_Fees\Engine\DiscountsFeesSettings::get_instance();
        \Bookster_Discounts_Fees\Engine\DiscountsFeesLogic::get_instance();
        \Bookster_Discounts_Fees\Engine\ExtendBookingModel::get_instance();

        add_filter( 'bookster_addon_infos', [ $this, 'add_activated_addons' ] );
    }

    public function add_activated_addons( $addon_infos ) {
        $addon_infos = array_map(
            function( $addon_info ) {
                if ( 'bookster-discounts-fees' === $addon_info['slug'] ) {
                    $addon_info['installStatus']  = AddonStatusEnum::ACTIVATED;
                    $addon_info['currentVersion'] = BOOKSTER_DISCOUNTS_FEES_VERSION;
                }
                return $addon_info;
            },
            $addon_infos
        );

        return $addon_infos;
    }
}
