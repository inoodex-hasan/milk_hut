<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>COD Handover Slip - {{ $order->order_number }}</title>
    <style>
        body { font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; color: #1e293b; font-size: 10pt; line-height: 1.4; padding: 10px; }
        table { width: 100%; border-collapse: collapse; }
        .header-table td { vertical-align: top; }
        .company-name { font-size: 15pt; font-weight: 800; color: #0f172a; }
        .badge { display: inline-block; background-color: #0f172a; color: #fff; font-size: 10pt; font-weight: bold; letter-spacing: 1px; padding: 6px 12px; border-radius: 4px; text-transform: uppercase; text-align: right; }
        .box { border: 1px solid #cbd5e1; border-radius: 6px; padding: 12px; background-color: #f8fafc; margin-top: 14px; }
        .items th { text-align: left; font-size: 9pt; color: #64748b; border-bottom: 1px solid #e2e8f0; padding: 6px 4px; }
        .items td { font-size: 10pt; padding: 6px 4px; border-bottom: 1px solid #f1f5f9; }
        .amounts td { padding: 3px 0; font-size: 10pt; }
        .total-row td { border-top: 1px solid #cbd5e1; font-weight: 800; padding-top: 8px; }
        .discrepancy-neg { color: #be123c; font-weight: bold; }
        .sig-table td { padding-top: 42px; font-size: 9pt; color: #475569; }
        .sig-line { border-top: 1px solid #94a3b8; padding-top: 4px; }
        .muted { color: #64748b; font-size: 9pt; }
        .label { color: #64748b; font-size: 8.5pt; text-transform: uppercase; letter-spacing: 0.5px; }
    </style>
</head>
<body>
    <table class="header-table">
        <tr>
            <td>
                <div class="company-name">{{ $team->name ?? 'Inoodex Inventory' }}</div>
                <div class="muted">
                    {{ $delivery->assignedOutlet->name ?? $order->warehouse->name ?? '' }}<br>
                    {{ $delivery->assignedOutlet->address ?? $order->warehouse->address ?? '' }}
                </div>
            </td>
            <td style="text-align: right;">
                <span class="badge">COD Handover Slip</span>
                <div class="muted" style="margin-top: 6px;">Order: <strong>{{ $order->order_number }}</strong><br>{{ \Carbon\Carbon::parse($order->order_date)->format('d M, Y') }}</div>
            </td>
        </tr>
    </table>

    <div class="box">
        <table>
            <tr>
                <td style="width: 50%; vertical-align: top;">
                    <div class="label">Customer</div>
                    <strong>{{ $order->customer->name ?? 'Walk-in Customer' }}</strong><br>
                    {{ $order->customer->phone ?? '' }}<br>
                    {{ $delivery->delivery_address ?? $order->customer->address ?? '' }}
                </td>
                <td style="width: 50%; vertical-align: top;">
                    <div class="label">Delivery Staff</div>
                    <strong>{{ $delivery->delivery_employee_name ?? '—' }}</strong><br>
                    <span class="muted">{{ $delivery->delivery_employee_code }} · {{ $delivery->delivery_employee_designation }}</span><br>
                    {{ $delivery->delivery_employee_phone ?? '' }}<br>
                    <span class="muted">Vehicle: {{ $delivery->vehicle_no ?? '—' }}</span>
                </td>
            </tr>
        </table>
    </div>

    <table class="items" style="margin-top: 14px;">
        <thead>
            <tr><th>Item</th><th style="text-align: right;">Qty</th><th style="text-align: right;">Unit Price</th><th style="text-align: right;">Subtotal</th></tr>
        </thead>
        <tbody>
            @foreach($order->items as $item)
            <tr>
                <td>{{ $item->product->name ?? ('Product #' . $item->product_id) }}</td>
                <td style="text-align: right;">{{ rtrim(rtrim(number_format($item->quantity, 2), '0'), '.') }}</td>
                <td style="text-align: right;">{{ number_format($item->unit_price, 2) }}</td>
                <td style="text-align: right;">{{ number_format($item->subtotal, 2) }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <table class="amounts" style="margin-top: 12px; width: 55%; float: right;">
        <tr><td>Subtotal</td><td style="text-align: right;">{{ number_format($order->subtotal, 2) }}</td></tr>
        @if((float) $order->tax_amount > 0)<tr><td>Tax</td><td style="text-align: right;">{{ number_format($order->tax_amount, 2) }}</td></tr>@endif
        <tr><td>Delivery Fee</td><td style="text-align: right;">{{ number_format($order->shipping_cost, 2) }}</td></tr>
        @if((float) $order->discount_amount > 0)<tr><td>Discount</td><td style="text-align: right;">-{{ number_format($order->discount_amount, 2) }}</td></tr>@endif
        <tr class="total-row"><td>Order Total</td><td style="text-align: right;">{{ number_format($order->total_amount, 2) }}</td></tr>
        <tr><td>Advance Paid</td><td style="text-align: right;">{{ number_format($order->paid_amount, 2) }}</td></tr>
        <tr><td>Expected COD</td><td style="text-align: right; font-weight: bold;">{{ number_format($delivery->expected_cod_amount, 2) }}</td></tr>
        <tr><td>Collected from Customer</td><td style="text-align: right;">{{ $delivery->collected_amount !== null ? number_format($delivery->collected_amount, 2) : '—' }}</td></tr>
        <tr><td>Verified at Outlet</td><td style="text-align: right; font-weight: bold;">{{ $delivery->verified_amount !== null ? number_format($delivery->verified_amount, 2) : 'Pending' }}</td></tr>
        @if($delivery->verified_amount !== null)
        <tr>
            <td>Discrepancy</td>
            <td style="text-align: right;" class="{{ (float) $delivery->discrepancy_amount < 0 ? 'discrepancy-neg' : '' }}">{{ number_format($delivery->discrepancy_amount, 2) }}</td>
        </tr>
        @endif
    </table>
    <div style="clear: both;"></div>

    @if($delivery->discrepancy_note)
    <p class="muted" style="margin-top: 8px;">Note: {{ $delivery->discrepancy_note }}</p>
    @endif

    <table class="sig-table">
        <tr>
            <td style="width: 45%;"><div class="sig-line">Delivery Staff Signature<br>{{ $delivery->delivery_employee_name ?? '' }}</div></td>
            <td style="width: 10%;"></td>
            <td style="width: 45%;"><div class="sig-line">Outlet Manager Signature<br>{{ $delivery->verified_at ? \Carbon\Carbon::parse($delivery->verified_at)->format('d M Y, h:i A') : '' }}</div></td>
        </tr>
    </table>

    <p class="muted" style="margin-top: 18px; text-align: center;">Generated {{ now()->format('d M Y, h:i A') }} · {{ $order->order_number }} · Inspite of checking, discrepancies must be reported to Central Admin.</p>
</body>
</html>
