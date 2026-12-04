<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BulkMedicationSafetyAlert extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<int, array{id: int, purchase_date: string, medications: array<int, array{name: string, lot_number: string, quantity: int}>}>  $orders
     */
    public function __construct(
        public string $customerName,
        public string $lotNumber,
        public array $orders,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Important Medication Safety Alert'
                .' - Lot '.$this->lotNumber,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.bulk-medication-safety-alert',
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
