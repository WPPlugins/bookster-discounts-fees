<?php
namespace Bookster_Discounts_Fees\Controllers;

use Bookster\Controllers\BaseRestController;
use Bookster\Features\Auth\RestAuth;
use Bookster_Discounts_Fees\Features\Utils\SingletonTrait;
use Bookster_Discounts_Fees\Services\DiscountsFeesService;

/**
 * DiscountsFeesController
 *
 * @method static DiscountsFeesController get_instance()
 */
class DiscountsFeesController extends BaseRestController {
    use SingletonTrait;

    /** @var DiscountsFeesService */
    private $discounts_fees_service;

    protected function __construct() {
        $this->discounts_fees_service = DiscountsFeesService::get_instance();
        $this->init_hooks();
    }

    protected function init_hooks() {
        register_rest_route(
            self::REST_NAMESPACE,
            '/settings/discounts-fees',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_discounts_fees_settings' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                ],
            ]
        );
    }

    public function patch_discounts_fees_settings( \WP_REST_Request $request ) {
        $payload = $request->get_json_params();
        $this->discounts_fees_service->patch_settings( $payload );
    }

    public function exec_patch_discounts_fees_settings( $request ) {
        return $this->exec_write( [ $this, 'patch_discounts_fees_settings' ], $request );
    }
}
