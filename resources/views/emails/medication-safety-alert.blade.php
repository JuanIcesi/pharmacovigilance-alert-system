<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Medication Safety Alert</title>
</head>

<body style="margin:0;padding:24px;background-color:#f1f5f9;
             font-family:Arial,sans-serif;color:#1e293b;">

    <div style="max-width:600px;margin:0 auto;
                background-color:#ffffff;border:1px solid #e2e8f0;
                border-radius:12px;overflow:hidden;">

        <div style="background-color:#16324F;color:#ffffff;
                    padding:24px;">

            <h1 style="margin:0;font-size:24px;">
                LIFEFILE
            </h1>

            <p style="margin:6px 0 0;font-size:14px;">
                Pharmacovigilance
            </p>
        </div>

        <div style="padding:28px;">

            <div style="background-color:#fffbeb;
                        border:1px solid #fde68a;
                        border-radius:8px;padding:16px;">

                <h2 style="margin:0;color:#92400e;
                           font-size:20px;">
                    Important Medication Safety Alert
                </h2>
            </div>

            <p style="margin-top:24px;">
                Dear {{ $customerName }},
            </p>

            <p style="line-height:1.7;">
                We are contacting you regarding a medication
                safety concern associated with one or more
                products included in your purchase.
            </p>

            <p>
                <strong>Order ID:</strong> #{{ $orderId }}
            </p>

            <p>
                <strong>Affected lot:</strong> {{ $lotNumber }}
            </p>

            <h3 style="margin-top:24px;">
                Affected medications
            </h3>

            <table style="width:100%;border-collapse:collapse;
                          font-size:14px;">

                <thead>
                    <tr style="background-color:#f1f5f9;">
                        <th style="padding:12px;text-align:left;">
                            Medication
                        </th>

                        <th style="padding:12px;text-align:left;">
                            Lot
                        </th>

                        <th style="padding:12px;text-align:left;">
                            Quantity
                        </th>
                    </tr>
                </thead>

                <tbody>
                    @foreach ($medications as $medication)
                        <tr>
                            <td style="padding:12px;
                                       border-bottom:1px solid #e2e8f0;">
                                {{ $medication['name'] }}
                            </td>

                            <td style="padding:12px;
                                       border-bottom:1px solid #e2e8f0;">
                                {{ $medication['lot_number'] }}
                            </td>

                            <td style="padding:12px;
                                       border-bottom:1px solid #e2e8f0;">
                                {{ $medication['quantity'] }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <div style="margin-top:24px;padding:16px;
                        background-color:#f8fafc;
                        border-radius:8px;">

                <h3 style="margin-top:0;">
                    Recommended action
                </h3>

                <p style="line-height:1.7;margin-bottom:0;">
                    Please verify the lot number on your
                    medication packaging and contact your
                    dispensing pharmacy or healthcare
                    professional for further instructions.

                    Do not change or discontinue prescribed
                    treatment without professional guidance.
                </p>
            </div>

            <p style="margin-top:24px;line-height:1.7;">
                Your safety is our priority. Thank you for
                your attention to this notification.
            </p>

            <p>
                Kind regards,<br>
                <strong>Pharmacovigilance Team</strong>
            </p>
        </div>

        <div style="background-color:#f8fafc;padding:20px;
                    text-align:center;font-size:12px;
                    color:#64748b;">

            LifeFile — Pharmacovigilance Alert System
            <br>
            Automated medication safety notification
        </div>
    </div>
</body>
</html>