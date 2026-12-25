<?php

namespace App\Mail;

use App\Models\ContactRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class ContactRequestReceived extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public ContactRequest $contactRequest) {}

    public function build()
    {
        if ($this->contactRequest->email) {
            $this->replyTo($this->contactRequest->email, $this->contactRequest->name);
        }

        return $this->subject('Նոր հարցում Vizit-ից՝ ' . $this->contactRequest->name)
            ->view('emails.contact-request');
    }
}
