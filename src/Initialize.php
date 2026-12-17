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
        add_filter( 'bookster_addon_directory', [ $this, 'add_directory_card' ] );
    }

    /**
     * @param array<string, array> $addons Addons page cards by slug.
     * @return array<string, array>
     */
    public function add_directory_card( $addons ) {
        // A bad saved option leaves plain Active rather than failing the whole Addons page.
        try {
            $coupons                                    = \Bookster_Discounts_Fees\Services\DiscountsFeesService::get_instance()->get_settings()['pricing'];
            $addons['bookster-discounts-fees']['usage'] = \Bookster_Discounts_Fees\Services\DiscountsFeesService::usage( (array) $coupons );
        } catch ( \Throwable $e ) {
            \Bookster\Features\Logger::log_throwable( $e );
        }
        return $addons;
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
