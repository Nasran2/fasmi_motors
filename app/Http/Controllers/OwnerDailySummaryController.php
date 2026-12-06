<?php

namespace App\Http\Controllers;

use App\Models\OwnerDailySummary;
use App\Models\OwnerSummarySetting;
use App\Models\SmsSetting;
use App\Services\OwnerDailySummaryService;
use App\Services\Sms\PhoneFormatter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;

class OwnerDailySummaryController extends Controller
{
    public function index(Request $request, OwnerDailySummaryService $service)
    {
        $data = $request->validate(['date' => 'nullable|date_format:Y-m-d|before_or_equal:today']);
        $date = $data['date'] ?? now('Asia/Colombo')->toDateString();

        return view('owner-summary.manage', [
            'date' => $date, 'snapshot' => $service->build($date), 'settings' => OwnerSummarySetting::instance(),
            'sections' => OwnerDailySummaryService::SECTIONS, 'gateway' => SmsSetting::instance(),
            'history' => OwnerDailySummary::orderByDesc('id')->limit(10)->get(),
        ]);
    }

    public function save(Request $request)
    {
        $data = $request->validate([
            'phone' => ['bail', 'required', 'string', 'max:30', function ($attribute, $value, $fail) {
                if (! PhoneFormatter::isValid(PhoneFormatter::format($value))) {
                    $fail('Enter a valid owner mobile number.');
                }
            }],
            'enabled' => 'required|boolean', 'pin' => ['nullable', 'regex:/^[0-9]{4}$/'],
            'sections' => 'required|array|min:1', 'sections.*' => ['required', Rule::in(array_keys(OwnerDailySummaryService::SECTIONS))],
        ]);
        $settings = OwnerSummarySetting::instance();
        $settings->fill(['phone' => $data['phone'], 'enabled' => $data['enabled'], 'sections' => array_values(array_unique($data['sections']))]);
        if (! empty($data['pin']) || ($data['pin'] ?? null) === '0000') {
            $settings->pin_hash = Hash::make($data['pin']);
        }
        $settings->save();

        return back()->with('success', 'Owner summary settings saved. Daily delivery is at 8:00 PM (Sri Lanka).');
    }

    public function send(Request $request, OwnerDailySummaryService $service)
    {
        $data = $request->validate(['date' => 'required|date_format:Y-m-d|before_or_equal:today']);
        $result = $service->send($data['date'], true);

        return $result['success'] ? back()->with('success', 'Owner summary SMS sent for '.$data['date'].'.')
            : back()->withErrors(['sms' => $result['error'] ?? 'The SMS could not be sent.']);
    }

    public function open(Request $request, string $token)
    {
        $report = $this->report($token);
        $settings = OwnerSummarySetting::instance();
        $grant = $request->session()->get('owner_summary_grant');
        $authorized = is_array($grant) && ($grant['report'] ?? null) === $report->id
            && ($grant['expires'] ?? 0) > now()->timestamp && hash_equals(hash('sha256', $settings->pin_hash), (string) ($grant['version'] ?? ''));

        return response()->view($authorized ? 'owner-summary.report' : 'owner-summary.pin', [
            'token' => $token, 'snapshot' => $authorized ? $report->snapshot : null,
            'sessionExpiresAt' => $authorized ? $grant['expires'] : null,
        ])->withHeaders($this->privateHeaders());
    }

    public function unlock(Request $request, string $token)
    {
        $report = $this->report($token);
        // One shared IP budget across every report prevents switching links to evade PIN limits.
        $key = 'owner-pin:'.hash('sha256', (string) $request->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return response()->json(['message' => 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.'], 429)->withHeaders($this->privateHeaders());
        }
        RateLimiter::hit($key, 300);
        $pin = $request->input('pin', '');
        $settings = OwnerSummarySetting::instance();
        if (! is_string($pin) || ! preg_match('/^[0-9]{4}$/', $pin) || ! Hash::check($pin, $settings->pin_hash)) {
            return response()->json(['message' => 'Incorrect PIN. Please try again.'], 422)->withHeaders($this->privateHeaders());
        }
        RateLimiter::clear($key);
        $request->session()->regenerate();
        $request->session()->put('owner_summary_grant', ['report' => $report->id, 'expires' => now()->timestamp + 1800, 'version' => hash('sha256', $settings->pin_hash)]);

        return response()->json(['success' => true])->withHeaders($this->privateHeaders());
    }

    public function lock(Request $request, string $token)
    {
        $this->report($token);
        $request->session()->forget('owner_summary_grant');

        return redirect()->route('owner-summary.open', $token)->withHeaders($this->privateHeaders());
    }

    private function report(string $token): OwnerDailySummary
    {
        abort_unless(preg_match('/^[a-zA-Z0-9]{64}$/', $token), 404);

        return OwnerDailySummary::where('token', $token)->firstOrFail();
    }

    private function privateHeaders(): array
    {
        return ['Cache-Control' => 'private, no-store, max-age=0', 'X-Robots-Tag' => 'noindex, nofollow, noarchive', 'Referrer-Policy' => 'no-referrer', 'X-Frame-Options' => 'DENY'];
    }
}
