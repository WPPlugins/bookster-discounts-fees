<?php
namespace Bookster_Discounts_Fees\Features;

/**
 * What every public page carries: the coupons the booking form may list, only with "show coupons" on.
 * A coupon limited to some customers is left out, since listing it shows its code to everyone; its
 * customer types the code and `discounts-fees/coupons/check` accepts it. One past its total is left
 * out too, as the server would refuse it.
 */
class PublicCoupons {

    /**
     * @param array $settings The stored settings: `pricing` and `show_coupons`.
     * @return array{pricing: array[], show_coupons: bool}
     */
    public static function settings( array $settings ): array {
        $show    = ! empty( $settings['show_coupons'] );
        $coupons = [];
        if ( $show ) {
            foreach ( (array) ( $settings['pricing'] ?? [] ) as $pricing ) {
                if ( ! is_array( $pricing ) || empty( $pricing['enabled'] ) || ! empty( $pricing['conditions']['customers'] ) ) {
                    continue;
                }
                if ( CouponLimits::over_total( $pricing, 1 ) ) {
                    continue;
                }
                $coupons[] = self::coupon( $pricing );
            }
        }
        $has_coupons = (bool) array_filter(
            (array) ( $settings['pricing'] ?? [] ),
            function ( $pricing ) {
                return is_array( $pricing ) && ! empty( $pricing['enabled'] );
            }
        );
        return [
            'pricing'      => $coupons,
            'show_coupons' => $show,
            // The form hides its code input when no code could apply.
            'has_coupons'  => $has_coupons,
        ];
    }

    /**
     * A coupon as the booking form reads it: no customers, total or usage count.
     *
     * @param array $pricing A coupon from the settings.
     */
    public static function coupon( array $pricing ): array {
        $conditions = is_array( $pricing['conditions'] ?? null ) ? $pricing['conditions'] : [];
        unset( $conditions['customers'] );
        return [
            'pricing_id'     => (string) ( $pricing['pricing_id'] ?? '' ),
            'name'           => (string) ( $pricing['name'] ?? '' ),
            'coupon_code'    => (string) ( $pricing['coupon_code'] ?? '' ),
            'formula'        => $pricing['formula'] ?? 'fixed',
            'operand'        => $pricing['operand'] ?? 0,
            'allow_multiple' => ! empty( $pricing['allow_multiple'] ),
            'limit'          => $pricing['limit'] ?? 'unlimited',
            'conditions'     => $conditions,
        ];
    }
}
