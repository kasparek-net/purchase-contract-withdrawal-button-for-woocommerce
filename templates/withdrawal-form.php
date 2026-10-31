<?php
/**
 * Withdrawal request form.
 *
 * This template can be overridden by copying it to
 * yourtheme/purchase-contract-withdrawal-button-for-woocommerce/withdrawal-form.php
 *
 * @package PurchaseContractWithdrawalButtonForWooCommerce
 * @version 1.5.0
 *
 * @var WC_Order $order
 * @var string   $back_url
 * @var int      $deadline Unix timestamp of the cooling-off deadline.
 * @var bool     $is_guest Optional. True when the form is rendered for a guest. Default false.
 * @var string   $guest_token Optional. Short-lived token issued during guest lookup.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template-scoped variables passed by wc_get_template(), not globals.
$is_guest         = ! empty( $is_guest );
$guest_token      = isset( $guest_token ) ? (string) $guest_token : '';
$account_required = pcwb_is_refund_account_required();
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
?>
<h2 class="pcwb-form-heading"><?php esc_html_e( 'Withdrawal from purchase contract', 'purchase-contract-withdrawal-button-for-woocommerce' ); ?></h2>

<p>
    <?php
    printf(
        /* translators: 1: order number, 2: deadline date */
        esc_html__( 'Complete the form below to withdraw from purchase contract no. %1$s. The cooling-off period ends on %2$s.', 'purchase-contract-withdrawal-button-for-woocommerce' ),
        '<strong>' . esc_html( $order->get_order_number() ) . '</strong>',
        '<strong>' . esc_html( date_i18n( get_option( 'date_format' ), $deadline ) ) . '</strong>'
    );
    ?>
</p>

<form method="post" action="" class="pcwb-form<?php echo $is_guest ? ' pcwb-guest-form' : ''; ?>">
    <?php wp_nonce_field( 'pcwb_submit_' . $order->get_id(), 'pcwb_nonce' ); ?>
    <input type="hidden" name="pcwb_submit" value="1">
    <input type="hidden" name="order_id" value="<?php echo esc_attr( $order->get_id() ); ?>">
    <?php if ( $is_guest ) : ?>
        <input type="hidden" name="pcwb_guest" value="submit">
        <input type="hidden" name="pcwb_guest_token" value="<?php echo esc_attr( $guest_token ); ?>">
    <?php endif; ?>

    <table class="shop_table pcwb-order-summary">
        <tr>
            <th><?php esc_html_e( 'Order number', 'purchase-contract-withdrawal-button-for-woocommerce' ); ?></th>
            <td><?php echo esc_html( $order->get_order_number() ); ?></td>
        </tr>
        <tr>
            <th><?php esc_html_e( 'Order date', 'purchase-contract-withdrawal-button-for-woocommerce' ); ?></th>
            <td><?php echo esc_html( wc_format_datetime( $order->get_date_created() ) ); ?></td>
        </tr>
        <tr>
            <th><?php esc_html_e( 'Customer', 'purchase-contract-withdrawal-button-for-woocommerce' ); ?></th>
            <td><?php echo esc_html( $order->get_formatted_billing_full_name() ); ?></td>
        </tr>
        <tr>
            <th><?php esc_html_e( 'Address', 'purchase-contract-withdrawal-button-for-woocommerce' ); ?></th>
            <td><?php echo wp_kses_post( $order->get_formatted_billing_address() ); ?></td>
        </tr>
        <tr>
            <th><?php esc_html_e( 'Email', 'purchase-contract-withdrawal-button-for-woocommerce' ); ?></th>
            <td><?php echo esc_html( $order->get_billing_email() ); ?></td>
        </tr>
        <tr>
            <th><?php esc_html_e( 'Total', 'purchase-contract-withdrawal-button-for-woocommerce' ); ?></th>
            <td><?php echo wp_kses_post( wc_price( $order->get_total() ) ); ?></td>
        </tr>
    </table>

    <?php
    // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template-scoped variables.
    $lines = [];
    foreach ( $order->get_items() as $item_id => $item ) {
        $max = pcwb_get_item_max_qty( $order, $item );
        if ( $max > 0 ) {
            $lines[ $item_id ] = [ $item, $max ];
        }
    }
    $selectable = count( $lines ) > 1 || ( 1 === count( $lines ) && reset( $lines )[1] > 1 );
    ?>
    <div class="pcwb-field pcwb-items">
        <input type="hidden" name="pcwb_items_shown" value="1">
        <p class="pcwb-items-heading">
            <strong><?php esc_html_e( 'Products you are withdrawing from', 'purchase-contract-withdrawal-button-for-woocommerce' ); ?></strong>
            <?php if ( $selectable ) : ?>
                <?php esc_html_e( '(untick the ones you are keeping)', 'purchase-contract-withdrawal-button-for-woocommerce' ); ?>
            <?php endif; ?>
        </p>
        <ul class="pcwb-items-list">
            <?php foreach ( $lines as $item_id => $line ) : ?>
                <?php
                list( $item, $max ) = $line;
                $unit = ( (float) $item->get_total() + (float) $item->get_total_tax() ) / max( 1, (int) $item->get_quantity() );
                ?>
                <li class="pcwb-item">
                    <label class="pcwb-item-label">
                        <?php if ( $selectable ) : ?>
                            <input type="checkbox" name="pcwb_items[<?php echo esc_attr( $item_id ); ?>]" value="1" checked>
                        <?php else : ?>
                            <input type="hidden" name="pcwb_items[<?php echo esc_attr( $item_id ); ?>]" value="1">
                        <?php endif; ?>
                        <span class="pcwb-item-name"><?php echo esc_html( $item->get_name() ); ?></span>
                        <span class="pcwb-item-price"><?php echo wp_kses_post( wc_price( $unit, [ 'currency' => $order->get_currency() ] ) ); ?></span>
                    </label>
                    <?php if ( $max > 1 ) : ?>
                        <label class="pcwb-item-qty">
                            <?php esc_html_e( 'Quantity', 'purchase-contract-withdrawal-button-for-woocommerce' ); ?>
                            <select name="pcwb_qty[<?php echo esc_attr( $item_id ); ?>]">
                                <?php for ( $i = $max; $i >= 1; $i-- ) : ?>
                                    <option value="<?php echo esc_attr( $i ); ?>"><?php echo esc_html( $i . ' / ' . $max ); ?></option>
                                <?php endfor; ?>
                            </select>
                        </label>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>

    <p class="pcwb-field">
        <label for="pcwb_account">
            <strong><?php esc_html_e( 'Bank account for refund', 'purchase-contract-withdrawal-button-for-woocommerce' ); ?></strong>
            <?php if ( $account_required ) : ?>
                <?php esc_html_e( '(required)', 'purchase-contract-withdrawal-button-for-woocommerce' ); ?>
            <?php else : ?>
                <?php esc_html_e( '(optional — leave empty to refund to the original payment method)', 'purchase-contract-withdrawal-button-for-woocommerce' ); ?>
            <?php endif; ?>
        </label>
        <input type="text" id="pcwb_account" name="refund_account" class="input-text"<?php echo $account_required ? ' required' : ''; ?>>
    </p>

    <p class="pcwb-field">
        <label for="pcwb_reason">
            <strong><?php esc_html_e( 'Reason for withdrawal', 'purchase-contract-withdrawal-button-for-woocommerce' ); ?></strong>
            <?php esc_html_e( '(optional)', 'purchase-contract-withdrawal-button-for-woocommerce' ); ?>
        </label>
        <textarea id="pcwb_reason" name="reason" rows="4"></textarea>
    </p>

    <?php if ( pcwb_get_return_instructions() ) : ?>
        <div class="pcwb-return-instructions"><?php echo wp_kses_post( wpautop( pcwb_get_return_instructions() ) ); ?></div>
    <?php endif; ?>

    <p class="pcwb-confirm-box">
        <label>
            <input type="checkbox" name="confirm" value="1" required>
            <strong><?php esc_html_e( 'I confirm that I am withdrawing from the purchase contract', 'purchase-contract-withdrawal-button-for-woocommerce' ); ?></strong>
            <?php esc_html_e( 'and I understand that I must return the purchased goods within 14 days of submitting this withdrawal. The refund will be issued after the returned goods are received.', 'purchase-contract-withdrawal-button-for-woocommerce' ); ?>
        </label>
    </p>

    <p class="pcwb-actions">
        <button type="submit" class="button alt pcwb-submit-button">
            <?php esc_html_e( 'Confirm withdrawal', 'purchase-contract-withdrawal-button-for-woocommerce' ); ?>
        </button>
        <a href="<?php echo esc_url( $back_url ); ?>" class="button pcwb-cancel-button">
            <?php esc_html_e( 'Cancel', 'purchase-contract-withdrawal-button-for-woocommerce' ); ?>
        </a>
    </p>
</form>
