<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Repair Estimate {{ $estNumber }}</title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; background-color: #f3f4f6; padding: 24px 12px; margin: 0;">
@php
    $partsCost = (float) $jobCard->parts->sum(fn ($p) => $p->quantity * $p->unit_price);
    $labourCost = (float) $jobCard->labourCharges->sum('charge');
    $estTotal = $partsCost + $labourCost;
    $customerName = ($jobCard->appointment?->is_walkin)
        ? ($jobCard->appointment?->walkin_name ?? 'Valued Customer')
        : ($jobCard->appointment?->user?->name ?? $jobCard->vehicle?->owner?->name ?? 'Valued Customer');
    $plate = $jobCard->vehicle?->plate_number ?? '—';
    $diagSummary = $jobCard->diagnosis ?: ($jobCard->jobType?->name ?? $jobCard->appointment?->service_type ?? 'Vehicle Inspection & Repair');
@endphp
    <table role="presentation" width="100%" style="max-width: 600px; margin: 0 auto; background-color: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);">
        <tr>
            <td style="background: linear-gradient(135deg, #1e3a8a 0%, #2563eb 100%); padding: 26px 28px 22px; color: #ffffff;">
                <table role="presentation" width="100%">
                    <tr>
                        <td>
                            <p style="margin: 0; font-size: 11px; text-transform: uppercase; letter-spacing: 0.1em; color: #93c5fd; font-weight: 700;">Teraju Setia Workshop &amp; Fleet</p>
                            <h1 style="margin: 6px 0 0; font-size: 20px; font-weight: 700; color: #ffffff;">Sebut Harga / Estimate {{ $estNumber }}</h1>
                        </td>
                        <td style="text-align: right; vertical-align: middle;">
                            <span style="display: inline-block; background-color: #f59e0b; color: #ffffff; padding: 5px 12px; border-radius: 9999px; font-size: 11px; font-weight: 700; text-transform: uppercase;">
                                Awaiting Approval
                            </span>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>

        <tr>
            <td style="padding: 28px;">
                <p style="font-size: 15px; color: #1f2937; margin: 0 0 14px;">
                    Hi {{ $customerName }},
                </p>

                <p style="font-size: 14px; color: #4b5563; line-height: 1.6; margin: 0 0 20px;">
                    Our inspection for vehicle <strong>{{ $plate }}</strong> (Job Card #{{ $jobCard->id }}) is complete. Please review the itemized repair estimate below and approve or request revisions online before we begin repair work.
                </p>

                <div style="background-color: #fffbeb; border: 1px solid #fde68a; border-radius: 8px; padding: 12px 16px; margin-bottom: 18px;">
                    <p style="margin: 0 0 4px; font-size: 11px; font-weight: 700; text-transform: uppercase; color: #92400e;">Diagnosis &amp; Findings</p>
                    <p style="margin: 0; font-size: 13px; color: #1f2937; font-weight: 600;">{{ $diagSummary }}</p>
                </div>

                <table role="presentation" width="100%" style="border-collapse: collapse; border: 1px solid #e2e8f0; border-radius: 8px; margin-bottom: 18px; font-size: 13px;">
                    <thead>
                        <tr style="background-color: #0f172a; color: #ffffff;">
                            <th align="left" style="padding: 10px 12px;">Description</th>
                            <th align="center" style="padding: 10px 8px;">Qty</th>
                            <th align="right" style="padding: 10px 12px;">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($jobCard->parts as $part)
                        <tr style="border-bottom: 1px solid #e2e8f0;">
                            <td style="padding: 10px 12px; color: #0f172a;">{{ $part->sparePart?->name ?? 'Spare Part' }} <span style="color: #64748b; font-size: 11px;">(Part)</span></td>
                            <td align="center" style="padding: 10px 8px; color: #475569;">{{ $part->quantity }}</td>
                            <td align="right" style="padding: 10px 12px; font-weight: 600; color: #0f172a;">RM {{ number_format($part->quantity * $part->unit_price, 2) }}</td>
                        </tr>
                        @endforeach
                        @foreach($jobCard->labourCharges as $labour)
                        <tr style="border-bottom: 1px solid #e2e8f0;">
                            <td style="padding: 10px 12px; color: #0f172a;">{{ $labour->description }} <span style="color: #7c3aed; font-size: 11px;">(Labour)</span></td>
                            <td align="center" style="padding: 10px 8px; color: #475569;">1</td>
                            <td align="right" style="padding: 10px 12px; font-weight: 600; color: #0f172a;">RM {{ number_format($labour->charge, 2) }}</td>
                        </tr>
                        @endforeach
                        <tr style="background-color: #f8fafc;">
                            <td colspan="2" style="padding: 12px; font-weight: 700; color: #1e3a8a; font-size: 14px;">Estimated Total</td>
                            <td align="right" style="padding: 12px; font-weight: 800; color: #1e3a8a; font-size: 15px;">RM {{ number_format($estTotal, 2) }}</td>
                        </tr>
                    </tbody>
                </table>

                <div style="text-align: center; margin: 24px 0;">
                    <a href="{{ $approvalUrl }}"
                       style="display: inline-block; background-color: #059669; color: #ffffff; text-decoration: none; font-weight: 700; font-size: 14px; padding: 13px 28px; border-radius: 10px;">
                        Review &amp; Approve Estimate
                    </a>
                </div>

                <p style="font-size: 12px; color: #64748b; line-height: 1.5; margin: 0 0 12px;">
                    This direct link is valid for 14 days and requires no password. If the button does not work, copy and open this URL:<br>
                    <a href="{{ $approvalUrl }}" style="color: #2563eb; word-break: break-all;">{{ $approvalUrl }}</a>
                </p>
            </td>
        </tr>

        <tr>
            <td style="background-color: #f8fafc; border-top: 1px solid #e2e8f0; padding: 18px 28px; font-size: 12px; color: #94a3b8; line-height: 1.5;">
                <p style="margin: 0 0 4px; font-weight: 600; color: #64748b;">Teraju Setia Enterprise</p>
                <p style="margin: 0;">No. 1, Jalan Malinja 2, Taman Perindustrian Matahari, 86000 Kluang, Johor Darul Ta'zim &bull; Tel: 07-787 8728</p>
            </td>
        </tr>
    </table>
</body>
</html>
