<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

final class SigningMail extends Mailable
{
    public function __construct(public int $booking, public string $number, public string $event) {}

    public function build()
    {
        $url = rtrim(config('app.frontend_url') ?: config('app.url'), '/').'/profile?section=reservations&booking='.$this->booking.'&target=contract';

        return $this->subject(__('signing.subject').' · '.$this->number)
            ->text('emails.signing', ['url' => $url]);
    }
}
