<?php
namespace Bookster_Discounts_Fees\Controllers;

use Bookster\Controllers\BaseRestController;
use Bookster\Features\Auth\Caps;
use Bookster\Features\Auth\RestAuth;
use Bookster\Features\Errors\InvalidArgumentException;
use Bookster_Discounts_Fees\Engine\DiscountsFeesLogic;
use Bookster_Discounts_Fees\Features\CouponCheckThrottle;
use Bookster_Discounts_Fees\Features\PublicCoupons;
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
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'exec_post_discount' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/settings/discounts-fees/bulk-action',
            [
                [
                    'methods'             => \WP_REST_Server::DELETABLE,
                    'callback'            => [ $this, 'exec_delete_discounts_bulk' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                ],
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_discounts' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/discounts-fees/coupon-usage',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_get_coupon_usage_by_user' ],
                    'permission_callback' => '__return_true',
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/discounts-fees/coupons/check',
            [
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'exec_check_coupon' ],
                    'permission_callback' => '__return_true',
                    'args'                => [
                        'code'           => [
                            'type'     => 'string',
                            'required' => true,
                        ],
                        'service_id'     => [ 'type' => 'integer' ],
                        'agent_ids'      => [
                            'type'  => 'array',
                            'items' => [ 'type' => 'integer' ],
                        ],
                        'datetime_start' => [ 'type' => 'string' ],
                        'email'          => [ 'type' => 'string' ],
                    ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/settings/discounts-fees/global-settings',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_global_settings' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                ],
            ]
        );

        $discount_id_args = [
            'discount_id' => [
                'type'     => 'string',
                'required' => true,
            ],
        ];
        register_rest_route(
            self::REST_NAMESPACE,
            '/settings/discounts-fees/(?P<discount_id>[a-z0-9_-]+)',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_discount' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                    'args'                => $discount_id_args,
                ],
                [
                    'methods'             => \WP_REST_Server::DELETABLE,
                    'callback'            => [ $this, 'exec_delete_discount' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                    'args'                => $discount_id_args,
                ],
            ]
        );
    }

    public function get_discount_settings() {
        $discounts = $this->discounts_fees_service->get_settings();
        return $discounts;
    }

    public function post_discount( \WP_REST_Request $request ) {
        $args = $request->get_json_params();
        $this->discounts_fees_service->insert( $args );
        return $this->get_discount_settings();
    }

    public function patch_discount( \WP_REST_Request $request ) {
        $args = $request->get_json_params();
        $this->discounts_fees_service->update( $request->get_param( 'discount_id' ), $args );
        return $this->get_discount_settings();
    }

    public function patch_discounts( \WP_REST_Request $request ) {
        $args = $request->get_json_params();

        $this->discounts_fees_service->patch_settings( $args );
        return $this->get_discount_settings();
    }

    public function delete_discount( \WP_REST_Request $request ) {
        $this->discounts_fees_service->delete( $request->get_param( 'discount_id' ) );
        return $this->get_discount_settings();
    }

    public function delete_discounts_bulk( \WP_REST_Request $request ) {
        $args     = $request->get_json_params();
        $ids      = $args['ids'];
        $pricings = $this->discounts_fees_service->get_settings();

        foreach ( $ids as $pricing_id ) {
            foreach ( $pricings['pricing'] as $index => $pricing ) {
                if ( $pricing['pricing_id'] === $pricing_id ) {
                    unset( $pricings['pricing'][ $index ] );
                }
            }
        }

        // reindex the array
        $pricings['pricing'] = array_values( $pricings['pricing'] );

        $this->discounts_fees_service->patch_settings( $pricings );
        return $this->get_discount_settings();
    }

    /**
     * Get coupon usage counts for a specific user email
     *
     * @param \WP_REST_Request $request
     * @return array
     */
    public function get_coupon_usage_by_user( \WP_REST_Request $request ) {
        $args         = $request->get_json_params();
        $coupon_codes = $args['coupon_codes'] ?? [];
        $user_email   = $args['user_email'] ?? '';

        if ( empty( $coupon_codes ) || empty( $user_email ) ) {
            return [ 'usage_counts' => [] ];
        }

        $usage_counts = $this->discounts_fees_service->get_coupon_usage_by_user( $coupon_codes, $user_email );
        return [ 'usage_counts' => $usage_counts ];
    }

    /**
     * A typed code, checked as the booking would be. Staff editing a booking (no booking posted) may add
     * any enabled coupon, as managers do from their own data; a booking form's check is counted per IP.
     *
     * @param \WP_REST_Request $request
     * @return array|\WP_Error `coupon` in the public shape.
     */
    public function check_coupon( \WP_REST_Request $request ) {
        $code = trim( (string) $request->get_param( 'code' ) );

        $is_staff = array_filter( Caps::STAFF_CAPS, 'current_user_can' );
        if ( $is_staff && null === $request->get_param( 'service_id' ) ) {
            $pricing = '' === $code ? null : $this->discounts_fees_service->find_enabled_by_code( $code, true );
            if ( null === $pricing ) {
                throw new InvalidArgumentException( __( 'Invalid coupon code', 'bookster-discounts-fees' ) );
            }
            return [ 'coupon' => PublicCoupons::coupon( $pricing ) ];
        }

        $refused = CouponCheckThrottle::count_check();
        if ( null !== $refused ) {
            return $refused;
        }

        $datetime_start = (string) $request->get_param( 'datetime_start' );
        $service_id     = (int) $request->get_param( 'service_id' );
        if ( '' === $code || $service_id <= 0 || false === \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $datetime_start ) ) {
            throw new InvalidArgumentException( __( 'Invalid coupon code', 'bookster-discounts-fees' ) );
        }

        // No posted customer id: a visitor could name anyone's. A logged-in customer is found by their account.
        $booking_input = [
            'apptInput'    => [
                'service_id'     => $service_id,
                'agent_ids'      => array_map( 'intval', (array) $request->get_param( 'agent_ids' ) ),
                'datetime_start' => $datetime_start,
            ],
            'contactInput' => [
                'isGuest' => ! is_user_logged_in(),
                'values'  => [ 'email' => (string) $request->get_param( 'email' ) ],
            ],
        ];
        $pricing       = DiscountsFeesLogic::get_instance()->check_coupon( $code, $booking_input );
        return [ 'coupon' => PublicCoupons::coupon( $pricing ) ];
    }

    public function exec_check_coupon( $request ) {
        return $this->exec_read( [ $this, 'check_coupon' ], $request );
    }

    public function patch_global_settings( \WP_REST_Request $request ) {
        $args = $request->get_json_params();
        foreach ( $args as $key => $value ) {
            if ( ! in_array( $key, [ 'show_coupons' ], true ) ) {
                unset( $args[ $key ] );
            }
        }

        $this->discounts_fees_service->patch_settings( $args );
        return $this->get_discount_settings();
    }

    public function exec_patch_global_settings( $request ) {
        return $this->exec_write( [ $this, 'patch_global_settings' ], $request );
    }

    public function exec_post_discount( $request ) {
        return $this->exec_write( [ $this, 'post_discount' ], $request );
    }

    public function exec_patch_discounts( $request ) {
        return $this->exec_write( [ $this, 'patch_discounts' ], $request );
    }

    public function exec_delete_discounts_bulk( $request ) {
        return $this->exec_write( [ $this, 'delete_discounts_bulk' ], $request );
    }

    public function exec_patch_discount( $request ) {
        return $this->exec_write( [ $this, 'patch_discount' ], $request );
    }

    public function exec_delete_discount( $request ) {
        return $this->exec_write( [ $this, 'delete_discount' ], $request );
    }

    public function exec_get_coupon_usage_by_user( $request ) {
        return $this->exec_read( [ $this, 'get_coupon_usage_by_user' ], $request );
    }
}
