<?php
/**
 * Let admins add an additional membership (e.g. the free "Competitive Team")
 * from a member's existing subscription row.
 *
 * MemberPress's "Add Transaction" link on a subscription row pre-fills the
 * New Transaction form with that subscription's ID. If the admin then picks a
 * different membership, MemberPress rejects the save with:
 *   "This is not a subscription for membership 'X' but for 'Y'".
 *
 * When a NEW transaction is posted with a membership that differs from the
 * linked subscription's membership, the admin is adding a separate membership,
 * so we drop the subscription link before MemberPress validates. The
 * transaction is then saved as a standalone membership for that member and
 * the existing subscription is left untouched.
 *
 * Editing existing transactions is not affected.
 */

if (!defined('ABSPATH')) {
    exit;
}

function wcb_mepr_detach_mismatched_subscription() {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        return;
    }

    if (($_GET['page'] ?? '') !== 'memberpress-trans' || ($_REQUEST['action'] ?? '') !== 'new') {
        return;
    }

    if (empty($_POST['subscr_num']) || empty($_POST['product_id']) || !class_exists('MeprSubscription')) {
        return;
    }

    // MemberPress runs its own capability and nonce checks on this request.
    // We only decide whether the subscription link should be kept.
    if (!current_user_can('manage_options') && !current_user_can('remove_users')) {
        return;
    }

    $sub = MeprSubscription::get_one_by_subscr_id(sanitize_text_field(wp_unslash($_POST['subscr_num'])));

    if (!$sub || (int) $sub->product_id === (int) $_POST['product_id']) {
        return;
    }

    unset($_POST['subscr_num'], $_REQUEST['subscr_num']);
}
add_action('admin_init', 'wcb_mepr_detach_mismatched_subscription', 1);

/**
 * Give a subscription added from MemberPress > Subscriptions > Add New its
 * membership straight away when the membership is free and lifetime
 * (e.g. Competitive Team, WCB Mentoring).
 *
 * MemberPress's "Add Subscription" screen only saves the subscription record.
 * Membership access, the Members list and the CRM (class lists, competition
 * form, dashboard) all come from transactions, so a member added that way
 * never actually joined the membership. For free lifetime memberships there
 * is nothing to bill, so we add the matching complete, non-expiring
 * transaction - the same records MemberPress creates when the membership is
 * added from Transactions > Add New.
 *
 * Paid or expiring memberships keep MemberPress's normal behaviour, and only
 * brand new subscriptions are affected (edits, cancellations and deletions
 * are not).
 */
function wcb_mepr_add_txn_for_new_free_subscription($sub) {
    static $handled = [];

    if (!is_admin() || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        return;
    }

    if (($_GET['page'] ?? '') !== 'memberpress-subscriptions' || ($_REQUEST['action'] ?? '') !== 'new') {
        return;
    }

    if (!current_user_can('manage_options') && !current_user_can('remove_users')) {
        return;
    }

    if (!($sub instanceof MeprSubscription) || empty($sub->id) || empty($sub->user_id) || isset($handled[$sub->id])) {
        return;
    }
    $handled[$sub->id] = true;

    $product = new MeprProduct($sub->product_id);
    if (empty($product->ID) || (float) $product->price > 0 || (float) $sub->price > 0 || $product->period_type !== 'lifetime') {
        return;
    }

    global $wpdb;
    $has_txn = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}mepr_transactions WHERE subscription_id = %d",
        $sub->id
    ));
    if ($has_txn > 0) {
        return;
    }

    $txn                  = new MeprTransaction();
    $txn->user_id         = (int) $sub->user_id;
    $txn->product_id      = (int) $sub->product_id;
    $txn->amount          = 0.00;
    $txn->total           = 0.00;
    $txn->tax_amount      = 0.00;
    $txn->tax_rate        = 0.000;
    $txn->status          = MeprTransaction::$complete_str;
    $txn->txn_type        = MeprTransaction::$payment_str;
    $txn->gateway         = MeprTransaction::$manual_gateway_str;
    $txn->subscription_id = (int) $sub->id;
    $txn->trans_num       = uniqid('mp-txn-');
    $txn->created_at      = MeprUtils::db_now();
    $txn->expires_at      = MeprUtils::db_lifetime();
    $txn->store();
}
add_action('mepr_subscription_stored', 'wcb_mepr_add_txn_for_new_free_subscription');
