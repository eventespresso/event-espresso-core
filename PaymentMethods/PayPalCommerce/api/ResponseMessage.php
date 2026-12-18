<?php

namespace EventEspresso\PaymentMethods\PayPalCommerce\api;

/**
 * Class ResponseMessage
 *
 * Builds the message EE shows for a payment out of a PayPal API response.
 *
 * Only the fields this class reads are described below. A capture and an error detail carry many more,
 * so their maps stay open. `processor_response` admits a string because the payload is not validated.
 *
 * @phpstan-type PayPalResponseData array{
 *     purchase_units?: array<int, array{payments?: array{captures?: array<int, array{
 *         status?: string,
 *         processor_response?: array<string, string>|string
 *     }>}}>,
 *     details?: array<int, array<string, string>>
 * }
 * @package     Event Espresso
 * @subpackage  eea-paypal-commerce
 * @author      Nazar Kolivoshka
 * @since       5.0.64
 */
class ResponseMessage
{
    /**
     * The given message, followed by whatever the response explains about the payment.
     *
     * @param PayPalResponseData|string $response_data
     * @param string|null               $message
     * @return string
     */
    public static function forResponse($response_data, ?string $message): string
    {
        $new_message = $message ?? '';
        if (is_string($response_data)) {
            /** @var PayPalResponseData|scalar|null $decoded_data */
            $decoded_data  = json_decode($response_data, true);
            $response_data = is_array($decoded_data) ? $decoded_data : $response_data;
        }
        if (! is_array($response_data)) {
            return $new_message;
        }
        $capture = $response_data['purchase_units']['0']['payments']['captures'][0] ?? [];
        // Do we have a capture status ?
        if (! empty($capture['status'])) {
            $new_message .= '<br><br>' . sprintf(
                /* translators: 1: payment capture status */
                esc_html__('Payment capture status: %1$s.', 'event_espresso'),
                $capture['status']
            );
        }
        if (! empty($capture['processor_response']) && is_array($capture['processor_response'])) {
            $new_message .= '<br><br>' . sprintf(
                /* translators: 1: payment processor response */
                esc_html__('Processor response: %1$s', 'event_espresso'),
                self::keyValueList($capture['processor_response'])
            );
        }
        if (
            ! empty($response_data['details'][0]['description'])
            && ! empty($response_data['details'][0]['issue'])
        ) {
            $new_message .= '<br><br>' . sprintf(
                /* translators: 1: payment response error details */
                esc_html__('Error details: %1$s', 'event_espresso'),
                self::keyValueList($response_data['details'][0])
            );
        }
        return $new_message;
    }


    /**
     * The pairs as " key: value" entries, separated by commas and closed with a period.
     *
     * @param array<string, string> $pairs A non-empty map of response fields.
     * @return string
     */
    private static function keyValueList(array $pairs): string
    {
        $entries = [];
        foreach ($pairs as $key => $value) {
            $entries[] = "$key: $value";
        }
        return implode(', ', $entries) . '.';
    }
}
