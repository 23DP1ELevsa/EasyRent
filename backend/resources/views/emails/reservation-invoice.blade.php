<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ __('invoice.title') }}</title>
    <style>
        body {
            margin: 0;
            padding: 24px;
            background: #f5f7fb;
            font-family: Arial, sans-serif;
            color: #1f2937;
        }

        .invoice-card {
            max-width: 720px;
            margin: 0 auto;
            background: #ffffff;
            border-radius: 16px;
            padding: 32px;
            border: 1px solid #dbe3f0;
            box-sizing: border-box;
        }

        .invoice-table {
            width: 100%;
            border-collapse: collapse;
            margin: 24px 0;
            table-layout: fixed;
        }

        .invoice-label,
        .invoice-value {
            padding: 10px 12px;
            border: 1px solid #dbe3f0;
            vertical-align: top;
            word-break: break-word;
            overflow-wrap: anywhere;
        }

        .invoice-label {
            width: 38%;
            background: #f8fafc;
            font-weight: 700;
        }

        @media only screen and (max-width: 600px) {
            body {
                padding: 12px !important;
            }

            .invoice-card {
                padding: 20px 16px !important;
                border-radius: 12px !important;
            }

            .invoice-title {
                font-size: 20px !important;
                line-height: 1.25 !important;
            }

            .invoice-table,
            .invoice-table tbody,
            .invoice-table tr,
            .invoice-table td {
                display: block !important;
                width: 100% !important;
                box-sizing: border-box !important;
            }

            .invoice-table tr {
                margin-bottom: 12px;
            }

            .invoice-label,
            .invoice-value {
                padding: 10px 12px !important;
            }

            .invoice-label {
                border-bottom: 0 !important;
            }
        }
    </style>
</head>
<body style="margin:0;padding:24px;background:#f5f7fb;font-family:Arial,sans-serif;color:#1f2937;">
    <div class="invoice-card" style="max-width:720px;margin:0 auto;background:#ffffff;border-radius:16px;padding:32px;border:1px solid #dbe3f0;box-sizing:border-box;">
        @if($testPayment ?? false)
            <p><strong>{{ __('payment.test') }}</strong></p>
        @endif
        <h1 class="invoice-title" style="margin-top:0;font-size:24px;line-height:1.2;">
            @if ($recipientType === 'provider')
                {{ __('invoice.providerTitle') }}
            @else
                {{ __('invoice.clientTitle') }}
            @endif
        </h1>

        <p style="font-size:15px;line-height:1.6;">
            @if ($recipientType === 'provider')
                {{ __('invoice.providerIntro') }}
            @else
                {{ __('invoice.clientIntro') }}
            @endif
        </p>

        <table class="invoice-table" style="width:100%;border-collapse:collapse;margin:24px 0;table-layout:fixed;">
            <tr>
                <td class="invoice-label" style="padding:10px 12px;border:1px solid #dbe3f0;background:#f8fafc;vertical-align:top;word-break:break-word;overflow-wrap:anywhere;"><strong>{{ __('invoice.number') }}</strong></td>
                <td class="invoice-value" style="padding:10px 12px;border:1px solid #dbe3f0;vertical-align:top;word-break:break-word;overflow-wrap:anywhere;">{{ $invoiceNumber }}</td>
            </tr>
            <tr>
                <td class="invoice-label" style="padding:10px 12px;border:1px solid #dbe3f0;background:#f8fafc;vertical-align:top;word-break:break-word;overflow-wrap:anywhere;"><strong>{{ __('invoice.transactionNumber') }}</strong></td>
                <td class="invoice-value" style="padding:10px 12px;border:1px solid #dbe3f0;vertical-align:top;word-break:break-word;overflow-wrap:anywhere;">{{ $transactionNumber }}</td>
            </tr>
            <tr>
                <td class="invoice-label" style="padding:10px 12px;border:1px solid #dbe3f0;background:#f8fafc;vertical-align:top;word-break:break-word;overflow-wrap:anywhere;"><strong>{{ __('invoice.reservationId') }}</strong></td>
                <td class="invoice-value" style="padding:10px 12px;border:1px solid #dbe3f0;vertical-align:top;word-break:break-word;overflow-wrap:anywhere;">{{ $reservationId }}</td>
            </tr>
            @if (($pricing['discount_percent'] ?? 0) > 0)
                <tr>
                    <td class="invoice-label"><strong>{{ __('rental.subtotal') }}</strong></td>
                    <td class="invoice-value">{{ $pricing['subtotal'] }} EUR</td>
                </tr>
                <tr>
                    <td class="invoice-label"><strong>{{ __('rental.discount') }} ({{ $pricing['discount_percent'] }}%)</strong></td>
                    <td class="invoice-value">−{{ $pricing['discount_amount'] }} EUR</td>
                </tr>
            @endif
            @if (($pricing['deposit_cents'] ?? 0) > 0)
                <tr>
                    <td class="invoice-label"><strong>{{ __('deposit.rental') }}</strong></td>
                    <td class="invoice-value">{{ $pricing['rental_total'] }} EUR</td>
                </tr>
                <tr>
                    <td class="invoice-label"><strong>{{ __('deposit.title') }}</strong></td>
                    <td class="invoice-value">{{ \App\Support\RentalPricing::euros($pricing['deposit_cents']) }} EUR</td>
                </tr>
            @endif
            <tr>
                <td class="invoice-label" style="padding:10px 12px;border:1px solid #dbe3f0;background:#f8fafc;vertical-align:top;word-break:break-word;overflow-wrap:anywhere;"><strong>{{ __('invoice.amount') }}</strong></td>
                <td class="invoice-value" style="padding:10px 12px;border:1px solid #dbe3f0;vertical-align:top;word-break:break-word;overflow-wrap:anywhere;">{{ $amount }} EUR
                    @if ($pricing)
                        <br>{{ __('rental.'.$pricing['unit']) }} · {{ $pricing['units'] }} × {{ $pricing['unit_price'] }} EUR
                        <br>{{ __('rental.until') }} · {{ \Carbon\CarbonImmutable::parse($pricing['paid_until'])->setTimezone('Europe/Riga')->format('d/m/y H:i') }}
                    @endif</td>
            </tr>
            <tr>
                <td class="invoice-label" style="padding:10px 12px;border:1px solid #dbe3f0;background:#f8fafc;vertical-align:top;word-break:break-word;overflow-wrap:anywhere;"><strong>{{ __('invoice.paidAt') }}</strong></td>
                <td class="invoice-value" style="padding:10px 12px;border:1px solid #dbe3f0;vertical-align:top;word-break:break-word;overflow-wrap:anywhere;">{{ $paidAt }}</td>
            </tr>
            <tr>
                <td class="invoice-label" style="padding:10px 12px;border:1px solid #dbe3f0;background:#f8fafc;vertical-align:top;word-break:break-word;overflow-wrap:anywhere;"><strong>{{ __('invoice.reservedAt') }}</strong></td>
                <td class="invoice-value" style="padding:10px 12px;border:1px solid #dbe3f0;vertical-align:top;word-break:break-word;overflow-wrap:anywhere;">{{ $reservedAt }}</td>
            </tr>
            <tr>
                <td class="invoice-label" style="padding:10px 12px;border:1px solid #dbe3f0;background:#f8fafc;vertical-align:top;word-break:break-word;overflow-wrap:anywhere;"><strong>{{ __('invoice.startAt') }}</strong></td>
                <td class="invoice-value" style="padding:10px 12px;border:1px solid #dbe3f0;vertical-align:top;word-break:break-word;overflow-wrap:anywhere;">{{ $startAt }}</td>
            </tr>
            <tr>
                <td class="invoice-label" style="padding:10px 12px;border:1px solid #dbe3f0;background:#f8fafc;vertical-align:top;word-break:break-word;overflow-wrap:anywhere;"><strong>{{ __('invoice.endAt') }}</strong></td>
                <td class="invoice-value" style="padding:10px 12px;border:1px solid #dbe3f0;vertical-align:top;word-break:break-word;overflow-wrap:anywhere;">{{ $endAt }}</td>
            </tr>
            <tr>
                <td class="invoice-label" style="padding:10px 12px;border:1px solid #dbe3f0;background:#f8fafc;vertical-align:top;word-break:break-word;overflow-wrap:anywhere;"><strong>{{ __('invoice.vehicle') }}</strong></td>
                <td class="invoice-value" style="padding:10px 12px;border:1px solid #dbe3f0;vertical-align:top;word-break:break-word;overflow-wrap:anywhere;">{{ $vehicleName ?: '—' }}</td>
            </tr>
            <tr>
                <td class="invoice-label" style="padding:10px 12px;border:1px solid #dbe3f0;background:#f8fafc;vertical-align:top;word-break:break-word;overflow-wrap:anywhere;"><strong>{{ __('invoice.vehicleType') }}</strong></td>
                <td class="invoice-value" style="padding:10px 12px;border:1px solid #dbe3f0;vertical-align:top;word-break:break-word;overflow-wrap:anywhere;">{{ $vehicleType ?: '—' }}</td>
            </tr>
            <tr>
                <td class="invoice-label" style="padding:10px 12px;border:1px solid #dbe3f0;background:#f8fafc;vertical-align:top;word-break:break-word;overflow-wrap:anywhere;"><strong>{{ __('invoice.registrationNumber') }}</strong></td>
                <td class="invoice-value" style="padding:10px 12px;border:1px solid #dbe3f0;vertical-align:top;word-break:break-word;overflow-wrap:anywhere;">{{ $vehicleRegistrationNumber ?: '—' }}</td>
            </tr>
            <tr>
                <td class="invoice-label" style="padding:10px 12px;border:1px solid #dbe3f0;background:#f8fafc;vertical-align:top;word-break:break-word;overflow-wrap:anywhere;"><strong>{{ __('invoice.client') }}</strong></td>
                <td class="invoice-value" style="padding:10px 12px;border:1px solid #dbe3f0;vertical-align:top;word-break:break-word;overflow-wrap:anywhere;">{{ $clientName ?: '—' }} ({{ $clientEmail ?: '—' }})</td>
            </tr>
            <tr>
                <td class="invoice-label" style="padding:10px 12px;border:1px solid #dbe3f0;background:#f8fafc;vertical-align:top;word-break:break-word;overflow-wrap:anywhere;"><strong>{{ __('invoice.provider') }}</strong></td>
                <td class="invoice-value" style="padding:10px 12px;border:1px solid #dbe3f0;vertical-align:top;word-break:break-word;overflow-wrap:anywhere;">{{ $providerName ?: '—' }} ({{ $providerEmail ?: '—' }})</td>
            </tr>
        </table>

        <p style="font-size:13px;color:#6b7280;margin-bottom:0;">{{ __('invoice.footer') }}</p>
    </div>
</body>
</html>
