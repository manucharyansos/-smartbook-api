<?php

use App\Mail\ContactRequestReceived;
use Illuminate\Support\Facades\Mail;

function contactPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Contact Person',
        'email' => 'contact@example.com',
        'phone' => '+37491000000',
        'message' => "First line\nSecond line",
        'privacy_accepted' => true,
        'privacy_version' => config('legal.privacy_version'),
    ], $overrides);
}

it('sends the contact form to the Vizit team without waiting for a queue worker', function () {
    Mail::fake();
    config(['mail.admin_address' => 'team@example.com']);

    $this->postJson('/api/contact-requests', contactPayload())->assertCreated();

    Mail::assertSent(ContactRequestReceived::class, function (ContactRequestReceived $mail) {
        // Renders the view: it was missing, so the message never reached anyone.
        $mail->assertSeeInHtml('Contact Person');
        $mail->assertSeeInHtml('tel:+37491000000', false);
        $mail->assertSeeInHtml('Second line');

        return $mail->hasTo('team@example.com') && $mail->hasReplyTo('contact@example.com');
    });
    $this->assertDatabaseHas('contact_requests', ['name' => 'Contact Person', 'status' => 'new']);
});

it('sends a contact request that has only a phone number', function () {
    Mail::fake();
    config(['mail.admin_address' => 'team@example.com']);

    $this->postJson('/api/contact-requests', contactPayload(['email' => null]))->assertCreated();

    Mail::assertSent(ContactRequestReceived::class, function (ContactRequestReceived $mail) {
        $mail->assertDontSeeInHtml('mailto:');

        return $mail->replyTo === [];
    });
});
