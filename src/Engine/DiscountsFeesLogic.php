<?php
namespace Bookster_Discounts_Fees\Engine;

use Bookster_Discounts_Fees\Features\Utils\SingletonTrait;
use Bookster\Features\Utils\Decimal;
use Bookster\Features\Booking\Details;
use Bookster\Features\Booking\Details\AdjustmentItem;
use Bookster\Features\Booking\Details\Formula;
use Bookster\Features\Utils\RandomUtils;
use Bookster_Discounts_Fees\Services\DiscountsFeesService;
use Bookster\Services\CustomersService;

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

    protected function __construct() {
        $this->discounts_fees_service = DiscountsFeesService::get_instance();
        $this->customers_service      = CustomersService::get_instance();
        add_filter( 'bookster_make_booking_details', [ $this, 'add_booking_discounts_fees' ], 10, 2 );
        add_filter( 'bookster_booking_payload_allowed_keys', [ $this, 'add_payload_allowed_keys_coupons' ], 10, 1 );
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
                        $this->check_coupon_usage_limits( $pricing, $booking_input );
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

        if ( ! empty( $conditions['date'] ) && ! $this->check_book_date( $conditions['date'], $php_datetime_start ) ) {
            return false;
        }
        if ( ! empty( $conditions['time'] ) && ! $this->check_book_time( $conditions['time'], $php_datetime_start ) ) {
            return false;
        }
        if ( ! empty( $conditions['weekdays'] ) && ! $this->check_weekdays( $conditions['weekdays'], $php_datetime_start ) ) {
            return false;
        }
        if ( ! empty( $conditions['services'] ) && ! $this->check_services( $conditions['services'], $booking_input['apptInput']['service_id'] ) ) {
            return false;
        }
        if ( ! empty( $conditions['agents'] ) && ! $this->check_agents( $conditions['agents'], $booking_input['apptInput']['agent_ids'] ) ) {
            return false;
        }
        if ( ! empty( $conditions['customers'] ) && ! $this->check_customers( $conditions['customers'], $booking_input['contactInput'] ) ) {
            return false;
        }

        return true;
    }

    private function check_book_date( $condition, $book_date ) {
        if ( empty( $condition[0] ) || empty( $condition[1] ) ) {
            return true;
        }

        $start_date = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $condition[0], wp_timezone() );
        $end_date   = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $condition[1], wp_timezone() );
        if ( false === $start_date || false === $end_date ) {
            return false;
        }

        return $book_date >= $start_date && $book_date <= $end_date;
    }


    private function check_book_time( $condition, $php_datetime_start ) {
        if ( empty( $condition['start'] ) || empty( $condition['end'] ) ) {
            return true;
        }

        $hour          = $php_datetime_start->format( 'H' );
        $min           = $php_datetime_start->format( 'i' );
        $abs_min_start = (int) $hour * 60 + (int) $min;
        return $abs_min_start >= $condition['start']['absMinute'] && $abs_min_start <= $condition['end']['absMinute'];
    }

    private function check_weekdays( $condition, $php_datetime_start ) {
        if ( count( $condition ) === 0 ) {
            return true;
        }

        $day_of_week = $php_datetime_start->format( 'w' );
        return in_array( (int) $day_of_week, $condition, true );
    }


    private function check_services( $condition, $service_id ) {
        if ( count( $condition ) === 0 ) {
            return true;
        }

        return in_array( $service_id, $condition, true );
    }

    private function check_agents( $condition, $agent_ids ) {
        if ( count( $condition ) === 0 ) {
            return true;
        }

        $exist = false;
        foreach ( $agent_ids as $agent_id ) {
            if ( in_array( $agent_id, $condition, true ) ) {
                $exist = true;
                break;
            }
        }
        return $exist;
    }


    private function check_customers( $condition, $contact_input ) {
        if ( count( $condition ) === 0 ) {
            return true;
        }

        if ( true === $contact_input['isGuest'] ) {
            return false;
        }
        $customer_id = $contact_input['values']['customer_id'];
        if ( ! $customer_id ) {
            $current_user = wp_get_current_user();
            $customer     = $this->customers_service->find_one_with_info( [ 'email' => $current_user->user_email ] );
            if ( null !== $customer ) {
                $customer_id = $customer->attributes['customer_id'];
            }
        }

        return in_array( $customer_id, $condition, true );
    }

    /**
     * Check coupon total and per-user usage limits. Throws exception if exceeded.
     *
     * @param array $pricing
     * @param array $booking_input
     * @throws \Exception If the coupon usage limit is exceeded.
     */
    private function check_coupon_usage_limits( $pricing, $booking_input ) {
        // Check total usage limit
        if (
            isset( $pricing['total'] ) &&
            'unlimited' !== $pricing['total'] &&
            isset( $pricing['usage_count'] ) &&
            $pricing['total'] <= $pricing['usage_count']
        ) {
            throw new \Exception(
                sprintf(
                    // translators: %s is the coupon code
                    __( 'Coupon "%s" has reached its total usage limit.', 'bookster-discounts-fees' ),
                    $pricing['coupon_code']
                ),
                400
            );
        }

        // Check per-user usage limit
        $user_email = $booking_input['contactInput']['values']['email'] ?? null;
        if (
            $user_email &&
            isset( $pricing['limit'] ) &&
            'unlimited' !== $pricing['limit']
        ) {
            $user_usage_counts = $this->discounts_fees_service->get_coupon_usage_by_user( [ $pricing['coupon_code'] ], $user_email );
            $user_usage        = $user_usage_counts[ $pricing['coupon_code'] ] ?? 0;
            if ( $pricing['limit'] <= $user_usage ) {
                throw new \Exception(
                    sprintf(
                        // translators: %s is the coupon code
                        __( 'You have reached the usage limit for coupon "%s".', 'bookster-discounts-fees' ),
                        $pricing['coupon_code']
                    )
                );
            }
        }
    }
}
