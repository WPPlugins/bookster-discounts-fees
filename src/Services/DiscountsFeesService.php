<?php
namespace Bookster_Discounts_Fees\Services;

use Bookster\Services\BaseService;
use Bookster_Discounts_Fees\Features\Utils\SingletonTrait;
use Bookster_Discounts_Fees\Features\PublicCoupons;
use Bookster\Features\Utils\RandomUtils;
use Bookster\Models\BookingMetaModel;
use Bookster\Services\CustomersService;

/**
 * DiscountsFeesService
 *
 * @method static DiscountsFeesService get_instance()
 */
class DiscountsFeesService extends BaseService {
    use SingletonTrait;

    /**
     * @var CustomersService
     */
    private $customers_service;

    public const SETTINGS_DISCOUNTS_FEES_OPTION = 'bookster_discounts_fees_settings_v2_1';

    public function __construct() {
        $this->customers_service = CustomersService::get_instance();
    }

    public function patch_settings( array $settings ) {
        $current = $this->get_settings();
        return update_option( self::SETTINGS_DISCOUNTS_FEES_OPTION, array_merge( $current, $settings ) );
    }

    public function get_settings() {
        $settings = get_option(
            self::SETTINGS_DISCOUNTS_FEES_OPTION,
            []
        );

        return array_merge(
            [
                'pricing'      => [],
                'show_coupons' => false,
            ],
            $settings
        );
    }

    /**
     * The Addons page's count: enabled coupons.
     *
     * @param array $coupons The settings' `pricing` list.
     * @return array{count: int, text: string}
     */
    public static function usage( array $coupons ): array {
        $coupons = array_filter( $coupons, 'is_array' );
        $count   = count( array_filter( $coupons, static fn( $coupon ) => ! empty( $coupon['enabled'] ) ) );
        if ( ! $count ) {
            $text = $coupons ? __( 'No active coupon', 'bookster-discounts-fees' ) : __( 'No coupon yet', 'bookster-discounts-fees' );
        } else {
            /* translators: %d: number of coupons */
            $text = sprintf( _n( '%d coupon', '%d coupons', $count, 'bookster-discounts-fees' ), $count );
        }
        return [
            'count' => $count,
            'text'  => $text,
        ];
    }

    /** @return array{pricing: array[], show_coupons: bool} See `PublicCoupons::settings`. */
    public function public_settings(): array {
        return PublicCoupons::settings( $this->get_settings() );
    }

    /**
     * The enabled coupon with this code, or null.
     *
     * @param string $code
     * @param bool   $ignore_case Staff type codes in any case, as the admin form always allowed.
     */
    public function find_enabled_by_code( string $code, bool $ignore_case = false ): ?array {
        foreach ( (array) $this->get_settings()['pricing'] as $pricing ) {
            if ( ! is_array( $pricing ) || empty( $pricing['enabled'] ) || ! is_string( $pricing['coupon_code'] ?? null ) ) {
                continue;
            }
            $same = $ignore_case ? 0 === strcasecmp( $pricing['coupon_code'], $code ) : $pricing['coupon_code'] === $code;
            if ( $same ) {
                return $pricing;
            }
        }
        return null;
    }

    /**
     * Increment usage count for a specific coupon code
     *
     * @param string $coupon_code
     * @return bool
     */
    public function increment_coupon_usage( $coupon_code ) {
        $settings = $this->get_settings();
        $updated  = false;

        foreach ( $settings['pricing'] as &$pricing ) {
            if ( $pricing['coupon_code'] === $coupon_code ) {
                $pricing['usage_count'] = ( $pricing['usage_count'] ?? 0 ) + 1;
                $updated                = true;
                break;
            }
        }

        if ( $updated ) {
            return $this->patch_settings( $settings );
        }

        return false;
    }

    /**
     * Decrement usage count for a specific coupon code
     *
     * @param string $coupon_code
     * @return bool
     */
    public function decrement_coupon_usage( $coupon_code ) {
        $settings = $this->get_settings();
        $updated  = false;

        foreach ( $settings['pricing'] as &$pricing ) {
            if ( $pricing['coupon_code'] === $coupon_code ) {
                $current_count          = $pricing['usage_count'] ?? 0;
                $pricing['usage_count'] = max( 0, $current_count - 1 );
                $updated                = true;
                break;
            }
        }

        if ( $updated ) {
            return $this->patch_settings( $settings );
        }

        return false;
    }

    public function find_by_id( string $pricing_id ) {
        $pricings = $this->get_settings();
        $found    = null;
        foreach ( $pricings['pricing'] as $p ) {
            if ( $p['pricing_id'] === $pricing_id ) {
                $found = $p;
                break;
            }
        }
        if ( empty( $found ) ) {
            return false;
        }
        return $found;
    }

    public function insert( array $attributes ) {
        $pricings                  = $this->get_settings();
        $pricing_id                = RandomUtils::gen_unique_id();
        $attributes['pricing_id']  = $pricing_id;
        $attributes['usage_count'] = 0;
        array_push( $pricings['pricing'], $attributes );
        $success = $this->patch_settings( $pricings );
        if ( false === $success ) {
            throw new \Exception( 'Error Adding Discount' );
        }
    }

    public function update( string $pricing_id, array $data ) {
        unset( $data['pricing_id'] );
        unset( $data['usage_count'] );

        $pricings = $this->get_settings();
        foreach ( $pricings['pricing'] as $key => $pricing ) {
            if ( $pricing['pricing_id'] === $pricing_id ) {
                $updated_pricing             = array_merge( $pricing, $data );
                $pricings['pricing'][ $key ] = $updated_pricing;
            }
        }
        $success = $this->patch_settings( $pricings );
        if ( false === $success ) {
            throw new \Exception( 'Error Saving Discount' );
        }
    }

    public function delete( string $pricing_id ) {
        $pricings = $this->get_settings();
        foreach ( $pricings['pricing'] as $key => $pricing ) {
            if ( $pricing['pricing_id'] === $pricing_id ) {
                unset( $pricings['pricing'][ $key ] );
            }
        }

        // reindex the array
        $pricings['pricing'] = array_values( $pricings['pricing'] );

        $success = $this->patch_settings( $pricings );
        if ( false === $success ) {
            throw new \Exception( 'Error Deleting Discount' );
        }
    }

    /**
     * Get coupon usage counts for a specific user email
     *
     * @param array  $coupon_codes
     * @param string $user_email
     * @return array
     */
    public function get_coupon_usage_by_user( array $coupon_codes, string $user_email ) {
        global $wpdb;

        $customer = $this->customers_service->find_one_with_info( [ 'email' => $user_email ] );

        if ( ! $customer ) {
            return array_fill_keys( $coupon_codes, 0 );
        }

        $customer_id = $customer->customer_id;
        $meta_keys   = array_map(
            function( $coupon_code ) {
                return 'coupon_' . $coupon_code;
            },
            $coupon_codes
        );

        if ( empty( $meta_keys ) ) {
            return [];
        }

        $placeholders = implode( ',', array_fill( 0, count( $meta_keys ), '%s' ) );
        $query        = '
            SELECT meta_key, COUNT(*) as count
            FROM ' . BookingMetaModel::get_tablename() . "
            WHERE customer_id = %d AND meta_key IN ($placeholders)
            GROUP BY meta_key
        ";

        $query_args = array_merge( [ $customer_id ], $meta_keys );

        $prepared_query = call_user_func_array( [ $wpdb, 'prepare' ], array_merge( [ $query ], $query_args ) );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $results = $wpdb->get_results( $prepared_query, ARRAY_A );

        $counts_by_meta_key = [];
        foreach ( $results as $row ) {
            $counts_by_meta_key[ $row['meta_key'] ] = (int) $row['count'];
        }

        $usage_counts = [];
        foreach ( $coupon_codes as $coupon_code ) {
            $meta_key                     = 'coupon_' . $coupon_code;
            $usage_counts[ $coupon_code ] = $counts_by_meta_key[ $meta_key ] ?? 0;
        }

        return $usage_counts;
    }

    /**
     * @return array<int, array{code: string, formula: string, operand: float, pricing_id: string, allow_multiple: bool}>
     */
    public function get_coupons_for_mobile() {
        $settings = $this->get_settings();
        $coupons  = [];
        foreach ( $settings['pricing'] ?? [] as $item ) {
            if ( ! is_array( $item ) || empty( $item['enabled'] ) ) {
                continue;
            }
            $code    = $item['coupon_code'] ?? null;
            $formula = $item['formula'] ?? null;
            if ( ! is_string( $code ) || '' === $code ) {
                continue;
            }

            if ( ! in_array( $formula, [ 'fixed', 'rate' ], true ) ) {
                continue;
            }

            if ( ! is_numeric( $item['operand'] ?? null ) ) {
                continue;
            }

            $coupons[] = [
                'code'           => $code,
                'formula'        => $formula,
                'operand'        => (float) $item['operand'],
                'pricing_id'     => (string) ( $item['pricing_id'] ?? '' ),
                'allow_multiple' => ! empty( $item['allow_multiple'] ),
            ];
        }//end foreach
        return $coupons;
    }
}
