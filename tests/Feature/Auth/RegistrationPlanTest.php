<?php

use App\Mail\NewBusinessRegistered;
use App\Models\Business;
use App\Models\BusinessCategory;
use App\Models\Plan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

function registrationPlan(array $overrides = []): Plan
{
    return Plan::query()->create(array_merge([
        'name' => 'Start',
        'code' => 'start',
        'version' => 3,
        'allowed_business_types' => ['beauty', 'dental', 'services', 'healthcare'],
        'price' => 7900,
        'monthly_price' => 7900,
        'yearly_price' => 79000,
        'currency' => 'AMD',
        'seats' => 1,
        'staff_limit' => 1,
        'duration_days' => 30,
        'locations' => 1,
        'features' => ['staff_limit' => 1, 'services_limit' => 10],
        'is_active' => true,
        'is_visible' => true,
        'sort_order' => 1,
    ], $overrides));
}

function registrationPayload(array $overrides = []): array
{
    return array_merge([
        'business_name' => 'Plan Test Studio',
        'business_phone' => '+37498408879',
        'business_address' => 'Yerevan, Armenia',
        'latitude' => 40.1772,
        'longitude' => 44.5035,
        'business_type' => 'beauty',
        'name' => 'Plan Test Owner',
        'email' => 'owner@example.com',
        'password' => 'SecurePassword123!',
        'password_confirmation' => 'SecurePassword123!',
        'legal_accepted' => true,
        'terms_version' => config('legal.terms_version'),
        'privacy_version' => config('legal.privacy_version'),
    ], $overrides);
}

beforeEach(function () {
    Mail::fake();
});

it('starts the trial with the visible self-serve plan selected on pricing', function () {
    registrationPlan();
    $studio = registrationPlan([
        'name' => 'Studio',
        'code' => 'studio',
        'price' => 14900,
        'monthly_price' => 14900,
        'yearly_price' => 149000,
        'seats' => 5,
        'staff_limit' => 5,
        'locations' => 2,
        'features' => ['staff_limit' => 5, 'services_limit' => 30],
        'sort_order' => 2,
    ]);

    $response = $this->postJson('/api/auth/register', registrationPayload([
        'plan_code' => 'studio',
    ]));

    $response->assertOk();
    $businessId = $response->json('user.business_id');

    $this->assertDatabaseHas('subscriptions', [
        'business_id' => $businessId,
        'plan_id' => $studio->id,
        'status' => 'trialing',
    ]);
    $this->assertDatabaseHas('business_locations', [
        'business_id' => $businessId,
        'latitude' => 40.1772,
        'longitude' => 44.5035,
        'is_primary' => true,
    ]);
    $this->assertDatabaseHas('users', [
        'email' => 'owner@example.com',
        'terms_version' => config('legal.terms_version'),
        'privacy_version' => config('legal.privacy_version'),
    ]);
});

it('requires acceptance of the current legal documents before registration', function () {
    registrationPlan();

    $this->postJson('/api/auth/register', registrationPayload([
        'legal_accepted' => false,
    ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('legal_accepted');

    $this->postJson('/api/auth/register', registrationPayload([
        'terms_version' => 'outdated',
    ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('terms_version');

    $this->assertDatabaseCount('businesses', 0);
});

it('rejects hidden or sales-assisted plans during self-service registration', function () {
    registrationPlan();
    registrationPlan([
        'name' => 'Custom',
        'code' => 'custom',
        'price' => 0,
        'monthly_price' => 0,
        'yearly_price' => 0,
        'staff_limit' => 999,
        'features' => ['staff_limit' => 999, 'custom_pricing' => true],
    ]);

    $this->postJson('/api/auth/register', registrationPayload([
        'plan_code' => 'custom',
    ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('plan_code');

    $this->assertDatabaseCount('businesses', 0);
});

it('registers without an address, asks for it in setup, and publishes only after it is given', function () {
    registrationPlan();
    $payload = registrationPayload();
    unset($payload['business_address'], $payload['latitude'], $payload['longitude']);

    $token = $this->postJson('/api/auth/register', $payload)->assertSuccessful()->json('token');
    $business = Business::query()->sole();
    $location = $business->locations()->sole();
    expect($business->address)->toBeNull()->and($location->address)->toBeNull()->and($location->latitude)->toBeNull();

    $this->withToken($token);
    $this->postJson('/api/business/complete-onboarding')
        ->assertUnprocessable()->assertJsonPath('code', 'address_required');
    expect((bool) $business->fresh()->is_onboarding_completed)->toBeFalse();

    // The map point is optional: without it the business is listed but not shown on the map.
    $this->patchJson("/api/business/locations/{$location->id}", ['address' => 'Երևան, Աբովյան 10'])->assertOk();
    $this->postJson('/api/business/complete-onboarding')->assertOk();
    $business->refresh();
    expect($business->address)->toBe('Երևան, Աբովյան 10')
        ->and((bool) $business->is_onboarding_completed)->toBeTrue()
        ->and((bool) $business->is_marketplace_visible)->toBeTrue();
    $this->getJson('/api/public/businesses')->assertOk()->assertJsonFragment(['slug' => $business->slug]);
    $this->getJson('/api/public/businesses/map')->assertOk()->assertJsonMissing(['slug' => $business->slug]);
});

it('offers clients the hours the owner chose in setup', function () {
    registrationPlan();
    $this->withToken($this->postJson('/api/auth/register', registrationPayload())->assertSuccessful()->json('token'));
    $business = Business::query()->sole();
    $service = $this->postJson('/api/services', [
        'name' => 'Manicure', 'duration_minutes' => 60, 'price' => 5000, 'is_active' => true, 'currency' => 'AMD',
    ])->assertSuccessful();
    $serviceId = $service->json('data.id') ?? $business->services()->sole()->id;

    // Sunday is closed at sign-up; Saturday has hours of its own.
    $this->putJson('/api/schedule', ['days' => [['weekday' => 6, 'is_closed' => false, 'start' => '10:00', 'end' => '15:00']]])->assertOk();
    $this->patchJson('/api/business/settings', ['work_start' => '11:00', 'work_end' => '21:00'])->assertOk();
    $this->postJson('/api/business/complete-onboarding')->assertOk();

    $slots = function (int $weekday) use ($business, $serviceId) {
        $date = now('Asia/Yerevan')->next($weekday)->toDateString();
        $times = collect($this->getJson("/api/public/businesses/{$business->fresh()->slug}/availability?service_id={$serviceId}&date={$date}")
            ->assertOk()->json('data'))->map(fn ($slot) => substr($slot['starts_at'], 11, 5))->sort()->values();

        return [$times->first(), $times->last()];
    };
    expect($slots(Carbon::WEDNESDAY))->toBe(['11:00', '20:00'])
        ->and($slots(Carbon::SATURDAY))->toBe(['11:00', '14:00'])
        ->and($slots(Carbon::SUNDAY))->toBe([null, null]);
});

it('tells the Vizit team about a new business', function () {
    config(['mail.admin_address' => 'team@example.com']);
    registrationPlan();

    $this->postJson('/api/auth/register', registrationPayload())->assertSuccessful();

    Mail::assertSent(NewBusinessRegistered::class, function (NewBusinessRegistered $mail) {
        $mail->assertSeeInHtml('Plan Test Studio');
        $mail->assertSeeInHtml('tel:+37498408879', false);
        $mail->assertSeeInHtml('https://wa.me/37498408879', false);

        return $mail->hasTo('team@example.com') && $mail->hasReplyTo('owner@example.com');
    });
});

it('refuses half a map point', function () {
    registrationPlan();

    $this->postJson('/api/auth/register', registrationPayload(['longitude' => null]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('longitude');

    $this->assertDatabaseCount('businesses', 0);
});

it('still needs the address and the map point of a rental space, whose setup has no map', function () {
    $this->postJson('/api/auth/register', registrationPayload([
        'business_type' => 'rentals', 'vertical' => 'rentals',
        'business_address' => '', 'latitude' => null, 'longitude' => null,
    ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['business_address', 'latitude', 'longitude']);

    $this->assertDatabaseCount('businesses', 0);
});

it('stores a category from the selected business area during registration', function () {
    registrationPlan();
    $category = BusinessCategory::query()->updateOrCreate([
        'slug' => 'diagnostic-center',
    ], [
        'vertical' => 'healthcare',
        'name_hy' => 'Ախտորոշիչ կենտրոն',
        'name_ru' => 'Диагностический центр',
        'name_en' => 'Diagnostic center',
        'is_active' => true,
        'sort_order' => 10,
    ]);

    $response = $this->postJson('/api/auth/register', registrationPayload([
        'business_name' => 'Diagnostic Test Center',
        'business_type' => 'healthcare',
        'vertical' => 'healthcare',
        'business_category_slug' => 'diagnostic-center',
        'email' => 'diagnostic@example.com',
    ]));

    $response->assertOk();
    $this->assertDatabaseHas('businesses', [
        'id' => $response->json('user.business_id'),
        'vertical' => 'healthcare',
        'business_category_id' => $category->id,
    ]);
});
