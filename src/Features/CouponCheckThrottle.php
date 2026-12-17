<?php
namespace Bookster_Discounts_Fees\Features;

use Bookster\Features\Checkout\SessionThrottle;

/**
 * Typed coupon checks per visitor IP, on the checkout's counter. A customer types one or two codes;
 * with no limit a script could guess short codes.
 */
class CouponCheckThrottle {

    public const OPTION_PREFIX = 'bookster_coupon_checks_';

    /**
     * @return \WP_Error|null A 429 `too_many_coupon_checks` over the limit.
     */
    public static function count_check(): ?\WP_Error {
        // A core older than the public counter: no limit rather than a fatal error.
        if ( ! is_callable( [ SessionThrottle::class, 'count' ] ) ) {
            return null;
        }
        /**
         * @param array{max_checks: int, live_time: int} $limits 0 checks turns the limit off.
         */
        $limits = (array) apply_filters(
            'bookster_coupon_check_rate_limit',
            [
                'max_checks' => 30,
                'live_time'  => 10 * MINUTE_IN_SECONDS,
            ]
        );
        return SessionThrottle::count(
            self::OPTION_PREFIX,
            (int) ( $limits['max_checks'] ?? 30 ),
            (int) ( $limits['live_time'] ?? 10 * MINUTE_IN_SECONDS ),
            new \WP_Error(
                'too_many_coupon_checks',
                __( 'Too many coupon checks. Please wait a few minutes and try again.', 'bookster-discounts-fees' ),
                [ 'status' => 429 ]
            )
        );
    }

    /**
     * @param string[] $prefixes
     * @return string[]
     */
    public static function add_option_prefix( $prefixes ) {
        $prefixes   = (array) $prefixes;
        $prefixes[] = self::OPTION_PREFIX;
        return $prefixes;
    }
}
