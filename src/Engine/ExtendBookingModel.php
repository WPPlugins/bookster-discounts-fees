<?php
namespace Bookster_Discounts_Fees\Engine;

use Bookster\Models\BookingModel;
use Bookster\Models\BookingMetaModel;
use Bookster\Services\BookingMetasService;
use Bookster_Discounts_Fees\Features\Utils\SingletonTrait;
use Bookster\Services\BookingsService;
use Bookster_Discounts_Fees\Services\DiscountsFeesService;
use Bookster_Discounts_Fees\Features\CouponLimits;

/**
 * Extend the Booking model
 */
class ExtendBookingModel {
    use SingletonTrait;

    /**
     * This booking's metas: by booking_id, or customer rows saved without one on (appointment_id, customer_id).
     * Guests share customer_id 0 within an appointment, so only booking_id tells them apart.
     */
    private const OWN_METAS = '( booking_id = %d OR ( booking_id IS NULL AND customer_id <> 0 AND appointment_id = %d AND customer_id = %d ) )';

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
        $old_coupons = $this->get_existing_coupons( $booking );

        $new_coupons        = [];
        $booking_meta_input = [];
        foreach ( $this->get_coupon_codes( $booking->booking_details ) as $title ) {
            $new_coupons[]                         = $title;
            $booking_meta_input[ "coupon_$title" ] = true;
        }

        $this->delete_all_coupon_metas( $booking );

        if ( ! empty( $booking_meta_input ) ) {
            $this->booking_metas_service->upsert_multiple_by_booking_id( $booking->booking_id, $booking->appointment_id, $booking->customer_id, $booking_meta_input );
        }

        $this->update_coupon_usage_counts( $old_coupons, $new_coupons );
    }

    /**
     * Coupon codes in stored booking details. Reads the raw array: rows written outside the
     * booking form may hold empty or partial details.
     *
     * @param mixed $booking_details
     * @return string[]
     */
    private function get_coupon_codes( $booking_details ) {
        return CouponLimits::codes( $booking_details );
    }

    /**
     * Get existing coupons from booking meta
     *
     * @param BookingModel $booking
     * @return array
     */
    private function get_existing_coupons( $booking ) {
        global $wpdb;
        $table        = BookingMetaModel::get_tablename();
        $like_pattern = $wpdb->esc_like( 'coupon_' ) . '%';

        $sql = $wpdb->prepare(
            "SELECT meta_key
            FROM $table
            WHERE " . self::OWN_METAS . '
            AND meta_key LIKE %s',
            $booking->booking_id,
            $booking->appointment_id,
            (int) $booking->customer_id,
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

    /**
     * @param BookingModel $booking
     */
    private function delete_all_coupon_metas( $booking ): bool {
        global $wpdb;
        $table        = BookingMetaModel::get_tablename();
        $like_pattern = $wpdb->esc_like( 'coupon_' ) . '%';

        $sql = $wpdb->prepare(
            "DELETE FROM $table
            WHERE " . self::OWN_METAS . '
            AND meta_key LIKE %s',
            $booking->booking_id,
            $booking->appointment_id,
            (int) $booking->customer_id,
            $like_pattern
        );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return $wpdb->query( $sql );
    }
}
