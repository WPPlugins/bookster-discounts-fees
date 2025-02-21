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
    }

    /**
     * @param Details $blueprint
     * @param array   $booking_input
     * @return Details
     */
    public function add_booking_discounts_fees( $blueprint, $booking_input ) {
        $pricing_settings = $this->discounts_fees_service->get_settings();
        $pricings         = [];
        foreach ( $pricing_settings['pricing'] as $pricing ) {
            if ( $pricing['enabled'] && $this->available_conditions( $pricing['conditions'], $booking_input ) ) {
                $pricings[] = $pricing;
            }
        }

        if ( empty( $pricings ) ) {
            return $blueprint;
        }

        $blueprint->adjustment->items = array_map(
            function( array $pricing ) {
                return new AdjustmentItem(
                    RandomUtils::gen_unique_id(),
                    $pricing['name'],
                    new Formula( $pricing['formula'], $pricing['operand'] ),
                    Decimal::zero()
                );
            },
            $pricings
        );

        return $blueprint;
    }

    private function available_conditions( $conditions, $booking_input ) {
        if ( count( $conditions ) === 0 ) {
            return true;
        }
        $datetime_start     = $booking_input['apptInput']['datetime_start'];
        $php_datetime_start = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $datetime_start, wp_timezone() );

        if ( false === $php_datetime_start ) {
            throw new \InvalidArgumentException( __( 'Sorry. Invalid datetime format!', 'bookster-discounts-fees' ) );
        }
        $available = true;
        foreach ( $conditions as $condition ) {
            switch ( $condition['formula'] ) {
                case 'date':
                    $available = $this->check_book_date( $condition, $php_datetime_start );
                    break;
                case 'time':
                    $available = $this->check_book_time( $condition, $php_datetime_start );
                    break;
                case 'weekdays':
                    $available = $this->check_weekdays( $condition, $php_datetime_start );
                    break;
                case 'services':
                    $available = $this->check_services( $condition, $booking_input['apptInput']['service_id'] );
                    break;
                case 'agents':
                    $available = $this->check_agents( $condition, $booking_input['apptInput']['agent_ids'] );
                    break;
                case 'customers':
                    $available = $this->check_customers( $condition, $booking_input['contactInput'] );
                    break;
                default:
                    break;
            }//end switch
            if ( ! $available ) {
                break;
            }
        }//end foreach
        return $available;
    }

    private function check_book_date( $condition, $book_date ) {
        $start_date = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $condition['operand'][0], wp_timezone() );
        $end_date   = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $condition['operand'][1], wp_timezone() );
        if ( false === $start_date || false === $end_date ) {
            return false;
        }
        return $book_date >= $start_date && $book_date <= $end_date;
    }

    private function check_book_time( $condition, $php_datetime_start ) {
        $hour          = $php_datetime_start->format( 'H' );
        $min           = $php_datetime_start->format( 'i' );
        $abs_min_start = (int) $hour * 60 + (int) $min;
        return $abs_min_start >= $condition['operand'][0] && $abs_min_start <= $condition['operand'][1];
    }

    private function check_weekdays( $condition, $php_datetime_start ) {
        $day_of_week = $php_datetime_start->format( 'w' );
        return in_array( (int) $day_of_week, $condition['operand'], true );
    }

    private function check_services( $condition, $service_id ) {
        return in_array( $service_id, $condition['operand'], true );
    }

    private function check_agents( $condition, $agent_ids ) {
        $exist = false;
        foreach ( $agent_ids as $agent_id ) {
            if ( in_array( $agent_id, $condition['operand'], true ) ) {
                $exist = true;
                break;
            }
        }
        return $exist;
    }

    private function check_customers( $condition, $contact_input ) {
        if ( true === $contact_input['isNewCustomer'] ) {
            return false;
        }
        $customer_id = $contact_input['values']['customer_id'];
        if ( null === $customer_id ) {
            $current_user = wp_get_current_user();
            $customer     = $this->customers_service->find_one_with_info( [ 'email' => $current_user->user_email ] );
            if ( null !== $customer ) {
                $customer_id = $customer->attributes['customer_id'];
            }
        }
        if ( null !== $customer_id ) {
            return in_array( $customer_id, $condition['operand'], true );
        }
        return false;
    }
}
