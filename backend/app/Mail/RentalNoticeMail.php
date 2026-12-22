<?php

namespace App\Mail;

use App\Claims\RentalNotices;
use Illuminate\Mail\Mailable;

final class RentalNoticeMail extends Mailable
{
    public function __construct(public int $booking, public string $event, private bool $admin) {}

    public function build()
    {
        $path = $this->admin ? '/admin/claims?q='.$this->booking.'&claim='.$this->booking
            : '/profile?section=reservations&booking='.$this->booking.'&target='.RentalNotices::target($this->event);

        return $this->subject('EasyRent #'.$this->booking.' · '.__('claims.'.$this->event))
            ->text('emails.rental-notice', ['url' => rtrim(config('app.frontend_url') ?: config('app.url'), '/').$path]);
    }
}
