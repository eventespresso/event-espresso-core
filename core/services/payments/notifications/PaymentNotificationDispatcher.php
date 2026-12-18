<?php

namespace EventEspresso\core\services\payments\notifications;

use EE_Error;
use EE_Gateway;
use EE_Payment;
use EE_Payment_Method;
use EE_Processor_Base;
use EE_Transaction;
use EEM_Payment_Method;
use EventEspresso\core\exceptions\ExceptionLogger;
use EventEspresso\core\exceptions\TemporaryPaymentFailureException;
use EventEspresso\core\services\payments\PaymentPostProcessor;
use Exception;
use ReflectionException;
use Throwable;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Class PaymentNotificationDispatcher
 * Resolves the payment method for a notification, checks its gateway opted in, hands the notification over,
 * post-processes a returned payment exactly once, logs the outcome against the payment (or the payment
 * method) and maps the gateway's decision to the HTTP contract:
 * recorded/ignored 200, rejected 4xx, temporary failure 503, core failure after outcome 500, not found 404.
 * Rejections are not written to the gateway log: the route is unauthenticated, so persisting a row per
 * rejected request would let forged traffic flood it; the __rejected hook exposes them for opt-in handling.
 * Failure details persisted in the gateway log are limited to the exception class; the message and trace go
 * to the exception log, since a gateway's exception text can carry request or processor data.
 *
 * @package    Event Espresso
 * @subpackage core/services/payments/notifications
 * @author     Tony Warwick
 * @since      5.0.64
 */
class PaymentNotificationDispatcher
{
    const HOOK_RECEIVED    =
        'AHEE__EventEspresso_core_services_payments_notifications_PaymentNotificationDispatcher__dispatch__received';

    const HOOK_RECORDED    =
        'AHEE__EventEspresso_core_services_payments_notifications_PaymentNotificationDispatcher__dispatch__recorded';

    const HOOK_DUPLICATE   =
        'AHEE__EventEspresso_core_services_payments_notifications_PaymentNotificationDispatcher__dispatch__duplicate';

    const HOOK_DEFERRED    =
        'AHEE__EventEspresso_core_services_payments_notifications_PaymentNotificationDispatcher__dispatch__deferred';

    const HOOK_IGNORED     =
        'AHEE__EventEspresso_core_services_payments_notifications_PaymentNotificationDispatcher__dispatch__ignored';

    const HOOK_REJECTED    =
        'AHEE__EventEspresso_core_services_payments_notifications_PaymentNotificationDispatcher__dispatch__rejected';

    const HOOK_UNAVAILABLE =
        'AHEE__EventEspresso_core_services_payments_notifications_PaymentNotificationDispatcher__dispatch__unavailable';

    // filter on the gateway's decision before post-processing
    const FILTER_OUTCOME   =
        'FHEE__EventEspresso_core_services_payments_notifications_PaymentNotificationDispatcher__dispatch__outcome';

    private EEM_Payment_Method $payment_method_model;

    private PaymentPostProcessor $post_processor;


    public function __construct(EEM_Payment_Method $payment_method_model, PaymentPostProcessor $post_processor)
    {
        $this->payment_method_model = $payment_method_model;
        $this->post_processor       = $post_processor;
    }


    /**
     * @param string          $slug    payment method slug from the route
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     * @throws EE_Error
     * @throws ReflectionException
     */
    public function dispatch(string $slug, WP_REST_Request $request): WP_REST_Response
    {
        $payment_method = $this->payment_method_model->get_one_by_slug($slug);
        // unknown, inactive or not opted in: nothing is logged and no hook fires
        if (! $payment_method instanceof EE_Payment_Method || empty($payment_method->active())) {
            return $this->respond(PaymentNotificationOutcome::NOT_FOUND, 404);
        }
        $gateway = $payment_method->type_obj()->get_gateway();
        if (! $gateway instanceof EE_Gateway || ! $gateway instanceof PaymentNotificationReceiver) {
            return $this->respond(PaymentNotificationOutcome::NOT_FOUND, 404);
        }
        EE_Processor_Base::set_IPN(true);
        $notification = $this->buildNotification($payment_method, $request);
        do_action(PaymentNotificationDispatcher::HOOK_RECEIVED, $notification);
        try {
            $outcome = $gateway->receivePaymentNotification($notification);
            $outcome = apply_filters(PaymentNotificationDispatcher::FILTER_OUTCOME, $outcome, $notification);
        } catch (TemporaryPaymentFailureException $e) {
            return $this->unavailable($gateway, $payment_method, $notification, $e);
        } catch (Throwable $e) {
            // any other gateway exception is a rejection with no data touched; gateways reject
            // bad input with an outcome, so a throw is a fault the site owner needs to see
            PaymentNotificationDispatcher::logThrowable($e);
            return $this->rejected($notification, 400, null, $e);
        }
        return $outcome instanceof PaymentNotificationOutcome
            ? $this->handleOutcome($gateway, $payment_method, $notification, $outcome)
            : $this->rejected($notification, 400);
    }


    /**
     * @param EE_Gateway                 $gateway
     * @param EE_Payment_Method          $payment_method
     * @param PaymentNotification        $notification
     * @param PaymentNotificationOutcome $outcome
     * @return WP_REST_Response
     * @throws EE_Error
     * @throws ReflectionException
     */
    private function handleOutcome(
        EE_Gateway $gateway,
        EE_Payment_Method $payment_method,
        PaymentNotification $notification,
        PaymentNotificationOutcome $outcome
    ): WP_REST_Response {
        switch ($outcome->status()) {
            case PaymentNotificationOutcome::IGNORED:
                $this->log($gateway, $payment_method, PaymentNotificationOutcome::IGNORED, $outcome, $outcome->payment());
                do_action(PaymentNotificationDispatcher::HOOK_IGNORED, $notification, $outcome);
                return $this->respond(PaymentNotificationOutcome::IGNORED, 200);
            case PaymentNotificationOutcome::RECORDED:
                return $this->recorded($gateway, $payment_method, $notification, $outcome);
            default:
                return $this->rejected($notification, $outcome->httpStatus(), $outcome);
        }
    }


    /**
     * An outcome the claim helper has not post-processed is post-processed here, without the claim lock.
     *
     * @param EE_Gateway                 $gateway
     * @param EE_Payment_Method          $payment_method
     * @param PaymentNotification        $notification
     * @param PaymentNotificationOutcome $outcome
     * @return WP_REST_Response
     * @throws EE_Error
     * @throws ReflectionException
     */
    private function recorded(
        EE_Gateway $gateway,
        EE_Payment_Method $payment_method,
        PaymentNotification $notification,
        PaymentNotificationOutcome $outcome
    ): WP_REST_Response {
        $payment = $outcome->payment();
        if (! $payment instanceof EE_Payment) {
            $this->log($gateway, $payment_method, PaymentNotificationOutcome::ERROR, $outcome, null, 'no payment');
            return $this->rejected($notification, 400, $outcome);
        }
        $transaction = $payment->transaction();
        if (! $transaction instanceof EE_Transaction) {
            $this->log(
                $gateway,
                $payment_method,
                PaymentNotificationOutcome::ERROR,
                $outcome,
                $payment,
                'no transaction'
            );
            return $this->rejected($notification, 400, $outcome);
        }
        try {
            $log_outcome = $outcome->isPostProcessed()
                ? $outcome->logOutcome()
                : $this->post_processor->record($transaction, $payment);
        } catch (Throwable $e) {
            // core failed after the gateway produced an outcome; the processor retries
            PaymentNotificationDispatcher::logThrowable($e);
            $this->log($gateway, $payment_method, PaymentNotificationOutcome::ERROR, $outcome, $payment, get_class($e));
            do_action(PaymentNotificationDispatcher::HOOK_UNAVAILABLE, $notification, $e);
            return $this->respond(PaymentNotificationOutcome::UNAVAILABLE, 500);
        }
        $this->log($gateway, $payment_method, $log_outcome, $outcome, $payment);
        switch ($log_outcome) {
            case PaymentNotificationOutcome::DUPLICATE:
                do_action(PaymentNotificationDispatcher::HOOK_DUPLICATE, $notification, $payment);
                return $this->respond(PaymentNotificationOutcome::IGNORED, 200);
            case PaymentNotificationOutcome::DEFERRED:
                do_action(PaymentNotificationDispatcher::HOOK_DEFERRED, $notification, $payment);
                return $this->respond(PaymentNotificationOutcome::RECORDED, 200);
            default:
                do_action(PaymentNotificationDispatcher::HOOK_RECORDED, $notification, $payment, $log_outcome);
                return $this->respond(PaymentNotificationOutcome::RECORDED, 200);
        }
    }


    /**
     * The processor could not be reached, or (when a previous exception is chained) the claim helper's
     * post-processing failed after the payment row was saved.
     *
     * @param EE_Gateway                       $gateway
     * @param EE_Payment_Method                $payment_method
     * @param PaymentNotification              $notification
     * @param TemporaryPaymentFailureException $e
     * @return WP_REST_Response
     * @throws EE_Error
     * @throws ReflectionException
     */
    private function unavailable(
        EE_Gateway $gateway,
        EE_Payment_Method $payment_method,
        PaymentNotification $notification,
        TemporaryPaymentFailureException $e
    ): WP_REST_Response {
        $wrapped = $e->getPrevious();
        if ($wrapped instanceof Throwable) {
            PaymentNotificationDispatcher::logThrowable($wrapped);
        }
        $this->log(
            $gateway,
            $payment_method,
            $wrapped instanceof Throwable ? PaymentNotificationOutcome::ERROR : PaymentNotificationOutcome::UNAVAILABLE,
            null,
            null,
            get_class($wrapped ?? $e)
        );
        do_action(PaymentNotificationDispatcher::HOOK_UNAVAILABLE, $notification, $e);
        return $this->respond(PaymentNotificationOutcome::UNAVAILABLE, 503);
    }


    /**
     * Rejections are not written to the gateway log on this unauthenticated route (a forged request could
     * otherwise flood it); the hook carries the outcome's reason() or the exception for opt-in handling.
     *
     * @param PaymentNotification             $notification
     * @param int                             $status
     * @param PaymentNotificationOutcome|null $outcome
     * @param Throwable|null                  $e
     * @return WP_REST_Response
     */
    private function rejected(
        PaymentNotification $notification,
        int $status,
        ?PaymentNotificationOutcome $outcome = null,
        ?Throwable $e = null
    ): WP_REST_Response {
        do_action(PaymentNotificationDispatcher::HOOK_REJECTED, $notification, $outcome, $e);
        return $this->respond(PaymentNotificationOutcome::REJECTED, $status);
    }


    /**
     * @param EE_Payment_Method $payment_method
     * @param WP_REST_Request   $request
     * @return PaymentNotification
     */
    private function buildNotification(EE_Payment_Method $payment_method, WP_REST_Request $request): PaymentNotification
    {
        $params = $request->get_params();
        unset($params['pm_slug']);
        return new PaymentNotification(
            $payment_method,
            (string) $request->get_body(),
            (array) $request->get_headers(),
            $params
        );
    }


    /**
     * Minimal JSON body: processors act on the status code, support reads the outcome word.
     *
     * @param string $outcome
     * @param int    $status
     * @return WP_REST_Response
     */
    private function respond(string $outcome, int $status): WP_REST_Response
    {
        return new WP_REST_Response(['outcome' => $outcome], $status);
    }


    /**
     * One gateway log entry per notification, built only from allow-listed fields; never the body or headers.
     *
     * @param EE_Gateway                      $gateway
     * @param EE_Payment_Method               $payment_method
     * @param string                          $log_outcome
     * @param PaymentNotificationOutcome|null $outcome
     * @param EE_Payment|null                 $payment
     * @param string                          $detail exception class or fixed error word, never free text
     * @throws EE_Error
     * @throws ReflectionException
     */
    private function log(
        EE_Gateway $gateway,
        EE_Payment_Method $payment_method,
        string $log_outcome,
        ?PaymentNotificationOutcome $outcome,
        ?EE_Payment $payment,
        string $detail = ''
    ): void {
        $gateway->log(
            [
                'notification'   => $outcome instanceof PaymentNotificationOutcome ? $outcome->logFields() : [],
                'outcome'        => $log_outcome,
                'status'         => $payment instanceof EE_Payment ? $payment->status() : '',
                'payment_method' => (string) $payment_method->slug(),
                'detail'         => sanitize_text_field($detail),
            ],
            $payment instanceof EE_Payment ? $payment : $payment_method
        );
    }


    /**
     * Message and trace go to the PHP error log only; ExceptionLogger accepts Exception, not Error.
     *
     * @param Throwable $e
     */
    public static function logThrowable(Throwable $e): void
    {
        if ($e instanceof Exception) {
            new ExceptionLogger($e);
            return;
        }
        error_log((string) $e);
    }
}
