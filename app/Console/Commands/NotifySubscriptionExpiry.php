<?php

namespace App\Console\Commands;

use App\Models\Subscription;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

class NotifySubscriptionExpiry extends Command
{
    protected $signature = 'subscriptions:notify-expiry {--dry-run}';
    protected $description = 'Notify active owners before a trial or paid period ends';

    public function handle(): int
    {
        $today = now('Asia/Yerevan')->startOfDay();
        $failed = 0;
        $count = 0;
        $query = Subscription::query()->with('business.owner');
        $query->where(function ($query) use ($today) {
            foreach (['trialing' => 'trial_ends_at', 'active' => 'current_period_ends_at'] as $status => $column) {
                $query->orWhere(function ($q) use ($status, $column, $today) {
                    $q->where('status', $status)->whereBetween($column, [
                        $today->copy()->addDay()->setTimezone(config('app.timezone')),
                        $today->copy()->addDays(8)->setTimezone(config('app.timezone')),
                    ]);
                });
            }
        });

        foreach ($query->lazyById(100) as $sub) {
            $business = $sub->business;
            $owner = $business?->owner;
            $end = $sub->deadline()?->copy()->setTimezone('Asia/Yerevan');
            if (!$end || !$sub->isActive() || $business?->status !== 'active' ||
                !$owner?->is_active || !filter_var($owner->email, FILTER_VALIDATE_EMAIL)) continue;

            $days = (int) $today->diffInDays($end->copy()->startOfDay());
            if (!in_array($days, [7, 3, 1], true)) continue;
            $key = "subscription-reminder:{$sub->id}:{$sub->status}:{$end->timestamp}:{$days}";
            if ($this->option('dry-run')) {
                if (!Cache::has($key)) $this->line("Subscription #{$sub->id}, {$days} days");
                continue;
            }
            if (!Cache::add($key, 'sending', now()->addMinutes(30))) continue;
            $period = $sub->status === 'trialing' ? 'փորձաշրջանը' : 'վճարված ժամանակահատվածը';
            $subject = "Vizit | Ձեր {$period} կավարտվի {$days} օրից";
            $body = "Բարև Ձեզ։\n\n«{$business->name}» բիզնեսի {$period} կավարտվի "
                . $end->format('d.m.Y H:i') . " (Երևանի ժամանակով)։\n\n"
                . "Բաժանորդագրությունը կառավարելու համար այցելեք\nhttps://vizit.am/app/billing\n\nVizit";
            try {
                $sent = Mail::raw($body, fn ($mail) => $mail->to($owner->email)->subject($subject));
                if (!$sent) throw new \RuntimeException('Subscription reminder was not sent');
            } catch (\Throwable $error) {
                Cache::forget($key);
                report($error);
                $failed++;
                continue;
            }
            Cache::put($key, 'sent', $end);
            $count++;
        }
        $this->info("Sent: {$count}, failed: {$failed}");
        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
