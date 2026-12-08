<?php

namespace Laravel\Cashier\Tests\Unit;

use Illuminate\Http\Middleware\PrefersJsonResponses;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Laravel\Cashier\Events\WebhookHandled;
use Laravel\Cashier\Events\WebhookReceived;
use Laravel\Cashier\Http\Controllers\WebhookController;
use Laravel\Cashier\Tests\TestCase;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class WebhookControllerTest extends TestCase
{
    public function test_proper_methods_are_called_based_on_stripe_event()
    {
        $request = $this->request('charge.succeeded');

        Event::fake([
            WebhookHandled::class,
            WebhookReceived::class,
        ]);

        $response = (new WebhookControllerTestStub)->handleWebhook($request);

        Event::assertDispatched(WebhookReceived::class, function (WebhookReceived $event) use ($request) {
            return $request->getContent() == json_encode($event->payload);
        });

        Event::assertDispatched(WebhookHandled::class, function (WebhookHandled $event) use ($request) {
            return $request->getContent() == json_encode($event->payload);
        });

        $this->assertEquals('Webhook Handled', $response->getContent());
    }

    public function test_normal_response_is_returned_if_method_is_missing()
    {
        $request = $this->request('foo.bar');

        Event::fake([
            WebhookHandled::class,
            WebhookReceived::class,
        ]);

        $response = (new WebhookControllerTestStub)->handleWebhook($request);

        Event::assertDispatched(WebhookReceived::class, function (WebhookReceived $event) use ($request) {
            return $request->getContent() == json_encode($event->payload);
        });

        Event::assertNotDispatched(WebhookHandled::class);

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertSame('', $response->getContent());
    }

    public function test_webhook_route_returns_json_error_on_invalid_signature_with_wildcard_accept_header()
    {
        if (! class_exists(PrefersJsonResponses::class)) {
            $this->markTestSkipped('PrefersJsonResponses middleware is not available in this Laravel version.');
        }

        config(['cashier.webhook.secret' => 'whsec_test']);

        $this->postWebhook(['id' => 'evt_123', 'type' => 'foo.bar'])
            ->assertForbidden()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['message']);
    }

    public function test_webhook_route_returns_json_error_when_handler_throws_with_wildcard_accept_header()
    {
        if (! class_exists(PrefersJsonResponses::class)) {
            $this->markTestSkipped('PrefersJsonResponses middleware is not available in this Laravel version.');
        }

        Event::listen(WebhookReceived::class, function () {
            throw new RuntimeException('Webhook failed.');
        });

        $this->postWebhook(['id' => 'evt_123', 'type' => 'foo.bar'])
            ->assertStatus(500)
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['message']);
    }

    private function postWebhook(array $payload)
    {
        return $this->call(
            'POST',
            '/stripe/webhook',
            [],
            [],
            [],
            ['HTTP_ACCEPT' => '*/*', 'CONTENT_TYPE' => 'application/json'],
            json_encode($payload)
        );
    }

    private function request($event)
    {
        return Request::create(
            '/', 'POST', [], [], [], [], json_encode(['type' => $event, 'id' => 'event-id'])
        );
    }
}

class WebhookControllerTestStub extends WebhookController
{
    public function __construct()
    {
        // Don't call parent constructor to prevent setting middleware...
    }

    public function handleChargeSucceeded()
    {
        return new Response('Webhook Handled', 200);
    }
}
