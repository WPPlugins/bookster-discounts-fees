<?php
namespace Bookster_Discounts_Fees\Services;

use Bookster\Services\BaseService;
use Bookster_Discounts_Fees\Features\Utils\SingletonTrait;

/**
 * DiscountsFeesService
 *
 * @method static DiscountsFeesService get_instance()
 */
class DiscountsFeesService extends BaseService {
    use SingletonTrait;

    public const SETTINGS_DISCOUNTS_FEES_OPTION = 'bookster_discounts_fees_settings';

    public function patch_settings( $settings ) {
        update_option( self::SETTINGS_DISCOUNTS_FEES_OPTION, $settings );
    }

    public function get_settings() {
        return get_option( self::SETTINGS_DISCOUNTS_FEES_OPTION, [ 'pricing' => [] ] );
    }
}
