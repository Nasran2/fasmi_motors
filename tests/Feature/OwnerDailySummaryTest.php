<?php

use App\Models\Account;
use App\Models\BikeIntake;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\JobAdvance;
use App\Models\JobCard;
use App\Models\OwnerDailySummary;
use App\Models\OwnerSummarySetting;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\SmsLog;
use App\Models\SmsSetting;
use App\Models\User;
use App\Services\OwnerDailySummaryService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->travelTo(now('Asia/Colombo')->setDate(2026, 12, 7)->setTime(19, 55));
    Http::preventStrayRequests();
    $this->smsResponse = 'OK:OWNER-TEST';
    Http::fake(fn () => Http::response($this->smsResponse, 200));
    config(['app.url' => 'https://garage.example.com']);
    $this->user = User::factory()->create();
    Account::ensureSystemAccounts('workshop');
    SmsSetting::instance()->update(['enabled' => true, 'auto_sms_enabled' => false, 'manual_sms_enabled' => true, 'textit_id' => 'test', 'textit_password' => 'test']);
    OwnerSummarySetting::instance()->update(['phone' => '0771234567']);
});

function ownerSummaryFixtureJob(User $user, string $suffix = '1'): JobCard
{
    $customer = Customer::create(['name' => 'Owner test customer '.$suffix, 'phone' => '0771111111']);
    $bike = $customer->bikes()->create(['number' => 'OWNER-'.$suffix, 'model' => 'Honda']);
    $intake = BikeIntake::withoutEvents(fn () => BikeIntake::create(['intake_number' => 'OWNER-IN-'.$suffix, 'intake_date' => today()->toDateString(), 'bike_id' => $bike->id, 'complaint' => 'Service check', 'created_by' => $user->id]));

    return JobCard::withoutEvents(fn () => JobCard::create(['number' => 'OWNER-JOB-'.$suffix, 'bike_intake_id' => $intake->id, 'status' => 'Assigned', 'parts_total' => 3000, 'labor_total' => 2000, 'created_by' => $user->id]));
}

function ownerSummaryFixtureReport(string $date = '2026-12-07'): OwnerDailySummary
{
    return OwnerDailySummary::create(['summary_date' => $date, 'token' => Str::random(64), 'snapshot' => app(OwnerDailySummaryService::class)->build($date)]);
}

test('owner report hides all data until PIN is entered and never grants staff access', function () {
    ownerSummaryFixtureJob($this->user);
    $report = ownerSummaryFixtureReport();
    $this->get(route('owner-summary.open', $report->token))->assertOk()->assertSeeText('Owner PIN')->assertDontSeeText('OWNER-1')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive')->assertHeader('Referrer-Policy', 'no-referrer');
    $this->postJson(route('owner-summary.unlock', $report->token), ['pin' => '0000'])->assertOk()->assertJson(['success' => true]);
    $this->get(route('owner-summary.open', $report->token))->assertOk()->assertSeeText('OWNER-1')->assertSeeText('Your daily summary');
    $this->assertGuest();
    $this->get(route('owner-summary.manage'))->assertRedirect(route('login'));
    $this->post(route('owner-summary.lock', $report->token))->assertRedirect();
    $this->get(route('owner-summary.open', $report->token))->assertSeeText('Owner PIN')->assertDontSeeText('OWNER-1');
});

test('PIN attempts share a rate limit across links and wrong or malformed PINs do not unlock', function () {
    $first = ownerSummaryFixtureReport();
    $second = ownerSummaryFixtureReport();
    foreach (['1234', ['invalid'], '000', '9999', '1111'] as $pin) {
        $this->postJson(route('owner-summary.unlock', $first->token), ['pin' => $pin])->assertUnprocessable();
    }
    $this->postJson(route('owner-summary.unlock', $second->token), ['pin' => '0000'])->assertStatus(429);
    $this->travel(301)->seconds();
    $this->postJson(route('owner-summary.unlock', $second->token), ['pin' => '0000'])->assertOk();
    $this->get(route('owner-summary.open', $first->token))->assertSeeText('Owner PIN');
});

test('PIN grants expire and changing the PIN revokes existing owner sessions', function () {
    $report = ownerSummaryFixtureReport();
    $this->postJson(route('owner-summary.unlock', $report->token), ['pin' => '0000'])->assertOk();
    OwnerSummarySetting::instance()->update(['pin_hash' => Hash::make('1234')]);
    $this->get(route('owner-summary.open', $report->token))->assertSeeText('Owner PIN');
    $this->postJson(route('owner-summary.unlock', $report->token), ['pin' => '1234'])->assertOk();
    $this->travel(31)->minutes();
    $this->get(route('owner-summary.open', $report->token))->assertSeeText('Owner PIN');
    $this->get(route('owner-summary.open', Str::random(64)))->assertNotFound();
});

test('daily totals use bill and payment dates, split job receipts and count billed advances only once', function () {
    $this->actingAs($this->user)->withOpenCashier();
    $job = ownerSummaryFixtureJob($this->user);
    $this->post(route('jobs.advances.store', $job), ['advance_amount' => 1000, 'advance_method' => 'Cash', 'advance_account_id' => Account::systemAccount('main')->id, 'advance_paid_at' => '2026-12-07', 'send_advance_sms' => 0])->assertSessionHasNoErrors();
    $this->post(route('jobs.invoice', $job), ['payments' => [['amount' => 4000, 'method' => 'Cash', 'account_id' => Account::systemAccount('main')->id]]])->assertSessionHasNoErrors();
    expect(JobAdvance::sole()->payment_id)->not->toBeNull();
    $parts = Invoice::withoutEvents(fn () => Invoice::create(['number' => 'ONLY-PARTS', 'invoice_type' => 'Parts Sale', 'bill_date' => '2026-12-07', 'status' => 'Unpaid', 'subtotal' => 900, 'total' => 900, 'public_token' => Str::random(64), 'created_by' => $this->user->id]));
    Invoice::withoutEvents(fn () => Invoice::create(['number' => 'CANCELLED-PARTS', 'invoice_type' => 'Parts Sale', 'bill_date' => '2026-12-07', 'status' => 'Cancelled', 'subtotal' => 5000, 'total' => 5000, 'public_token' => Str::random(64), 'created_by' => $this->user->id]));
    Invoice::withoutEvents(fn () => Invoice::create(['number' => 'OLD-PARTS', 'invoice_type' => 'Parts Sale', 'bill_date' => '2026-12-06', 'status' => 'Unpaid', 'subtotal' => 6000, 'total' => 6000, 'public_token' => Str::random(64), 'created_by' => $this->user->id]));
    Expense::create(['expense_date' => '2026-12-07', 'category' => 'Rent', 'account_id' => Account::systemAccount('main')->id, 'amount' => 250, 'payment_method' => 'Cash', 'created_by' => $this->user->id]);
    $snapshot = app(OwnerDailySummaryService::class)->build('2026-12-07');
    expect($snapshot['sections']['intakes']['total'])->toBe(1)
        ->and($snapshot['sections']['parts_sales']['total'])->toBe(900.0)
        ->and($snapshot['sections']['job_payments']['total'])->toBe(4000.0)
        ->and($snapshot['sections']['advances']['total'])->toBe(1000.0)
        ->and($snapshot['sections']['expenses']['total'])->toBe(250.0)
        ->and($snapshot['sections']['waiting']['total'])->toBe(0)
        ->and($snapshot['sections']['unfinished']['total'])->toBe(0)
        ->and($snapshot['job_allocation']['main'])->toBe(2000.0)
        ->and($snapshot['job_allocation']['spare_parts'])->toBe(2000.0);
    $this->withSession(['shop_mode' => 'helmet']);
    expect(app(OwnerDailySummaryService::class)->build('2026-12-07')['sections']['parts_sales']['total'])->toBe(900.0);
    Http::assertNothingSent();
});

test('queue counts include older waiting intakes and unfinished jobs and low stock includes zero stock', function () {
    $job = ownerSummaryFixtureJob($this->user);
    $job->intake->update(['intake_date' => '2026-12-06']);
    BikeIntake::withoutEvents(fn () => BikeIntake::create(['intake_number' => 'WAITING-OLD', 'intake_date' => '2026-12-05', 'bike_id' => $job->bike->id, 'complaint' => 'Waiting', 'created_by' => $this->user->id]));
    $category = ProductCategory::create(['name' => 'Owner parts']);
    for ($i = 1; $i <= 12; $i++) {
        Product::create(['code' => 'OWNER-PART-'.$i, 'name' => 'Owner low part '.$i, 'category_id' => $category->id, 'unit' => 'pcs', 'active' => true, 'minimum_stock' => 2]);
    }
    $snapshot = app(OwnerDailySummaryService::class)->build('2026-12-07');
    expect($snapshot['sections']['intakes']['total'])->toBe(0)->and($snapshot['sections']['waiting']['total'])->toBe(1)
        ->and($snapshot['sections']['unfinished']['total'])->toBe(1)->and($snapshot['sections']['low_stock']['total'])->toBe(12);
    $report = ownerSummaryFixtureReport();
    $this->postJson(route('owner-summary.unlock', $report->token), ['pin' => '0000'])->assertOk();
    $this->get(route('owner-summary.open', $report->token))->assertOk()->assertSeeText('See more (2 remaining)');
});

test('automatic delivery waits until 8 PM, deduplicates, and manual dated sends do not suppress it', function () {
    SmsSetting::instance()->update(['auto_sms_enabled' => true]);
    $this->artisan('owner-summary:send --scheduled')->assertSuccessful();
    Http::assertNothingSent();
    expect(OwnerSummarySetting::instance()->scheduler_checked_at)->not->toBeNull();
    $this->actingAs($this->user);
    $this->post(route('owner-summary.send'), ['date' => '2026-12-06'])->assertSessionHasNoErrors();
    $this->post(route('owner-summary.send'), ['date' => '2026-12-07'])->assertSessionHasNoErrors();
    $this->travel(5)->minutes();
    $this->artisan('owner-summary:send --scheduled')->assertSuccessful();
    $this->artisan('owner-summary:send --scheduled')->assertSuccessful();
    Http::assertSentCount(3);
    expect(OwnerDailySummary::where('delivery_mode', 'automatic')->whereNotNull('sent_at')->count())->toBe(1);
    $this->assertDatabaseHas('sms_logs', ['module' => 'Owner daily summary', 'status' => 'sent']);
    expect(SmsLog::first()->message)->toContain('2026-12-06', 'PIN-protected details: https://garage.example.com/owner-summary/')->not->toContain('0000');
});

test('failed sends keep immutable reports, retry at most three times and can be manually resent', function () {
    SmsSetting::instance()->update(['auto_sms_enabled' => true]);
    $this->smsResponse = 'ERROR:insufficient credit';
    $service = app(OwnerDailySummaryService::class);
    expect($service->send('2026-12-07')['success'])->toBeFalse();
    $saved = OwnerDailySummary::first()->snapshot;
    $service->send('2026-12-07');
    Http::assertSentCount(1);
    for ($i = 0; $i < 3; $i++) {
        $this->travel(16)->minutes();
        $service->send('2026-12-07');
    }
    Http::assertSentCount(3);
    expect(OwnerDailySummary::whereNotNull('sent_at')->count())->toBe(0)->and(OwnerDailySummary::first()->snapshot)->toBe($saved);
    $this->smsResponse = 'OK:RECOVERY';
    expect($service->send('2026-12-07', true)['success'])->toBeTrue();
    expect(OwnerDailySummary::whereNotNull('sent_at')->count())->toBe(1);
});

test('gateway, phone, public URL and opt out settings prevent sending', function () {
    $service = app(OwnerDailySummaryService::class);
    expect($service->send('2026-12-07')['success'])->toBeFalse();
    SmsSetting::instance()->update(['auto_sms_enabled' => true]);
    OwnerSummarySetting::instance()->update(['enabled' => false]);
    expect($service->send('2026-12-07')['status'])->toBe('disabled');
    OwnerSummarySetting::instance()->update(['enabled' => true, 'phone' => null]);
    expect($service->send('2026-12-07')['success'])->toBeFalse();
    OwnerSummarySetting::instance()->update(['phone' => '0771234567']);
    config(['app.url' => 'http://localhost']);
    expect($service->send('2026-12-07', true)['success'])->toBeFalse();
    Http::assertNothingSent();
});

test('management validates settings and dates and enforces financial SMS permissions', function () {
    $this->actingAs($this->user);
    $this->get(route('owner-summary.manage'))->assertOk()->assertSeeText('Delivery setup');
    $data = ['phone' => '0771234567', 'enabled' => 1, 'pin' => '2468', 'sections' => ['intakes', 'expenses']];
    $this->post(route('owner-summary.settings'), $data)->assertSessionHasNoErrors();
    expect(Hash::check('2468', OwnerSummarySetting::instance()->pin_hash))->toBeTrue();
    expect(array_keys(app(OwnerDailySummaryService::class)->build('2026-12-07')['sections']))->toBe(['intakes', 'expenses']);
    $this->post(route('owner-summary.settings'), array_replace($data, ['pin' => '12345']))->assertSessionHasErrors('pin');
    $this->post(route('owner-summary.send'), ['date' => '2026-12-08'])->assertSessionHasErrors('date');
    $this->artisan('owner-summary:send --date=2026-02-30')->assertFailed();
    $viewer = Role::create(['name' => 'Owner summary viewer', 'permissions' => ['account.daily_closing']]);
    $this->actingAs(User::factory()->create(['role_id' => $viewer->id]));
    $this->get(route('owner-summary.manage'))->assertOk()->assertDontSee('Save delivery settings');
    $this->post(route('owner-summary.send'), ['date' => '2026-12-07'])->assertForbidden();
    $this->post(route('owner-summary.settings'), $data)->assertForbidden();
    $noAccess = Role::create(['name' => 'No owner summaries', 'permissions' => []]);
    $this->actingAs(User::factory()->create(['role_id' => $noAccess->id]));
    $this->get(route('owner-summary.manage'))->assertForbidden();
    Http::assertNothingSent();
});

test('explicit job receipt destinations override the usual service and parts allocation', function () {
    $job = ownerSummaryFixtureJob($this->user);
    $invoice = Invoice::withoutEvents(fn () => Invoice::create([
        'number' => 'OWNER-ROUTED-BILL', 'job_card_id' => $job->id, 'invoice_type' => 'Job Card',
        'subtotal' => 5000, 'total' => 5000, 'labor_amount' => 2000, 'parts_amount' => 3000,
        'status' => 'Partial', 'public_token' => Str::random(64), 'created_by' => $this->user->id,
    ]));
    foreach (['main' => 300, 'bank' => 700, 'spare_parts_cashier' => 200] as $destination => $amount) {
        Payment::withoutEvents(fn () => Payment::create([
            'number' => 'OWNER-ROUTED-'.$destination, 'invoice_id' => $invoice->id,
            'amount' => $amount, 'method' => 'Cash', 'status' => 'Completed',
            'receiving_account' => $destination, 'paid_at' => now(), 'created_by' => $this->user->id,
        ]));
    }
    $snapshot = app(OwnerDailySummaryService::class)->build('2026-12-07');
    expect($snapshot['sections']['job_payments']['total'])->toBe(1200.0)
        ->and($snapshot['job_allocation'])->toBe(['main' => 300.0, 'spare_parts' => 200.0, 'washing' => 0.0, 'bank' => 700.0]);
});

test('a fifteen minute hosting cron remains healthy between expected runs', function () {
    $this->actingAs($this->user);
    OwnerSummarySetting::instance()->update(['scheduler_checked_at' => now()->subMinutes(15)]);
    $this->get(route('owner-summary.manage'))->assertOk()->assertSeeText('Scheduler: Running');
    $this->travel(6)->minutes();
    $this->get(route('owner-summary.manage'))->assertOk()->assertSeeText('No recent scheduler check.');
    Http::assertNothingSent();
});
