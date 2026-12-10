<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A "Sell your car" request or a question about a car, for the dealership. */
class Enquiry extends Mailable
{
    /** @param  array  $enquiry  Checked fields from EnquiryController */
    public function __construct(public array $enquiry) {}

    public function envelope(): Envelope
    {
        $e = $this->enquiry;

        return new Envelope(subject: $e['type'] === 'sell'
            ? "Sell your car: {$e['year']} {$e['brand']} {$e['model']}, {$e['name']}"
            : "Question about the {$e['car_name']}, {$e['name']}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.enquiry');
    }
}
