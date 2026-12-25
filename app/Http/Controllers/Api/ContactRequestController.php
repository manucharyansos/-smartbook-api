<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ContactRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use App\Mail\ContactRequestReceived;

class ContactRequestController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['nullable', 'required_without:phone', 'email', 'max:255'],
            'phone' => ['nullable', 'required_without:email', 'string', 'min:5', 'max:40'],
            'message' => ['required', 'string', 'min:3', 'max:5000'],
            'privacy_accepted' => ['required', 'accepted'],
            'privacy_version' => ['required', 'string', Rule::in([(string) config('legal.privacy_version')])],
        ]);

        $businessId = $request->user()?->business_id;

        $contactRequest = ContactRequest::create([
            'name' => trim($data['name']),
            'email' => isset($data['email']) ? mb_strtolower(trim($data['email'])) : null,
            'phone' => isset($data['phone']) ? trim($data['phone']) : null,
            'message' => trim($data['message']),
            'business_id' => $businessId,
            'status' => 'new',
            'privacy_accepted_at' => now(),
            'privacy_version' => $data['privacy_version'],
            'legal_acceptance_ip' => $request->ip(),
            'legal_acceptance_user_agent' => mb_substr((string) $request->userAgent(), 0, 1024),
        ]);

        // Sent at once, like the booking codes: on a server without a queue worker
        // a queued message would never reach us.
        try {
            $adminAddress = config('mail.admin_address');
            if ($adminAddress) {
                Mail::to($adminAddress)->send(new ContactRequestReceived($contactRequest));
            }
        } catch (\Throwable $e) {
            Log::error('Failed to send the contact email', [
                'contact_request_id' => $contactRequest->id,
                'exception' => $e::class,
            ]);
        }

        return response()->json([
            'message' => 'Հաղորդագրությունը հաջողությամբ ուղարկվեց',
        ], 201);
    }

    // Admin endpoints for managing contact requests
    public function index(Request $request)
    {
        $this->authorize('viewAny', ContactRequest::class);

        $query = ContactRequest::with('business') // Փոխել salon-ից business
        ->orderBy('created_at', 'desc');

        // Filter by business_id if provided
        if ($request->has('business_id')) {
            $query->where('business_id', $request->business_id);
        }

        // Filter by status
        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        $requests = $query->paginate(20);

        return response()->json($requests);
    }

    public function markAsRead(ContactRequest $contactRequest)
    {
        $this->authorize('update', $contactRequest);

        $contactRequest->update(['status' => 'read']);

        return response()->json([
            'message' => 'Հաղորդագրությունը նշվեց որպես կարդացված'
        ]);
    }

    public function show(ContactRequest $contactRequest)
    {
        $this->authorize('view', $contactRequest);

        return response()->json([
            'data' => $contactRequest->load('business') // Փոխել salon-ից business
        ]);
    }

    public function destroy(ContactRequest $contactRequest)
    {
        $this->authorize('delete', $contactRequest);

        $contactRequest->delete();

        return response()->json([
            'message' => 'Հաղորդագրությունը ջնջվեց'
        ]);
    }
}
