import { describe, expect, it } from 'vitest';
import ticketCheckout, { isValidEmail, isValidPhone, normalizePhone, shouldUseChoiceCards, validateFieldValue, visibleSteps } from '../../resources/js/checkout/ticket-checkout.js';

const orderConfig = (offer = null) => ({
    tiers: [{ id: 1, name: 'Standard', price: 5000, onSale: true, status: null, limitedAt: 10, seats: { 0: 50 } }],
    zones: [],
    zoneRequired: false,
    zoneLabel: 'zone',
    maxPerOrder: 4,
    fee: { basis: 9805, scale: 10000, platformFee: 0 },
    offer,
    initial: { ticketId: 1, quantity: 2, zoneId: null },
    questionnaire: { sections: [], fields: [] },
});

describe('order summary totals', () => {
    it('itemizes subtotal and fixed discounts', () => {
        const plain = ticketCheckout(orderConfig());
        expect(plain.totals.subtotal).toBe(10000);
        expect(plain.totals.discount).toBe(0);
        expect(plain.totals.net).toBe(10000);

        const fixed = ticketCheckout(orderConfig({
            code: 'SAVE10',
            type: 'fixed',
            value: 10,
            applicableTicketTypeIds: [],
            minOrderValuePesewas: null,
        }));
        expect(fixed.totals.subtotal).toBe(10000);
        expect(fixed.totals.discount).toBe(1000);
        expect(fixed.totals.net).toBe(9000);
        expect(fixed.totals.gross).toBeLessThan(plain.totals.gross);
    });

    it('computes percent discounts and skips ineligible offers', () => {
        const percent = ticketCheckout(orderConfig({
            code: 'HALF',
            type: 'percent',
            value: 50,
            applicableTicketTypeIds: [1],
            minOrderValuePesewas: null,
        }));
        expect(percent.totals.subtotal).toBe(10000);
        expect(percent.totals.discount).toBe(5000);
        expect(percent.totals.net).toBe(5000);

        const wrongTier = ticketCheckout(orderConfig({
            code: 'VIP',
            type: 'fixed',
            value: 10,
            applicableTicketTypeIds: [2],
            minOrderValuePesewas: null,
        }));
        expect(wrongTier.totals.discount).toBe(0);
        expect(wrongTier.totals.net).toBe(10000);

        const belowMinimum = ticketCheckout(orderConfig({
            code: 'BIG',
            type: 'fixed',
            value: 10,
            applicableTicketTypeIds: [],
            minOrderValuePesewas: 20000,
        }));
        expect(belowMinimum.totals.discount).toBe(0);
        expect(belowMinimum.totals.net).toBe(10000);
    });
});

const makeCheckout = (overrides = {}) => {
    const component = ticketCheckout({
        tiers: [{ id: 1, name: 'Regular', price: 10000, onSale: true, status: null, limitedAt: 10, seats: { 0: 20 } }],
        zones: [],
        zoneRequired: false,
        zoneLabel: 'zone',
        maxPerOrder: 10,
        fee: { basis: 100, scale: 100, platformFee: 0 },
        offer: null,
        questionnaire: { sections: [], fields: [] },
        initial: { ticketId: 1, quantity: 1, zoneId: null },
        ...overrides,
    });
    component.$root = { querySelector: () => null };
    component.$wire = { customFieldResponses: {}, customerName: '', customerEmail: '', customerPhone: '', customerPhoneConfirmation: '' };
    component.$nextTick = (fn) => fn();
    return component;
};

const questionnaire = {
    sections: [
        { id: 10, title: 'School Information', appliesToAll: false, ticketTypeIds: [1] },
        { id: 20, title: 'Patron Information', appliesToAll: false, ticketTypeIds: [2] },
    ],
    fields: [
        { id: 1, key: 'phone_number', label: 'Phone Number', type: 'phone', required: true, options: [], sectionId: null, scope: 'order', appliesToAll: true, ticketTypeIds: [] },
        { id: 2, key: 'school_name', label: 'School Name', type: 'text', required: true, options: [], sectionId: 10, scope: 'order', appliesToAll: true, ticketTypeIds: [] },
        { id: 3, key: 'student_id', label: 'Student ID', type: 'text', required: true, options: [], sectionId: 10, scope: 'attendee', appliesToAll: false, ticketTypeIds: [1] },
        { id: 4, key: 'company_name', label: 'Company Name', type: 'text', required: true, options: [], sectionId: 20, scope: 'order', appliesToAll: true, ticketTypeIds: [] },
    ],
};

describe('visibleSteps', () => {
    it('returns contact and review when no dynamic questions exist', () => {
        expect(visibleSteps({ sections: [], fields: [] }, 1)).toEqual([
            { key: 'contact', title: 'Your details', kind: 'contact', label: 'Details' },
            { key: 'review', title: 'Review & confirm', kind: 'review', label: 'Review' },
        ]);
    });

    it('builds steps in section order and includes unsectioned questions', () => {
        expect(visibleSteps(questionnaire, 1).map((s) => s.key)).toEqual(['contact', 'unsectioned', 'section-10', 'review']);
        expect(visibleSteps(questionnaire, 2).map((s) => s.key)).toEqual(['contact', 'unsectioned', 'section-20', 'review']);
    });

    it('omits empty/inapplicable sections after tier switch', () => {
        const steps = visibleSteps(questionnaire, 999);
        expect(steps.map((s) => s.key)).toEqual(['contact', 'unsectioned', 'review']);
    });
});

describe('validators', () => {
    it('validates email and phone formats', () => {
        expect(isValidEmail('a@b.com')).toBe(true);
        expect(isValidEmail('bad')).toBe(false);
        expect(isValidPhone('0244123456')).toBe(true);
        expect(isValidPhone('12')).toBe(false);
    });

    it('validates required and typed fields', () => {
        const requiredText = { label: 'Name', type: 'text', required: true, options: [] };
        expect(validateFieldValue(requiredText, '')).toContain('Name');
        expect(validateFieldValue(requiredText, 'Ok')).toBeNull();

        const email = { label: 'Email', type: 'email', required: true, options: [] };
        expect(validateFieldValue(email, 'nope')).toContain('valid email');

        const number = { label: 'Age', type: 'number', required: false, options: [] };
        expect(validateFieldValue(number, '')).toBeNull();
        expect(validateFieldValue(number, 'abc')).toContain('valid number');
    });

    it('validates choice and checkbox fields', () => {
        const radio = { label: 'Size', type: 'radio', required: true, options: ['S', 'M'] };
        expect(validateFieldValue(radio, null)).toContain('Size');
        expect(validateFieldValue(radio, 'X')).toContain('valid option');
        expect(validateFieldValue(radio, 'M')).toBeNull();

        const multi = { label: 'Days', type: 'checkbox', required: true, options: ['Mon', 'Tue'] };
        expect(validateFieldValue(multi, [])).toContain('Days');
        expect(validateFieldValue(multi, ['Mon'])).toBeNull();

        const bool = { label: 'Terms', type: 'checkbox', required: true, options: [] };
        expect(validateFieldValue(bool, false)).toContain('confirm');
        expect(validateFieldValue(bool, true)).toBeNull();
    });
});

describe('choice cards', () => {
    it('uses cards only for 2-4 option radio/select fields', () => {
        expect(shouldUseChoiceCards('radio', ['A', 'B'])).toBe(true);
        expect(shouldUseChoiceCards('select', ['A', 'B', 'C', 'D'])).toBe(true);
        expect(shouldUseChoiceCards('select', ['A'])).toBe(false);
        expect(shouldUseChoiceCards('select', ['A', 'B', 'C', 'D', 'E'])).toBe(false);
        expect(shouldUseChoiceCards('text', ['A', 'B'])).toBe(false);
    });
});

describe('conditional questionnaire answers', () => {
    it('clears hidden answers from cached state, Livewire state and inputs', () => {
        const component = makeCheckout({
            tiers: [
                { id: 1, name: 'Regular', price: 10000, onSale: true, status: null, limitedAt: 10, seats: { 0: 20 } },
                { id: 2, name: 'VIP', price: 20000, onSale: true, status: null, limitedAt: 10, seats: { 0: 20 } },
            ],
            questionnaire,
        });
        const hiddenInput = { value: 'Acme Ltd', events: [], dispatchEvent(event) { this.events.push(event.type); } };
        const visibleInput = { value: 'St Mary', events: [], dispatchEvent(event) { this.events.push(event.type); } };
        component.$root = {
            querySelector: (selector) => {
                if (selector.includes('company_name')) return { querySelector: () => hiddenInput };
                if (selector.includes('school_name')) return { querySelector: () => visibleInput };
                return null;
            },
        };
        component.$wire.customFieldResponses = {
            school_name: 'St Mary',
            student_id__per_attendee: ['A1', 'A2'],
            company_name: 'Acme Ltd',
        };
        component.cachedAnswers = {
            'customFieldResponses.school_name': 'St Mary',
            'customFieldResponses.student_id__per_attendee.0': 'A1',
            'customFieldResponses.company_name': 'Acme Ltd',
        };

        component.clearHiddenQuestionAnswers();

        const hiddenField = questionnaire.fields.find((field) => field.key === 'company_name');
        expect(component.$wire.customFieldResponses).toEqual({
            school_name: 'St Mary',
            student_id__per_attendee: ['A1', 'A2'],
        });
        expect(component.cachedAnswers).not.toHaveProperty('customFieldResponses.company_name');
        expect(hiddenInput.value).toBe('');
        expect(hiddenInput.events).toEqual(['input', 'change']);
        expect(visibleInput.value).toBe('St Mary');
        expect(component.currentValueForField(hiddenField)).toBeNull();
        expect(component.visibleQuestionnaireFields().map((field) => field.key)).not.toContain('company_name');
    });
});

describe('pay later wizard state', () => {
    it('registerPayLater calls registerWithoutPaying and blocks free totals', async () => {
        const component = makeCheckout();
        component.$wire.customerName = 'Ama Mensah';
        component.$wire.customerEmail = 'ama@example.com';
        component.$wire.customerPhone = '0244000000';
        component.$wire.customerPhoneConfirmation = '0244000000';
        let calls = 0;
        let shownTotal = null;
        component.$wire.registerWithoutPaying = async () => {
            calls += 1;
            shownTotal = component.$wire.clientTotalPesewas;
        };

        await component.registerPayLater();
        expect(calls).toBe(1);
        expect(shownTotal).toBe(component.totals.gross);
        expect(component.registering).toBe(false);

        const free = makeCheckout({
            tiers: [{ id: 1, name: 'Free', price: 0, onSale: true, status: null, limitedAt: 10, seats: { 0: 20 } }],
        });
        free.$wire.customerName = 'Ama Mensah';
        free.$wire.customerEmail = 'ama@example.com';
        free.$wire.customerPhone = '0244000000';
        free.$wire.customerPhoneConfirmation = '0244000000';
        let freeCalls = 0;
        free.$wire.registerWithoutPaying = async () => { freeCalls += 1; };

        await free.registerPayLater();
        expect(freeCalls).toBe(0);
        expect(free.choiceError).toContain('free');
    });

    it('tracks step direction for motion-safe transitions', () => {
        const component = makeCheckout({
            questionnaire: {
                sections: [{ id: 10, title: 'Health', appliesToAll: true, ticketTypeIds: [] }],
                fields: [{ id: 1, key: 'notes', label: 'Notes', type: 'text', required: false, placeholder: null, options: [], sectionId: 10, scope: 'order', appliesToAll: true, ticketTypeIds: [] }],
            },
        });
        component.$wire.customerName = 'Ama Mensah';
        component.$wire.customerEmail = 'ama@example.com';
        component.$wire.customerPhone = '0244000000';
        component.$wire.customerPhoneConfirmation = '0244000000';
        component.open = true;
        component.goNext();
        expect(component.stepIndex).toBe(1);
        expect(component.stepDirection).toBe('forward');
        component.goBack();
        expect(component.stepIndex).toBe(0);
        expect(component.stepDirection).toBe('backward');
    });
});

describe('mobile number confirmation', () => {
    it('normalizes local, international and nine-digit formats to the same digits', () => {
        expect(normalizePhone('024 400 0000')).toBe('233244000000');
        expect(normalizePhone('+233 24 400 0000')).toBe('233244000000');
        expect(normalizePhone('00233244000000')).toBe('233244000000');
        expect(normalizePhone('244000000')).toBe('233244000000');
    });

    it('returns an empty string for numbers that fail the server E.164 rule', () => {
        expect(normalizePhone('123-4567')).toBe('');
        expect(normalizePhone('not-a-phone')).toBe('');
        expect(normalizePhone('01234567890')).toBe('');
    });

    it('blocks advancing the details step when the confirmation is empty or mismatched', () => {
        const component = makeCheckout();
        component.$wire.customerName = 'Ama Mensah';
        component.$wire.customerEmail = 'ama@example.com';
        component.$wire.customerPhone = '0244000000';
        component.$wire.customerPhoneConfirmation = '';

        component.goNext();
        expect(component.stepIndex).toBe(0);
        expect(component.clientErrors['contact.customerPhoneConfirmation']).toBe('Mobile numbers do not match.');

        component.$wire.customerPhoneConfirmation = '0244000001';
        component.goNext();
        expect(component.stepIndex).toBe(0);
        expect(component.clientErrorForContact('customerPhoneConfirmation')).toBe('Mobile numbers do not match.');
    });

    it('accepts a formatted confirmation of the same number and clears stale errors', () => {
        const component = makeCheckout();
        component.$wire.customerName = 'Ama Mensah';
        component.$wire.customerEmail = 'ama@example.com';
        component.$wire.customerPhone = '0244000000';
        component.$wire.customerPhoneConfirmation = '0999999999';

        component.goNext();
        expect(component.clientErrors['contact.customerPhoneConfirmation']).toBe('Mobile numbers do not match.');

        component.$wire.customerPhoneConfirmation = '+233 24 400 0000';
        component.goNext();
        expect(component.stepIndex).toBe(1);
        expect(component.clientErrors['contact.customerPhoneConfirmation']).toBeUndefined();
    });

    it('keeps only the single confirmed phone number on the review step', () => {
        const component = makeCheckout();
        component.$wire.customerPhone = '0244000000';
        component.$wire.customerPhoneConfirmation = '0244000000';

        const phoneItems = component.reviewItems().filter((item) => item.label.toLowerCase().includes('phone'));
        expect(phoneItems).toHaveLength(1);
        expect(phoneItems[0].value).toBe('0244000000');
    });
});
