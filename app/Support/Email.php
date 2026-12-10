<?php

namespace App\Support;

use App\Mail\Enquiry;
use App\Mail\OrderReceipt;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The site's emails, sent by this server (Gmail SMTP, see MAIL_* in .env): a receipt to the
 * buyer with a copy to the dealership, and "Sell your car" requests and car questions to the
 * dealership's inbox (RIVA_INBOX). Without mail settings (the static copy) nothing is sent.
 */
class Email
{
    public static function enabled(): bool
    {
        return ! in_array(config('mail.default'), ['log', 'array', null], true) && config('riva.inbox');
    }

    /** After the backend accepted a sale: receipt to the buyer, copy to the dealership. */
    public static function orderPlaced(array $sale): void
    {
        if (! self::enabled()) {
            return;
        }
        // The sale is paid whatever happens here, so a mail problem is logged, never shown
        try {
            Mail::to($sale['buyer']['email'], trim($sale['buyer']['first_name'].' '.$sale['buyer']['last_name']))
                ->send(new OrderReceipt($sale));
            Mail::to(config('riva.inbox'))->send(new OrderReceipt($sale, forTeam: true));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** A "Sell your car" request or a question about a car, to the dealership's inbox. */
    public static function enquiry(array $enquiry): void
    {
        Mail::to(config('riva.inbox'))->send(new Enquiry($enquiry));
    }
}
