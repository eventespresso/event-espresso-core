<?php

namespace EventEspresso\core\services\payments\notifications;

use EventEspresso\core\domain\services\database\DbStatus;
use EventEspresso\core\domain\services\database\MaintenanceStatus;
use EventEspresso\core\services\loaders\LoaderFactory;
use Throwable;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Class PaymentNotificationRoute
 * Registers the gateway-agnostic notification route `ee-webhooks/v1/payments/{pm_slug}` on `rest_api_init`
 * (hooked by the RestApiRequests route handler) and delegates each request to PaymentNotificationDispatcher.
 * The route is unauthenticated at the HTTP layer; the gateway that opted in authenticates the notification itself.
 *
 * @package    Event Espresso
 * @subpackage core/services/payments/notifications
 * @author     Tony Warwick
 * @since      5.0.64
 */
final class PaymentNotificationRoute
{
    // filter on the register_rest_route() args, e.g. to accept GET
    const FILTER_ARGS =
        'FHEE__EventEspresso_core_services_payments_notifications_PaymentNotificationRoute__register__args';


    /**
     * Registered directly on rest_api_init, independent of the cached per-version model route data.
     */
    public static function register(): void
    {
        register_rest_route(
            PaymentNotificationUrl::REST_NAMESPACE,
            PaymentNotificationUrl::restRoute(),
            apply_filters(
                PaymentNotificationRoute::FILTER_ARGS,
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [PaymentNotificationRoute::class, 'handle'],
                    // unauthenticated by design; the gateway verifies the notification
                    'permission_callback' => '__return_true',
                    'args'                => [
                        'pm_slug' => [
                            'type'              => 'string',
                            'required'          => true,
                            'sanitize_callback' => 'sanitize_key',
                        ],
                    ],
                ]
            )
        );
    }


    /**
     * Last-resort boundary: the dispatcher logs its own failures, so this catch only sees loader failures.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public static function handle(WP_REST_Request $request): WP_REST_Response
    {
        // full maintenance mode: not logged, retry-inducing status so the notification is not lost
        if (MaintenanceStatus::isFullSite() || DbStatus::isOffline()) {
            return PaymentNotificationRoute::unavailable();
        }
        try {
            $dispatcher = LoaderFactory::getShared(PaymentNotificationDispatcher::class);
            if (! $dispatcher instanceof PaymentNotificationDispatcher) {
                return PaymentNotificationRoute::unavailable();
            }
            return $dispatcher->dispatch((string) $request->get_param('pm_slug'), $request);
        } catch (Throwable $e) {
            PaymentNotificationDispatcher::logThrowable($e);
            return PaymentNotificationRoute::unavailable();
        }
    }


    private static function unavailable(): WP_REST_Response
    {
        return new WP_REST_Response(['outcome' => PaymentNotificationOutcome::UNAVAILABLE], 503);
    }
}
