<?php
namespace Bookster_Discounts_Fees\Features;

/**
 * Whether a booking meets a coupon's conditions. Mirrors `apps/discounts-fees/src/common/checkCondition.helper.ts`.
 * No WP calls: the caller passes the start in the site's timezone, whether the service books whole
 * days, and the customer (null for a guest or no customer record).
 */
class CouponConditions {

    /**
     * @param array              $conditions  `date`, `time`, `weekdays`, `services`, `agents`, `customers`; an empty one matches.
     * @param \DateTimeImmutable $start       The booking's start.
     * @param bool               $is_day      A day service: a time window never matches it.
     * @param int                $service_id
     * @param int[]              $agent_ids
     * @param int|null           $customer_id
     */
    public static function available_conditions( array $conditions, \DateTimeImmutable $start, bool $is_day, int $service_id, array $agent_ids, ?int $customer_id ): bool {
        if ( ! empty( $conditions['date'] ) && ! self::book_date( $conditions['date'], $start ) ) {
            return false;
        }
        if ( ! empty( $conditions['time'] ) && ! self::book_time( $conditions['time'], $start, $is_day ) ) {
            return false;
        }
        if ( ! empty( $conditions['weekdays'] ) && ! in_array( (int) $start->format( 'w' ), $conditions['weekdays'], true ) ) {
            return false;
        }
        if ( ! empty( $conditions['services'] ) && ! in_array( $service_id, $conditions['services'], true ) ) {
            return false;
        }
        if ( ! empty( $conditions['agents'] ) && ! array_filter( $agent_ids, fn( $id ) => in_array( $id, $conditions['agents'], true ) ) ) {
            return false;
        }
        if ( ! empty( $conditions['customers'] ) && ( null === $customer_id || ! in_array( $customer_id, $conditions['customers'], true ) ) ) {
            return false;
        }
        return true;
    }

    private static function book_date( array $condition, \DateTimeImmutable $start ): bool {
        if ( empty( $condition[0] ) || empty( $condition[1] ) ) {
            return true;
        }
        $from = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $condition[0], $start->getTimezone() );
        $to   = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $condition[1], $start->getTimezone() );
        if ( false === $from || false === $to ) {
            return false;
        }
        return $start >= $from && $start <= $to;
    }

    private static function book_time( array $condition, \DateTimeImmutable $start, bool $is_day ): bool {
        if ( empty( $condition['start'] ) || empty( $condition['end'] ) ) {
            return true;
        }
        if ( $is_day ) {
            return false;
        }
        $minute = (int) $start->format( 'H' ) * 60 + (int) $start->format( 'i' );
        return $minute >= $condition['start']['absMinute'] && $minute <= $condition['end']['absMinute'];
    }
}
