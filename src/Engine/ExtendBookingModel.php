<?php
namespace Bookster_Discounts_Fees\Engine;

use Bookster\Models\BookingModel;
use Bookster\Models\BookingMetaModel;
use Bookster\Services\BookingMetasService;
use Bookster_Discounts_Fees\Features\Utils\SingletonTrait;
use Bookster\Services\BookingsService;
use Bookster_Discounts_Fees\Services\DiscountsFeesService;
use Bookster\Features\Booking\Details;

/**
 * Extend the Booking model
 */
class ExtendBookingModel {
    use SingletonTrait;

    /** @var BookingsService */
    private $bookings_service;

    /** @var BookingMetasService */
    private $booking_metas_service;

    /** @var DiscountsFeesService */
    private $discounts_fees_service;

    protected function __construct() {
        $this->booking_metas_service  = BookingMetasService::get_instance();
        $this->bookings_service       = BookingsService::get_instance();
        $this->discounts_fees_service = DiscountsFeesService::get_instance();

        add_action( 'bookster_data_model_' . BookingModel::TABLE . '_inserted', [ $this, 'update_coupon_after_booking_inserted' ], 10, 1 );
        add_action( 'bookster_data_model_' . BookingModel::TABLE . '_updated', [ $this, 'update_coupon_after_booking_updated' ], 10, 1 );
    }

    public function update_coupon_after_booking_inserted( $booking ) {
        $this->update_coupon_after_booking_updated( $booking );
    }

    public function update_coupon_after_booking_updated( $booking ) {
        $details = Details::from_json( $booking->booking_details );

        $old_coupons = $this->get_existing_coupons( $booking->appointment_id, $booking->customer_id );

        $new_coupons        = [];
        $booking_meta_input = [];

        if ( ! empty( $details->adjustment->items ) ) {
            foreach ( $details->adjustment->items as $item ) {
                if ( 'coupon' === $item->meta['code'] ) {
                    $title                                 = $item->title;
                    $new_coupons[]                         = $title;
                    $booking_meta_input[ "coupon_$title" ] = true;
                }
            }
        }

        $this->delete_all_coupon_metas( $booking->appointment_id, $booking->customer_id );

        if ( ! empty( $booking_meta_input ) ) {
            $this->booking_metas_service->upsert_multiple( $booking->appointment_id, $booking->customer_id, $booking_meta_input );
        }

        $this->update_coupon_usage_counts( $old_coupons, $new_coupons );
    }

    /**
     * Get existing coupons from booking meta
     *
     * @param int $appointment_id
     * @param int $customer_id
     * @return array
     */
    private function get_existing_coupons( $appointment_id, $customer_id ) {
        global $wpdb;
        $table        = BookingMetaModel::get_tablename();
        $like_pattern = $wpdb->esc_like( 'coupon_' ) . '%';

        $sql = $wpdb->prepare(
            "SELECT meta_key 
            FROM $table 
            WHERE appointment_id = %d 
            AND customer_id = %d 
            AND meta_key LIKE %s",
            $appointment_id,
            $customer_id,
            $like_pattern
        );

        $results = $wpdb->get_col( $sql );

        // Extract coupon codes from meta keys
        $coupons = [];
        foreach ( $results as $meta_key ) {
            $coupon_code = str_replace( 'coupon_', '', $meta_key );
            $coupons[]   = $coupon_code;
        }

        return $coupons;
    }

    /**
     * Update coupon usage counts based on old and new coupon lists
     *
     * @param array $old_coupons
     * @param array $new_coupons
     */
    private function update_coupon_usage_counts( $old_coupons, $new_coupons ) {
        $removed_coupons = array_diff( $old_coupons, $new_coupons );
        foreach ( $removed_coupons as $coupon_code ) {
            $this->discounts_fees_service->decrement_coupon_usage( $coupon_code );
        }

        $added_coupons = array_diff( $new_coupons, $old_coupons );
        foreach ( $added_coupons as $coupon_code ) {
            $this->discounts_fees_service->increment_coupon_usage( $coupon_code );
        }
    }

    private function delete_all_coupon_metas( $appointment_id, $customer_id ): bool {
        global $wpdb;
        $table        = BookingMetaModel::get_tablename();
        $like_pattern = $wpdb->esc_like( 'coupon_' ) . '%';

        $sql = $wpdb->prepare(
            "DELETE FROM $table
            WHERE appointment_id = %d
            AND customer_id = %d
            AND meta_key LIKE %s",
            $appointment_id,
            $customer_id,
            $like_pattern
        );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return $wpdb->query( $sql );
    }
}
