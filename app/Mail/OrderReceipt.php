<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The buyer's receipt, or with forTeam the dealership's copy of a new order. */
class OrderReceipt extends Mailable
{
    /** @param  array  $sale  The sale as the backend API returned it */
    public function __construct(public array $sale, public bool $forTeam = false) {}

    public function envelope(): Envelope
    {
        $car = $this->sale['car']['title'] ?? trim(($this->sale['car']['brand'] ?? '').' '.($this->sale['car']['model'] ?? ''));
        $buyer = $this->sale['buyer'];

        return new Envelope(
            subject: $this->forTeam
                ? "New order {$this->sale['id']}: {$car}, {$buyer['first_name']} {$buyer['last_name']}"
                : "Your receipt for the {$car} ({$this->sale['id']})",
            // The dealership's copy: replying writes to the buyer
            replyTo: $this->forTeam ? [new Address($buyer['email'], "{$buyer['first_name']} {$buyer['last_name']}")] : [],
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.order-receipt');
    }
}
