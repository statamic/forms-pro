<?php

namespace Tests\Payments;

use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Contracts\Forms\Form;
use Statamic\Events\SubmissionFinalized;
use Statamic\Facades;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use Tests\TestCase;

class StripePaymentsTest extends TestCase
{
    use FakesStripe, PreventsSavingStacheItemsToDisk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpFakesStripe();

        Facades\Form::all()->each->delete();
    }

    protected function tearDown(): void
    {
        $this->tearDownFakesStripe();

        parent::tearDown();
    }

    #[Test]
    public function it_requires_payment_before_finalizing()
    {
        Event::fake([SubmissionFinalized::class]);

        $form = $this->createForm();

        $response = $this->submit(['name' => 'Han Solo', 'email' => 'han@example.com', 'tickets' => 3, 'payment' => ['amount' => 1]]);

        $response->assertOk();

        $submission = $form->querySubmissions()->get()->first();
        $request = $this->stripe->requestsTo('post', '/v1/payment_intents')[0];

        $this->assertTrue($submission->isPartial());
        $this->assertEquals(300, $request['params']['amount']);
        $this->assertEquals('gbp', $request['params']['currency']);
        $this->assertEquals('han@example.com', $request['params']['receipt_email']);
        $this->assertEquals('3 tickets for Han Solo', $request['params']['description']);
        $this->assertContains('sepa_debit', $request['params']['excluded_payment_method_types']);
        $this->assertEquals(['submission_id' => $submission->id(), 'form' => 'contact', 'site' => 'default'], $request['params']['metadata']);
        $this->assertEquals("forms-pro-{$submission->id()}-1", $request['idempotency_key']);

        $this->assertEquals([
            'provider' => 'stripe',
            'intent' => 'pi_fake_1',
            'amount' => 300,
            'currency' => 'gbp',
            'status' => 'pending',
            'method' => null,
        ], $submission->get('payment'));

        $this->assertEquals('stripe', $response->json('payment.provider'));
        $this->assertStringContainsString('/!/forms-pro/payments/stripe/contact/'.$submission->id().'/confirm', $response->json('payment.confirm_url'));

        Event::assertNotDispatched(SubmissionFinalized::class);
    }

    #[Test]
    public function it_finalizes_as_normal_when_the_amount_is_zero()
    {
        $form = $this->createForm();

        $this->submit(['name' => 'Han Solo', 'email' => 'han@example.com', 'tickets' => 0])->assertOk();

        $this->assertFalse($form->querySubmissions()->get()->first()->isPartial());
        $this->assertEmpty($this->stripe->requests);
    }

    #[Test]
    public function it_rejects_a_negative_amount()
    {
        $form = $this->createForm();

        $this->submit(['name' => 'Han Solo', 'email' => 'han@example.com', 'tickets' => -5])
            ->assertStatus(400)
            ->assertJsonPath('error.payment', __('forms-pro::messages.payment_amount_negative'));

        $this->assertTrue($form->querySubmissions()->get()->every->isPartial());
        $this->assertEmpty($this->stripe->requests);
    }

    #[Test]
    public function it_finalizes_as_normal_when_the_payment_field_is_hidden_by_its_conditions()
    {
        $form = tap(Facades\Form::make('contact')->formFields([
            'fields' => [
                ['handle' => 'name', 'field' => ['type' => 'short_answer']],
                ['handle' => 'pay', 'field' => ['type' => 'yes_no']],
                ['handle' => 'payment', 'field' => ['type' => 'stripe_payment', 'amount' => 10, 'currency' => 'GBP', 'if' => ['pay' => 'equals true']]],
            ],
        ]))->save();

        $this->submit(['name' => 'Han Solo', 'pay' => false])->assertOk();

        $this->assertFalse($form->querySubmissions()->get()->first()->isPartial());
        $this->assertEmpty($this->stripe->requests);

        $this->submit(['name' => 'Han Solo', 'pay' => true])->assertOk();

        $this->assertCount(1, $this->stripe->requestsTo('post', '/v1/payment_intents'));
    }

    #[Test]
    public function it_cancels_the_previous_payment_when_the_form_is_resubmitted()
    {
        $form = $this->createForm();

        $this->submit(['name' => 'Han Solo', 'email' => 'han@example.com', 'tickets' => 1]);
        $this->submit(['name' => 'Han Solo', 'email' => 'han@example.com', 'tickets' => 2]);

        $this->assertCount(2, $this->stripe->requestsTo('post', '/v1/payment_intents'));
        $this->assertCount(1, $cancels = $this->stripe->requestsTo('post', '/v1/payment_intents/*/cancel'));
        $this->assertEquals('/v1/payment_intents/pi_fake_1/cancel', $cancels[0]['path']);
        $this->assertEquals(['failed', 'pending'], $form->querySubmissions()->get()->map(fn ($submission) => $submission->get('payment')['status'])->sort()->values()->all());
    }

    #[Test]
    public function the_confirm_url_returns_the_client_secret_and_return_url()
    {
        $this->createForm();

        $redirect = $this->submit(['name' => 'Han Solo', 'email' => 'han@example.com', 'tickets' => 1])->json('redirect');

        $this->getJson($redirect)
            ->assertOk()
            ->assertJsonPath('client_secret', 'pi_fake_1_secret_abc')
            ->assertJsonPath('return_url', fn ($url) => str_contains($url, '/return?'));
    }

    #[Test]
    public function the_confirm_url_must_be_signed()
    {
        $form = $this->createForm();

        $this->submit(['name' => 'Han Solo', 'email' => 'han@example.com', 'tickets' => 1]);

        $id = $form->querySubmissions()->get()->first()->id();

        $this->getJson("/!/forms-pro/payments/stripe/contact/{$id}/confirm")->assertForbidden();
    }

    #[Test]
    public function it_finalizes_and_redirects_to_the_normal_destination_once_paid()
    {
        Event::fake([SubmissionFinalized::class]);

        $form = $this->createForm();

        $returnUrl = $this->startPayment(['_redirect' => '/thanks']);

        $this->stripe->paymentIntentSucceeds('pi_fake_1', 'ideal');

        $this->get($returnUrl)
            ->assertRedirect('/thanks')
            ->assertSessionHas('form.contact.success')
            ->assertSessionHas('form.contact.submission_created', true)
            ->assertSessionMissing('form.contact.partial_submission');

        $submission = $form->querySubmissions()->get()->first();

        $this->assertFalse($submission->isPartial());
        $this->assertEquals('paid', $submission->get('payment')['status']);
        $this->assertEquals('ideal', $submission->get('payment')['method']);

        $this->get($returnUrl)->assertRedirect('/thanks');

        Event::assertDispatchedTimes(SubmissionFinalized::class, 1);
    }

    #[Test]
    public function it_sends_the_user_back_to_the_form_when_the_payment_failed()
    {
        $form = $this->createForm();

        $returnUrl = $this->startPayment();

        $this->stripe->paymentIntentFails('pi_fake_1', 'Your card was declined.');

        $this->get($returnUrl.'&payment_intent=pi_fake_1&payment_intent_client_secret=pi_fake_1_secret_abc&redirect_status=failed')
            ->assertRedirect('/contact')
            ->assertSessionHasErrors(['payment' => 'Your card was declined.'], errorBag: 'form.contact');

        $submission = $form->querySubmissions()->get()->first();

        $this->assertTrue($submission->isPartial());
        $this->assertEquals('failed', $submission->get('payment')['status']);
        $this->assertEquals($submission->id(), session('form.contact.partial_submission'));
    }

    #[Test]
    public function it_shows_a_generic_error_when_a_non_card_payment_failed()
    {
        $this->createForm();

        $returnUrl = $this->startPayment();

        $this->stripe->paymentIntentFails('pi_fake_1', 'The PaymentIntent was declined by the provider.', 'bancontact');

        $this->get($returnUrl)
            ->assertRedirect('/contact')
            ->assertSessionHasErrors(['payment' => __('forms-pro::messages.payment_not_completed')], errorBag: 'form.contact');
    }

    #[Test]
    public function it_refunds_instead_of_finalizing_when_the_amount_changed_after_the_payment_started()
    {
        Event::fake([SubmissionFinalized::class]);

        $form = $this->createForm();

        $returnUrl = $this->startPayment(['tickets' => 1]);

        $form->querySubmissions()->get()->first()->set('tickets', 500)->saveQuietly();

        $this->stripe->paymentIntentSucceeds('pi_fake_1');

        $this->webhook('payment_intent.succeeded', $this->stripe->paymentIntents['pi_fake_1'])->assertOk();

        $this->get($returnUrl)
            ->assertRedirect('/contact')
            ->assertSessionHasErrors(['payment' => __('forms-pro::messages.payment_amount_changed')], errorBag: 'form.contact');

        $submission = $form->querySubmissions()->get()->first();

        $this->assertTrue($submission->isPartial());
        $this->assertEquals('failed', $submission->get('payment')['status']);
        $this->assertEquals('pi_fake_1', $this->stripe->requestsTo('post', '/v1/refunds')[0]['params']['payment_intent']);

        Event::assertNotDispatched(SubmissionFinalized::class);
    }

    #[Test]
    public function the_return_url_must_be_signed()
    {
        $this->createForm();

        $returnUrl = $this->startPayment();

        $this->get(str_replace('signature=', 'signature=x', $returnUrl))->assertForbidden();
        $this->get($returnUrl.'&redirect=https://example.com')->assertForbidden();
    }

    #[Test]
    public function it_waits_for_the_webhook_when_the_payment_is_processing()
    {
        $form = $this->createForm();

        $returnUrl = $this->startPayment(['_redirect' => '/thanks']);

        $this->stripe->paymentIntentIsProcessing('pi_fake_1');

        $this->get($returnUrl)
            ->assertRedirect('/thanks')
            ->assertSessionHas('form.contact.payment_processing', true);

        $this->assertTrue($form->querySubmissions()->get()->first()->isPartial());
    }

    #[Test]
    public function the_automagic_form_finishes_on_its_success_page()
    {
        $form = $this->createForm();
        $form->set('automagic_form', true)->save();

        $redirect = $this
            ->postJson(route('statamic.forms-pro.form.default.store', ['form' => 'contact', 'page' => 'main']), [
                'name' => 'Han Solo', 'email' => 'han@example.com', 'tickets' => 1,
            ])
            ->assertOk()
            ->json('redirect');

        $returnUrl = $this->getJson($redirect)->json('return_url');

        $this->stripe->paymentIntentSucceeds('pi_fake_1');

        $this->get($returnUrl)
            ->assertRedirect(route('statamic.forms-pro.form.default.success', ['form' => 'contact']))
            ->assertSessionHas('form.contact.submitted', true);
    }

    #[Test]
    public function the_automagic_success_page_says_when_the_payment_is_processing()
    {
        $form = $this->createForm();
        $form->set('automagic_form', true)->save();

        $redirect = $this
            ->postJson(route('statamic.forms-pro.form.default.store', ['form' => 'contact', 'page' => 'main']), [
                'name' => 'Han Solo', 'email' => 'han@example.com', 'tickets' => 1,
            ])
            ->json('redirect');

        $this->stripe->paymentIntentIsProcessing('pi_fake_1');

        $this->get($this->getJson($redirect)->json('return_url'));

        $this->get(route('statamic.forms-pro.form.default.success', ['form' => 'contact']))
            ->assertInertia(fn ($page) => $page
                ->where('heading', 'Payment processing')
                ->where('message', __('forms-pro::messages.payment_processing')));
    }

    #[Test]
    public function the_webhook_finalizes_the_submission_once()
    {
        Event::fake([SubmissionFinalized::class]);

        $form = $this->createForm();

        $returnUrl = $this->startPayment(['_redirect' => '/thanks']);

        $this->stripe->paymentIntentSucceeds('pi_fake_1');

        $this->webhook('payment_intent.succeeded', $this->stripe->paymentIntents['pi_fake_1'])->assertOk();
        $this->webhook('payment_intent.succeeded', $this->stripe->paymentIntents['pi_fake_1'])->assertOk();
        $this->get($returnUrl)->assertRedirect('/thanks');

        $this->assertFalse($form->querySubmissions()->get()->first()->isPartial());

        Event::assertDispatchedTimes(SubmissionFinalized::class, 1);
    }

    #[Test]
    public function the_return_route_still_redirects_when_the_webhook_finalized_a_form_that_does_not_store_submissions()
    {
        $form = $this->createForm();
        $form->store(false)->save();

        $returnUrl = $this->startPayment(['_redirect' => '/thanks']);

        $this->stripe->paymentIntentSucceeds('pi_fake_1');

        $this->webhook('payment_intent.succeeded', $this->stripe->paymentIntents['pi_fake_1'])->assertOk();

        $this->assertCount(0, $form->querySubmissions()->get());

        $this->get($returnUrl)->assertRedirect('/thanks');
    }

    #[Test]
    public function the_webhook_is_not_protected_by_csrf()
    {
        $route = app('router')->getRoutes()->getByName('statamic.forms-pro.payments.stripe.webhook');

        $middleware = collect(app('router')->gatherRouteMiddleware($route));

        $this->assertContains('Illuminate\\Session\\Middleware\\StartSession', $middleware);
        $this->assertEmpty($middleware->filter(fn ($class) => str_contains($class, 'Csrf') || str_contains($class, 'Forgery')));
    }

    #[Test]
    public function the_webhook_rejects_invalid_signatures()
    {
        $this->postJson(route('statamic.forms-pro.payments.stripe.webhook'), ['type' => 'payment_intent.succeeded'], ['Stripe-Signature' => 't=1,v1=nope'])
            ->assertStatus(400);
    }

    #[Test]
    public function the_webhook_is_disabled_without_a_webhook_secret()
    {
        config()->set('statamic.forms-pro.payments.stripe.webhook_secret', null);

        $payload = json_encode(['id' => 'evt_1', 'object' => 'event', 'type' => 'charge.refunded', 'data' => ['object' => ['object' => 'charge']]]);
        $timestamp = time();
        $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", '');

        $this->call('POST', route('statamic.forms-pro.payments.stripe.webhook'), [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertNotFound();
    }

    #[Test]
    public function the_webhook_marks_refunds_made_in_stripe()
    {
        $form = $this->createForm();

        $this->startPayment();

        $this->stripe->paymentIntentSucceeds('pi_fake_1');

        $this->webhook('payment_intent.succeeded', $this->stripe->paymentIntents['pi_fake_1']);
        $this->freezeTime();

        $this->webhook('charge.refunded', ['id' => 'ch_1', 'object' => 'charge', 'refunded' => true, 'payment_intent' => 'pi_fake_1']);

        $payment = $form->querySubmissions()->get()->first()->get('payment');

        $this->assertEquals('refunded', $payment['status']);
        $this->assertEquals(now()->timestamp, $payment['refunded_at']);
    }

    #[Test]
    public function the_webhook_only_finalizes_payments_stripe_says_have_succeeded()
    {
        $form = $this->createForm();

        $this->startPayment();

        $this->webhook('payment_intent.succeeded', $this->stripe->paymentIntents['pi_fake_1'])->assertOk();

        $this->assertTrue($form->querySubmissions()->get()->first()->isPartial());
    }

    #[Test]
    public function the_webhook_ignores_payments_it_did_not_start()
    {
        $this->createForm();

        $this->stripe->paymentIntents['pi_other'] = ['id' => 'pi_other', 'object' => 'payment_intent', 'status' => 'succeeded', 'metadata' => []];

        $this->webhook('payment_intent.succeeded', $this->stripe->paymentIntents['pi_other'])->assertOk();
    }

    #[Test]
    public function it_refunds_a_paid_submission_from_the_control_panel()
    {
        $this->freezeTime();

        $form = $this->createForm();

        $this->startPayment();
        $this->stripe->paymentIntentSucceeds('pi_fake_1');
        $this->webhook('payment_intent.succeeded', $this->stripe->paymentIntents['pi_fake_1']);

        $submission = $form->querySubmissions()->get()->first();

        $this
            ->actingAs($this->userWithPermissions(['access cp', 'view contact form submissions']))
            ->postJson(cp_route('forms-pro.payments.stripe.refund', ['form' => 'contact', 'submission' => $submission->id()]))
            ->assertForbidden();

        $this
            ->actingAs($this->userWithPermissions(['access cp', 'view contact form submissions', 'delete contact form submissions']))
            ->postJson(cp_route('forms-pro.payments.stripe.refund', ['form' => 'contact', 'submission' => $submission->id()]))
            ->assertOk()
            ->assertJsonPath('status', 'refunded')
            ->assertJsonPath('refunded_at', now()->timestamp);

        $this->travel(1)->minute();

        $this->webhook('charge.refunded', ['id' => 'ch_1', 'object' => 'charge', 'refunded' => true, 'payment_intent' => 'pi_fake_1']);

        $this->assertEquals(now()->subMinute()->timestamp, $form->submission($submission->id())->get('payment')['refunded_at']);

        $this->assertEquals('pi_fake_1', $this->stripe->requestsTo('post', '/v1/refunds')[0]['params']['payment_intent']);
        $this->assertEquals('refunded', $form->submission($submission->id())->get('payment')['status']);
    }

    #[Test]
    public function a_form_can_only_have_one_payment_field_on_its_last_page()
    {
        $this->expectExceptionMessage('The payment field must be on the last page of the form.');

        Facades\Form::make('contact')->formFields([
            'pages' => [
                ['id' => 'one', 'sections' => [['fields' => [['handle' => 'payment', 'field' => ['type' => 'stripe_payment', 'amount' => 1, 'currency' => 'GBP']]]]]],
                ['id' => 'two', 'sections' => [['fields' => [['handle' => 'name', 'field' => ['type' => 'short_answer']]]]]],
            ],
        ])->save();
    }

    #[Test]
    public function a_payment_field_using_an_amount_field_can_be_saved_in_the_form_builder()
    {
        $this->createForm();

        $this
            ->actingAs(tap(Facades\User::make()->email('admin@example.com')->makeSuper())->save())
            ->patchJson(cp_route('forms.builder.update', 'contact'), [
                'pages' => [[
                    '_id' => 'one',
                    'sections' => [[
                        'fields' => [
                            ['_id' => 'a', 'type' => 'inline', 'handle' => 'tickets', 'fieldtype' => 'number', 'config' => ['display' => 'Tickets']],
                            ['_id' => 'b', 'type' => 'inline', 'handle' => 'payment', 'fieldtype' => 'stripe_payment', 'config' => [
                                'display' => 'Payment',
                                'amount_type' => 'field',
                                'amount' => null,
                                'amount_field' => 'tickets',
                                'currency' => 'GBP',
                            ]],
                        ],
                    ]],
                ]],
            ])
            ->assertOk();
    }

    #[Test]
    public function a_fixed_payment_amount_must_be_greater_than_zero()
    {
        $this->createForm();

        $this->actingAs(tap(Facades\User::make()->email('admin@example.com')->makeSuper())->save());

        $save = fn ($amount) => $this->patchJson(cp_route('forms.builder.update', 'contact'), [
            'pages' => [[
                '_id' => 'one',
                'sections' => [[
                    'fields' => [
                        ['_id' => 'b', 'type' => 'inline', 'handle' => 'payment', 'fieldtype' => 'stripe_payment', 'config' => [
                            'display' => 'Payment',
                            'amount_type' => 'fixed',
                            'amount' => $amount,
                            'currency' => 'GBP',
                        ]],
                    ],
                ]],
            ]],
        ]);

        $save(-5)->assertJsonValidationErrors('b.amount');
        $save(0)->assertJsonValidationErrors('b.amount');
        $save(25)->assertOk();
    }

    private function createForm(): Form
    {
        return tap(Facades\Form::make('contact')->title('Contact')->formFields([
            'fields' => [
                ['handle' => 'name', 'field' => ['type' => 'short_answer', 'validate' => ['required']]],
                ['handle' => 'email', 'field' => ['type' => 'email']],
                ['handle' => 'tickets', 'field' => ['type' => 'number']],
                ['handle' => 'payment', 'field' => [
                    'type' => 'stripe_payment',
                    'amount_type' => 'field',
                    'amount_field' => 'tickets',
                    'currency' => 'GBP',
                    'description' => '[[tickets]] tickets for [[name]]',
                    'email_field' => 'email',
                ]],
            ],
        ]))->save();
    }

    private function submit(array $data)
    {
        return $this
            ->from('/contact')
            ->post(route('statamic.forms.submit', 'contact'), $data, ['X-Requested-With' => 'XMLHttpRequest']);
    }

    private function startPayment(array $data = []): string
    {
        $confirmUrl = $this->submit(['name' => 'Han Solo', 'email' => 'han@example.com', 'tickets' => 1, ...$data])->json('payment.confirm_url');

        return $this->getJson($confirmUrl)->json('return_url');
    }

    private function webhook(string $type, array $object)
    {
        $payload = json_encode(['id' => 'evt_1', 'object' => 'event', 'type' => $type, 'data' => ['object' => $object]]);
        $timestamp = time();
        $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", 'whsec_123');

        return $this->call('POST', route('statamic.forms-pro.payments.stripe.webhook'), [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
            'CONTENT_TYPE' => 'application/json',
        ], $payload);
    }

    private function userWithPermissions(array $permissions)
    {
        $role = Facades\Role::make('test')->permissions($permissions);
        $role->save();

        return tap(Facades\User::make()->email('user'.uniqid().'@example.com')->assignRole($role))->save();
    }
}
