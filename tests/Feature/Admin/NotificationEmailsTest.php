<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\SettingsForm;
use App\Mail\ContactMessageReceived;
use App\Mail\NewCustomerRegistered;
use App\Mail\NewQuoteRequestAlert;
use App\Models\Product;
use App\Services\QuoteBasketService;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/** Admin → Settings "Sales notification emails": several addresses, used by every staff alert. */
class NotificationEmailsTest extends TestCase
{
    use RefreshDatabase;

    private function recipients(string $value): void
    {
        app(Settings::class)->set(['sales.notification_email' => $value]);
    }

    public function test_helper_parses_lists_and_ignores_blanks_duplicates_and_invalid_entries(): void
    {
        $this->recipients(" Owner@Gmail.test; info@leamate.test,\n owner@gmail.test , not-an-email ,");
        $this->assertSame(['owner@gmail.test', 'info@leamate.test'], notification_emails());

        $this->recipients('');
        $this->assertSame([], notification_emails());
    }

    public function test_settings_form_saves_several_addresses_normalised(): void
    {
        $this->actingAs($this->staff());
        Livewire::test(SettingsForm::class)
            ->set('s.sales_email', "Owner@Gmail.test;\ninfo@leamate.test, owner@gmail.test")
            ->call('save')->assertHasNoErrors();

        app(Settings::class)->flush();
        $this->assertSame('owner@gmail.test, info@leamate.test', setting('sales.notification_email'));
        Livewire::test(SettingsForm::class)->assertSet('s.sales_email', 'owner@gmail.test, info@leamate.test');
    }

    public function test_settings_form_rejects_an_invalid_address_or_too_many(): void
    {
        $this->actingAs($this->staff());
        Livewire::test(SettingsForm::class)->set('s.sales_email', 'owner@gmail.test, oops')
            ->call('save')->assertHasErrors('s.sales_email');
        Livewire::test(SettingsForm::class)->set('s.sales_email', 'a@x.test, b@x.test, c@x.test, d@x.test, e@x.test, f@x.test')
            ->call('save')->assertHasErrors('s.sales_email');
    }

    public function test_contact_message_alert_goes_to_every_address(): void
    {
        Mail::fake();
        $this->recipients('owner@gmail.test, info@leamate.test');
        $this->post('/contact', [
            'name' => 'Sara Khan', 'email' => 'sara@shop.test', 'subject' => 'Bulk / wholesale order',
            'message' => 'We would like 500 card holders with our logo.',
            'form_started' => encrypt(now()->subMinute()->timestamp),
        ])->assertRedirect(route('contact'));

        Mail::assertQueued(ContactMessageReceived::class, fn ($m) => $m->hasTo('owner@gmail.test') && $m->hasTo('info@leamate.test'));
    }

    public function test_quote_request_alert_goes_to_every_address(): void
    {
        Mail::fake();
        $this->recipients('owner@gmail.test, info@leamate.test');
        app(QuoteBasketService::class)->add(Product::factory()->create(['moq' => 1]), null, 5);
        $this->post('/quote', $this->quoteForm())->assertRedirect(route('quote.confirmation'));

        Mail::assertQueued(NewQuoteRequestAlert::class, fn ($m) => $m->hasTo('owner@gmail.test') && $m->hasTo('info@leamate.test'));
    }

    public function test_new_registration_alert_goes_to_every_address(): void
    {
        Mail::fake();
        Notification::fake();
        app(Settings::class)->set(['b2b.enabled' => true, 'b2b.require_registration' => true]);
        $this->recipients('owner@gmail.test, info@leamate.test');
        $this->post('/register', [
            'name' => 'Bea Buyer', 'email' => 'buyer@shop.test', 'company_name' => 'Shop Ltd', 'country' => 'GB',
            'password' => 'Correct-Horse-9', 'password_confirmation' => 'Correct-Horse-9',
        ])->assertRedirect('/account');

        Mail::assertQueued(NewCustomerRegistered::class, fn ($m) => $m->hasTo('owner@gmail.test') && $m->hasTo('info@leamate.test'));
    }
}
