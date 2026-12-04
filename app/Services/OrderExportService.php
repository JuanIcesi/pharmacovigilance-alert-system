<?php

namespace App\Services;

use App\Models\Alert;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderExportService
{
    private const CHUNK_SIZE = 250;

    /**
     * @var array<int, string>
     */
    private const HEADERS = [
        'Order ID',
        'Customer ID',
        'Customer Name',
        'Email',
        'Phone',
        'Purchase Date',
        'Medication ID',
        'Medication Name',
        'Lot Number',
        'Quantity',
        'Alert Status',
        'Alert Sent At',
    ];

    public function __construct(
        private readonly OrderSearchService $orderSearchService
    ) {}

    /**
     * @param  array{lot: string, start_date: string, end_date: string}  $filters
     */
    public function download(array $filters): StreamedResponse
    {
        $filename = sprintf(
            'affected-orders-%s-%s.csv',
            $this->safeFilenameLot($filters['lot']),
            now()->format('Ymd')
        );

        return response()->streamDownload(
            function () use ($filters): void {
                $output = fopen('php://output', 'wb');

                if ($output === false) {
                    throw new RuntimeException(
                        'Unable to open the CSV output stream.'
                    );
                }

                try {
                    if (fwrite($output, "\xEF\xBB\xBF") === false) {
                        throw new RuntimeException(
                            'Unable to write the CSV byte order mark.'
                        );
                    }

                    $this->writeCsvRow($output, self::HEADERS);

                    $this->orderSearchService
                        ->query($filters)
                        ->chunk(
                            self::CHUNK_SIZE,
                            function (Collection $orders) use (
                                $filters,
                                $output
                            ): void {
                                $alerts = Alert::query()
                                    ->whereIn(
                                        'order_id',
                                        $orders->modelKeys()
                                    )
                                    ->where(
                                        'lot_number',
                                        $filters['lot']
                                    )
                                    ->get([
                                        'order_id',
                                        'status',
                                        'sent_at',
                                    ])
                                    ->keyBy('order_id');

                                foreach ($orders as $order) {
                                    /** @var Alert|null $alert */
                                    $alert = $alerts->get($order->id);

                                    $items = $order->items
                                        ->sortBy('id');

                                    foreach ($items as $item) {
                                        $this->writeOrderItemRow(
                                            $output,
                                            $order,
                                            $item,
                                            $alert
                                        );
                                    }
                                }
                            }
                        );
                } finally {
                    fclose($output);
                }
            },
            $filename,
            [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Cache-Control' => 'no-store, private',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }

    /**
     * @param  resource  $output
     */
    private function writeOrderItemRow(
        mixed $output,
        Order $order,
        OrderItem $item,
        ?Alert $alert
    ): void {
        $customer = $order->customer;
        $medication = $item->medication;

        $this->writeCsvRow($output, [
            $order->id,
            $customer->id,
            $this->neutralizeCsvFormula($customer->name),
            $this->neutralizeCsvFormula($customer->email),
            $this->neutralizeCsvFormula($customer->phone),
            $order->purchase_date->format('Y-m-d'),
            $medication->id,
            $this->neutralizeCsvFormula($medication->name),
            $this->neutralizeCsvFormula($medication->lot_number),
            $item->quantity,
            $alert?->status ?? 'not_alerted',
            $alert?->sent_at?->toISOString() ?? '',
        ]);
    }

    /**
     * @param  resource  $output
     * @param  array<int, int|string>  $row
     */
    private function writeCsvRow(mixed $output, array $row): void
    {
        $written = fputcsv(
            $output,
            $row,
            ',',
            '"',
            '',
            "\r\n"
        );

        if ($written === false) {
            throw new RuntimeException('Unable to write a CSV row.');
        }
    }

    private function neutralizeCsvFormula(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $dangerousPrefix = '/\A[ \p{Z}\x{200B}\x{2060}\x{FEFF}]*'
            .'[\x{0009}\x{000A}\x{000D}=+\-@'
            .'\x{FF0B}\x{FF0D}\x{FF1D}\x{FF20}'
            .'\x{2212}\x{FE63}]/u';

        if (preg_match($dangerousPrefix, $value) === 1) {
            return "'".$value;
        }

        return $value;
    }

    private function safeFilenameLot(string $lot): string
    {
        $asciiLot = Str::ascii($lot);
        $safeLot = preg_replace(
            '/[^A-Za-z0-9_-]+/',
            '-',
            $asciiLot
        ) ?? '';

        $safeLot = trim($safeLot, '-_');

        return $safeLot !== '' ? $safeLot : 'lot';
    }
}
