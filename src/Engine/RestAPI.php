<?php
namespace Bookster_Discounts_Fees\Engine;

use Bookster_Discounts_Fees\Controllers\DiscountsFeesController;
use Bookster_Discounts_Fees\Features\Utils\SingletonTrait;

/**
 * RestAPI
 */
class RestAPI {
    use SingletonTrait;

    protected function __construct() {
        add_action( 'rest_api_init', [ $this, 'add_pricing_endpoint' ] );
    }

    public function add_pricing_endpoint() {
        DiscountsFeesController::get_instance();
    }
}
