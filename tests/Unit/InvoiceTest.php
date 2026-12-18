<?php

namespace Laravel\Cashier\Tests\Unit;

use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonTimeZone;
use Laravel\Cashier\Discount;
use Laravel\Cashier\Invoice;
use Laravel\Cashier\Tests\TestCase;
use stdClass;
use Stripe\ApiRequestor;
use Stripe\Customer as StripeCustomer;
use Stripe\Discount as StripeDiscount;
use Stripe\HttpClient\ClientInterface;
use Stripe\Invoice as StripeInvoice;

class InvoiceTest extends TestCase
{
    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);

        parent::tearDown();
    }

    public function test_it_can_return_the_invoice_date()
    {
        $stripeInvoice = new StripeInvoice();
        $stripeInvoice->customer = 'foo';
        $stripeInvoice->created = 1560541724;

        $user = new User();
        $user->stripe_id = 'foo';

        $invoice = new Invoice($user, $stripeInvoice);

        $date = $invoice->date();

        $this->assertInstanceOf(Carbon::class, $date);
        $this->assertEquals(1560541724, $date->unix());
    }

    public function test_it_can_return_the_invoice_date_with_a_timezone()
    {
        $stripeInvoice = new StripeInvoice();
        $stripeInvoice->customer = 'foo';
        $stripeInvoice->created = 1560541724;

        $user = new User();
        $user->stripe_id = 'foo';

        $invoice = new Invoice($user, $stripeInvoice);

        $date = $invoice->date('CET');

        $this->assertInstanceOf(CarbonTimeZone::class, $timezone = $date->getTimezone());
        $this->assertEquals('CET', $timezone->getName());
    }

    public function test_it_can_return_its_real_total()
    {
        $stripeInvoice = new StripeInvoice();
        $stripeInvoice->customer = 'foo';
        $stripeInvoice->total = 1000;
        $stripeInvoice->currency = 'USD';

        $user = new User();
        $user->stripe_id = 'foo';

        $invoice = new Invoice($user, $stripeInvoice);

        $total = $invoice->realTotal();

        $this->assertEquals('$10.00', $total);
    }

    public function test_it_can_return_its_raw_real_total()
    {
        $stripeInvoice = new StripeInvoice();
        $stripeInvoice->customer = 'foo';
        $stripeInvoice->total = 1000;
        $stripeInvoice->currency = 'USD';

        $user = new User();
        $user->stripe_id = 'foo';

        $invoice = new Invoice($user, $stripeInvoice);

        $total = $invoice->rawRealTotal();

        $this->assertEquals(1000, $total);
    }

    public function test_it_returns_a_lower_total_when_there_was_a_starting_balance()
    {
        $stripeInvoice = new StripeInvoice();
        $stripeInvoice->customer = 'foo';
        $stripeInvoice->total = 1000;
        $stripeInvoice->currency = 'USD';
        $stripeInvoice->starting_balance = -450;

        $user = new User();
        $user->stripe_id = 'foo';

        $invoice = new Invoice($user, $stripeInvoice);

        $total = $invoice->total();

        $this->assertEquals('$5.50', $total);
    }

    public function test_it_can_return_its_subtotal()
    {
        $stripeInvoice = new StripeInvoice();
        $stripeInvoice->customer = 'foo';
        $stripeInvoice->subtotal = 500;
        $stripeInvoice->currency = 'USD';

        $user = new User();
        $user->stripe_id = 'foo';

        $invoice = new Invoice($user, $stripeInvoice);

        $subtotal = $invoice->subtotal();

        $this->assertEquals('$5.00', $subtotal);
    }

    public function test_it_can_determine_when_the_customer_has_a_starting_balance()
    {
        $stripeInvoice = new StripeInvoice();
        $stripeInvoice->customer = 'foo';
        $stripeInvoice->starting_balance = -450;

        $user = new User();
        $user->stripe_id = 'foo';

        $invoice = new Invoice($user, $stripeInvoice);

        $this->assertTrue($invoice->hasStartingBalance());
    }

    public function test_it_can_determine_when_the_customer_does_not_have_a_starting_balance()
    {
        $stripeInvoice = new StripeInvoice();
        $stripeInvoice->customer = 'foo';
        $stripeInvoice->starting_balance = 0;

        $user = new User();
        $user->stripe_id = 'foo';

        $invoice = new Invoice($user, $stripeInvoice);

        $this->assertFalse($invoice->hasStartingBalance());
    }

    public function test_it_can_return_its_starting_balance()
    {
        $stripeInvoice = new StripeInvoice();
        $stripeInvoice->customer = 'foo';
        $stripeInvoice->starting_balance = -450;
        $stripeInvoice->currency = 'USD';

        $user = new User();
        $user->stripe_id = 'foo';

        $invoice = new Invoice($user, $stripeInvoice);

        $this->assertEquals('-$4.50', $invoice->startingBalance());
        $this->assertEquals(-450, $invoice->rawStartingBalance());
    }

    public function test_it_can_return_its_ending_balance()
    {
        $stripeInvoice = new StripeInvoice();
        $stripeInvoice->customer = 'foo';
        $stripeInvoice->ending_balance = -450;
        $stripeInvoice->currency = 'USD';

        $user = new User();
        $user->stripe_id = 'foo';

        $invoice = new Invoice($user, $stripeInvoice);

        $this->assertEquals('-$4.50', $invoice->endingBalance());
        $this->assertEquals(-450, $invoice->rawEndingBalance());
    }

    public function test_it_can_return_its_applied_balance()
    {
        $stripeInvoice = new StripeInvoice();
        $stripeInvoice->customer = 'foo';
        $stripeInvoice->ending_balance = -350;
        $stripeInvoice->starting_balance = -500;
        $stripeInvoice->currency = 'USD';

        $user = new User();
        $user->stripe_id = 'foo';

        $invoice = new Invoice($user, $stripeInvoice);

        $this->assertTrue($invoice->hasAppliedBalance());
        $this->assertEquals('-$1.50', $invoice->appliedBalance());
        $this->assertEquals(-150, $invoice->rawAppliedBalance());
    }

    public function test_it_can_return_its_applied_balance_when_depleted()
    {
        $stripeInvoice = new StripeInvoice();
        $stripeInvoice->customer = 'foo';
        $stripeInvoice->ending_balance = 0;
        $stripeInvoice->starting_balance = -500;
        $stripeInvoice->currency = 'USD';

        $user = new User();
        $user->stripe_id = 'foo';

        $invoice = new Invoice($user, $stripeInvoice);

        $this->assertTrue($invoice->hasAppliedBalance());
        $this->assertEquals('-$5.00', $invoice->appliedBalance());
        $this->assertEquals(-500, $invoice->rawAppliedBalance());
    }

    public function test_it_can_determine_if_it_has_a_discount_applied()
    {
        $discountAmount = new stdClass();
        $discountAmount->amount = 50;
        $discountAmount->discount = $discount = new StripeDiscount('foo');

        $otherDiscountAmount = new stdClass();
        $otherDiscountAmount->amount = 100;
        $otherDiscountAmount->discount = $otherDiscount = new StripeDiscount('bar');

        $stripeInvoice = new StripeInvoice();
        $stripeInvoice->total_discount_amounts = [$discountAmount, $otherDiscountAmount];
        $stripeInvoice->customer = 'foo';
        $stripeInvoice->discounts = [$discount, $otherDiscount];

        $user = new User();
        $user->stripe_id = 'foo';

        $invoice = new Invoice($user, $stripeInvoice);

        $this->assertTrue($invoice->hasDiscount());
        $this->assertSame(150, $invoice->rawDiscount());
        $this->assertSame(50, $invoice->rawDiscountFor(new Discount($discount)));
        $this->assertNull($invoice->rawDiscountFor(new Discount(new StripeDiscount('baz'))));
    }

    public function test_it_can_return_its_tax()
    {
        $stripeInvoice = new StripeInvoice();
        $stripeInvoice->customer = 'foo';
        $stripeInvoice->total_taxes = [['amount' => 30], ['amount' => 20]];
        $stripeInvoice->currency = 'USD';

        $user = new User();
        $user->stripe_id = 'foo';

        $invoice = new Invoice($user, $stripeInvoice);

        $tax = $invoice->tax();

        $this->assertEquals('$0.50', $tax);

        // No tax...
        $stripeInvoice = new StripeInvoice();
        $stripeInvoice->customer = 'foo';
        $stripeInvoice->total_taxes = [];
        $stripeInvoice->currency = 'USD';

        $user = new User();
        $user->stripe_id = 'foo';

        $invoice = new Invoice($user, $stripeInvoice);

        $tax = $invoice->tax();

        $this->assertEquals('$0.00', $tax);
    }

    public function test_it_can_determine_if_the_customer_was_exempt_from_taxes()
    {
        $stripeInvoice = new StripeInvoice();
        $stripeInvoice->customer = 'foo';
        $stripeInvoice->customer_tax_exempt = StripeCustomer::TAX_EXEMPT_EXEMPT;

        $user = new User();
        $user->stripe_id = 'foo';

        $invoice = new Invoice($user, $stripeInvoice);

        $this->assertTrue($invoice->isTaxExempt());
    }

    public function test_it_can_determine_if_reverse_charge_applies()
    {
        $stripeInvoice = new StripeInvoice();
        $stripeInvoice->customer = 'foo';
        $stripeInvoice->customer_tax_exempt = StripeCustomer::TAX_EXEMPT_REVERSE;

        $user = new User();
        $user->stripe_id = 'foo';

        $invoice = new Invoice($user, $stripeInvoice);

        $this->assertTrue($invoice->reverseChargeApplies());
    }

    public function test_invoice_line_items_include_lines_beyond_the_first_page()
    {
        $client = $this->fakeInvoiceLinesClient(11);

        $invoice = $this->invoiceWithTotal(1100);

        $lineItems = $invoice->invoiceLineItems();

        $this->assertCount(11, $lineItems);
        $this->assertSame(
            ['il_1', 'il_2', 'il_3', 'il_4', 'il_5', 'il_6', 'il_7', 'il_8', 'il_9', 'il_10', 'il_11'],
            array_map(fn ($item) => $item->id, $lineItems)
        );
        $this->assertSame(1100, array_sum(array_map(fn ($item) => $item->amount, $lineItems)));
        $this->assertSame($invoice->rawTotal(), array_sum(array_map(fn ($item) => $item->amount, $lineItems)));

        $this->assertCount(2, $client->requests);
        $this->assertArrayNotHasKey('starting_after', $client->requests[0]);
        $this->assertSame('il_10', $client->requests[1]['starting_after']);
        $this->assertSame('/v1/invoices/in_test/lines', $client->paths[1]);
        $this->assertSame(['data.price'], $client->requests[1]['expand']);
    }

    public function test_invoice_line_items_include_every_page_when_only_expanding()
    {
        $client = $this->fakeInvoiceLinesClient(11);

        $lineItems = $this->invoiceWithTotal(1100)->invoiceLineItems(['expand' => ['data.discounts']]);

        $this->assertCount(11, $lineItems);
        $this->assertSame(['data.discounts', 'data.price'], $client->requests[1]['expand']);
    }

    public function test_it_detects_tax_on_line_items_beyond_the_first_page()
    {
        $this->fakeInvoiceLinesClient(11, taxedLine: 11);

        $invoice = $this->invoiceWithTotal(1110);

        $this->assertTrue($invoice->hasTax());
    }

    public function test_invoice_line_items_returns_a_single_page_when_paginating_explicitly()
    {
        $client = $this->fakeInvoiceLinesClient(25);

        $invoice = $this->invoiceWithTotal(2500);

        $lineItems = $invoice->invoiceLineItems(['limit' => 3]);

        $this->assertSame(['il_1', 'il_2', 'il_3'], array_map(fn ($item) => $item->id, $lineItems));
        $this->assertCount(1, $client->requests);

        $lineItems = $invoice->invoiceLineItems(['starting_after' => 'il_2']);

        $this->assertSame(
            ['il_3', 'il_4', 'il_5', 'il_6', 'il_7', 'il_8', 'il_9', 'il_10', 'il_11', 'il_12'],
            array_map(fn ($item) => $item->id, $lineItems)
        );
        $this->assertCount(2, $client->requests);

        $lineItems = $invoice->invoiceLineItems(['ending_before' => 'il_25']);

        $this->assertSame(
            ['il_15', 'il_16', 'il_17', 'il_18', 'il_19', 'il_20', 'il_21', 'il_22', 'il_23', 'il_24'],
            array_map(fn ($item) => $item->id, $lineItems)
        );
        $this->assertCount(3, $client->requests);
    }

    public function test_invoice_payments_include_payments_beyond_the_first_page()
    {
        $client = $this->fakeInvoicePaymentsClient(12);

        $payments = $this->invoiceWithTotal(1200)->payments();

        $this->assertCount(12, $payments);
        $this->assertSame(
            ['inpay_1', 'inpay_2', 'inpay_3', 'inpay_4', 'inpay_5', 'inpay_6', 'inpay_7', 'inpay_8', 'inpay_9', 'inpay_10', 'inpay_11', 'inpay_12'],
            $payments->map(fn ($payment) => $payment->id)->all()
        );
        $this->assertSame(1200, $payments->sum(fn ($payment) => $payment->rawAmount()));

        $this->assertCount(2, $client->requests);
        $this->assertArrayNotHasKey('starting_after', $client->requests[0]);
        $this->assertSame('inpay_10', $client->requests[1]['starting_after']);
        $this->assertSame('in_test', $client->requests[1]['invoice']);
    }

    public function test_invoice_payments_for_an_invoice_include_payments_beyond_the_first_page()
    {
        $client = $this->fakeInvoicePaymentsClient(12);

        $payments = $this->invoiceWithTotal(1200)->owner()->invoicePaymentsForInvoice('in_test');

        $this->assertCount(12, $payments);
        $this->assertSame('inpay_12', $payments->last()->id);
        $this->assertCount(2, $client->requests);
        $this->assertSame('in_test', $client->requests[1]['invoice']);
    }

    public function test_invoice_payments_for_a_payment_intent_include_payments_beyond_the_first_page()
    {
        $client = $this->fakeInvoicePaymentsClient(12);

        $payments = $this->invoiceWithTotal(1200)->owner()->invoicePaymentsForPaymentIntent('pi_test');

        $this->assertCount(12, $payments);
        $this->assertSame('inpay_12', $payments->last()->id);
        $this->assertSame(1200, $payments->sum(fn ($payment) => $payment->rawAmount()));

        $this->assertCount(2, $client->requests);
        $this->assertSame('inpay_10', $client->requests[1]['starting_after']);
        $this->assertSame(
            ['type' => 'payment_intent', 'payment_intent' => 'pi_test'],
            $client->requests[1]['payment']
        );
    }

    public function test_invoice_payments_with_a_single_page_make_one_request()
    {
        $client = $this->fakeInvoicePaymentsClient(3);

        $invoice = $this->invoiceWithTotal(300);

        $this->assertSame(['inpay_1', 'inpay_2', 'inpay_3'], $invoice->payments()->map(fn ($payment) => $payment->id)->all());
        $this->assertCount(1, $client->requests);

        $this->assertCount(3, $invoice->owner()->invoicePaymentsForPaymentIntent('pi_test'));
        $this->assertCount(2, $client->requests);
    }

    protected function invoiceWithTotal(int $total): Invoice
    {
        config(['cashier.secret' => 'sk_test_fake']);

        $stripeInvoice = StripeInvoice::constructFrom([
            'id' => 'in_test',
            'customer' => 'cus_test',
            'currency' => 'usd',
            'total' => $total,
        ]);

        $user = new User();
        $user->stripe_id = 'cus_test';

        return new Invoice($user, $stripeInvoice);
    }

    /**
     * Fake the Stripe HTTP client so that "GET /v1/invoices/in_test/lines" serves
     * the given number of 100 cent lines, paginated like the Stripe API (10 per page by default).
     */
    protected function fakeInvoiceLinesClient(int $lineCount, ?int $taxedLine = null): ClientInterface
    {
        $client = new class($lineCount, $taxedLine) implements ClientInterface
        {
            public array $requests = [];

            public array $paths = [];

            public function __construct(public int $lineCount, public ?int $taxedLine)
            {
                //
            }

            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
            {
                $this->requests[] = $params;
                $this->paths[] = parse_url($absUrl, PHP_URL_PATH);

                $limit = (int) ($params['limit'] ?? 10);

                if (isset($params['ending_before'])) {
                    $end = (int) substr($params['ending_before'], 3) - 1;
                    $start = max(1, $end - $limit + 1);
                    $hasMore = $start > 1;
                } else {
                    $start = isset($params['starting_after']) ? (int) substr($params['starting_after'], 3) + 1 : 1;
                    $end = min($this->lineCount, $start + $limit - 1);
                    $hasMore = $end < $this->lineCount;
                }

                $data = [];

                for ($i = $start; $i <= $end; $i++) {
                    $data[] = [
                        'id' => "il_{$i}",
                        'object' => 'line_item',
                        'amount' => 100,
                        'currency' => 'usd',
                        'parent' => ['type' => 'invoice_item_details'],
                        'taxes' => $i === $this->taxedLine ? [['amount' => 10]] : [],
                    ];
                }

                return [json_encode([
                    'object' => 'list',
                    'url' => '/v1/invoices/in_test/lines',
                    'has_more' => $hasMore,
                    'data' => $data,
                ]), 200, []];
            }
        };

        ApiRequestor::setHttpClient($client);

        return $client;
    }

    /**
     * Fake the Stripe HTTP client so that "GET /v1/invoice_payments" serves
     * the given number of 100 cent payments, paginated like the Stripe API (10 per page by default).
     */
    protected function fakeInvoicePaymentsClient(int $paymentCount): ClientInterface
    {
        $client = new class($paymentCount) implements ClientInterface
        {
            public array $requests = [];

            public function __construct(public int $paymentCount)
            {
                //
            }

            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
            {
                $this->requests[] = $params;

                $limit = (int) ($params['limit'] ?? 10);
                $start = isset($params['starting_after']) ? (int) substr($params['starting_after'], 6) + 1 : 1;
                $end = min($this->paymentCount, $start + $limit - 1);

                $data = [];

                for ($i = $start; $i <= $end; $i++) {
                    $data[] = [
                        'id' => "inpay_{$i}",
                        'object' => 'invoice_payment',
                        'amount_paid' => 100,
                        'amount_requested' => 100,
                        'currency' => 'usd',
                        'status' => 'paid',
                    ];
                }

                return [json_encode([
                    'object' => 'list',
                    'url' => '/v1/invoice_payments',
                    'has_more' => $end < $this->paymentCount,
                    'data' => $data,
                ]), 200, []];
            }
        };

        ApiRequestor::setHttpClient($client);

        return $client;
    }
}
