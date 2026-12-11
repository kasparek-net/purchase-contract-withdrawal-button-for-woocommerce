<?php
/**
 * Customer withdrawal confirmation — plain text.
 *
 * @package PurchaseContractWithdrawalButtonForWooCommerce
 * @version 1.6.0
 *
 * @var WC_Order $order
 * @var string   $email_heading
 * @var string   $additional_content
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

echo esc_html( wp_strip_all_tags( $email_heading ) ) . "\n\n";

echo esc_html__( 'Hello,', 'purchase-contract-withdrawal-button-for-woocommerce' ) . "\n\n";

printf(
    /* translators: 1: order number, 2: order date */
    esc_html__( 'We have received your withdrawal from the purchase contract for order no. %1$s placed on %2$s.', 'purchase-contract-withdrawal-button-for-woocommerce' ),
    esc_html( $order->get_order_number() ),
    esc_html( wc_format_datetime( $order->get_date_created() ) )
);
echo "\n\n";

echo esc_html__( 'Withdrawal from purchase contract', 'purchase-contract-withdrawal-button-for-woocommerce' ) . "\n";
foreach ( pcwb_get_statement_rows( $order ) as $pcwb_label => $pcwb_value ) {
    echo esc_html( $pcwb_label . ': ' . $pcwb_value ) . "\n";
}
echo "\n";

echo esc_html__( 'Withdrawn products:', 'purchase-contract-withdrawal-button-for-woocommerce' ) . "\n";
foreach ( pcwb_get_withdrawn_items( $order ) as $pcwb_line ) {
    echo '- ' . esc_html( $pcwb_line['qty'] . '× ' . $pcwb_line['item']->get_name() ) . "\n";
}
echo "\n";

echo esc_html__( 'Next steps:', 'purchase-contract-withdrawal-button-for-woocommerce' ) . "\n";
echo '1. ' . esc_html__( 'Please return the goods to our address within 14 days of submitting this withdrawal.', 'purchase-contract-withdrawal-button-for-woocommerce' ) . "\n";
echo '2. ' . esc_html__( 'We recommend shipping with tracking and insurance.', 'purchase-contract-withdrawal-button-for-woocommerce' ) . "\n";
printf(
    /* translators: %s: total amount */
    '3. ' . esc_html__( 'Once we receive the goods we will refund the paid amount (%s) within 14 days.', 'purchase-contract-withdrawal-button-for-woocommerce' ),
    esc_html( wp_strip_all_tags( wc_price( pcwb_get_withdrawn_amount( $order ), [ 'currency' => $order->get_currency() ] ) ) )
);
echo "\n\n";

if ( pcwb_get_return_instructions() ) {
    echo esc_html( html_entity_decode( wp_strip_all_tags( pcwb_get_return_instructions() ), ENT_QUOTES, 'UTF-8' ) ) . "\n\n";
}

if ( $additional_content ) {
    echo esc_html( wp_strip_all_tags( $additional_content ) ) . "\n\n";
}

echo "\n----------\n\n";
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core filter, intentionally applied to match WC email footer behaviour.
echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) );
