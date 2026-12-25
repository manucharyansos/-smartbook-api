<?php

namespace App\Mail;

use App\Models\Business;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Tells the Vizit team about a new business, so that someone can call and help with the setup. */
class NewBusinessRegistered extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $owner,
        public Business $business,
    ) {}

    /** Never throws: sign-up must succeed even when the mail cannot be sent. */
    public static function notifyTeam(User $owner): void
    {
        $address = config('mail.admin_address');
        if (!$address || !$owner->business) {
            return;
        }

        try {
            Mail::to($address)->send(new self($owner, $owner->business));
        } catch (\Throwable $e) {
            Log::warning('The new business alert was not sent.', [
                'business_id' => $owner->business_id,
                'exception' => $e::class,
            ]);
        }
    }

    public function build()
    {
        $category = $this->business->category;

        return $this
            ->subject('Նոր բիզնես Vizit-ում՝ ' . $this->business->name)
            ->replyTo($this->owner->email, $this->owner->name)
            ->view('emails.new_business_registered')
            ->with([
                'categoryName' => $this->business->custom_category_name ?: $category?->name_hy,
                'whatsappUrl' => 'https://wa.me/' . preg_replace('/\D+/', '', (string) $this->business->phone),
                'adminUrl' => rtrim((string) config('app.frontend_url'), '/') . '/admin/businesses',
                'registeredWith' => match ($this->owner->provider) {
                    'google' => 'Google',
                    'facebook' => 'Facebook',
                    default => 'էլ. փոստ և գաղտնաբառ',
                },
            ]);
    }
}
