import { describe, expect, it } from 'vitest';
import ticketCheckout, { isValidEmail, isValidPhone, shouldUseChoiceCards, validateFieldValue, visibleSteps } from '../../resources/js/checkout/ticket-checkout.js';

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
    it('returns only contact when no dynamic questions exist', () => {
        expect(visibleSteps({ sections: [], fields: [] }, 1)).toEqual([
            { key: 'contact', title: 'Your details', kind: 'contact' },
        ]);
    });

    it('builds steps in section order and includes unsectioned questions', () => {
        expect(visibleSteps(questionnaire, 1).map((s) => s.key)).toEqual(['contact', 'unsectioned', 'section-10']);
        expect(visibleSteps(questionnaire, 2).map((s) => s.key)).toEqual(['contact', 'unsectioned', 'section-20']);
    });

    it('omits empty/inapplicable sections after tier switch', () => {
        const steps = visibleSteps(questionnaire, 999);
        expect(steps.map((s) => s.key)).toEqual(['contact', 'unsectioned']);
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
