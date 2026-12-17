<?php
namespace Bookster_Discounts_Fees\Engine;

use Bookster_Discounts_Fees\Features\Utils\SingletonTrait;
use Bookster\Features\Utils\Decimal;
use Bookster\Features\Booking\Details;
use Bookster\Features\Booking\Details\AdjustmentItem;
use Bookster\Features\Booking\Details\Formula;
use Bookster\Features\Utils\RandomUtils;
use Bookster_Discounts_Fees\Services\DiscountsFeesService;
use Bookster_Discounts_Fees\Features\CouponConditions;
use Bookster_Discounts_Fees\Features\CouponLimits;
use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Services\CustomersService;
use Bookster\Services\ServicesService;

/**
 * DiscountsFeesLogic
 *
 * @method static DiscountsFeesLogic get_instance()
 */
class DiscountsFeesLogic {
    use SingletonTrait;

    /** @var DiscountsFeesService */
    private $discounts_fees_service;
    /** @var CustomersService */
    private $customers_service;
    /** @var array<int, bool> service_id => is a day service */
    private $day_services = [];

    protected function __construct() {
        $this->discounts_fees_service = DiscountsFeesService::get_instance();
        $this->customers_service      = CustomersService::get_instance();
        add_filter( 'bookster_make_booking_details', [ $this, 'add_booking_discounts_fees' ], 10, 2 );
        add_filter( 'bookster_booking_payload_allowed_keys', [ $this, 'add_payload_allowed_keys_coupons' ], 10, 1 );
        add_action( 'bookster_validate_booking_dates', [ $this, 'require_coupon_limits_for_request' ], 10, 1 );
    }

    /**
     * Each booking is priced, and checked, before any is saved; here the whole request's uses count.
     *
     * @param array[] $inputs Prepared bookings of one request.
     * @throws InvalidArgumentException When the request would pass a coupon's limit.
     */
    public function require_coupon_limits_for_request( $inputs ) {
        $counts = CouponLimits::count_codes(
            array_map(
                function( $input ) {
                    return $input['bookingInput']['booking_details'] ?? null;
                },
                $inputs
            )
        );
        if ( empty( $counts ) ) {
            return;
        }

        $user_email = $this->coupon_user_email( $inputs[0] );
        foreach ( $this->discounts_fees_service->get_settings()['pricing'] as $pricing ) {
            $code = $pricing['coupon_code'] ?? null;
            if ( ! is_string( $code ) || ! isset( $counts[ $code ] ) ) {
                continue;
            }
            $this->require_coupon_usage_left( $pricing, $user_email, $counts[ $code ] );
        }
    }

    /**
     * @param Details $blueprint
     * @param array   $booking_input
     * @return Details
     */
    public function add_booking_discounts_fees( $blueprint, $booking_input ) {
        $coupon_meta_keys = array_filter(
            array_keys( $booking_input['bookingMetaInput'] ),
            function( $key ) {
                return str_starts_with( $key, 'coupon_' );
            }
        );

        if ( empty( $coupon_meta_keys ) ) {
            return $blueprint;
        }

        $selected_coupons = array_map(
            function( $key ) {
                return str_replace( 'coupon_', '', $key );
            },
            $coupon_meta_keys
        );

        $pricing_settings = $this->discounts_fees_service->get_settings();
        $pricings         = [];

        foreach ( $selected_coupons as $selected_coupon ) {
            foreach ( $pricing_settings['pricing'] as $pricing ) {
                if ( $pricing['coupon_code'] === $selected_coupon && $pricing['enabled'] ) {

                    if ( $this->available_conditions( $pricing['conditions'], $booking_input ) ) {
                        $this->require_coupon_usage_left( $pricing, $this->coupon_user_email( $booking_input ), 1 );
                        $pricings[] = $pricing;
                    }

                    break;
                }
            }
        }

        if ( empty( $pricings ) ) {
            return $blueprint;
        }

        $blueprint->adjustment->items = array_map(
            function( array $pricing ) {
                return new AdjustmentItem(
                    RandomUtils::gen_unique_id(),
                    $pricing['coupon_code'],
                    new Formula( $pricing['formula'], $pricing['operand'] * -1 ),
                    Decimal::zero(),
                    [
                        'code' => 'coupon',
                        'data' => [ 'pricing_id' => $pricing['pricing_id'] ],
                    ]
                );
            },
            $pricings
        );

        return $blueprint;
    }

    /**
     * The coupon a typed code applies to this booking, by the checks a single booking runs when saved.
     * A series or bundle is checked by its first booking only; the save still counts every part.
     *
     * @param string $code
     * @param array  $booking_input `apptInput` and `contactInput`, as a booking request carries them.
     * @throws InvalidArgumentException When the code is unknown, disabled, out of its conditions or out of uses.
     */
    public function check_coupon( string $code, array $booking_input ): array {
        $pricing = $this->discounts_fees_service->find_enabled_by_code( $code );
        if ( null === $pricing || ! $this->available_conditions( $pricing['conditions'] ?? [], $booking_input ) ) {
            throw new InvalidArgumentException( __( 'Invalid coupon code', 'bookster-discounts-fees' ) );
        }
        $this->require_coupon_usage_left( $pricing, $this->coupon_user_email( $booking_input ), 1 );
        return $pricing;
    }

    public function add_payload_allowed_keys_coupons( $allowed_keys ) {
        $pricing_settings = $this->discounts_fees_service->get_settings();
        $coupon_codes     = array_map(
            function( $pricing ) {
                return $pricing['coupon_code'];
            },
            $pricing_settings['pricing']
        );

        foreach ( $coupon_codes as $coupon_code ) {
            $allowed_keys['bookingMetaInput'][] = "coupon_$coupon_code";
        }

        return $allowed_keys;
    }

    private function available_conditions( $conditions, $booking_input ) {
        $datetime_start     = $booking_input['apptInput']['datetime_start'];
        $php_datetime_start = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $datetime_start, wp_timezone() );

        if ( false === $php_datetime_start ) {
            throw new \InvalidArgumentException( __( 'Sorry. Invalid datetime format!', 'bookster-discounts-fees' ) );
        }

        if ( empty( $conditions ) ) {
            return true;
        }

        $service_id = (int) $booking_input['apptInput']['service_id'];
        // The service and customer lookups query the database: only for a rule that needs them.
        return CouponConditions::available_conditions(
            $conditions,
            $php_datetime_start,
            ! empty( $conditions['time'] ) && $this->is_day_service( $service_id ),
            $service_id,
            array_map( 'intval', (array) ( $booking_input['apptInput']['agent_ids'] ?? [] ) ),
            empty( $conditions['customers'] ) ? null : $this->customer_id( $booking_input['contactInput'] )
        );
    }

    /**
     * Day services book a whole date. Cached per request: every rule checks the same services.
     *
     * @param int $service_id
     */
    private function is_day_service( int $service_id ): bool {
        if ( ! isset( $this->day_services[ $service_id ] ) ) {
            try {
                $service                           = ServicesService::get_instance()->find_by_id( $service_id );
                $this->day_services[ $service_id ] = 'day' === ( $service->booking_unit ?? 'slot' );
            } catch ( \Exception $e ) {
                $this->day_services[ $service_id ] = false;
            }
        }
        return $this->day_services[ $service_id ];
    }

    /**
     * The customer a booking's conditions are checked against: none for a guest; a logged-in user
     * without a customer id is matched by email.
     *
     * @param array $contact_input
     */
    private function customer_id( $contact_input ): ?int {
        if ( true === $contact_input['isGuest'] ) {
            return null;
        }
        $customer_id = $contact_input['values']['customer_id'] ?? null;
        // A visitor has no email, and an empty one would match a customer saved without one.
        if ( ! $customer_id && is_user_logged_in() ) {
            $customer = $this->customers_service->find_one_with_info( [ 'email' => wp_get_current_user()->user_email ] );
            if ( null !== $customer ) {
                $customer_id = $customer->attributes['customer_id'];
            }
        }
        return $customer_id ? (int) $customer_id : null;
    }

    /**
     * Check coupon total and per-user usage limits. Throws exception if exceeded.
     *
     * @param array $pricing
     * @param array $booking_input
     * @throws \Exception If the coupon usage limit is exceeded.
     */
    /**
     * The email uses are counted by: that of the record the booking is saved under. A logged-in
     * customer's posted email is not it, so it would reset their count.
     *
     * @param array $booking_input
     */
    private function coupon_user_email( $booking_input ): ?string {
        $contact = $booking_input['contactInput'] ?? null;
        if ( ! is_array( $contact ) ) {
            return null;
        }
        if ( true !== ( $contact['isGuest'] ?? null ) && is_user_logged_in() ) {
            // The booking is saved under the posted record (ownership is checked), else under the account's email.
            $customer_id = $contact['values']['customer_id'] ?? null;
            $customer    = is_numeric( $customer_id ) ? $this->customers_service->find_by_id_with_info( (int) $customer_id ) : null;
            return $customer ? (string) $customer->email : wp_get_current_user()->user_email;
        }
        $email = $contact['values']['email'] ?? null;
        return is_string( $email ) && '' !== $email ? $email : null;
    }

    /**
     * @param array       $pricing
     * @param string|null $user_email
     * @param int         $in_request Bookings in this request that carry the coupon.
     * @throws InvalidArgumentException When the coupon has no uses left for this request.
     */
    private function require_coupon_usage_left( $pricing, $user_email, int $in_request ) {
        if ( CouponLimits::over_total( $pricing, $in_request ) ) {
            throw new InvalidArgumentException(
                sprintf(
                    // translators: %s is the coupon code
                    __( 'Coupon "%s" has reached its total usage limit.', 'bookster-discounts-fees' ),
                    $pricing['coupon_code']
                )
            );
        }

        if ( null === $user_email || ! isset( $pricing['limit'] ) || 'unlimited' === $pricing['limit'] ) {
            return;
        }
        $used = $this->discounts_fees_service->get_coupon_usage_by_user( [ $pricing['coupon_code'] ], $user_email )[ $pricing['coupon_code'] ] ?? 0;
        if ( CouponLimits::over_user_limit( $pricing, (int) $used, $in_request ) ) {
            throw new InvalidArgumentException(
                sprintf(
                    // translators: %s is the coupon code
                    __( 'You have reached the usage limit for coupon "%s".', 'bookster-discounts-fees' ),
                    $pricing['coupon_code']
                )
            );
        }
    }
}
