<?php

namespace EventEspresso\core\exceptions;

use RuntimeException;

/**
 * Class TemporaryPaymentFailureException
 * Thrown when a payment operation could not complete now but should be retried later,
 * for example a lock wait timeout, an unreachable processor, or a failure after the payment
 * was saved but before the transaction was updated. The notification route answers with a
 * retry-inducing HTTP status when it catches one.
 *
 * @package    Event Espresso
 * @subpackage core/exceptions
 * @author     Tony Warwick
 * @since      5.0.64
 */
class TemporaryPaymentFailureException extends RuntimeException
{
}
