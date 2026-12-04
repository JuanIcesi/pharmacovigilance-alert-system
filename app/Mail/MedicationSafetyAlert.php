<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class MedicationSafetyAlert extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  list<array{name: string, lot_number: string, quantity: int}>  $medications
     */
    public function __construct(
        public string $customerName,
        public int $orderId,
        public string $lotNumber,
        public array $medications,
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
            view: 'emails.medication-safety-alert',
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
