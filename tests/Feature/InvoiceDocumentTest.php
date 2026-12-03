<?php

use App\Models\Account;
use App\Models\BikeIntake;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\Product;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Store;
use App\Models\StoreStock;
use App\Models\Technician;
use App\Models\User;
use App\Support\InvoiceDocument;
use App\Support\ThermalReceipt;

test('job card invoices preserve vehicle technician and service details in both paper formats', function () {
    $user = User::factory()->create();
    $customer = Customer::create(['name' => 'Workshop Customer', 'phone' => '0776000002', 'active' => true]);
    $bike = $customer->bikes()->create(['number' => 'WP BILL 100', 'model' => 'Yamaha FZ']);
    $intake = BikeIntake::create(['intake_number' => 'IN-DOC-001', 'bike_id' => $bike->id, 'complaint' => 'Service test', 'created_by' => $user->id]);
    $technician = Technician::create(['name' => 'Document Technician', 'phone' => '0776000003', 'active' => true]);
    $job = JobCard::create(['number' => 'JOB-DOC-001', 'bike_intake_id' => $intake->id, 'main_technician_id' => $technician->id, 'status' => 'Completed', 'priority' => 'Normal', 'created_by' => $user->id]);
    $invoice = Invoice::create(['number' => 'INV-DOC-JOB', 'job_card_id' => $job->id, 'customer_id' => $customer->id, 'invoice_type' => 'Job Card Bill', 'service_amount' => 700, 'subtotal' => 700, 'total' => 700, 'due_amount' => 700, 'public_token' => 'job-document-token', 'created_by' => $user->id]);
    $this->actingAs($user)->withOpenCashier();

    foreach (['a4' => [595.28, 841.89], 'a5' => [419.53, 595.28]] as $format => [$width, $height]) {
        $this->get(route('invoices.public', ['token' => $invoice->public_token, 'format' => $format]))
            ->assertOk()->assertSeeText('Service Invoice')->assertSeeText('WP BILL 100')
            ->assertSeeText('Document Technician')->assertSeeText('JOB-DOC-001')->assertSeeText('700.00');
        $response = $this->get(route('sales.invoices.pdf', ['invoice' => $invoice, 'format' => $format]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        preg_match('/\/MediaBox\s*\[\s*0(?:\.0+)?\s+0(?:\.0+)?\s+([\d.]+)\s+([\d.]+)\s*\]/', $response->getContent(), $box);
        expect(round((float) $box[1], 2))->toBe($width)->and(round((float) $box[2], 2))->toBe($height);
    }
});

test('quotation and bill have printable previews and downloadable PDFs', function () {
    $user = User::factory()->create();
    $store = Store::create(['name' => 'Document Store', 'active' => true]);
    $account = Account::create(['code' => 'DOC-BANK', 'name' => 'Document Bank', 'type' => 'bank', 'active' => true]);
    $product = Product::create(['code' => 'DOC-001', 'name' => 'Premium Brake Pad', 'cost_price' => 50, 'selling_price' => 125, 'active' => true]);
    StoreStock::create(['store_id' => $store->id, 'product_id' => $product->id, 'quantity' => 5]);

    foreach (['Quotation', 'Parts Sale'] as $type) {
        $payload = [
            'customer_mode' => 'walkin', 'store_id' => $store->id, 'invoice_type' => $type,
            'paid_amount' => $type === 'Quotation' ? 0 : 125,
            'payment_method' => $type === 'Quotation' ? null : 'Card',
            'account_id' => $type === 'Quotation' ? null : $account->id,
            'customer_note' => 'Customer-facing note', 'internal_note' => 'Staff-only note',
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 125]],
        ];
        $invoiceId = $this->actingAs($user)->withOpenCashier()->postJson(route('sales.parts.store'), $payload)
            ->assertOk()->json('invoice_id');
        $invoice = Invoice::findOrFail($invoiceId);

        $this->get(route('invoices.public', $invoice->public_token))->assertOk()
            ->assertSeeText('Premium Brake Pad')->assertSeeText('Customer-facing note')
            ->assertDontSeeText('Staff-only note')->assertSeeText('Download PDF')
            ->assertSeeText('Yamaha Authorized Dealer');

        foreach (['a4' => [595.28, 841.89], 'a5' => [419.53, 595.28]] as $format => [$width, $height]) {
            $this->get(route('invoices.public', ['token' => $invoice->public_token, 'format' => $format]))
                ->assertOk()->assertSee(route('invoices.public.pdf', ['token' => $invoice->public_token, 'format' => $format]), false);
            foreach ([route('sales.invoices.pdf', ['invoice' => $invoice, 'format' => $format]), route('invoices.public.pdf', ['token' => $invoice->public_token, 'format' => $format])] as $url) {
                $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
                expect(substr($response->getContent(), 0, 4))->toBe('%PDF');
                preg_match('/\/MediaBox\s*\[\s*0(?:\.0+)?\s+0(?:\.0+)?\s+([\d.]+)\s+([\d.]+)\s*\]/', $response->getContent(), $box);
                expect(round((float) $box[1], 2))->toBe($width)->and(round((float) $box[2], 2))->toBe($height);
            }
        }
    }
});

test('public PDF access respects invoice download setting', function () {
    $user = User::factory()->create();
    $store = Store::create(['name' => 'Setting Store', 'active' => true]);
    $product = Product::create(['code' => 'DOC-002', 'name' => 'Setting Part', 'selling_price' => 20, 'active' => true]);
    $invoiceId = $this->actingAs($user)->withOpenCashier()->postJson(route('sales.parts.store'), [
        'customer_mode' => 'walkin', 'store_id' => $store->id, 'invoice_type' => 'Quotation', 'paid_amount' => 0,
        'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 20]],
    ])->assertOk()->json('invoice_id');
    $invoice = Invoice::findOrFail($invoiceId);
    Setting::create(['group' => 'invoice', 'key' => 'public_pdf_download', 'value' => '0']);

    $this->get(route('invoices.public', $invoice->public_token))->assertOk()->assertDontSeeText('Download PDF');
    $this->get(route('invoices.public.pdf', $invoice->public_token))->assertForbidden();
    $this->get(route('sales.invoices.pdf', $invoice))->assertOk()->assertHeader('Content-Type', 'application/pdf');
});

test('saved due visibility applies to reopened parts bills and every document format without changing balances', function () {
    $user = User::factory()->create();
    $invoice = Invoice::create([
        'number' => 'INV-DUE-VISIBILITY', 'invoice_type' => 'Parts Sale',
        'subtotal' => 100, 'total' => 100, 'paid_amount' => 35, 'due_amount' => 65,
        'status' => 'Partially Paid', 'public_token' => 'due-visibility-token', 'created_by' => $user->id,
    ]);
    $this->actingAs($user)->withOpenCashier();
    expect(InvoiceDocument::data($invoice)['showDueAmounts'])->toBeTrue();
    $this->get(route('system-settings.invoice-settings'))->assertOk()
        ->assertSeeText('Show due amounts on generated bills');

    foreach ([0, 1] as $visible) {
        $this->post(route('system-settings.save'), ['group' => 'invoice', 'show_due_invoice' => $visible])
            ->assertSessionHasNoErrors()->assertRedirect();
        expect(Setting::valueFor('show_due_invoice'))->toBe((string) $visible);
        foreach (['a4', 'a5', '80mm'] as $format) {
            $response = $this->get(route('invoices.public', ['token' => $invoice->public_token, 'format' => $format]))
                ->assertOk()->assertSeeText('100.00')->assertSeeText('35.00');
            $label = $format === '80mm' ? 'Balance Due' : 'Balance due';
            if ($visible) {
                $response->assertSeeText($label)->assertSeeText('65.00');
            } else {
                $response->assertDontSeeText($label)->assertDontSeeText('65.00');
            }
            $data = InvoiceDocument::data($invoice, pdfMode: true);
            $pdfHtml = view($format === '80mm' ? 'invoices.thermal' : 'invoices.public', $data)->render();
            expect(str_contains($pdfHtml, $label))->toBe((bool) $visible);
            foreach ([
                route('invoices.public.pdf', ['token' => $invoice->public_token, 'format' => $format]),
                route('sales.invoices.pdf', ['invoice' => $invoice, 'format' => $format]),
            ] as $url) {
                $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
            }
        }
    }
    $invoice->refresh();
    expect((float) $invoice->due_amount)->toBe(65.0)
        ->and((float) $invoice->paid_amount)->toBe(35.0)
        ->and((float) $invoice->total)->toBe(100.0)->and($invoice->status)->toBe('Partially Paid');
});

test('invoice due visibility rejects invalid values and preserves the last saved choice', function () {
    $this->actingAs(User::factory()->create())->withOpenCashier();
    Setting::create(['group' => 'invoice', 'key' => 'show_due_invoice', 'value' => '0']);
    $this->post(route('system-settings.save'), ['group' => 'invoice', 'show_due_invoice' => 'invalid'])
        ->assertSessionHasErrors('show_due_invoice');
    expect(Setting::valueFor('show_due_invoice'))->toBe('0');
});

test('POS cashier can download their own document without invoice-list access', function () {
    $role = Role::create(['name' => 'POS Cashier', 'permissions' => ['sales.parts_sales']]);
    $cashier = User::factory()->create(['role_id' => $role->id]);
    $otherCashier = User::factory()->create(['role_id' => $role->id]);
    $store = Store::create(['name' => 'Cashier Store', 'active' => true]);
    $product = Product::create(['code' => 'DOC-003', 'name' => 'Cashier Part', 'selling_price' => 50, 'active' => true]);

    $invoiceId = $this->actingAs($cashier)->withOpenCashier()->postJson(route('sales.parts.store'), [
        'customer_mode' => 'walkin', 'store_id' => $store->id, 'invoice_type' => 'Quotation', 'paid_amount' => 0,
        'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 50]],
    ])->assertOk()->json('invoice_id');
    $invoice = Invoice::findOrFail($invoiceId);

    $this->get(route('sales.invoices.pdf', $invoice))->assertOk();
    $this->actingAs($otherCashier)->withOpenCashier()->get(route('sales.invoices.pdf', $invoice))->assertForbidden();
});

test('invoice settings control quotation and bill wording and show the developer credit', function () {
    $user = User::factory()->create();
    $store = Store::create(['name' => 'Wording Store', 'active' => true]);
    $account = Account::create(['code' => 'WORD-BANK', 'name' => 'Wording Bank', 'type' => 'bank', 'active' => true]);
    $product = Product::create(['code' => 'WORD-001', 'name' => 'Wording Part', 'selling_price' => 100, 'active' => true]);
    StoreStock::create(['store_id' => $store->id, 'product_id' => $product->id, 'quantity' => 2]);

    $this->actingAs($user)->withOpenCashier()->post(route('system-settings.save'), [
        'group' => 'invoice',
        'quotation_intro_heading' => 'Quote details',
        'quotation_intro_text' => 'Prices shown are estimates.',
        'quotation_default_note' => 'Quote default note',
        'bill_intro_heading' => 'Bill details',
        'bill_intro_text' => 'Please review your purchase.',
        'bill_default_note' => 'Bill default note',
        'customer_note_heading' => 'Customer message',
        'terms_heading' => 'Our terms',
        'terms_and_conditions' => 'Terms apply to both documents.',
        'invoice_footer_note' => 'Thank you for your visit.',
    ])->assertRedirect();
    $this->get(route('system-settings.invoice-settings'))->assertOk()
        ->assertSee('Prices shown are estimates.')->assertSee('Please review your purchase.');

    foreach (['Quotation', 'Parts Sale'] as $type) {
        $id = $this->postJson(route('sales.parts.store'), [
            'customer_mode' => 'walkin', 'store_id' => $store->id, 'invoice_type' => $type,
            'paid_amount' => $type === 'Quotation' ? 0 : 100,
            'payment_method' => $type === 'Quotation' ? null : 'Cash',
            'account_id' => $type === 'Quotation' ? null : $account->id,
            'customer_note' => $type === 'Quotation' ? null : 'A note entered for this bill',
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 100]],
        ])->assertOk()->json('invoice_id');
        $invoice = Invoice::findOrFail($id);
        $response = $this->get(route('invoices.public', $invoice->public_token))->assertOk()
            ->assertSeeText('Our terms')->assertSeeText('Terms apply to both documents.')
            ->assertSeeText('Thank you for your visit.')
            ->assertSeeText('Software developed by Twinsofte.com')->assertSeeText('076 247 2822');
        if ($type === 'Quotation') {
            $response->assertSeeText('Quote details')->assertSeeText('Prices shown are estimates.')
                ->assertSeeText('Quote default note')->assertDontSeeText('Bill details');
        } else {
            $response->assertSeeText('Bill details')->assertSeeText('Please review your purchase.')
                ->assertSeeText('A note entered for this bill')->assertDontSeeText('Bill default note');
        }
        $this->get(route('sales.invoices.pdf', $invoice))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }
});

test('generating a job invoice saves renamed service and other charges without a separate job update', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->withOpenCashier();
    Account::ensureSystemAccounts();
    $customer = Customer::create(['name' => 'Named Charges Customer', 'phone' => '0776000010']);
    $bike = $customer->bikes()->create(['number' => 'NAME-BILL-100', 'model' => 'Honda Dio']);
    $intake = $bike->intakes()->create(['intake_number' => 'IN-NAME-BILL', 'complaint' => 'Wiring repair', 'created_by' => $user->id]);
    $job = JobCard::create(['number' => 'JOB-NAME-BILL', 'bike_intake_id' => $intake->id, 'status' => 'Received', 'priority' => 'Normal', 'service_total' => 1000, 'other_total' => 300, 'created_by' => $user->id]);
    $this->post(route('jobs.invoice', $job), ['service_name' => 'Engine tune-up', 'other_income_name' => 'Wiring repair', 'paid_amount' => 0, 'payment_method' => 'Credit/Due'])->assertSessionHasNoErrors();
    $job->refresh();
    expect($job->service_name)->toBe('Engine tune-up')->and($job->other_income_name)->toBe('Wiring repair');
    $invoice = $job->invoice;
    expect(collect(InvoiceDocument::data($invoice)['lines'])->pluck('name')->all())->toBe(['Engine tune-up', 'Wiring repair']);
    foreach (['a4', 'a5', '80mm'] as $format) {
        $this->get(route('invoices.public', ['token' => $invoice->public_token, 'format' => $format]))->assertOk()->assertSeeText('Engine tune-up')->assertSeeText('Wiring repair')->assertDontSeeText('Other charges');
        $this->get(route('sales.invoices.pdf', ['invoice' => $invoice, 'format' => $format]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }
    // A duplicate billing request must not rewrite the labels on the existing bill.
    $this->post(route('jobs.invoice', $job), ['other_income_name' => 'Changed by duplicate request'])->assertSessionHasErrors('invoice');
    expect($job->fresh()->other_income_name)->toBe('Wiring repair');
});

test('invalid renamed charges cannot create an invoice or change the stored label', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->withOpenCashier();
    $customer = Customer::create(['name' => 'Invalid Label Customer', 'phone' => '0776000011']);
    $bike = $customer->bikes()->create(['number' => 'INVALID-NAME-100', 'model' => 'Honda Dio']);
    $intake = $bike->intakes()->create(['intake_number' => 'IN-INVALID-NAME', 'complaint' => 'Repair', 'created_by' => $user->id]);
    $job = JobCard::create(['number' => 'JOB-INVALID-NAME', 'bike_intake_id' => $intake->id, 'status' => 'Received', 'priority' => 'Normal', 'other_total' => 100, 'created_by' => $user->id]);
    $this->post(route('jobs.invoice', $job), ['other_income_name' => str_repeat('x', 51)])->assertSessionHasErrors('other_income_name');
    expect($job->fresh()->invoice)->toBeNull()->and($job->fresh()->other_income_name)->toBe('Other');
});

test('thermal PDFs fit short and long receipts on an 80 mm roll', function () {
    $user = User::factory()->create();
    $invoice = Invoice::create(['number' => 'INV-ROLL-LENGTH', 'invoice_type' => 'Quotation', 'subtotal' => 100, 'total' => 100, 'due_amount' => 100, 'public_token' => 'roll-length-token', 'created_by' => $user->id]);
    $data = InvoiceDocument::data($invoice, pdfMode: true);
    $heights = [];
    foreach ([1, 45] as $count) {
        $data['lines'] = array_fill(0, $count, ['name' => 'Long replacement chain guard for Discover 125 and 135', 'detail' => 'SKU-NOT-PRINTED', 'qty' => 1, 'rate' => 100, 'total' => 100]);
        $preview = view('invoices.thermal', $data)->render();
        expect($preview)->toContain('Long replacement chain guard')->not->toContain('SKU-NOT-PRINTED');
        $pdf = ThermalReceipt::pdf($data);
        $pdf->render();
        $canvas = $pdf->getDomPDF()->getCanvas();
        expect($canvas->get_page_count())->toBe(1)
            ->and(round($canvas->get_width() * 25.4 / 72, 1))->toBe(80.0);
        $heights[] = $canvas->get_height() * 25.4 / 72;
    }
    expect($heights[0])->toBeLessThan(200)->and($heights[1])->toBeGreaterThan(297);
});

test('bills show only entered intake mileage in previews and PDF templates', function ($current, $next) {
    $user = User::factory()->create();
    $this->actingAs($user)->withOpenCashier();
    $customer = Customer::create(['name' => 'Mileage Customer', 'phone' => '0776000020']);
    $bike = $customer->bikes()->create(['number' => 'KM-BILL-100', 'model' => 'Yamaha FZ', 'last_mileage' => 99999]);
    $intake = $bike->intakes()->create([
        'intake_number' => 'IN-KM-BILL', 'complaint' => 'Service', 'created_by' => $user->id,
        'current_mileage' => $current, 'next_service_km' => $next,
    ]);
    $job = JobCard::create(['number' => 'JOB-KM-BILL', 'bike_intake_id' => $intake->id, 'status' => 'Completed', 'priority' => 'Normal', 'created_by' => $user->id]);
    $invoice = Invoice::create([
        'number' => 'INV-KM-BILL', 'invoice_type' => 'Job Card Bill', 'job_card_id' => $job->id,
        'customer_id' => $customer->id, 'service_amount' => 100, 'subtotal' => 100, 'total' => 100,
        'due_amount' => 100, 'public_token' => 'mileage-document-token', 'created_by' => $user->id,
    ]);
    foreach (['a4', 'a5', '80mm'] as $format) {
        $response = $this->get(route('invoices.public', ['token' => $invoice->public_token, 'format' => $format]))->assertOk()
            ->assertSeeText('076 247 2822')->assertDontSeeText('Yamaha Authorized Partner')->assertDontSeeText('99,999 km');
        $html = view($format === '80mm' ? 'invoices.thermal' : 'invoices.public', InvoiceDocument::data($invoice, pdfMode: true))->render();
        foreach (['Current KM' => $current, 'Next KM' => $next] as $label => $value) {
            if ($value === null) {
                $response->assertDontSeeText($label.':');
                expect($html)->not->toContain($label.':');
            } else {
                $text = $label.': '.number_format($value).' km';
                $response->assertSeeText($text);
                expect(strip_tags($html))->toContain($text);
            }
        }
        if ($format !== '80mm') {
            $response->assertSeeText('Yamaha Authorized Dealer');
            expect($html)->toContain('Yamaha Authorized Dealer');
        }
        expect($html)->toContain('076 247 2822');
    }
})->with([
    'both values' => [24500, 27000],
    'current only' => [24500, null],
    'next only' => [null, 27000],
    'neither entered' => [null, null],
    'zero current mileage' => [0, 2500],
]);
