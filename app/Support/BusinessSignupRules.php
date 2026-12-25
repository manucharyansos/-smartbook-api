<?php

namespace App\Support;

/** Validation shared by the email and the social (Google, Facebook) business sign-up. */
class BusinessSignupRules
{
    /**
     * The address and the map point are asked for in the setup step, after the account exists:
     * asking for them first made sign-up long, above all on a phone. A business still cannot be
     * published without an address (BusinessOnboardingController::complete).
     * The setup of a rental space has no map, so a space gives both at sign-up.
     */
    public static function location(mixed $businessType): array
    {
        $isRental = is_string($businessType) && BusinessVertical::normalize($businessType) === BusinessVertical::RENTALS;
        $presence = $isRental ? 'required' : 'nullable';

        return [
            'business_address' => [$presence, 'string', 'max:255'],
            'latitude' => [$presence, 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => [$presence, 'required_with:latitude', 'numeric', 'between:-180,180'],
        ];
    }
}
