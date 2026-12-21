<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Models\Attendee;
use App\Models\Event;
use App\Models\EventFormField;
use App\Models\EventFormSection;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Reservation;
use App\Models\TicketType;

beforeEach(function (): void {
    $this->org = Organization::factory()->create(['slug' => 'gmsu', 'name' => 'GMSU', 'subdivision_label' => 'Zone']);
    $this->event = Event::factory()->create([
        'organization_id' => $this->org->id,
        'slug' => 'convention',
        'status' => 'published',
        'pay_later_enabled' => true,
        'start_at' => now()->addDays(10)->setTime(9, 0),
        'end_at' => now()->addDays(10)->setTime(17, 0),
    ]);

    $this->tierA = TicketType::factory()->for($this->event)->create([
        'name' => 'Student',
        'price' => 50,
        'total_capacity' => 50,
        'available_quantity' => 50,
    ]);
    $this->tierB = TicketType::factory()->for($this->event)->create([
        'name' => 'Patron',
        'price' => 100,
        'total_capacity' => 50,
        'available_quantity' => 50,
    ]);

    EventFormField::factory()->for($this->event)->create([
        'label' => 'Phone Number',
        'field_key' => 'phone_number',
        'input_type' => 'phone',
        'is_required' => true,
        'scope' => 'order',
        'sort_order' => 1,
    ]);

    $school = EventFormSection::factory()->for($this->event)->create([
        'title' => 'School Information',
        'applies_to_all_ticket_types' => false,
        'sort_order' => 1,
    ]);
    $school->ticketTypes()->sync([$this->tierA->id]);

    EventFormField::factory()->for($this->event)->create([
        'event_form_section_id' => $school->id,
        'label' => 'School Name',
        'field_key' => 'school_name',
        'input_type' => 'text',
        'is_required' => true,
        'scope' => 'order',
        'applies_to_all_ticket_types' => true,
        'sort_order' => 2,
    ]);

    EventFormField::factory()
        ->for($this->event)
        ->create([
            'event_form_section_id' => $school->id,
            'label' => 'Student ID',
            'field_key' => 'student_id',
            'input_type' => 'text',
            'is_required' => true,
            'scope' => 'attendee',
            'applies_to_all_ticket_types' => false,
            'sort_order' => 3,
        ])
        ->ticketTypes()
        ->sync([$this->tierA->id]);

    $patron = EventFormSection::factory()->for($this->event)->create([
        'title' => 'Patron Information',
        'applies_to_all_ticket_types' => false,
        'sort_order' => 2,
    ]);
    $patron->ticketTypes()->sync([$this->tierB->id]);

    EventFormField::factory()->for($this->event)->create([
        'event_form_section_id' => $patron->id,
        'label' => 'Company Name',
        'field_key' => 'company_name',
        'input_type' => 'text',
        'is_required' => true,
        'scope' => 'order',
        'sort_order' => 4,
    ]);
});

function visible_question_count(object $page, string $key): int
{
    return (int) $page->script(
        "Array.from(document.querySelectorAll('[data-question-key=\"{$key}\"]')).filter((el) => el.getClientRects().length > 0).length",
    );
}

test('checkout shows only sections relevant to the selected ticket tier and clears hidden answers', function (): void {
    $page = visit('/gmsu/convention')->assertNoJavaScriptErrors();

    $page->click('Student')->click('[aria-label="More tickets"]')->assertSeeIn('[data-quantity]', '2');
    $page->click('[data-proceed]')->assertVisible('[data-checkout-modal]')->wait(1);

    $page->assertSee('Your details')->assertSee('Step 1 of');
    $page
        ->type('#customerName', 'Ama Mensah')
        ->type('#customerEmail', 'ama@example.com')
        ->type('#customerPhone', '0244000000')
        ->type('#customerPhoneConfirmation', '0244000000');
    $page->click('[data-step-next]')->wait(0.3);
    $page->assertSee('Additional information');
    expect(visible_question_count($page, 'phone_number'))->toBe(1);
    $page->type('[data-question-key="phone_number"] input', '0244000000');
    $page->click('[data-step-next]')->wait(0.3);

    $page->assertSee('School Information')->assertSee('School Name')->assertSee('Student ID');
    $page->assertDontSee('Company Name');
    expect(visible_question_count($page, 'school_name'))
        ->toBe(1)
        ->and(visible_question_count($page, 'student_id'))
        ->toBe(2)
        ->and(visible_question_count($page, 'company_name'))
        ->toBe(0);

    $page->type('[data-question-key="school_name"] input', 'Achimota School');
    $page->script(
        "(() => { const inputs = Array.from(document.querySelectorAll('[data-question-key=\"student_id\"] input')).filter((el) => el.closest('[data-question-key]').getClientRects().length > 0); inputs[0].value='STU-1'; inputs[0].dispatchEvent(new Event('input',{bubbles:true})); inputs[0].dispatchEvent(new Event('change',{bubbles:true})); inputs[1].value='STU-2'; inputs[1].dispatchEvent(new Event('input',{bubbles:true})); inputs[1].dispatchEvent(new Event('change',{bubbles:true})); })()",
    );

    $page->click('[aria-label="Close checkout"]')->wait(1);
    $page->click('Patron')->click('[data-proceed]')->assertVisible('[data-checkout-modal]')->wait(1);

    $page->assertSee('Your details');
    $page->click('[data-step-next]')->wait(0.3);
    $page->assertSee('Additional information');
    expect(visible_question_count($page, 'phone_number'))->toBe(1);

    $page->click('[data-step-next]')->wait(0.3);
    $page->assertSee('Patron Information')->assertSee('Company Name');
    $page->assertDontSee('School Name');
    expect(visible_question_count($page, 'school_name'))
        ->toBe(0)
        ->and(visible_question_count($page, 'student_id'))
        ->toBe(0)
        ->and(visible_question_count($page, 'company_name'))
        ->toBe(1);

    $page->type('[data-question-key="company_name"] input', 'Acme Ltd');
    $page->click('[data-step-next]')->wait(0.3);
    $page->assertSee('Review & confirm')->assertSee('Company Name')->assertSee('Acme Ltd');
    $page->click('[data-pay]')->wait(2);

    $page->assertDontSee('The School Name field is required.')->assertDontSee('The Student ID field is required.');
});

test('checkout wizard blocks advance on invalid current step and allows back navigation', function (): void {
    $page = visit('/gmsu/convention')->assertNoJavaScriptErrors();

    $page->click('Student')->click('[data-proceed]')->assertVisible('[data-checkout-modal]')->wait(1);
    $page->assertSee('Step 1 of');

    $page->click('[data-step-next]')->wait(0.3);
    $page->assertSee('Please enter your full name.');
    $page->assertSee('Your details');

    $page->type('#customerName', 'Ama Mensah');
    $page->type('#customerEmail', 'bad-email');
    $page->type('#customerPhone', '0244000000');
    $page->type('#customerPhoneConfirmation', '0244000000');
    $page->click('[data-step-next]')->wait(0.3);
    $page->assertSee('Please enter a valid email address.');

    $page->script(
        "document.getElementById('customerEmail').value='ama@example.com'; document.getElementById('customerEmail').dispatchEvent(new Event('input',{bubbles:true})); document.getElementById('customerEmail').dispatchEvent(new Event('change',{bubbles:true}));",
    );
    $page->click('[data-step-next]')->wait(0.3);
    $page->assertDontSee('Please enter a valid email address.');
    $page->assertSee('Additional information');

    $page->click('[data-step-back]')->wait(0.2);
    $page->assertSee('Your details');
});

test('checkout wizard records direction and disables transforms for reduced motion', function (): void {
    $page = visit('/gmsu/convention')->assertNoJavaScriptErrors();

    $page->click('Patron')->click('[data-proceed]')->assertVisible('[data-checkout-modal]')->wait(1);
    $page->type('#customerName', 'Ama Mensah');
    $page->type('#customerEmail', 'ama@example.com');
    $page->type('#customerPhone', '0244000000');
    $page->type('#customerPhoneConfirmation', '0244000000');

    expect($page->script("document.querySelector('form[data-step-direction]').dataset.stepDirection"))->toBe('forward');

    $page->click('[data-step-next]')->wait(0.3);
    $page->assertSee('Additional information');
    expect($page->script("document.querySelector('form[data-step-direction]').dataset.stepDirection"))->toBe('forward');

    $page->click('[data-step-back]')->wait(0.2);
    $page->assertSee('Your details');
    expect($page->script("document.querySelector('form[data-step-direction]').dataset.stepDirection"))
        ->toBe('backward');

    $styles = $page->script(
        "Array.from(document.styleSheets).flatMap((sheet) => { try { return Array.from(sheet.cssRules).map((rule) => rule.cssText); } catch (error) { return []; } }).join('\\n')",
    );

    expect($styles)
        ->toContain('[data-step-direction="forward"]')
        ->toContain('[data-step-direction="backward"]')
        ->toContain('@media (prefers-reduced-motion: reduce)')
        ->toContain('transform: none !important');
});

test('a buyer can save a registration without holding seats or issuing a pass', function (): void {
    $page = visit('/gmsu/convention')->assertNoJavaScriptErrors();

    $page->click('Student')->click('[data-proceed]')->assertVisible('[data-checkout-modal]')->wait(1);
    $page->type('#customerName', 'Ama Mensah');
    $page->type('#customerEmail', 'ama@example.com');
    $page->type('#customerPhone', '0244000000');
    $page->type('#customerPhoneConfirmation', '0244000000');
    $page->click('[data-step-next]')->wait(0.3);
    $page->assertSee('Additional information');
    $page->type('[data-question-key="phone_number"] input', '0244000000');
    $page->click('[data-step-next]')->wait(0.3);
    $page->assertSee('School Information');
    $page->type('[data-question-key="school_name"] input', 'Achimota School');
    $page->script(
        "(() => { const input = document.querySelector('[data-question-key=\"student_id\"] input'); input.value='STU-1'; input.dispatchEvent(new Event('input',{bubbles:true})); input.dispatchEvent(new Event('change',{bubbles:true})); })()",
    );
    $page->click('[data-step-next]')->wait(0.3);
    $page
        ->assertSee('Review & confirm')
        ->assertSee('Ama Mensah')
        ->assertSee('ama@example.com')
        ->assertSee('0244000000');
    $page->assertVisible('[data-register-pay-later]');

    $page->click('[data-register-pay-later]')->wait(2);
    $page->assertSee('Registered — payment pending.')->assertSee('Pay now')->assertDontSee('Your pass is ready');

    $order = Order::query()->sole();

    expect($order->payment_status)
        ->toBe(OrderStatus::AwaitingPayment)
        ->and($order->reservation_id)
        ->toBeNull()
        ->and((float) $order->gross_amount)
        ->toBeGreaterThan(0)
        ->and($order->metadata['registration_mode'])
        ->toBe('pay_later')
        ->and(Reservation::query()->count())
        ->toBe(0)
        ->and(Attendee::query()->count())
        ->toBe(0);
});
