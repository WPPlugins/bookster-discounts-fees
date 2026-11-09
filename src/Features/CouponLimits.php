<?php
namespace Bookster_Discounts_Fees\Features;

/**
 * Coupon usage limits over a whole request. A series or a bundle prices every booking before
 * any is saved, and each saved booking that carries a coupon counts as one use.
 */
class CouponLimits {

    /**
     * Coupon codes applied in booking details: adjustment items with `meta.code` `coupon`, titled by code.
     *
     * @param mixed $booking_details
     * @return string[]
     */
    public static function codes( $booking_details ): array {
        $items = is_array( $booking_details ) && isset( $booking_details['adjustment']['items'] ) && is_array( $booking_details['adjustment']['items'] )
            ? $booking_details['adjustment']['items']
            : [];

        $codes = [];
        foreach ( $items as $item ) {
            if ( isset( $item['meta']['code'], $item['title'] ) && 'coupon' === $item['meta']['code'] ) {
                $codes[] = $item['title'];
            }
        }
        return $codes;
    }

    /**
     * @param array $details_list Booking details of every booking in the request.
     * @return array<string, int> Code => bookings carrying it.
     */
    public static function count_codes( array $details_list ): array {
        $counts = [];
        foreach ( $details_list as $details ) {
            foreach ( array_unique( self::codes( $details ) ) as $code ) {
                $counts[ $code ] = ( $counts[ $code ] ?? 0 ) + 1;
            }
        }
        return $counts;
    }

    /**
     * @param array $pricing    A coupon from the pricing settings.
     * @param int   $in_request Uses this request adds.
     */
    public static function over_total( array $pricing, int $in_request ): bool {
        if ( ! isset( $pricing['total'] ) || 'unlimited' === $pricing['total'] ) {
            return false;
        }
        return (int) ( $pricing['usage_count'] ?? 0 ) + $in_request > (int) $pricing['total'];
    }

    /**
     * @param array $pricing
     * @param int   $used       The customer's uses so far.
     * @param int   $in_request
     */
    public static function over_user_limit( array $pricing, int $used, int $in_request ): bool {
        if ( ! isset( $pricing['limit'] ) || 'unlimited' === $pricing['limit'] ) {
            return false;
        }
        return $used + $in_request > (int) $pricing['limit'];
    }
}
