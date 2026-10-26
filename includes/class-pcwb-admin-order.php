<?php
/**
 * Admin order edit screen: meta box and order actions.
 *
 * @package PurchaseContractWithdrawalButtonForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PCWB_Admin_Order {

    public static function init() {
        add_action( 'add_meta_boxes', [ __CLASS__, 'register_meta_box' ] );
        add_action( 'woocommerce_process_shop_order_meta', [ __CLASS__, 'save_meta_box' ], 10, 2 );
        add_action( 'woocommerce_update_order', [ __CLASS__, 'save_meta_box_hpos' ], 10, 1 );

        add_filter( 'woocommerce_order_actions', [ __CLASS__, 'register_order_actions' ] );
        add_action( 'woocommerce_order_action_pcwb_resolve', [ __CLASS__, 'order_action_resolve' ] );
        add_action( 'woocommerce_order_action_pcwb_submit_on_behalf', [ __CLASS__, 'order_action_submit' ] );
    }

    /**
     * Register the cooling-off meta box. Works for both classic CPT and HPOS screens.
     */
    public static function register_meta_box() {
        $screens = [
            'shop_order',
            'woocommerce_page_wc-orders',
        ];
        if ( class_exists( '\Automattic\WooCommerce\Internal\Admin\Orders\PageController' ) ) {
            $screens[] = wc_get_page_screen_id( 'shop-order' );
        }

        foreach ( array_unique( array_filter( $screens ) ) as $screen ) {
            add_meta_box(
                'pcwb_cooling_off',
                __( 'Withdrawal cooling-off', 'purchase-contract-withdrawal-button-for-woocommerce' ),
                [ __CLASS__, 'render_meta_box' ],
                $screen,
                'side',
                'default'
            );
        }
    }

    /**
     * Render the meta box.
     *
     * @param WP_Post|WC_Order $post_or_order Post (classic) or order (HPOS).
     */
    public static function render_meta_box( $post_or_order ) {
        $order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
        if ( ! $order ) {
            return;
        }

        wp_nonce_field( 'pcwb_meta_box', 'pcwb_meta_box_nonce' );

        $delivered_raw = (string) $order->get_meta( '_pcwb_delivered_at' );
        $delivered_val = '';
        if ( $delivered_raw !== '' ) {
            try {
                $dt = new WC_DateTime( $delivered_raw, wp_timezone() );
                $delivered_val = $dt->format( 'Y-m-d' );
            } catch ( Exception $e ) {
                $delivered_val = '';
            }
        }

        $reference = pcwb_get_period_reference_date( $order );
        $deadline  = $reference ? $reference->getTimestamp() + ( pcwb_get_period_days() * DAY_IN_SECONDS ) : 0;
        $requested = (string) $order->get_meta( '_pcwb_requested_at' );
        $resolved  = (string) $order->get_meta( '_pcwb_resolved_at' );
        $source    = (string) $order->get_meta( '_pcwb_source' );
        ?>
        <p>
            <label for="pcwb_delivered_at"><strong><?php esc_html_e( 'Date of delivery', 'purchase-contract-withdrawal-button-for-woocommerce' ); ?></strong></label>
            <input type="date" id="pcwb_delivered_at" name="pcwb_delivered_at" value="<?php echo esc_attr( $delivered_val ); ?>" class="widefat" />
            <span class="description"><?php esc_html_e( 'Date the customer received the goods. Used as the reference date for the cooling-off period (leave empty to use the order completion date).', 'purchase-contract-withdrawal-button-for-woocommerce' ); ?></span>
        </p>

        <?php if ( $deadline > 0 ) : ?>
            <p>
                <strong><?php esc_html_e( 'Cooling-off ends:', 'purchase-contract-withdrawal-button-for-woocommerce' ); ?></strong><br>
                <?php
                echo esc_html( date_i18n( get_option( 'date_format' ), $deadline ) );
                if ( time() < $deadline ) {
                    $remaining = (int) ceil( ( $deadline - time() ) / DAY_IN_SECONDS );
                    /* translators: %d: number of days remaining */
                    echo ' &middot; <em>' . esc_html( sprintf( _n( '%d day remaining', '%d days remaining', $remaining, 'purchase-contract-withdrawal-button-for-woocommerce' ), $remaining ) ) . '</em>';
                } else {
                    echo ' &middot; <em>' . esc_html__( 'expired', 'purchase-contract-withdrawal-button-for-woocommerce' ) . '</em>';
                }
                ?>
            </p>
        <?php endif; ?>

        <?php if ( $requested !== '' ) : ?>
            <p>
                <strong><?php esc_html_e( 'Withdrawal submitted:', 'purchase-contract-withdrawal-button-for-woocommerce' ); ?></strong><br>
                <?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $requested ) ) ); ?>
                <?php if ( $source !== '' ) : ?>
                    (<?php echo esc_html( self::label_source( $source ) ); ?>)
                <?php endif; ?>
            </p>
            <?php self::render_items( $order ); ?>
            <?php if ( $resolved !== '' ) : ?>
                <p><strong><?php esc_html_e( 'Resolved:', 'purchase-contract-withdrawal-button-for-woocommerce' ); ?></strong> <?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $resolved ) ) ); ?></p>
            <?php else : ?>
                <p><em><?php esc_html_e( 'Use the Order actions box to mark this withdrawal as resolved.', 'purchase-contract-withdrawal-button-for-woocommerce' ); ?></em></p>
            <?php endif; ?>
        <?php endif; ?>
        <?php
    }

    /**
     * Save meta box (classic CPT screen).
     *
     * @param int     $post_id Post ID.
     * @param WP_Post $post    Post object.
     */
    public static function save_meta_box( $post_id, $post = null ) {
        $order = wc_get_order( $post_id );
        if ( $order ) {
            self::persist_meta_box( $order );
        }
    }

    /**
     * Save meta box (HPOS screen). Only persists when our nonce is present.
     *
     * @param int $order_id Order ID.
     */
    public static function save_meta_box_hpos( $order_id ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Gate; nonce validated in persist_meta_box.
        if ( empty( $_POST['pcwb_meta_box_nonce'] ) ) {
            return;
        }
        $order = wc_get_order( $order_id );
        if ( $order ) {
            self::persist_meta_box( $order );
        }
    }

    /**
     * Read POST data and write it to the order.
     */
    private static function persist_meta_box( WC_Order $order ) {
        // Guard against re-entry: $order->save() below fires woocommerce_update_order,
        // which re-enters this method via save_meta_box_hpos() and would otherwise recurse infinitely.
        static $saving = false;
        if ( $saving ) {
            return;
        }

        $nonce = isset( $_POST['pcwb_meta_box_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['pcwb_meta_box_nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, 'pcwb_meta_box' ) ) {
            return;
        }
        if ( ! current_user_can( 'edit_shop_orders' ) && ! current_user_can( 'manage_woocommerce' ) ) {
            return;
        }

        $items = null;
        if ( ! empty( $_POST['pcwb_items_shown'] ) && $order->get_meta( '_pcwb_requested_at' ) ) {
            $items = PCWB_Frontend::items_from_post( $order );
        }

        $raw = isset( $_POST['pcwb_delivered_at'] ) ? sanitize_text_field( wp_unslash( $_POST['pcwb_delivered_at'] ) ) : '';

        $saving = true;
        try {
            if ( null !== $items ) {
                self::update_items( $order, $items );
            }

            if ( $raw === '' ) {
                $order->delete_meta_data( '_pcwb_delivered_at' );
                $order->save();
                return;
            }

            if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ) {
                $order->update_meta_data( '_pcwb_delivered_at', $raw . ' 00:00:00' );
                $order->save();
            }
        } finally {
            $saving = false;
        }
    }

    /**
     * Editable list of withdrawn products inside the meta box.
     *
     * @param WC_Order $order Order.
     */
    private static function render_items( WC_Order $order ) {
        $stored = $order->get_meta( '_pcwb_items' );
        $stored = is_array( $stored ) ? $stored : [];
        ?>
        <div class="pcwb-admin-items">
            <strong><?php esc_html_e( 'Withdrawn products:', 'purchase-contract-withdrawal-button-for-woocommerce' ); ?></strong>
            <input type="hidden" name="pcwb_items_shown" value="1">
            <?php foreach ( $order->get_items() as $item_id => $item ) : ?>
                <?php
                $max = pcwb_get_item_max_qty( $order, $item );
                if ( $max < 1 ) {
                    continue;
                }
                $qty = empty( $stored ) ? $max : (int) ( $stored[ $item_id ] ?? 0 );
                ?>
                <p style="margin:6px 0;">
                    <label>
                        <input type="checkbox" name="pcwb_items[<?php echo esc_attr( $item_id ); ?>]" value="1" <?php checked( $qty > 0 ); ?>>
                        <?php echo esc_html( $item->get_name() ); ?>
                    </label>
                    <?php if ( $max > 1 ) : ?>
                        <br>
                        <input type="number" name="pcwb_qty[<?php echo esc_attr( $item_id ); ?>]" value="<?php echo esc_attr( max( 1, $qty ) ); ?>" min="1" max="<?php echo esc_attr( $max ); ?>" step="1" style="width:60px;margin-left:24px;">
                        / <?php echo esc_html( $max ); ?>
                    <?php endif; ?>
                </p>
            <?php endforeach; ?>
            <p>
                <?php esc_html_e( 'Refund amount:', 'purchase-contract-withdrawal-button-for-woocommerce' ); ?>
                <strong><?php echo wp_kses_post( wc_price( pcwb_get_withdrawn_amount( $order ), [ 'currency' => $order->get_currency() ] ) ); ?></strong>
                <?php if ( pcwb_is_partial( $order ) ) : ?>
                    <br><span class="description"><?php esc_html_e( 'Products only, shipping not included.', 'purchase-contract-withdrawal-button-for-woocommerce' ); ?></span>
                <?php endif; ?>
            </p>
        </div>
        <?php
    }

    /**
     * Store a changed product selection and log it to the order notes.
     *
     * @param WC_Order $order Order.
     * @param array    $items Item ID => qty; [] = whole order.
     */
    private static function update_items( WC_Order $order, array $items ) {
        $current = $order->get_meta( '_pcwb_items' );
        $current = is_array( $current ) ? $current : [];
        if ( $current == $items ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- Key order may differ.
            return;
        }

        if ( empty( $items ) ) {
            $order->delete_meta_data( '_pcwb_items' );
        } else {
            $order->update_meta_data( '_pcwb_items', $items );
        }

        $user = wp_get_current_user();
        /* translators: 1: admin display name, 2: list of withdrawn products */
        $order->add_order_note( sprintf( __( 'Withdrawn products changed by %1$s: %2$s', 'purchase-contract-withdrawal-button-for-woocommerce' ), $user->display_name, PCWB_Frontend::items_summary( $order ) ) );
        $order->save();
    }

    /**
     * Add our admin-side order actions to the dropdown.
     *
     * @param array $actions Existing actions.
     * @return array
     */
    public static function register_order_actions( $actions ) {
        global $theorder;
        if ( $theorder instanceof WC_Order ) {
            $has_request = (bool) $theorder->get_meta( '_pcwb_requested_at' );
            $has_resolve = (bool) $theorder->get_meta( '_pcwb_resolved_at' );

            if ( $has_request && ! $has_resolve ) {
                $actions['pcwb_resolve'] = __( 'Mark withdrawal as resolved', 'purchase-contract-withdrawal-button-for-woocommerce' );
            }
            if ( ! $has_request ) {
                $actions['pcwb_submit_on_behalf'] = __( 'Submit withdrawal on behalf of customer', 'purchase-contract-withdrawal-button-for-woocommerce' );
            }
        }
        return $actions;
    }

    /**
     * Order action: resolve.
     *
     * @param WC_Order $order Order.
     */
    public static function order_action_resolve( $order ) {
        if ( ! $order instanceof WC_Order ) {
            return;
        }
        PCWB_Frontend::resolve( $order, get_current_user_id() );
    }

    /**
     * Order action: submit on behalf.
     *
     * @param WC_Order $order Order.
     */
    public static function order_action_submit( $order ) {
        if ( ! $order instanceof WC_Order ) {
            return;
        }
        PCWB_Frontend::do_submit( $order, '', '', 'admin', get_current_user_id() );
    }

    private static function label_source( $source ) {
        switch ( $source ) {
            case 'guest':
                return __( 'guest form', 'purchase-contract-withdrawal-button-for-woocommerce' );
            case 'admin':
                return __( 'admin', 'purchase-contract-withdrawal-button-for-woocommerce' );
            default:
                return __( 'customer account', 'purchase-contract-withdrawal-button-for-woocommerce' );
        }
    }
}
