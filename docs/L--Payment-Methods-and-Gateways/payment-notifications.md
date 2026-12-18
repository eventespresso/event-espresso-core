# Payment Notifications (IPNs / webhooks)

A payment can be captured by the processor without the checkout request ever completing: the customer closes the tab, the payment form's message never reaches the page, or the server errors while verifying. The only reliable fix is a server-to-server notification from the processor (an IPN, webhook or silent post). Core gives every payment method one stable notification URL and hands whatever is posted there to the payment method's gateway, whether it is on-site or off-site. Core owns dispatch, logging, the HTTP contract, the exactly-once transaction update and duplicate suppression; the gateway owns only authentication and turning the notification into a payment outcome.

The legacy transaction page IPN path (`EE_Offsite_Gateway::handle_payment_update()` reached through the transaction page URL with `e_reg_url_link` and `ee_payment_method`) is unchanged. A gateway can support both.

## The URL

```php
use EventEspresso\core\services\payments\notifications\PaymentNotificationUrl;

$url = PaymentNotificationUrl::forPaymentMethod($payment_method); // or ::forSlug('authnet_accept')
// https://example.com/wp-json/ee-webhooks/v1/payments/authnet_accept
```

- The route lives under the `ee-webhooks/v1` REST namespace, which groups every inbound Event Espresso webhook; `payments` is this feature's path and the trailing segment is the payment method slug. The `v1` is a contract version for the request/response envelope; it never moves for core releases or model API versions, and the URL is not filterable. Processors store one URL per merchant account, so a published URL must never change.
- The URL contains no query string when pretty permalinks are enabled. With plain permalinks WordPress produces `?rest_route=/ee-webhooks/v1/payments/{slug}`; `PaymentNotificationUrl::hasPrettyPermalinks()` tells you which case you are in. Processors with strict URL rules (Authorize.net) reject the query-string form, and core shows a warning on the payment method settings screen when that applies.
- A gateway that only has its payment method ID (`$this->_ID`) can load the instance with `EEM_Payment_Method::instance()->get_one_by_ID($this->_ID)` and pass it to `forPaymentMethod()`.
- The route accepts `POST`. Add other methods with the `FHEE__EventEspresso_core_services_payments_notifications_PaymentNotificationRoute__register__args` filter without changing the URL.

## Opting in

Implement `PaymentNotificationReceiver` on the gateway class (the `EEG_*` class, on-site or off-site). Core detects it with `instanceof`; nothing on `EE_Gateway`, `EE_Onsite_Gateway`, `EE_Offsite_Gateway` or `EE_PMT_Base` changes, and `EE_PMT_Base::handle_unclaimed_ipn()` is not consulted. Payment methods whose gateway does not implement the contract answer `404 {"outcome":"not_found"}` without logging anything.

```php
use EventEspresso\core\services\payments\notifications\PaymentNotification;
use EventEspresso\core\services\payments\notifications\PaymentNotificationOutcome;
use EventEspresso\core\services\payments\notifications\PaymentNotificationReceiver;

class EEG_My_Gateway extends EE_Onsite_Gateway implements PaymentNotificationReceiver
{
    public function receivePaymentNotification(PaymentNotification $notification): PaymentNotificationOutcome
    {
        // ...
    }
}
```

## What you receive

`PaymentNotification` is an immutable object:

| Accessor | Contents |
| --- | --- |
| `paymentMethod()` | The `EE_Payment_Method` the URL belongs to. |
| `rawBody()` | The exact bytes of the request body. Use this, never a re-encoded copy, to verify signatures. |
| `headers()` / `header('X-Anet-Signature')` | Request headers keyed by canonical name (lower case, hyphens as underscores); `header()` returns the first value or `''`. |
| `params()` | The parsed request parameters (JSON body, form fields, query args), without the route's own `pm_slug`. |
| `jsonBody()` | The body decoded as an array, or `null` when it is not JSON. |

## Authenticate first

The route is unauthenticated at the HTTP layer: processors do not hold WordPress credentials, so there is no nonce and no capability check. Your gateway must decide whether the notification is authentic before it touches any payment data, contacts the processor, or takes a lock:

1. Verify the signature, shared secret or equivalent using `rawBody()` and `header()`.
2. Only then resolve the transaction and record the payment with `PaymentClaim` (below), or fetch details from the processor.

Return `PaymentNotificationOutcome::rejected()` for anything that fails step 1, or for any other input you cannot use. Do not throw for bad input. Any exception thrown from `receivePaymentNotification()` other than `TemporaryPaymentFailureException` is treated as a fault in your gateway: core writes it to the PHP error log (never the gateway log) and answers `400` without changing data.

`ignored()`, `recorded()` and `TemporaryPaymentFailureException` each write a gateway log entry, so return or throw them only after step 1 has passed. Where the processor offers a signature, check it before any outbound call, so a forged request costs nothing beyond the `401`.

## What you return

| Return | Meaning | HTTP |
| --- | --- | --- |
| `PaymentNotificationOutcome::fromClaim($result, $log_fields)` | You recorded the payment through `PaymentClaim::record()`; core has already post-processed it. | `200 recorded` (`200 ignored` when it was a duplicate) |
| `PaymentNotificationOutcome::recorded($payment, $log_fields)` | You populated `$payment` yourself. Core saves it and updates the transaction once per request, with no lock (see the off-site example below). A payment already saved as approved, declined or cancelled keeps that status, as with `PaymentClaim::record()`. | `200 recorded` (`200 ignored` when nothing changed). `400 rejected` when the payment has no transaction |
| `PaymentNotificationOutcome::ignored($log_fields)` | Recognised notification that needs no action (non-payment event, unknown event type). | `200 ignored` |
| `PaymentNotificationOutcome::rejected($reason, $http_status = 401)` | Not authentic or not acceptable. Not written to the gateway log (see Logging); `$reason` is exposed via the `__rejected` hook. | `401 rejected` (or the 4xx you pass) |
| throw `TemporaryPaymentFailureException` | The processor could not be reached; the processor should retry later. | `503 unavailable` |
| throw anything else | Treated as a rejection. Written to the PHP error log, not the gateway log. | `400 rejected` |
| (core failure after your outcome) | A database error while saving or updating, including a payment that could not be saved; the processor retries and the retry converges on the same payment. | `500 unavailable` (`503` when it happened inside `PaymentClaim`) |
| (unknown or inactive slug, gateway not opted in) | Nothing is logged. | `404 not_found` |
| (full maintenance mode) | Nothing is logged; retry later. | `503 unavailable` |

Every response body is `{"outcome": "<word>"}`. Processors act on the status code; the word is for whoever reads the processor's delivery log.

`$log_fields` is an array that may contain only `processor_txn_id`, `event`, `amount` and `currency`. Any other key is dropped before logging, so payer names, emails, addresses and raw payloads never reach the log even if you pass them.

## Recording payments with `PaymentClaim`

`EventEspresso\core\services\payments\PaymentClaim` guarantees a single Event Espresso payment per processor transaction ID across every channel that may report it: checkout, notification, processor retry, admin action. Get it from the loader: `LoaderFactory::getShared(PaymentClaim::class)`.

### From a notification, retry or admin action: `record()`

```php
$result = $claim->record(
    $transaction,
    $notification->paymentMethod(),
    $processor_txn_id,
    function (EE_Payment $payment) use ($details) {
        // populate the payment from what the processor told you
        $payment->set_status(EEM_Payment::status_id_approved);
        $payment->set_amount((float) $details['amount']);
        $payment->set_gateway_response($details['message']);
    }
);
return PaymentNotificationOutcome::fromClaim($result, ['processor_txn_id' => $processor_txn_id, 'event' => $event]);
```

- Callers for the same processor transaction ID are serialised with a MySQL named lock. Under the lock the helper reloads the transaction from the database, so a transaction object you loaded before waiting for the lock is not stale.
- The processor transaction ID is looked up across every transaction of the payment method. If it already belongs to a different transaction, `record()` throws `EE_Error` and records nothing. An empty processor transaction ID throws `InvalidArgumentException`.
- If a finalized payment (approved, declined or cancelled) already carries the processor transaction ID, it is returned without running your callback. The outcome is `duplicate`, unless an earlier transaction update for that payment did not finish. In that case the update is re-run (`recovered`).
- Otherwise the helper reuses a pending placeholder if checkout created one, or creates a new payment. It runs your callback, saves the payment, and updates the transaction with the IPN flag, so a transaction locked by a checkout request is deferred to cron (`deferred`).
- If your callback throws, nothing is saved and the lock is released. If the lock cannot be obtained within ten seconds the helper throws `TemporaryPaymentFailureException`, which the route turns into a `503`.
- `PaymentClaimResult` gives you `payment()`, `logOutcome()` (`recorded`, `recovered`, `duplicate`, `deferred`) and `wasCreated()`.

### From checkout: `claimAtCheckout()`

Call this from `do_direct_payment()` as soon as the processor gives you a transaction ID, so a notification that arrives while checkout is still running finalizes the same row instead of creating a second one:

```php
public function do_direct_payment($payment, $billing_info = null)
{
    $response = $this->charge($billing_info);
    $payment  = $this->claim->claimAtCheckout(
        $payment,
        $response['transId'],
        function (EE_Payment $claimed) use ($response) {
            $claimed->set_status($response['approved'] ? EEM_Payment::status_id_approved : EEM_Payment::status_id_declined);
        }
    );
    return $payment;
}
```

It stores the processor transaction ID on the placeholder under the same lock and runs your callback. It does not update the transaction: `PaymentProcessor::processPayment()` does that after `do_direct_payment()` returns, as for any on-site payment. The lock is kept until that update has fired `AHEE__EE_Payment_Processor__update_txn_based_on_payment`, with a `shutdown` fallback. If a notification already finalized a different payment for that ID, the finalized payment is returned and you should use it in place of the placeholder. As with `record()`, an ID that belongs to a different transaction throws `EE_Error`, and an empty ID throws `InvalidArgumentException`.

Both paths must use the helper. A gateway that creates or finalizes payments without it is not protected against a concurrent checkout and notification creating two rows.

**Known limitation: a notification during checkout can send a second payment message.** An on-site checkout records the payment in one request and finalizes the registrations in a later request. A notification for the same payment that arrives between those two requests sees a paid transaction with registrations still pending payment. It treats that as a payment the transaction has not absorbed (the same signal that completes an abandoned checkout), so it runs the update with notifications. The checkout's finalize step then sends its own messages, so the customer can receive the payment message twice. Payments and totals stay correct: there is still one payment row. The window is usually under a few seconds.

## Logging

Core writes one gateway log entry per notification that reaches an opted-in gateway **and is acted on** (`EE_Gateway::log()`), against the payment when one is identified, otherwise against the payment method. The entry contains only your allow-listed `$log_fields`, the outcome word (`recorded`, `recovered`, `duplicate`, `deferred`, `ignored`, `unavailable`, `error`), the resulting payment status, the payment method slug and a short detail (the exception class name on a temporary or core failure). It never contains the request body, headers, credentials or payer data.

**Rejections are not logged.** The route is unauthenticated, so writing a row for every rejected request (bad signature, unrecognised payload, any gateway exception) would let forged traffic flood the change-log. A gateway exception goes to the PHP error log instead. Rejected outcomes return their HTTP status with no log write; if you need to record or rate-limit them, hook `…__dispatch__rejected` (it receives the notification, the outcome or the exception) and apply your own policy. Requests rejected before dispatch (unknown slug, inactive payment method, gateway not opted in, maintenance mode) are likewise not logged. Your gateway may add its own log entries for processor calls; apply the same rules to them.

## Hooks

All hooks fire from `PaymentNotificationDispatcher::dispatch()`. No hook fires for `not_found`.

| Hook | Arguments | When |
| --- | --- | --- |
| `AHEE__EventEspresso_core_services_payments_notifications_PaymentNotificationDispatcher__dispatch__received` | `PaymentNotification $notification` | After the gateway is confirmed opted in, before it is called. The notification is not authenticated yet. |
| `FHEE__EventEspresso_core_services_payments_notifications_PaymentNotificationDispatcher__dispatch__outcome` | `PaymentNotificationOutcome $outcome, PaymentNotification $notification` | Filter on the gateway's decision before post-processing. A callback must not upgrade `rejected` to `recorded` or `ignored`; returning anything other than a `PaymentNotificationOutcome` is treated as a rejection. |
| `..._PaymentNotificationDispatcher__dispatch__recorded` | `$notification, EE_Payment $payment, string $log_outcome` | After post-processing, for `recorded` and `recovered`. |
| `..._PaymentNotificationDispatcher__dispatch__duplicate` | `$notification, EE_Payment $payment` | Nothing changed; no transaction update ran. Also fires when a notice would change the status of an approved, declined or cancelled payment. |
| `..._PaymentNotificationDispatcher__dispatch__deferred` | `$notification, EE_Payment $payment` | Payment saved; the transaction update was handed to cron because the transaction is locked. |
| `..._PaymentNotificationDispatcher__dispatch__ignored` | `$notification, PaymentNotificationOutcome $outcome` | Gateway returned `ignored()`. |
| `..._PaymentNotificationDispatcher__dispatch__rejected` | `$notification, ?PaymentNotificationOutcome $outcome, ?Throwable $exception` | Gateway returned `rejected()` (outcome set), threw (exception set), or returned something other than a `PaymentNotificationOutcome` (both null). Also fires with the gateway's `recorded` outcome when that outcome has no payment, or its payment has no transaction (`400`). |
| `..._PaymentNotificationDispatcher__dispatch__unavailable` | `$notification, ?Throwable $exception` | Temporary failure, or core failure after the gateway produced an outcome. |
| `FHEE__EventEspresso_core_services_payments_notifications_PaymentNotificationRoute__register__args` | `array $args` | The `register_rest_route()` arguments, e.g. to accept `GET`. |

The existing `AHEE__EE_Payment_Processor__update_txn_based_on_payment*` hooks continue to fire from inside the transaction update, exactly once per recorded payment.

## Settings screen

Any payment method whose gateway implements `PaymentNotificationReceiver` gets a read-only "Notification URL" row on its settings screen, with a warning when the site uses plain permalinks. To suppress or relocate it, unset `notification_url` in `FHEE__Payments_Admin_Page___generate_payment_method_settings_form__form_subsections`.

## Example: on-site gateway (Authorize.net-shaped)

```php
class EEG_My_Onsite extends EE_Onsite_Gateway implements PaymentNotificationReceiver
{
    public function receivePaymentNotification(PaymentNotification $notification): PaymentNotificationOutcome
    {
        $expected = hash_hmac('sha512', $notification->rawBody(), $this->_signature_key);
        if (! hash_equals(strtoupper($expected), strtoupper(substr($notification->header('X-Anet-Signature'), 7)))) {
            return PaymentNotificationOutcome::rejected('invalid signature');
        }
        $body = $notification->jsonBody();
        if (! $body || ($body['eventType'] ?? '') !== 'net.authorize.payment.authcapture.created') {
            return PaymentNotificationOutcome::ignored(['event' => $body['eventType'] ?? '']);
        }
        $trans_id = (string) $body['payload']['id'];
        $details  = $this->api->getTransactionDetails($trans_id); // may throw TemporaryPaymentFailureException
        $txn      = EEM_Transaction::instance()->get_one_by_ID((int) $details['order']['invoiceNumber']);
        if (! $txn instanceof EE_Transaction) {
            return PaymentNotificationOutcome::rejected('not our transaction', 400);
        }
        $result = $this->claim->record($txn, $notification->paymentMethod(), $trans_id, function (EE_Payment $p) use ($details) {
            $this->applyTransactionDetails($p, $details);
        });
        return PaymentNotificationOutcome::fromClaim(
            $result,
            ['processor_txn_id' => $trans_id, 'event' => $body['eventType'], 'amount' => $details['settleAmount'], 'currency' => 'USD']
        );
    }
}
```

## Example: off-site gateway (Mollie-shaped)

This example returns `recorded()`. That direct-return pattern lets core save and post-process the payment once per request, but it takes no lock: if the legacy return URL and this route (or two deliveries of the same notification) run concurrently, both can see the payment's status change and both will update the transaction. If your processor can deliver concurrently, resolve the transaction and use `PaymentClaim::record()` instead, even though you populate the payment yourself.

```php
class EEG_My_Offsite extends EE_Offsite_Gateway implements PaymentNotificationReceiver
{
    public function receivePaymentNotification(PaymentNotification $notification): PaymentNotificationOutcome
    {
        $params  = $notification->params();
        $payment = $this->_pay_model->get_payment_by_txn_id_chq_nmbr($params['id'] ?? '');
        if (! $payment instanceof EE_Payment) {
            return PaymentNotificationOutcome::rejected('unknown payment', 400);
        }
        $remote = $this->api->getPayment($params['id']); // authenticates by fetching from the processor
        $payment->set_status($remote['status'] === 'paid' ? EEM_Payment::status_id_approved : EEM_Payment::status_id_declined);
        return PaymentNotificationOutcome::recorded($payment, ['processor_txn_id' => $params['id'], 'event' => $remote['status']]);
    }
}
```
